<?php 
session_start();
require_once '../config.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: ../login.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['name'];

try {
    $stmt = $pdo->prepare("
        SELECT 
            t.created_at,
            t.type,
            t.quantity,
            t.price,
            t.total_value,
            i.symbol,
            i.name
        FROM transactions t
        JOIN instruments i ON t.id_instr = i.id_instr
        WHERE t.id_user = ?
        ORDER BY t.created_at DESC
    ");
    $stmt->execute([$user_id]);
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log('Transaction history error: ' . $e->getMessage());
    $transactions = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Transaction History - Margin Calls Simulator</title>
<link rel="stylesheet" href="<?php echo STYLES_PATH; ?>style.css">
<style>

</style>
</head>
<body>
<?php include COMPONENTS_PATH . 'navbar.php'; ?>
<main class="history-page">
    <div class="page-header">
        <h1>Transaction History</h1>
        <p>All your buy and sell orders</p>
    </div>

    <?php if (empty($transactions)): ?>
        <div class="empty-state">
            <p>No transactions yet</p>
            <a href="trade.php" class="btn btn-primary">Start Trading</a>
        </div>
    <?php else: ?>
        <div class="transactions-list">
            <?php foreach ($transactions as $trans): ?>
            <div class="transaction-item">
                <div class="transaction-info">
                    <span class="transaction-type <?php echo $trans['type']; ?>">
                        <?php echo strtoupper($trans['type']); ?>
                    </span>
                    <span class="transaction-symbol"><?php echo htmlspecialchars($trans['symbol']); ?></span>
                    <div class="transaction-details">
                        <?php echo number_format($trans['quantity'], 2); ?> shares @ $<?php echo number_format($trans['price'], 2); ?>
                        • <?php echo date('M j, H:i', strtotime($trans['created_at'])); ?>
                    </div>
                </div>
                <div class="transaction-value <?php echo $trans['type'] === 'buy' ? 'negative' : 'positive'; ?>">
                    <?php echo $trans['type'] === 'buy' ? '-' : '+'; ?>$<?php echo number_format($trans['total_value'], 2); ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
<?php include COMPONENTS_PATH . 'footer.php'; ?>
</body>
</html>