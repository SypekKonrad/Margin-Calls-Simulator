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

// Fetch user balance
try {
    $stmt = $pdo->prepare("SELECT balance FROM users WHERE id_user = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    $user_balance = $user['balance'] ?? 0;
} catch (PDOException $e) {
    error_log('Balance fetch error: ' . $e->getMessage());
}

// Fetch instrument quote and 30-day history
function fetchYahooData($symbol) {
    $symbol = strtoupper(trim($symbol));
    
    // Get 30 days of data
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
    
    // Prepare historical data for chart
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

// Fetch instrument data
$instrument_data = fetchYahooData($symbol);

if (!$instrument_data) {
    $error = "Unable to fetch data for symbol: {$symbol}";
}

// Check if user owns this instrument
if ($instrument_data) {
    try {
        // Check in instruments table first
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

// Handle Buy/Sell
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['trade_action'])) {
    $action = $_POST['trade_action']; // 'buy' or 'sell'
    $quantity = floatval($_POST['quantity'] ?? 0);
    
    if ($quantity <= 0) {
        $error = 'Please enter a valid quantity.';
    } elseif (!$instrument_data) {
        $error = 'Invalid instrument.';
    } else {
        // ROUND to 2 decimal places for monetary value - THIS IS THE KEY FIX
        $total_cost = round($quantity * $instrument_data['price'], 2);
        
        try {
            $pdo->beginTransaction();
            
            // Get or create instrument
            $stmt = $pdo->prepare("SELECT id_instr FROM instruments WHERE symbol = ?");
            $stmt->execute([$instrument_data['symbol']]);
            $instr = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$instr) {
                // Create new instrument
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
                // Update price
                $stmt = $pdo->prepare("UPDATE instruments SET current_price = ? WHERE id_instr = ?");
                $stmt->execute([$instrument_data['price'], $instrument_id]);
            }
            
            if ($action === 'buy') {
                // Check balance
                if ($user_balance < $total_cost) {
                    throw new Exception('Insufficient balance.');
                }
                
                // Deduct balance - using rounded $total_cost
                $stmt = $pdo->prepare("UPDATE users SET balance = balance - ? WHERE id_user = ?");
                $stmt->execute([$total_cost, $_SESSION['user_id']]);
                
                // Update or create portfolio entry
                $stmt = $pdo->prepare("SELECT * FROM portfolio WHERE id_user = ? AND id_instr = ?");
                $stmt->execute([$_SESSION['user_id'], $instrument_id]);
                $portfolio = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($portfolio) {
                    // Update existing - use full precision for avg_price calculation
                    $new_quantity = $portfolio['quantity'] + $quantity;
                    $new_avg_price = (($portfolio['quantity'] * $portfolio['avg_price']) + ($quantity * $instrument_data['price'])) / $new_quantity;
                    
                    $stmt = $pdo->prepare("UPDATE portfolio SET quantity = ?, avg_price = ? WHERE id_portfolio = ?");
                    $stmt->execute([$new_quantity, $new_avg_price, $portfolio['id_portfolio']]);
                } else {
                    // Create new
                    $stmt = $pdo->prepare("INSERT INTO portfolio (id_user, id_instr, quantity, avg_price) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$_SESSION['user_id'], $instrument_id, $quantity, $instrument_data['price']]);
                }
                
            } else { // sell
                // Check if user has enough quantity
                $stmt = $pdo->prepare("SELECT * FROM portfolio WHERE id_user = ? AND id_instr = ?");
                $stmt->execute([$_SESSION['user_id'], $instrument_id]);
                $portfolio = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if (!$portfolio || $portfolio['quantity'] < $quantity) {
                    throw new Exception('Insufficient holdings to sell.');
                }
                
                // Add to balance - using rounded $total_cost
                $stmt = $pdo->prepare("UPDATE users SET balance = balance + ? WHERE id_user = ?");
                $stmt->execute([$total_cost, $_SESSION['user_id']]);
                
                // Update portfolio
                $new_quantity = $portfolio['quantity'] - $quantity;
                if ($new_quantity > 0) {
                    $stmt = $pdo->prepare("UPDATE portfolio SET quantity = ? WHERE id_portfolio = ?");
                    $stmt->execute([$new_quantity, $portfolio['id_portfolio']]);
                } else {
                    // Remove from portfolio if quantity is 0
                    $stmt = $pdo->prepare("DELETE FROM portfolio WHERE id_portfolio = ?");
                    $stmt->execute([$portfolio['id_portfolio']]);
                }
            }
            
            // Create order
            $stmt = $pdo->prepare("INSERT INTO orders (id_user, id_instr, type, quantity, status, created_at) VALUES (?, ?, ?, ?, 'completed', NOW())");
            $stmt->execute([$_SESSION['user_id'], $instrument_id, $action, $quantity]);
            $order_id = $pdo->lastInsertId();
            
            // Create transaction - $total_cost is already rounded to 2 decimals
            $stmt = $pdo->prepare("INSERT INTO transactions (id_order, id_user, id_instr, type, quantity, price, total_value, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$order_id, $_SESSION['user_id'], $instrument_id, $action, $quantity, $instrument_data['price'], $total_cost]);
            
            $pdo->commit();
            
            $success = ucfirst($action) . ' order completed! ' . $quantity . ' shares at ' . $instrument_data['currency'] . ' ' . number_format($instrument_data['price'], 2);
            
            // Refresh balance and holding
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
<style>
.instrument-page {
    max-width: 1400px;
    margin: 0 auto;
    padding: 20px;
}

.back-link {
    display: inline-block;
    color: #667eea;
    text-decoration: none;
    margin-bottom: 20px;
    font-weight: 600;
}

.back-link:hover {
    text-decoration: underline;
}

.instrument-header {
    background: white;
    padding: 30px;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    margin-bottom: 30px;
}

.instrument-title {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
}

.title-left h1 {
    margin: 0 0 5px 0;
    font-size: 32px;
    color: #111827;
}

.title-left p {
    margin: 0;
    color: #6b7280;
    font-size: 16px;
}

.current-price {
    text-align: right;
}

.price-large {
    font-size: 36px;
    font-weight: 700;
    color: #10b981;
    margin: 0;
}

.price-currency {
    color: #6b7280;
    font-size: 14px;
}

.instrument-meta {
    display: flex;
    gap: 20px;
    margin-top: 15px;
    padding-top: 15px;
    border-top: 1px solid #e5e7eb;
}

.meta-item {
    font-size: 14px;
}

.meta-label {
    color: #6b7280;
    margin-right: 8px;
}

.meta-value {
    color: #111827;
    font-weight: 600;
}

.content-grid {
    display: grid;
    grid-template-columns: 2fr 1fr;
    gap: 30px;
    margin-bottom: 30px;
}

.chart-section {
    background: white;
    padding: 30px;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

.chart-section h2 {
    margin: 0 0 20px 0;
    font-size: 20px;
    color: #111827;
}

#priceChart {
    max-height: 400px;
}

.trade-section {
    background: white;
    padding: 30px;
    border-radius: 12px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

.trade-section h2 {
    margin: 0 0 20px 0;
    font-size: 20px;
    color: #111827;
}

.balance-display {
    background: #f9fafb;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.balance-label {
    font-size: 13px;
    color: #6b7280;
    margin-bottom: 5px;
}

.balance-value {
    font-size: 24px;
    font-weight: 700;
    color: #111827;
}

.holding-display {
    background: #eff6ff;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.holding-label {
    font-size: 13px;
    color: #1e40af;
    margin-bottom: 5px;
}

.holding-value {
    font-size: 18px;
    font-weight: 700;
    color: #1e40af;
}

.trade-toggle {
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
}

.toggle-btn {
    flex: 1;
    padding: 12px;
    border: 2px solid #e5e7eb;
    background: white;
    border-radius: 8px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s;
}

.toggle-btn.active-buy {
    background: #10b981;
    color: white;
    border-color: #10b981;
}

.toggle-btn.active-sell {
    background: #ef4444;
    color: white;
    border-color: #ef4444;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 600;
    color: #374151;
}

.form-group input {
    width: 100%;
    padding: 12px;
    border: 2px solid #e5e7eb;
    border-radius: 8px;
    font-size: 16px;
}

.form-group input:focus {
    outline: none;
    border-color: #667eea;
}

.total-display {
    background: #f9fafb;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.total-label {
    font-size: 14px;
    color: #6b7280;
    margin-bottom: 5px;
}

.total-value {
    font-size: 24px;
    font-weight: 700;
    color: #111827;
}

.submit-btn {
    width: 100%;
    padding: 14px;
    border: none;
    border-radius: 8px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s;
}

.submit-btn-buy {
    background: #10b981;
    color: white;
}

.submit-btn-buy:hover {
    background: #059669;
}

.submit-btn-sell {
    background: #ef4444;
    color: white;
}

.submit-btn-sell:hover {
    background: #dc2626;
}

.alert {
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.alert-error {
    background: #fee2e2;
    color: #991b1b;
    border-left: 4px solid #dc2626;
}

.alert-success {
    background: #d1fae5;
    color: #065f46;
    border-left: 4px solid #10b981;
}

.badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 600;
    text-transform: uppercase;
}

.badge-stock {
    background: #dbeafe;
    color: #1e40af;
}

.badge-etf {
    background: #fef3c7;
    color: #92400e;
}

.badge-crypto {
    background: #e0e7ff;
    color: #3730a3;
}

@media (max-width: 968px) {
    .content-grid {
        grid-template-columns: 1fr;
    }
    
    .instrument-title {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .current-price {
        text-align: left;
        margin-top: 15px;
    }
}
</style>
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
// Chart data
const chartData = <?php echo json_encode($instrument_data['history'] ?? []); ?>;
const currentPrice = <?php echo $instrument_data['price'] ?? 0; ?>;
const currency = '<?php echo $instrument_data['currency'] ?? 'USD'; ?>';

// Create chart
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

// Calculate total cost
function calculateTotal() {
    const quantity = parseFloat(document.getElementById('quantity').value) || 0;
    const total = quantity * currentPrice;
    const symbol = currency === 'USD' ? '$' : currency + ' ';
    document.getElementById('totalCost').textContent = symbol + total.toFixed(2);
}
</script>
</body>
</html>