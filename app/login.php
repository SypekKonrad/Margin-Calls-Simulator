<?php 
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login - Margin Calls Simulator</title>
<link rel="stylesheet" href="styles/style.css">
</head>
<body>
<?php include 'components/navbar.php'; ?>
<main>
<div class="login-container">
<h1>Login</h1>

<?php if (isset($_SESSION['error'])): ?>
    <div class="error-message" style="background-color: #fee2e2; color: #991b1b; padding: 12px; border-radius: 4px; margin-bottom: 20px; border-left: 4px solid #dc2626;">
        <?php 
        echo htmlspecialchars($_SESSION['error']); 
        unset($_SESSION['error']);
        ?>
    </div>
<?php endif; ?>

<?php if (isset($_SESSION['success'])): ?>
    <div class="success-message" style="background-color: #d1fae5; color: #065f46; padding: 12px; border-radius: 4px; margin-bottom: 20px; border-left: 4px solid #10b981;">
        <?php 
        echo htmlspecialchars($_SESSION['success']); 
        unset($_SESSION['success']);
        ?>
    </div>
<?php endif; ?>

<div class="login-form">
<form action="actions/process_login.php" method="POST">
<div class="form-group">
<label for="email">Email</label>
<input 
type="email" 
id="email" 
name="email" 
required
autocomplete="email"
>
</div>
<div class="form-group">
<label for="password">Password</label>
<input 
type="password" 
id="password" 
name="password" 
required
autocomplete="current-password"
>
</div>
<button type="submit" class="submit-btn">Login</button>
<div class="form-footer">
<p>Don't have an account?</p>
<a href="account/register.php" class="register-link">Create an account</a>
</div>
</form>
</div>
</div>
</main>
<?php include 'components/footer.php'; ?>
</body>
</html>