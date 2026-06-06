<?php

require_once __DIR__ . '/db_config.php';

$token = trim($_GET['token'] ?? '');

/** @var PDO $database */
$database = $pdo;
if (!($database instanceof PDO)) {
    renderVerifyMessage('驗證失敗', '資料庫未連線。');
    exit;
}

function renderVerifyMessage(string $title, string $message): void
{
    $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');

    echo "<!DOCTYPE html>
<html lang='zh-TW'>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>{$safeTitle}</title>
    <style>
        body { font-family: 'Noto Sans TC', sans-serif; margin: 0; min-height: 100vh; display: grid; place-items: center; background: #fff8ef; color: #2f241d; }
        .card { width: min(92vw, 460px); background: #fff; border-radius: 20px; padding: 32px; box-shadow: 0 20px 50px rgba(102, 63, 32, 0.12); text-align: center; }
        h1 { margin-top: 0; }
        p { line-height: 1.8; color: #7a6658; }
        a { display: inline-flex; margin-top: 12px; padding: 12px 18px; border-radius: 999px; background: #d96b3b; color: #fff; text-decoration: none; }
    </style>
</head>
<body>
    <div class='card'>
        <h1>{$safeTitle}</h1>
        <p>{$safeMessage}</p>
        <a href='../frontend/login.html'>前往登入</a>
    </div>
</body>
</html>";
}

if ($token === '') {
    renderVerifyMessage('驗證失敗', '驗證連結無效，請重新申請驗證信。');
    exit;
}

$stmt = $database->prepare('SELECT id, verified_at FROM users WHERE token = ? LIMIT 1');
$stmt->execute([$token]);
$user = $stmt->fetch();

if (!$user) {
    renderVerifyMessage('驗證失敗', '驗證連結無效或已過期，請重新申請驗證信。');
    exit;
}

$update = $database->prepare('UPDATE users SET verified_at = NOW(), token = NULL WHERE id = ?');
$update->execute([$user['id']]);

renderVerifyMessage('驗證成功', '您的帳號已完成驗證，現在可以登入使用。');
