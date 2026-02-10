<?php 
session_start();
require_once '../config.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: ../login.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['name'];

// filtering
$filter_symbol = $_GET['symbol'] ?? '';
$sort_by = $_GET['sort'] ?? 'value_desc';
$performance_filter = $_GET['performance'] ?? 'all';

try {
    // user bal
    $stmt = $pdo->prepare("SELECT balance FROM users WHERE id_user = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    $balance = $user['balance'] ?? 0;

    // queryset
    $sql = "
    SELECT 
        p.id_instr,
        i.symbol,
        i.name,
        i.type,
        p.quantity,
        p.avg_price as purchase_price,
        i.current_price as market_price,
        
        -- price calc
        ROUND(p.quantity * i.current_price, 2) as current_value,
        ROUND(p.quantity * p.avg_price, 2) as invested_value,
        ROUND((i.current_price - p.avg_price) * p.quantity, 2) as unrealized_pl,
        ROUND(((i.current_price - p.avg_price) / p.avg_price * 100), 2) as pl_percentage,
        
        
        (
            SELECT AVG(p3.avg_price) 
            FROM portfolio p3 
            WHERE p3.id_instr = p.id_instr 
            AND p3.quantity > 0
        ) as market_avg_cost,
        
        -- ruch na instr
        (
            SELECT COUNT(*) 
            FROM transactions t 
            WHERE t.id_instr = p.id_instr 
            AND t.id_user = p.id_user
            AND DATE(t.created_at) >= CURDATE() - INTERVAL 7 DAY
        ) as trades_last_7_days,
        
        -- last trade
        (
            SELECT MAX(created_at) 
            FROM transactions t2 
            WHERE t2.id_instr = p.id_instr 
            AND t2.id_user = p.id_user
        ) as last_traded_date,
        
        -- price change
        COALESCE(
            (
                SELECT ROUND(((i.current_price - ph.price) / ph.price * 100), 2)
                FROM price_history ph
                WHERE ph.id_instr = p.id_instr
                AND DATE(ph.recorded_at) = (
                    SELECT DATE(MIN(t3.created_at))
                    FROM transactions t3
                    WHERE t3.id_instr = p.id_instr 
                    AND t3.id_user = p.id_user
                    AND t3.type = 'buy'
                )
                ORDER BY ph.recorded_at ASC
                LIMIT 1
            ), 0
        ) as price_change_since_first_buy
        
    FROM portfolio p
    JOIN instruments i ON p.id_instr = i.id_instr
    WHERE p.id_user = ? AND p.quantity > 0
    ";
    
    // filtry
    $params = [$user_id];
    
    if (!empty($filter_symbol)) {
        $sql .= " AND i.symbol LIKE ?";
        $params[] = "%$filter_symbol%";
    }
    
    // kolejne filtry
    if ($performance_filter === 'gainers') {
        $sql .= " AND (i.current_price - p.avg_price) > 0";
    } elseif ($performance_filter === 'losers') {
        $sql .= " AND (i.current_price - p.avg_price) < 0";
    }
    
    // sort
    switch ($sort_by) {
        case 'symbol_asc':
            $sql .= " ORDER BY i.symbol ASC";
            break;
        case 'symbol_desc':
            $sql .= " ORDER BY i.symbol DESC";
            break;
        case 'pl_asc':
            $sql .= " ORDER BY unrealized_pl ASC";
            break;
        case 'pl_desc':
            $sql .= " ORDER BY unrealized_pl DESC";
            break;
        case 'value_asc':
            $sql .= " ORDER BY current_value ASC";
            break;
        case 'value_desc':
        default:
            $sql .= " ORDER BY current_value DESC";
            break;
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $portfolio = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Calculate totals
    $total_invested = 0;
    $total_current = 0;
    $total_pl = 0;
    
    foreach ($portfolio as $holding) {
        $total_invested += $holding['invested_value'];
        $total_current += $holding['current_value'];
        $total_pl += $holding['unrealized_pl'];
    }
    
    $total_pl_percentage = $total_invested > 0 ? ($total_pl / $total_invested * 100) : 0;
    
    // transaction summary
    $stmt = $pdo->prepare("
        SELECT 
            type,
            COUNT(*) as trade_count,
            SUM(quantity) as total_quantity,
            SUM(total_value) as total_amount,
            MAX(created_at) as last_trade
        FROM transactions 
        WHERE id_user = ?
        GROUP BY type
        ORDER BY type
    ");
    $stmt->execute([$user_id]);
    $transaction_summary = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // do wykresu kolowego
    $stmt = $pdo->prepare("
        SELECT 
            i.type,
            COUNT(p.id_portfolio) as holding_count,
            SUM(p.quantity * i.current_price) as total_value,
            ROUND(SUM(p.quantity * i.current_price) / ? * 100, 2) as percentage
        FROM portfolio p
        JOIN instruments i ON p.id_instr = i.id_instr
        WHERE p.id_user = ? AND p.quantity > 0
        GROUP BY i.type
        ORDER BY total_value DESC
    ");
    $stmt->execute([$total_current, $user_id]);
    $distribution = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // historia
    $stmt = $pdo->prepare("
        SELECT 
            t.*,
            i.symbol,
            i.name
        FROM transactions t
        JOIN instruments i ON t.id_instr = i.id_instr
        WHERE t.id_user = ?
        ORDER BY t.created_at DESC
        LIMIT 10
    ");
    $stmt->execute([$user_id]);
    $recent_transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log('Portfolio error: ' . $e->getMessage());
    $portfolio = [];
    $total_invested = 0;
    $total_current = 0;
    $total_pl = 0;
    $transaction_summary = [];
    $distribution = [];
    $recent_transactions = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Portfolio - Margin Calls Simulator</title>
<link rel="stylesheet" href="<?php echo STYLES_PATH; ?>style.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

</head>
<body>
<?php include COMPONENTS_PATH . 'navbar.php'; ?>
<main class="portfolio-page">
    <div class="page-header">
        <h1>My Portfolio</h1>
        <p>View and manage your investments</p>
    </div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Total Invested</div>
            <div class="stat-value">$<?php echo number_format($total_invested, 2); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Current Value</div>
            <div class="stat-value">$<?php echo number_format($total_current, 2); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Total P/L</div>
            <div class="stat-value <?php echo $total_pl >= 0 ? 'positive' : 'negative'; ?>">
                <?php echo ($total_pl >= 0 ? '+' : '') . '$' . number_format($total_pl, 2); ?>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-label">P/L %</div>
            <div class="stat-value <?php echo $total_pl_percentage >= 0 ? 'positive' : 'negative'; ?>">
                <?php echo ($total_pl_percentage >= 0 ? '+' : '') . number_format($total_pl_percentage, 2); ?>%
            </div>
        </div>
    </div>

    <div class="controls-section">
        <form method="GET" class="controls-grid">
            <div class="form-group">
                <label for="symbol">Search Symbol</label>
                <input type="text" id="symbol" name="symbol" 
                       placeholder="e.g., AAPL, BTC-USD" 
                       value="<?php echo htmlspecialchars($filter_symbol); ?>">
            </div>
            <div class="form-group">
                <label for="sort">Sort By</label>
                <select id="sort" name="sort">
                    <option value="value_desc" <?php echo $sort_by === 'value_desc' ? 'selected' : ''; ?>>Value (High to Low)</option>
                    <option value="value_asc" <?php echo $sort_by === 'value_asc' ? 'selected' : ''; ?>>Value (Low to High)</option>
                    <option value="pl_desc" <?php echo $sort_by === 'pl_desc' ? 'selected' : ''; ?>>P/L (High to Low)</option>
                    <option value="pl_asc" <?php echo $sort_by === 'pl_asc' ? 'selected' : ''; ?>>P/L (Low to High)</option>
                    <option value="symbol_asc" <?php echo $sort_by === 'symbol_asc' ? 'selected' : ''; ?>>Symbol (A-Z)</option>
                    <option value="symbol_desc" <?php echo $sort_by === 'symbol_desc' ? 'selected' : ''; ?>>Symbol (Z-A)</option>
                </select>
            </div>
            <div class="form-group">
                <label for="performance">Performance</label>
                <select id="performance" name="performance">
                    <option value="all" <?php echo $performance_filter === 'all' ? 'selected' : ''; ?>>All Holdings</option>
                    <option value="gainers" <?php echo $performance_filter === 'gainers' ? 'selected' : ''; ?>>Gainers Only</option>
                    <option value="losers" <?php echo $performance_filter === 'losers' ? 'selected' : ''; ?>>Losers Only</option>
                </select>
            </div>
            <div class="btn-group">
                <button type="submit" class="btn btn-primary">Apply Filters</button>
                <a href="portfolio.php" class="btn btn-outline">Reset</a>
            </div>
        </form>
    </div>

    <?php if (empty($portfolio)): ?>
        <div class="empty-state">
            <p>Your portfolio is empty</p>
            <a href="trade.php" class="btn btn-primary">Start Trading</a>
        </div>
    <?php else: ?>
        <div class="portfolio-table">
            <table>
                <thead>
                    <tr>
                        <th>Instrument</th>
                        <th>Type</th>
                        <th>Quantity</th>
                        <th>Avg Cost</th>
                        <th>Market Price</th>
                        <th>Current Value</th>
                        <th>P/L</th>
                        <!-- <th>Holders</th> -->
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($portfolio as $holding): ?>
                    <tr>
                        <td>
                            <div class="symbol-cell">
                                <span class="symbol"><?php echo htmlspecialchars($holding['symbol']); ?></span>
                                <span class="instrument-name"><?php echo htmlspecialchars($holding['name']); ?></span>
                            </div>
                        </td>
                        <td>
                            <span class="badge badge-<?php echo $holding['type']; ?>">
                                <?php echo strtoupper($holding['type']); ?>
                            </span>
                        </td>
                        <td><?php echo number_format($holding['quantity'], 4); ?></td>
                        <td>$<?php echo number_format($holding['purchase_price'], 2); ?></td>
                        <td>$<?php echo number_format($holding['market_price'], 2); ?></td>
                        <td><strong>$<?php echo number_format($holding['current_value'], 2); ?></strong></td>
                        <td class="<?php echo $holding['unrealized_pl'] >= 0 ? 'positive' : 'negative'; ?>">
                            <?php echo ($holding['unrealized_pl'] >= 0 ? '+' : '') . '$' . number_format($holding['unrealized_pl'], 2); ?>
                            <br>
                            <small>(<?php echo number_format($holding['pl_percentage'], 2); ?>%)</small>
                        </td>
                        <!-- <td><?php echo $holding['total_holders']; ?> holders</td> -->
                        <td>
                            <a href="instrument.php?symbol=<?php echo urlencode($holding['symbol']); ?>" class="btn btn-primary" style="padding: 8px 16px; font-size: 14px;">
                                Trade
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if (!empty($distribution)): ?>
        <div class="distribution-section">
            <h3>Portfolio Distribution by Type</h3>
            <div class="chart-container">
                <canvas id="distributionChart"></canvas>
            </div>
        </div>
        <?php endif; ?>

        <div class="summary-grid">
            <div class="summary-card">
                <h3>Transaction Summary</h3>
                <ul class="summary-list">
                    <?php foreach ($transaction_summary as $summary): ?>
                    <li>
                        <span><?php echo ucfirst($summary['type']); ?> Trades</span>
                        <span>
                            <?php echo $summary['trade_count']; ?> trades, 
                            $<?php echo number_format($summary['total_amount'], 2); ?>
                        </span>
                    </li>
                    <?php endforeach; ?>
                    <li>
                        <span>Total Trades</span>
                        <span>
                            <?php echo array_sum(array_column($transaction_summary, 'trade_count')); ?>
                        </span>
                    </li>
                </ul>
            </div>

            <div class="summary-card">
                <h3>Recent Transactions</h3>
                <ul class="summary-list">
                    <?php foreach ($recent_transactions as $trans): ?>
                    <li>
                        <div>
                            <strong><?php echo htmlspecialchars($trans['symbol']); ?></strong>
                            <br>
                            <small>
                                <?php echo $trans['type']; ?> <?php echo number_format($trans['quantity'], 2); ?> shares
                                at $<?php echo number_format($trans['price'], 2); ?>
                            </small>
                        </div>
                        <div class="<?php echo $trans['type'] === 'buy' ? 'negative' : 'positive'; ?>">
                            <?php echo $trans['type'] === 'buy' ? '-' : '+'; ?>$<?php echo number_format($trans['total_value'], 2); ?>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>
</main>
<?php include COMPONENTS_PATH . 'footer.php'; ?>

<?php if (!empty($distribution)): ?>
<script>
const distributionCtx = document.getElementById('distributionChart').getContext('2d');
const distributionChart = new Chart(distributionCtx, {
    type: 'doughnut',
    data: {
        labels: <?php echo json_encode(array_column($distribution, 'type')); ?>,
        datasets: [{
            data: <?php echo json_encode(array_column($distribution, 'percentage')); ?>,
            backgroundColor: [
                '#667eea',
                '#10b981',
                '#f59e0b',
                '#ef4444',
                '#8b5cf6'
            ],
            borderWidth: 2,
            borderColor: '#ffffff'
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom',
                labels: {
                    padding: 20,
                    usePointStyle: true
                }
            },
            tooltip: {
                callbacks: {
                    label: function(context) {
                        return context.label + ': ' + context.parsed + '%';
                    }
                }
            }
        }
    }
});
</script>
<?php endif; ?>
</body>
</html>