<?php 
session_start();
require_once '../config.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: ../login.php');
    exit();
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../platform/dashboard.php');
    exit();
}

try {
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM users WHERE id_role != (SELECT id_role FROM roles WHERE name = 'admin')");
    $total_users = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM instruments");
    $total_instruments = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM transactions");
    $total_transactions = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    $stmt = $pdo->query("SELECT COALESCE(SUM(total_value), 0) as volume FROM transactions");
    $total_volume = $stmt->fetch(PDO::FETCH_ASSOC)['volume'];
    
    $stmt = $pdo->query("
        SELECT u.id_user, u.name, u.email, u.balance, u.created_at, r.name as role_name
        FROM users u
        JOIN roles r ON u.id_role = r.id_role
        WHERE r.name != 'admin'
        ORDER BY u.created_at DESC
        LIMIT 10
    ");
    $recent_users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $stmt = $pdo->query("
        SELECT t.*, u.name as user_name, i.symbol, i.name as instrument_name
        FROM transactions t
        JOIN users u ON t.id_user = u.id_user
        JOIN instruments i ON t.id_instr = i.id_instr
        ORDER BY t.created_at DESC
        LIMIT 10
    ");
    $recent_transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $stmt = $pdo->query("SELECT * FROM instruments ORDER BY symbol");
    $instruments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log('Admin panel error: ' . $e->getMessage());
    $total_users = $total_instruments = $total_transactions = 0;
    $total_volume = 0;
    $recent_users = $recent_transactions = $instruments = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Panel - Margin Calls Simulator</title>
<link rel="stylesheet" href="<?php echo STYLES_PATH; ?>style.css">
<style>

</style>
</head>
<body>
<?php include COMPONENTS_PATH . 'navbar.php'; ?>
<main class="admin-panel">
    <div class="admin-header">
        <h1>Admin Panel</h1>
        <p>System Overview & Management</p>
    </div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Total Users</div>
            <div class="stat-value"><?php echo number_format($total_users); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Total Instruments</div>
            <div class="stat-value"><?php echo number_format($total_instruments); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Total Transactions</div>
            <div class="stat-value"><?php echo number_format($total_transactions); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Total Volume</div>
            <div class="stat-value">$<?php echo number_format($total_volume, 2); ?></div>
        </div>
    </div>

    <div class="action-buttons">
        <!-- <a href="manage-instruments.php" class="btn btn-primary">Manage Instruments</a> -->
        <a href="manage_users.php" class="btn btn-secondary">Manage Users</a>
        <a href="../account/change_password.php" class="btn btn-outline">Change Password</a>
    </div>

    <div class="section-card">
        <h2>Recent Users</h2>
        <?php if (empty($recent_users)): ?>
            <p style="color: #6b7280; text-align: center; padding: 20px;">No users yet</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Balance</th>
                        <th>Joined</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_users as $user): ?>
                    <tr>
                        <td><?php echo $user['id_user']; ?></td>
                        <td><?php echo htmlspecialchars($user['name']); ?></td>
                        <td><?php echo htmlspecialchars($user['email']); ?></td>
                        <td>$<?php echo number_format($user['balance'], 2); ?></td>
                        <td><?php echo date('M j, Y', strtotime($user['created_at'])); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="section-card">
        <h2>Recent Transactions</h2>
        <?php if (empty($recent_transactions)): ?>
            <p style="color: #6b7280; text-align: center; padding: 20px;">No transactions yet</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>User</th>
                        <th>Type</th>
                        <th>Instrument</th>
                        <th>Quantity</th>
                        <th>Price</th>
                        <th>Total</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_transactions as $trans): ?>
                    <tr>
                        <td><?php echo $trans['id_trans']; ?></td>
                        <td><?php echo htmlspecialchars($trans['user_name']); ?></td>
                        <td><span class="badge badge-<?php echo $trans['type']; ?>"><?php echo strtoupper($trans['type']); ?></span></td>
                        <td><?php echo htmlspecialchars($trans['symbol']); ?></td>
                        <td><?php echo number_format($trans['quantity'], 2); ?></td>
                        <td>$<?php echo number_format($trans['price'], 2); ?></td>
                        <td>$<?php echo number_format($trans['total_value'], 2); ?></td>
                        <td><?php echo date('M j, H:i', strtotime($trans['created_at'])); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="section-card">
        <h2>All Instruments</h2>
        <?php if (empty($instruments)): ?>
            <p style="color: #6b7280; text-align: center; padding: 20px;">No instruments available</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Symbol</th>
                        <th>Name</th>
                        <th>Type</th>
                        <th>Current Price</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($instruments as $inst): ?>
                    <tr>
                        <td><?php echo $inst['id_instr']; ?></td>
                        <td><strong><?php echo htmlspecialchars($inst['symbol']); ?></strong></td>
                        <td><?php echo htmlspecialchars($inst['name']); ?></td>
                        <td><span class="badge badge-<?php echo $inst['type']; ?>"><?php echo strtoupper($inst['type']); ?></span></td>
                        <td>$<?php echo number_format($inst['current_price'], 2); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</main>
<?php include COMPONENTS_PATH . 'footer.php'; ?>
</body>
</html>