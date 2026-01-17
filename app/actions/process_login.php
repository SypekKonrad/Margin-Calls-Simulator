<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
require_once '../config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['error'] = 'Invalid request method.';
    header('Location: ../login.php');
    exit();
}

$email = filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL);  
$password = $_POST['password'] ?? '';

if (empty($email) || empty($password)) {
    $_SESSION['error'] = 'Please provide both email and password.';
    header('Location: ../login.php');
    exit();
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $_SESSION['error'] = 'Invalid email format.';
    header('Location: ../login.php');
    exit();
}

try {
    $stmt = $pdo->prepare("
        SELECT u.id_user, u.email, u.password_hash, u.name, r.name as role_name
        FROM users u
        JOIN roles r ON u.id_role = r.id_role
        WHERE u.email = ?
    ");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user['password_hash'])) {
        $_SESSION['user_id'] = $user['id_user'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['name'] = $user['name'];
        $_SESSION['role'] = $user['role_name'];
        $_SESSION['logged_in'] = true;
        if ($user['role_name'] === 'admin') {
            header('Location: ../admin/panel.php');
        } else {
            header('Location: ../platform/dashboard.php');
        }
        exit();
    } else {
        $_SESSION['error'] = 'Invalid email or password.';
        header('Location: ../login.php');
        exit();
    }
} catch (PDOException $e) {
    error_log('Login error: ' . $e->getMessage());
    $_SESSION['error'] = 'An error occurred. Please try again later.';
    header('Location: ../login.php');
    exit();
}