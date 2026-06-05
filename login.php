<?php

session_start();
require_once 'db_config.php';

$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

$database = $pdo;
if (!($database instanceof PDO)) {
	header('Location: login.html');
	exit;
}

if ($email === '' || $password === '') {
	header('Location: login.html');
	exit;
}

$stmt = $database->prepare('SELECT id, name, email, password, is_admin, status FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['password'])) {
	echo "<script>alert('Email 或密碼錯誤');location.href='login.html';</script>";
	exit;
}

if (($user['status'] ?? 'active') !== 'active') {
	echo "<script>alert('帳號已被停用');location.href='login.html';</script>";
	exit;
}

$_SESSION['user_id'] = $user['id'];
$_SESSION['user_name'] = $user['name'];
$_SESSION['email'] = $user['email'];
$_SESSION['is_admin'] = (int) $user['is_admin'] === 1;

$logStmt = $database->prepare('INSERT INTO logins (user_id, log_type) VALUES (?, 1)');
$logStmt->execute([$user['id']]);

header('Location: index.php');
exit;