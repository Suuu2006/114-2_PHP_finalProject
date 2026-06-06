<?php

session_start();
require_once __DIR__ . '/db_config.php';

$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

$identifier = trim($_POST['identifier'] ?? $_POST['account'] ?? $_POST['email'] ?? '');
$password = $_POST['password'] ?? '';

$database = $pdo;
if (!($database instanceof PDO)) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => '資料庫未連線']);
        exit;
    }

    header('Location: ../frontend/login.html');
    exit;
}

if ($identifier === '' || $password === '') {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => '請輸入帳號或 Email 與密碼']);
        exit;
    }

    header('Location: ../frontend/login.html');
    exit;
}

$stmt = $database->prepare('SELECT id, name, account, email, password, is_admin, status, verified_at FROM users WHERE account = ? OR email = ? LIMIT 1');
$stmt->execute([$identifier, $identifier]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['password'])) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => '帳號、Email 或密碼錯誤']);
        exit;
    }

    echo "<script>alert('帳號、Email 或密碼錯誤');location.href='../frontend/login.html';</script>";
    exit;
}

if (($user['status'] ?? 'active') !== 'active') {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => '帳號已被停用']);
        exit;
    }

    echo "<script>alert('帳號已被停用');location.href='../frontend/login.html';</script>";
    exit;
}

if (empty($user['verified_at'])) {
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => '帳號尚未驗證，請先收信完成啟用']);
        exit;
    }

    echo "<script>alert('帳號尚未驗證，請先收信完成啟用');location.href='../frontend/login.html';</script>";
    exit;
}


$_SESSION['user_id'] = $user['id'];
$_SESSION['user_name'] = $user['name'];
$_SESSION['account'] = $user['account'] ?? '';
$_SESSION['email'] = $user['email'];
// 將 is_admin 以整數 1/0 存入 session，並以此決定導頁
$_SESSION['is_admin'] = ((int)($user['is_admin'] ?? 0) === 1) ? 1 : 0;

$logStmt = $database->prepare('INSERT INTO logins (user_id, log_type) VALUES (?, 1)');
$logStmt->execute([$user['id']]);

// 處理 AJAX 與一般請求的導向：若為管理員導向 admin.html，否則導向 index.html
if ($isAjax) {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'redirect' => ($_SESSION['is_admin'] === 1) ? 'admin.html' : 'index.html']);
    exit;
}

if ($_SESSION['is_admin'] === 1) {
    header('Location: ../frontend/admin.html');
    exit;
}
header('Location: ../frontend/index.html');
