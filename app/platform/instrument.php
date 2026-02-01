<?php 
session_start();
require_once '../config.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: ../login.php');
    exit();
}

if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    header('Location: ../admin/panel.php');
    exit();
}

$symbol = $_GET['symbol'] ?? '';
$error = '';
$success = '';
$instrument_data = null;
$historical_data = null;
$user_balance = 0;
$user_holding = null;

if (empty($symbol)) {
    header('Location: trade.php');
    exit();
}

// user balance
try {
    $stmt = $pdo->prepare("SELECT balance FROM users WHERE id_user = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    $user_balance = $user['balance'] ?? 0;
} catch (PDOException $e) {
    error_log('Balance fetch error: ' . $e->getMessage());
}

// fetch instrument and 30d history
function fetchYahooData($symbol) {
    $symbol = strtoupper(trim($symbol));
    
    // days num of data
    $period1 = strtotime('-30 days');
    $period2 = time();
    
    $url = "https://query1.finance.yahoo.com/v8/finance/chart/" . urlencode($symbol) 
           . "?period1={$period1}&period2={$period2}&interval=1d";
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0');
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code !== 200 || !$response) {
        return null;
    }
    
    $data = json_decode($response, true);
    
    if (!isset($data['chart']['result'][0])) {
        return null;
    }
    
    $result = $data['chart']['result'][0];
    $meta = $result['meta'];
    $timestamps = $result['timestamp'] ?? [];
    $quotes = $result['indicators']['quote'][0] ?? [];
    
    $price = $meta['regularMarketPrice'] ?? $meta['previousClose'] ?? 0;
    
    if ($price == 0 && !empty($quotes['close'])) {
        $closes = array_filter($quotes['close']);
        $price = !empty($closes) ? end($closes) : 0;
    }
    
    $type = 'stock';
    if (strpos($symbol, '-USD') !== false || strpos($symbol, 'BTC') !== false || strpos($symbol, 'ETH') !== false) {
        $type = 'crypto';
    } elseif (strpos($meta['instrumentType'] ?? '', 'ETF') !== false) {
        $type = 'etf';
    }
    
    
    $history = [];
    if (!empty($timestamps) && !empty($quotes['close'])) {
        foreach ($timestamps as $i => $timestamp) {
            if (isset($quotes['close'][$i]) && $quotes['close'][$i] !== null) {
                $history[] = [
                    'date' => date('Y-m-d', $timestamp),
                    'price' => $quotes['close'][$i]
                ];
            }
        }
    }
    
    return [
        'symbol' => $symbol,
        'name' => $meta['longName'] ?? $meta['shortName'] ?? $symbol,
        'price' => $price,
        'type' => $type,
        'currency' => $meta['currency'] ?? 'USD',
        'exchange' => $meta['exchangeName'] ?? 'Unknown',
        'history' => $history
    ];
}

// data fetch of instrument
$instrument_data = fetchYahooData($symbol);

if (!$instrument_data) {
    $error = "Unable to fetch data for symbol: {$symbol}";
}

if ($instrument_data) {
    try {
        $stmt = $pdo->prepare("SELECT id_instr FROM instruments WHERE symbol = ?");
        $stmt->execute([$instrument_data['symbol']]);
        $instr = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($instr) {
            // Check portfolio
            $stmt = $pdo->prepare("SELECT quantity, avg_price FROM portfolio WHERE id_user = ? AND id_instr = ?");
            $stmt->execute([$_SESSION['user_id'], $instr['id_instr']]);
            $user_holding = $stmt->fetch(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $e) {
        error_log('Portfolio check error: ' . $e->getMessage());
    }
}

// buy/sell
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['trade_action'])) {
    $action = $_POST['trade_action']; 
    $quantity = floatval($_POST['quantity'] ?? 0);
    
    if ($quantity <= 0) {
        $error = 'Please enter a valid quantity.';
    } elseif (!$instrument_data) {
        $error = 'Invalid instrument.';
    } else {
        // decimal round
        $total_cost = round($quantity * $instrument_data['price'], 2);
        
        try {
            $pdo->beginTransaction();
            
            $stmt = $pdo->prepare("SELECT id_instr FROM instruments WHERE symbol = ?");
            $stmt->execute([$instrument_data['symbol']]);
            $instr = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$instr) {
                $stmt = $pdo->prepare("INSERT INTO instruments (symbol, name, type, current_price) VALUES (?, ?, ?, ?)");
                $stmt->execute([
                    $instrument_data['symbol'],
                    $instrument_data['name'],
                    $instrument_data['type'],
                    $instrument_data['price']
                ]);
                $instrument_id = $pdo->lastInsertId();
            } else {
                $instrument_id = $instr['id_instr'];
                $stmt = $pdo->prepare("UPDATE instruments SET current_price = ? WHERE id_instr = ?");
                $stmt->execute([$instrument_data['price'], $instrument_id]);
            }
            
            if ($action === 'buy') {
                if ($user_balance < $total_cost) {
                    throw new Exception('Insufficient balance.');
                }
                
                $stmt = $pdo->prepare("UPDATE users SET balance = balance - ? WHERE id_user = ?");
                $stmt->execute([$total_cost, $_SESSION['user_id']]);
                
                $stmt = $pdo->prepare("SELECT * FROM portfolio WHERE id_user = ? AND id_instr = ?");
                $stmt->execute([$_SESSION['user_id'], $instrument_id]);
                $portfolio = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($portfolio) {
                    $new_quantity = $portfolio['quantity'] + $quantity;
                    $new_avg_price = (($portfolio['quantity'] * $portfolio['avg_price']) + ($quantity * $instrument_data['price'])) / $new_quantity;
                    
                    $stmt = $pdo->prepare("UPDATE portfolio SET quantity = ?, avg_price = ? WHERE id_portfolio = ?");
                    $stmt->execute([$new_quantity, $new_avg_price, $portfolio['id_portfolio']]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO portfolio (id_user, id_instr, quantity, avg_price) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$_SESSION['user_id'], $instrument_id, $quantity, $instrument_data['price']]);
                }
                
            } else { // sell
                $stmt = $pdo->prepare("SELECT * FROM portfolio WHERE id_user = ? AND id_instr = ?");
                $stmt->execute([$_SESSION['user_id'], $instrument_id]);
                $portfolio = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$portfolio || $portfolio['quantity'] < $quantity) {
                    throw new Exception('Insufficient holdings to sell.');
                }
                
                $stmt = $pdo->prepare("UPDATE users SET balance = balance + ? WHERE id_user = ?");
                $stmt->execute([$total_cost, $_SESSION['user_id']]);
                
                $new_quantity = $portfolio['quantity'] - $quantity;
                if ($new_quantity > 0) {
                    $stmt = $pdo->prepare("UPDATE portfolio SET quantity = ? WHERE id_portfolio = ?");
                    $stmt->execute([$new_quantity, $portfolio['id_portfolio']]);
                } else {
                    $stmt = $pdo->prepare("DELETE FROM portfolio WHERE id_portfolio = ?");
                    $stmt->execute([$portfolio['id_portfolio']]);
                }
            }
            
            $stmt = $pdo->prepare("INSERT INTO orders (id_user, id_instr, type, quantity, status, created_at) VALUES (?, ?, ?, ?, 'completed', NOW())");
            $stmt->execute([$_SESSION['user_id'], $instrument_id, $action, $quantity]);
            $order_id = $pdo->lastInsertId();
            
            $stmt = $pdo->prepare("INSERT INTO transactions (id_order, id_user, id_instr, type, quantity, price, total_value, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$order_id, $_SESSION['user_id'], $instrument_id, $action, $quantity, $instrument_data['price'], $total_cost]);
            
            $pdo->commit();
            
            $success = ucfirst($action) . ' order completed! ' . $quantity . ' shares at ' . $instrument_data['currency'] . ' ' . number_format($instrument_data['price'], 2);
            
            $stmt = $pdo->prepare("SELECT balance FROM users WHERE id_user = ?");
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            $user_balance = $user['balance'];
            
            $stmt = $pdo->prepare("SELECT quantity, avg_price FROM portfolio WHERE id_user = ? AND id_instr = ?");
            $stmt->execute([$_SESSION['user_id'], $instrument_id]);
            $user_holding = $stmt->fetch(PDO::FETCH_ASSOC);
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo htmlspecialchars($instrument_data['symbol'] ?? 'Instrument'); ?> - Trade</title>
<link rel="stylesheet" href="<?php echo STYLES_PATH; ?>style.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

</head>
<body>
<?php include COMPONENTS_PATH . 'navbar.php'; ?>
<main class="instrument-page">
    <a href="trade.php" class="back-link">← Back to Search</a>
    
    <?php if ($error): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>
    
    <?php if ($success): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>
    
    <?php if ($instrument_data): ?>
        <div class="instrument-header">
            <div class="instrument-title">
                <div class="title-left">
                    <h1><?php echo htmlspecialchars($instrument_data['symbol']); ?></h1>
                    <p><?php echo htmlspecialchars($instrument_data['name']); ?></p>
                </div>
                <div class="current-price">
                    <div class="price-large">
                        <?php 
                        if ($instrument_data['currency'] === 'USD') {
                            echo '$' . number_format($instrument_data['price'], 2);
                        } else {
                            echo htmlspecialchars($instrument_data['currency']) . ' ' . number_format($instrument_data['price'], 2);
                        }
                        ?>
                    </div>
                    <div class="price-currency"><?php echo htmlspecialchars($instrument_data['currency']); ?></div>
                </div>
            </div>
            <div class="instrument-meta">
                <div class="meta-item">
                    <span class="meta-label">Type:</span>
                    <span class="badge badge-<?php echo $instrument_data['type']; ?>">
                        <?php echo strtoupper($instrument_data['type']); ?>
                    </span>
                </div>
                <div class="meta-item">
                    <span class="meta-label">Exchange:</span>
                    <span class="meta-value"><?php echo htmlspecialchars($instrument_data['exchange']); ?></span>
                </div>
            </div>
        </div>
        
        <div class="content-grid">
            <div class="chart-section">
                <h2>30-Day Price Chart</h2>
                <canvas id="priceChart"></canvas>
            </div>
            
            <div class="trade-section">
                <h2>Trade</h2>
                
                <div class="balance-display">
                    <div class="balance-label">Available Balance</div>
                    <div class="balance-value">$<?php echo number_format($user_balance, 2); ?></div>
                </div>
                
                <?php if ($user_holding): ?>
                    <div class="holding-display">
                        <div class="holding-label">Your Holdings</div>
                        <div class="holding-value">
                            <?php echo number_format($user_holding['quantity'], 2); ?> shares
                            <br>
                            <small style="font-size: 14px;">Avg: <?php echo $instrument_data['currency']; ?> <?php echo number_format($user_holding['avg_price'], 2); ?></small>
                        </div>
                    </div>
                <?php endif; ?>
                
                <form method="POST" id="tradeForm">
                    <div class="trade-toggle">
                        <button type="button" class="toggle-btn active-buy" onclick="setTradeType('buy')">Buy</button>
                        <button type="button" class="toggle-btn" onclick="setTradeType('sell')">Sell</button>
                    </div>
                    
                    <input type="hidden" name="trade_action" id="trade_action" value="buy">
                    
                    <div class="form-group">
                        <label for="quantity">Quantity</label>
                        <input 
                            type="number" 
                            id="quantity" 
                            name="quantity" 
                            min="0.01" 
                            step="0.01" 
                            required
                            oninput="calculateTotal()"
                        >
                    </div>
                    
                    <div class="total-display">
                        <div class="total-label">Total Cost</div>
                        <div class="total-value" id="totalCost">$0.00</div>
                    </div>
                    
                    <button type="submit" class="submit-btn submit-btn-buy" id="submitBtn">
                        Buy Now
                    </button>
                </form>
            </div>
        </div>
    <?php endif; ?>
</main>
<?php include COMPONENTS_PATH . 'footer.php'; ?>

<script>
const chartData = <?php echo json_encode($instrument_data['history'] ?? []); ?>;
const currentPrice = <?php echo $instrument_data['price'] ?? 0; ?>;
const currency = '<?php echo $instrument_data['currency'] ?? 'USD'; ?>';

const ctx = document.getElementById('priceChart').getContext('2d');
const chart = new Chart(ctx, {
    type: 'line',
    data: {
        labels: chartData.map(d => d.date),
        datasets: [{
            label: 'Price',
            data: chartData.map(d => d.price),
            borderColor: '#10b981',
            backgroundColor: 'rgba(16, 185, 129, 0.1)',
            borderWidth: 2,
            fill: true,
            tension: 0.4
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: true,
        plugins: {
            legend: {
                display: false
            },
            tooltip: {
                callbacks: {
                    label: function(context) {
                        return currency + ' ' + context.parsed.y.toFixed(2);
                    }
                }
            }
        },
        scales: {
            y: {
                beginAtZero: false,
                ticks: {
                    callback: function(value) {
                        return currency + ' ' + value.toFixed(2);
                    }
                }
            }
        }
    }
});

// Trade type toggle
function setTradeType(type) {
    document.getElementById('trade_action').value = type;
    
    const buyBtn = document.querySelectorAll('.toggle-btn')[0];
    const sellBtn = document.querySelectorAll('.toggle-btn')[1];
    const submitBtn = document.getElementById('submitBtn');
    
    if (type === 'buy') {
        buyBtn.classList.add('active-buy');
        buyBtn.classList.remove('active-sell');
        sellBtn.classList.remove('active-buy', 'active-sell');
        submitBtn.className = 'submit-btn submit-btn-buy';
        submitBtn.textContent = 'Buy Now';
    } else {
        sellBtn.classList.add('active-sell');
        sellBtn.classList.remove('active-buy');
        buyBtn.classList.remove('active-buy', 'active-sell');
        submitBtn.className = 'submit-btn submit-btn-sell';
        submitBtn.textContent = 'Sell Now';
    }
    
    calculateTotal();
}

function calculateTotal() {
    const quantity = parseFloat(document.getElementById('quantity').value) || 0;
    const total = quantity * currentPrice;
    const symbol = currency === 'USD' ? '$' : currency + ' ';
    document.getElementById('totalCost').textContent = symbol + total.toFixed(2);
}
</script>
</body>
</html>