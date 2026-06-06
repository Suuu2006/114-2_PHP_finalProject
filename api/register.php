<?php

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/db_config.php';
    require_once __DIR__ . '/auth_helpers.php';
    require_once __DIR__ . '/tosend.php';

    /** @var PDO $database */
    $database = $pdo;
    if (!($database instanceof PDO)) {
        auth_json(['success' => false, 'message' => '資料庫未連線'], 500);
    }

    $input = auth_request_data();
    $name = trim((string) ($input['name'] ?? ''));
    $account = trim((string) ($input['account'] ?? $input['username'] ?? ''));
    $email = trim((string) ($input['email'] ?? ''));
    $password = (string) ($input['password'] ?? '');

    if ($name === '' || $account === '' || $email === '' || $password === '') {
        auth_json(['success' => false, 'message' => '請完整填寫姓名、帳號、密碼與電子郵件'], 422);
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        auth_json(['success' => false, 'message' => '電子郵件格式不正確'], 422);
    }

    if (strlen($password) < 6) {
        auth_json(['success' => false, 'message' => '密碼長度至少 6 碼'], 422);
    }

    $checkStmt = $database->prepare('SELECT id FROM users WHERE account = ? OR email = ? LIMIT 1');
    try {
        $checkStmt->execute([$account, $email]);
    } catch (PDOException $e) {
        auth_json([
            'success' => false,
            'message' => '伺服器資料庫查詢失敗（請確認 users 資料表欄位是否正確）。',
            'error' => $e->getMessage(),
        ], 500);
    }

    if ($checkStmt->fetch()) {
        auth_json(['success' => false, 'message' => '帳號或電子郵件已被使用'], 409);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $verifyToken = bin2hex(random_bytes(32));

    try {
        $database->beginTransaction();

        $insertStmt = $database->prepare('INSERT INTO users (name, account, email, password, status, verified_at, token) VALUES (?, ?, ?, ?, "active", NULL, ?)');
        $insertStmt->execute([$name, $account, $email, $passwordHash, $verifyToken]);

        if (!sendVerifyMail($email, $name, $verifyToken)) {
            $database->rollBack();
            auth_json(['success' => false, 'message' => '驗證信寄送失敗，請稍後再試'], 500);
        }

        $database->commit();
    } catch (Throwable $e) {
        if ($database->inTransaction()) {
            $database->rollBack();
        }

        auth_json(['success' => false, 'message' => '註冊失敗，請稍後再試'], 500);
    }

    auth_json([
        'success' => true,
        'message' => '註冊成功，請前往信箱完成驗證後再登入。',
    ]);
}

header('Location: ../frontend/register.html');
exit;
