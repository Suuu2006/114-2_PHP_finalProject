<?php

ini_set('display_errors','0');
error_reporting(E_ALL);
session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db_config.php'; // 預期提供 $pdo (PDO)

function json_out($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($_SESSION['user_id']) || (int)($_SESSION['is_admin'] ?? 0) !== 1) {
    json_out(['success' => false, 'message' => 'unauthorized'], 401);
}
if (!isset($pdo) || !($pdo instanceof PDO)) {
    json_out(['success' => false, 'message' => 'db_missing'], 500);
}

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

try {
    if ($action === 'list') {
        $stmt = $pdo->query("SELECT id, name, account, email, is_admin, status, created_at FROM users ORDER BY id DESC");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        // 把 is_admin 換成 role 方便前端使用（user/admin）
        $rows = array_map(function($r){
            $r['role'] = ((int)$r['is_admin'] === 1) ? 'admin' : 'user';
            unset($r['is_admin']);
            return $r;
        }, $rows);
        json_out(['success' => true, 'data' => $rows]);
    }

    if ($action === 'get') {
        $id = intval($_GET['id'] ?? 0);
        if (!$id) json_out(['success' => false, 'message' => 'invalid_id'], 400);
        $stmt = $pdo->prepare("SELECT id, name, account, email, phone, avatar_path, birthday, address, is_admin, status, verified_at, created_at FROM users WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) json_out(['success' => false, 'message' => 'not_found'], 404);
        $row['role'] = ((int)$row['is_admin'] === 1) ? 'admin' : 'user';
        unset($row['is_admin']);
        json_out(['success' => true, 'data' => $row]);
    }

    if ($action === 'create' || $action === 'update') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $account = trim($_POST['account'] ?? '') ?: $email; // 若前端沒傳 account，使用 email 當 account
        $password = $_POST['password'] ?? '';
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $birthday = trim($_POST['birthday'] ?? null);
        $is_admin = (($_POST['role'] ?? '') === 'admin') ? 1 : 0;
        $status = in_array($_POST['status'] ?? 'active', ['active','blocked'], true) ? $_POST['status'] : 'active';

        if ($name === '' || $email === '' || $account === '') {
            json_out(['success' => false, 'message' => 'name_email_account_required'], 422);
        }

        // 檢查 email / account 唯一性
        if ($action === 'create') {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? OR account = ?");
            $stmt->execute([$email, $account]);
            if ($stmt->fetch()) json_out(['success' => false, 'message' => 'email_or_account_exists'], 409);

            $hash = $password ? password_hash($password, PASSWORD_DEFAULT) : '';
            $stmt = $pdo->prepare("INSERT INTO users (name, account, email, password, phone, address, birthday, is_admin, status, created_at) VALUES (?,?,?,?,?,?,?,?,?,NOW())");
            $ok = $stmt->execute([$name, $account, $email, $hash, $phone ?: null, $address ?: null, $birthday ?: null, $is_admin, $status]);
            if (!$ok) {
                $err = $stmt->errorInfo();
                error_log("[admin_members.php][create] insert_failed: " . json_encode($err));
                json_out(['success' => false, 'message' => 'insert_failed'], 500);
            }
            $id = $pdo->lastInsertId();
            json_out(['success' => true, 'id' => $id]);
        } else {
            $id = intval($_POST['id'] ?? 0);
            if (!$id) json_out(['success' => false, 'message' => 'invalid_id'], 400);

            // 檢查 email/account 是否衝突（排除自己）
            $stmt = $pdo->prepare("SELECT id FROM users WHERE (email = ? OR account = ?) AND id <> ?");
            $stmt->execute([$email, $account, $id]);
            if ($stmt->fetch()) json_out(['success' => false, 'message' => 'email_or_account_exists'], 409);

            if ($password) {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE users SET name=?, account=?, email=?, password=?, phone=?, address=?, birthday=?, is_admin=?, status=?, updated_at=NOW() WHERE id=?");
                $ok = $stmt->execute([$name, $account, $email, $hash, $phone ?: null, $address ?: null, $birthday ?: null, $is_admin, $status, $id]);
                if (!$ok) {
                    $err = $stmt->errorInfo();
                    error_log("[admin_members.php][update] update_failed (with password): " . json_encode($err));
                    json_out(['success' => false, 'message' => 'update_failed'], 500);
                }
            } else {
                $stmt = $pdo->prepare("UPDATE users SET name=?, account=?, email=?, phone=?, address=?, birthday=?, is_admin=?, status=?, updated_at=NOW() WHERE id=?");
                $ok = $stmt->execute([$name, $account, $email, $phone ?: null, $address ?: null, $birthday ?: null, $is_admin, $status, $id]);
                if (!$ok) {
                    $err = $stmt->errorInfo();
                    error_log("[admin_members.php][update] update_failed: " . json_encode($err));
                    json_out(['success' => false, 'message' => 'update_failed'], 500);
                }
            }
            json_out(['success' => true, 'id' => $id]);
        }
    }

    if ($action === 'delete') {
        $id = intval($_GET['id'] ?? $_POST['id'] ?? 0);
        if (!$id) json_out(['success' => false, 'message' => 'invalid_id'], 400);
        if ((int)$_SESSION['user_id'] === $id) json_out(['success' => false, 'message' => 'cannot_delete_self'], 403);
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $ok = $stmt->execute([$id]);
        if ($ok) json_out(['success' => true]);
        $err = $stmt->errorInfo();
        error_log("[admin_members.php][delete] delete_failed: " . json_encode($err));
        json_out(['success' => false, 'message' => 'delete_failed'], 500);
    }

    json_out(['success' => false, 'message' => 'unknown_action'], 400);

} catch (Throwable $e) {
    error_log("[admin_members.php][exception] " . $e->getMessage());
    json_out(['success' => false, 'message' => 'server_error'], 500);
}
?>