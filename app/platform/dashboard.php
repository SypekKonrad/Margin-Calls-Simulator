<?php 
session_start();
require_once '../config.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: ../login.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['name'];
$user_email = $_SESSION['email'];

try {
    $stmt = $pdo->prepare("SELECT balance FROM users WHERE id_user = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    $balance = $user['balance'] ?? 10000.00;

    $stmt = $pdo->prepare("
        SELECT 
            p.id_instr,
            i.symbol,
            i.name,
            i.type,
            p.quantity,
            p.avg_price,
            i.current_price,
            (i.current_price - p.avg_price) * p.quantity as profit_loss,
            ((i.current_price - p.avg_price) / p.avg_price * 100) as profit_loss_pct
        FROM portfolio p
        JOIN instruments i ON p.id_instr = i.id_instr
        WHERE p.id_user = ? AND p.quantity > 0
    ");
    $stmt->execute([$user_id]);
    $portfolio = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $total_portfolio_value = 0;
    foreach ($portfolio as $holding) {
        $total_portfolio_value += $holding['current_price'] * $holding['quantity'];
    }

    $stmt = $pdo->prepare("
        SELECT 
            t.type,
            t.quantity,
            t.price,
            t.total_value,
            t.created_at,
            i.symbol,
            i.name
        FROM transactions t
        JOIN instruments i ON t.id_instr = i.id_instr
        WHERE t.id_user = ?
        ORDER BY t.created_at DESC
        LIMIT 5
    ");
    $stmt->execute([$user_id]);
    $recent_transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('Dashboard error: ' . $e->getMessage());
    $balance = 0;
    $portfolio = [];
    $total_portfolio_value = 0;
    $recent_transactions = [];
}

$total_value = $balance + $total_portfolio_value;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard - Margin Calls Simulator</title>
<link rel="stylesheet" href="<?php echo STYLES_PATH; ?>style.css">

</head>
<body>
<?php include COMPONENTS_PATH . 'navbar.php'; ?>
<main class="dashboard">
    <div class="welcome-section">
        <h1>Welcome back, <?php echo htmlspecialchars($user_name); ?>!</h1>
        <p><?php echo htmlspecialchars($user_email); ?></p>
    </div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Cash Balance</div>
            <div class="stat-value">$<?php echo number_format($balance, 2); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Portfolio Value</div>
            <div class="stat-value">$<?php echo number_format($total_portfolio_value, 2); ?></div>
        </div>
        <div class="stat-card <?php echo $total_portfolio_value > 0 ? 'positive' : ''; ?>">
            <div class="stat-label">Total Value</div>
            <div class="stat-value">$<?php echo number_format($total_value, 2); ?></div>
        </div>
        <div class="stat-card <?php echo ($total_value - 10000) >= 0 ? 'positive' : 'negative'; ?>">
            <div class="stat-label">Total P/L</div>
            <div class="stat-value <?php echo ($total_value - 10000) >= 0 ? 'positive' : 'negative'; ?>">
                <?php 
                $total_pl = $total_value - 10000;
                echo ($total_pl >= 0 ? '+' : '') . '$' . number_format($total_pl, 2); 
                ?>
            </div>
        </div>
    </div>

    <div class="action-buttons">
        <a href="trade.php" class="btn btn-primary">Start Trading</a>
        <!-- <a href="market.php" class="btn btn-secondary">View Market</a> -->
        <a href="portfolio.php" class="btn btn-outline">My Portfolio</a>
        <a href="history.php" class="btn btn-outline">Transaction History</a>
        <a href="../account/change_password.php" class="btn btn-outline">Change Password</a>

    </div>

    <div class="content-grid">
        <div class="section-card">
            <h2>My Portfolio</h2>
            <?php if (empty($portfolio)): ?>
                <div class="empty-state">
                    <p>Your portfolio is empty</p>
                </div>
            <?php else: ?>
                <table class="portfolio-table">
                    <thead>
                        <tr>
                            <th>Instrument</th>
                            <th>Quantity</th>
                            <th>Avg Price</th>
                            <th>Current</th>
                            <th>P/L</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($portfolio as $holding): ?>
                        <tr>
                            <td>
                                <div class="symbol"><?php echo htmlspecialchars($holding['symbol']); ?></div>
                                <div class="instrument-name"><?php echo htmlspecialchars($holding['name']); ?></div>
                            </td>
                            <td><?php echo number_format($holding['quantity'], 2); ?></td>
                            <td>$<?php echo number_format($holding['avg_price'], 2); ?></td>
                            <td>$<?php echo number_format($holding['current_price'], 2); ?></td>
                            <td class="<?php echo $holding['profit_loss'] >= 0 ? 'positive' : 'negative'; ?>">
                                <?php echo ($holding['profit_loss'] >= 0 ? '+' : '') . '$' . number_format($holding['profit_loss'], 2); ?>
                                (<?php echo number_format($holding['profit_loss_pct'], 2); ?>%)
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <div class="section-card">
            <h2>Recent Transactions</h2>
            <?php if (empty($recent_transactions)): ?>
                <div class="empty-state">
                    <p>No transactions yet</p>
                </div>
            <?php else: ?>
                <?php foreach ($recent_transactions as $trans): ?>
                <div class="transaction-item">
                    <span class="transaction-type <?php echo $trans['type']; ?>">
                        <?php echo strtoupper($trans['type']); ?>
                    </span>
                    <div class="transaction-info">
                        <div class="transaction-symbol"><?php echo htmlspecialchars($trans['symbol']); ?></div>
                        <div class="transaction-details">
                            <?php echo number_format($trans['quantity'], 2); ?> @ $<?php echo number_format($trans['price'], 2); ?>
                            • <?php echo date('M j, H:i', strtotime($trans['created_at'])); ?>
                        </div>
                    </div>
                    <div class="<?php echo $trans['type'] === 'buy' ? 'negative' : 'positive'; ?>" style="font-weight: 700;">
                        <?php echo $trans['type'] === 'buy' ? '-' : '+'; ?>$<?php echo number_format($trans['total_value'], 2); ?>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</main>
<?php include COMPONENTS_PATH . 'footer.php'; ?>
</body>
</html>