<?php

session_start();
require_once 'db_config.php';

$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

$database = $pdo;
if (!($database instanceof PDO)) {
	if ($isAjax) {
		header('Content-Type: application/json');
		echo json_encode(['success' => false, 'message' => '資料庫未連線']);
		exit;
	}

	header('Location: login.html');
	exit;
}

if ($email === '' || $password === '') {
	if ($isAjax) {
		header('Content-Type: application/json');
		echo json_encode(['success' => false, 'message' => '請輸入 Email 與密碼']);
		exit;
	}

	header('Location: login.html');
	exit;
}

$stmt = $database->prepare('SELECT id, name, email, password, is_admin, status FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['password'])) {
	if ($isAjax) {
		header('Content-Type: application/json');
		echo json_encode(['success' => false, 'message' => 'Email 或密碼錯誤']);
		exit;
	}

	echo "<script>alert('Email 或密碼錯誤');location.href='login.html';</script>";
	exit;
}

if (($user['status'] ?? 'active') !== 'active') {
	if ($isAjax) {
		header('Content-Type: application/json');
		echo json_encode(['success' => false, 'message' => '帳號已被停用']);
		exit;
	}

	echo "<script>alert('帳號已被停用');location.href='login.html';</script>";
	exit;
}

$_SESSION['user_id'] = $user['id'];
$_SESSION['user_name'] = $user['name'];
$_SESSION['email'] = $user['email'];
$_SESSION['is_admin'] = (int) $user['is_admin'] === 1;

$logStmt = $database->prepare('INSERT INTO logins (user_id, log_type) VALUES (?, 1)');
$logStmt->execute([$user['id']]);

if ($isAjax) {
	header('Content-Type: application/json');
	echo json_encode(['success' => true, 'redirect' => 'index.php']);
	exit;
}

header('Location: index.php');
exit;