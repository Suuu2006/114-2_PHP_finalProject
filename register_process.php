<?php
session_start();
require 'db.php';
require 'vendor/autoload.php';
require 'pmail.inc.php';

// 只接受 POST 請求
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: register.php');
    exit;
}

// 判斷是否為 API 呼叫（期待 JSON 回應）
$acceptHeader = $_SERVER['HTTP_ACCEPT'] ?? '';
$xRequested  = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$wantsJson = (strpos($acceptHeader, 'application/json') !== false)
    || (strtolower($xRequested) === 'xmlhttprequest')
    || (stripos($contentType, 'application/json') !== false);

// 解析輸入資料（支援 form-data 與 raw JSON）
if (stripos($contentType, 'application/json') !== false) {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true) ?: [];
} else {
    $data = $_POST;
}

$name     = trim($data['name']     ?? '');
$username = trim($data['username'] ?? '');
$password =       $data['password'] ?? '';
$email    = trim($data['email']    ?? '');

// 基本驗證
if (!$name || !$username || !$password || !$email) {
    if ($wantsJson) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => '請填寫所有欄位']);
        exit;
    }
    header('Location: register.php?error=' . urlencode('請填寫所有欄位'));
    exit;
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    if ($wantsJson) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => '電子郵件格式不正確']);
        exit;
    }
    header('Location: register.php?error=' . urlencode('電子郵件格式不正確'));
    exit;
}

// 確認帳號是否已存在
$stmt = $conn->prepare('SELECT id FROM musers WHERE username = ? OR email = ?');
$stmt->bind_param('ss', $username, $email);
$stmt->execute();
$stmt->store_result();
if ($stmt->num_rows > 0) {
    if ($wantsJson) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => '帳號或電子郵件已被使用']);
        exit;
    }
    header('Location: register.php?error=' . urlencode('帳號或電子郵件已被使用'));
    exit;
}
$stmt->close();

// 產生開通碼 (128-bit 隨機 token)
$token         = bin2hex(random_bytes(16));
$password_hash = password_hash($password, PASSWORD_DEFAULT);
$is_active     = 0;

// 寫入資料庫
$stmt = $conn->prepare(
    'INSERT INTO musers (name, username, password, email, token, is_active) VALUES (?, ?, ?, ?, ?, ?)'
);
$stmt->bind_param('sssssi', $name, $username, $password_hash, $email, $token, $is_active);
$stmt->execute();
$insertOk = ($stmt->affected_rows > 0);
$stmt->close();

if (!$insertOk) {
    if ($wantsJson) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => '無法建立帳號']);
        exit;
    }
    header('Location: register.php?error=' . urlencode('無法建立帳號'));
    exit;
}

// 寄送確認信
$activation_link = 'http://' . $_SERVER['HTTP_HOST']
    . dirname($_SERVER['PHP_SELF']) . '/activate.php?token=' . $token;

// $subject = '【作業 6】帳號啟用確認';
$subject = '=?UTF-8?B?' . base64_encode('【作業 6】帳號啟用確認') . '?=';
$message = "您好，{$name}，\n\n請點選以下連結以啟用帳號：\n{$activation_link}\n\n此連結僅可使用一次。";
$headers = "From: winkyzhuang@gmail.com\r\nContent-Type: text/plain; charset=UTF-8";

// 使用 PHPMailer 寄送郵件
$mail = getmail();
$mail->setFrom('winkyzhuang@gmail.com', 'H6_mail-a04');
$mail->addAddress($email, $name);
$mail->Subject = $subject;
$mail->Body    = $message;

// 嘗試寄信
$mailSent = false;
try {
    $mailSent = $mail->send();
} catch (Exception $e) {
    $mailSent = false;
}

if ($wantsJson) {
    header('Content-Type: application/json');
    if ($mailSent) {
        echo json_encode(['success' => true, 'message' => '確認信已寄送', 'email' => $email]);
    } else {
        echo json_encode(['success' => true, 'message' => '帳號建立成功，但啟用信寄送失敗，請聯絡管理員', 'email' => $email]);
    }
    exit;
}

// 傳統 HTML 回應（相容舊流程）
echo '<!DOCTYPE html><html lang="zh-TW"><head><meta charset="UTF-8"><title>申請成功</title></head><body>';
echo '<h2>申請成功</h2>';
if ($mailSent) {
    echo '<p>確認信已寄送至 <strong>' . htmlspecialchars($email) . '</strong>，請點選信中連結以啟用帳號。</p>';
} else {
    echo '<p style="color:red;">啟用信寄送失敗，請聯絡管理員。</p>';
}
echo '<p><a href="login.html">前往登入</a></p>';
echo '</body></html>';
