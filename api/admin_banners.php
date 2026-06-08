<?php
ini_set('display_errors', '0');
error_reporting(E_ALL);
ini_set('log_errors', '1');

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db_config.php';

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function banner_upload(?array $file, string $uploadDir, string $uploadUrl): ?string
{
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }

    $tmp = $file['tmp_name'] ?? '';
    if (!is_uploaded_file($tmp)) {
        return null;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $tmp);
    finfo_close($finfo);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    if (!isset($allowed[$mime])) {
        return null;
    }

    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        return null;
    }

    $filename = time() . '_' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
    $dest = $uploadDir . $filename;

    if (!move_uploaded_file($tmp, $dest)) {
        return null;
    }

    return $uploadUrl . $filename;
}

function remove_banner_file(?string $imagePath, string $uploadDir): void
{
    if (!$imagePath) {
        return;
    }
    $file = $uploadDir . basename($imagePath);
    if (is_file($file)) {
        @unlink($file);
    }
}

if (empty($_SESSION['user_id']) || (int)($_SESSION['is_admin'] ?? 0) !== 1) {
    json_out(['success' => false, 'message' => 'unauthorized'], 401);
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    json_out(['success' => false, 'message' => 'db_missing'], 500);
}

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';
$uploadDir = __DIR__ . '/uploads/banners/';
$uploadUrl = '../api/uploads/banners/';

try {
    if ($action === 'list') {
        $stmt = $pdo->query("\n            SELECT id, title, image_path, link_url, is_active, sort_order, created_at, updated_at
            FROM banners
            ORDER BY sort_order ASC, id DESC
        ");
        json_out(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
    }

    if ($action === 'get') {
        $id = intval($_GET['id'] ?? 0);
        if (!$id) {
            json_out(['success' => false, 'message' => 'invalid_id'], 400);
        }

        $stmt = $pdo->prepare("\n            SELECT id, title, image_path, link_url, is_active, sort_order, created_at, updated_at
            FROM banners
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            json_out(['success' => false, 'message' => 'not_found'], 404);
        }

        json_out(['success' => true, 'data' => $row]);
    }

    if ($action === 'create' || $action === 'update') {
        $title = trim($_POST['title'] ?? '');
        $linkUrl = trim($_POST['link_url'] ?? '');
        $sortOrder = intval($_POST['sort_order'] ?? 0);
        $isActive = !empty($_POST['is_active']) ? 1 : 0;

        if ($title === '') {
            json_out(['success' => false, 'message' => 'title_required'], 422);
        }

        if ($action === 'create') {
            $imagePath = banner_upload($_FILES['image'] ?? null, $uploadDir, $uploadUrl);
            if (!$imagePath) {
                json_out(['success' => false, 'message' => 'image_required_or_invalid'], 422);
            }

            $stmt = $pdo->prepare("\n                INSERT INTO banners (title, image_path, link_url, is_active, sort_order, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, NOW(), NOW())
            ");
            $stmt->execute([$title, $imagePath, $linkUrl ?: null, $isActive, $sortOrder]);
            json_out(['success' => true, 'id' => (int)$pdo->lastInsertId()]);
        }

        $id = intval($_POST['id'] ?? 0);
        if (!$id) {
            json_out(['success' => false, 'message' => 'invalid_id'], 400);
        }

        $stmt = $pdo->prepare('SELECT image_path FROM banners WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $old = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$old) {
            json_out(['success' => false, 'message' => 'not_found'], 404);
        }

        $newImagePath = banner_upload($_FILES['image'] ?? null, $uploadDir, $uploadUrl);
        $finalImagePath = $newImagePath ?: (string)$old['image_path'];

        $stmt = $pdo->prepare("\n            UPDATE banners
            SET title = ?, image_path = ?, link_url = ?, is_active = ?, sort_order = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$title, $finalImagePath, $linkUrl ?: null, $isActive, $sortOrder, $id]);

        if ($newImagePath) {
            remove_banner_file((string)$old['image_path'], $uploadDir);
        }

        json_out(['success' => true, 'id' => $id]);
    }

    if ($action === 'delete') {
        $id = intval($_GET['id'] ?? $_POST['id'] ?? 0);
        if (!$id) {
            json_out(['success' => false, 'message' => 'invalid_id'], 400);
        }

        $stmt = $pdo->prepare('SELECT image_path FROM banners WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            json_out(['success' => false, 'message' => 'not_found'], 404);
        }

        $pdo->prepare('DELETE FROM banners WHERE id = ?')->execute([$id]);
        remove_banner_file((string)$row['image_path'], $uploadDir);

        json_out(['success' => true]);
    }

    json_out(['success' => false, 'message' => 'unknown_action'], 400);
} catch (Throwable $e) {
    error_log('[admin_banners.php] ' . $e->getMessage());
    json_out(['success' => false, 'message' => 'server_error', 'error' => $e->getMessage()], 500);
}
