<?php

require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/auth_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    auth_json(['success' => false, 'message' => '方法不允許'], 405);
}

/** @var PDO $database */
$database = $pdo;
if (!($database instanceof PDO)) {
    auth_json(['success' => false, 'message' => '資料庫未連線'], 500);
}

$input = auth_request_data();
$token = trim((string) ($input['token'] ?? ''));
$password = (string) ($input['password'] ?? '');
$confirmPassword = (string) ($input['confirm_password'] ?? $input['confirmPassword'] ?? '');

if ($token === '' || $password === '' || $confirmPassword === '') {
    auth_json(['success' => false, 'message' => '請完整填寫重設資訊'], 422);
}

if ($password !== $confirmPassword) {
    auth_json(['success' => false, 'message' => '兩次輸入的密碼不一致'], 422);
}

if (strlen($password) < 6) {
    auth_json(['success' => false, 'message' => '密碼長度至少 6 碼'], 422);
}

$stmt = $database->prepare('SELECT id, reset_token_expires_at FROM users WHERE reset_token = ? LIMIT 1');
$stmt->execute([$token]);
$user = $stmt->fetch();

if (!$user) {
    auth_json(['success' => false, 'message' => '重設連結無效或已失效'], 404);
}

if (empty($user['reset_token_expires_at']) || strtotime($user['reset_token_expires_at']) < time()) {
    auth_json(['success' => false, 'message' => '重設連結已過期，請重新申請'], 410);
}

$passwordHash = password_hash($password, PASSWORD_DEFAULT);

$updateStmt = $database->prepare('UPDATE users SET password = ?, reset_token = NULL, reset_token_expires_at = NULL WHERE id = ?');
$updateStmt->execute([$passwordHash, $user['id']]);

auth_json([
    'success' => true,
    'message' => '密碼已更新，請使用新密碼登入。',
]);
