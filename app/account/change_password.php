<?php 
session_start();
require_once '../config.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: ../login.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $error = 'All fields are required.';
    } elseif (strlen($new_password) < 8) {
        $error = 'New password must be at least 8 characters long.';
    } elseif ($new_password !== $confirm_password) {
        $error = 'New passwords do not match.';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id_user = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user && password_verify($current_password, $user['password_hash'])) {
                $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                
                $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id_user = ?");
                $stmt->execute([$new_password_hash, $user_id]);
                
                $success = 'Password changed successfully!';
            } else {
                $error = 'Current password is incorrect.';
            }
        } catch (PDOException $e) {
            error_log('Password change error: ' . $e->getMessage());
            $error = 'An error occurred. Please try again later.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Change Password - Margin Calls Simulator</title>
<link rel="stylesheet" href="<?php echo STYLES_PATH; ?>style.css">
</head>
<body>
<?php include COMPONENTS_PATH . 'navbar.php'; ?>
<main>
<div class="login-container">
<h1>Change Password</h1>
<p class="description">Update your account password.</p>

<?php if ($error): ?>
<div class="alert alert-error" style="background-color: #fee2e2; color: #991b1b; padding: 12px; border-radius: 4px; margin-bottom: 20px;">
    <?php echo htmlspecialchars($error); ?>
</div>
<?php endif; ?>

<?php if ($success): ?>
<div class="alert alert-success" style="background-color: #d1fae5; color: #065f46; padding: 12px; border-radius: 4px; margin-bottom: 20px;">
    <?php echo htmlspecialchars($success); ?>
</div>
<?php endif; ?>

<form class="login-form" method="POST" action="">
<div class="form-group">
<label for="current_password">Current Password</label>
<input 
type="password" 
id="current_password" 
name="current_password" 
required
>
</div>

<div class="form-group">
<label for="new_password">New Password</label>
<input 
type="password" 
id="new_password" 
name="new_password" 
required 
minlength="8"
>
<small style="color: #888; font-size: 0.85rem;">Minimum 8 characters</small>
</div>

<div class="form-group">
<label for="confirm_password">Confirm New Password</label>
<input 
type="password" 
id="confirm_password" 
name="confirm_password" 
required 
minlength="8"
>
</div>

<button type="submit" class="submit-btn">Change Password</button>

<div class="form-footer" style="margin-top: 20px; text-align: center;">
<!-- <a href="../platform/dashboard.php" style="color: #667eea;">Back to Dashboard</a> -->
 <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
        <a href="../admin/panel.php" style="color: #667eea;">Back to Admin Panel</a>
    <?php else: ?>
        <a href="../platform/dashboard.php" style="color: #667eea;">Back to Dashboard</a>
    <?php endif; ?>
</div>
</form>
</div>
</main>
<?php include COMPONENTS_PATH . 'footer.php'; ?>
</body>
</html>