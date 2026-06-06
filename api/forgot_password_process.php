<?php

require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/auth_helpers.php';
require_once __DIR__ . '/tosend.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    auth_json(['success' => false, 'message' => '方法不允許'], 405);
}

$input = auth_request_data();
$identifier = trim((string) ($input['identifier'] ?? $input['email'] ?? $input['account'] ?? ''));

/** @var PDO $database */
$database = $pdo;
if (!($database instanceof PDO)) {
    auth_json(['success' => false, 'message' => '資料庫未連線'], 500);
}

if ($identifier === '') {
    auth_json(['success' => false, 'message' => '請輸入帳號或 Email'], 422);
}

$stmt = $database->prepare('SELECT id, name, email, verified_at FROM users WHERE account = ? OR email = ? LIMIT 1');
$stmt->execute([$identifier, $identifier]);
$user = $stmt->fetch();

if (!$user) {
    auth_json(['success' => false, 'message' => '找不到對應帳號或電子郵件'], 404);
}

if (empty($user['verified_at'])) {
    auth_json(['success' => false, 'message' => '帳號尚未驗證，請先完成信箱驗證'], 403);
}

$resetToken = bin2hex(random_bytes(32));
$expiresAt = date('Y-m-d H:i:s', time() + 3600);

$updateStmt = $database->prepare('UPDATE users SET reset_token = ?, reset_token_expires_at = ? WHERE id = ?');
$updateStmt->execute([$resetToken, $expiresAt, $user['id']]);

if (!sendResetPasswordMail($user['email'], $user['name'], $resetToken)) {
    auth_json(['success' => false, 'message' => '重設密碼信件寄送失敗，請稍後再試'], 500);
}

auth_json([
    'success' => true,
    'message' => '若資料正確，重設密碼信件已寄出，請前往信箱完成設定。',
]);
