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

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {
    $user_id = intval($_POST['user_id']);
    
    try {
        if ($user_id === $_SESSION['user_id']) {
            $error = 'You cannot delete your own account.';
        } else {
            $stmt = $pdo->prepare("
                SELECT u.id_user, r.name as role_name 
                FROM users u 
                JOIN roles r ON u.id_role = r.id_role 
                WHERE u.id_user = ?
            ");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$user) {
                $error = 'User not found.';
            } elseif ($user['role_name'] === 'admin') {
                $error = 'Cannot delete admin accounts.';
            } else {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id_user = ?");
                $stmt->execute([$user_id]);
                $success = 'User deleted successfully.';
            }
        }
    } catch (PDOException $e) {
        error_log('Delete user error: ' . $e->getMessage());
        $error = 'An error occurred while deleting the user.';
    }
}

try {
    $stmt = $pdo->query("
        SELECT u.id_user, u.name, u.email, u.balance, u.created_at, r.name as role_name,
               (SELECT COUNT(*) FROM transactions WHERE id_user = u.id_user) as transaction_count,
               (SELECT COUNT(*) FROM portfolio WHERE id_user = u.id_user AND quantity > 0) as portfolio_count
        FROM users u
        JOIN roles r ON u.id_role = r.id_role
        WHERE r.name != 'admin'
        ORDER BY u.created_at DESC
    ");
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    error_log('Manage users error: ' . $e->getMessage());
    $users = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Users - Admin Panel</title>
<link rel="stylesheet" href="<?php echo STYLES_PATH; ?>style.css">
</head>
<body>
<?php include COMPONENTS_PATH . 'navbar.php'; ?>
<main class="admin-panel">
    <div class="admin-header">
        <h1>Manage Users</h1>
        <p>View and manage user accounts</p>
    </div>

    <a href="panel.php" class="btn btn-back">← Back to Admin Panel</a>

    <?php if ($success): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <div class="section-card">
        <h2>All Users (<?php echo count($users); ?>)</h2>
        <?php if (empty($users)): ?>
            <p style="color: #6b7280; text-align: center; padding: 40px;">No users found</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Balance</th>
                        <th>Activity</th>
                        <th>Joined</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                    <tr>
                        <td><?php echo $user['id_user']; ?></td>
                        <td><?php echo htmlspecialchars($user['name']); ?></td>
                        <td><?php echo htmlspecialchars($user['email']); ?></td>
                        <td>$<?php echo number_format($user['balance'], 2); ?></td>
                        <td>
                            <div class="user-stats">
                                <?php echo $user['transaction_count']; ?> transactions<br>
                                <?php echo $user['portfolio_count']; ?> holdings
                            </div>
                        </td>
                        <td><?php echo date('M j, Y', strtotime($user['created_at'])); ?></td>
                        <td>
                            <form method="POST" class="delete-form" onsubmit="return confirm('Are you sure you want to delete this user? This action cannot be undone.');">
                                <input type="hidden" name="user_id" value="<?php echo $user['id_user']; ?>">
                                <button type="submit" name="delete_user" class="btn btn-danger">Delete</button>
                            </form>
                        </td>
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