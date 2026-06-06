<?php
// 關掉 display_errors，改用 error_log，避免 Warning 混入 JSON
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);
ini_set('log_errors', '1');

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db_config.php';

function json_out($data, $code = 200)
{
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

// 用 realpath 確保路徑正確，避免空白或符號連結問題
$uploadUrl = '/final-a04/uploads/products/';
$uploadDir = rtrim(realpath(__DIR__), '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'products' . DIRECTORY_SEPARATOR;
if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);

// 安全產生檔名的 helper（完全不使用原始檔名）
function safe_filename(string $ext): string
{
    return time() . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
}

// 處理單一上傳檔案，回傳寫入 DB 的相對路徑，失敗回傳 null
function handle_upload(string $tmp, string $uploadDir, string $uploadUrl): ?string
{
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $tmp);
    finfo_close($finfo);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if (!isset($allowed[$mime])) {
        error_log("[admin_products] invalid mime: $mime");
        return null;
    }
    $fn  = safe_filename($allowed[$mime]);
    $abs = $uploadDir . $fn;
    $rel = $uploadUrl . $fn;
    if (!move_uploaded_file($tmp, $abs)) {
        error_log("[admin_products] move_uploaded_file failed: $abs | last_error: " . print_r(error_get_last(), true));
        return null;
    }
    return $rel;
}

try {
    // ── list ──────────────────────────────────────────────────────────
    if ($action === 'list') {
        $stmt = $pdo->query(" 
            SELECT p.id, p.name, p.description, p.price, p.stock, p.status, p.is_featured, p.created_at,
                   pi.image_path
            FROM products p
            LEFT JOIN product_images pi ON pi.product_id = p.id
            GROUP BY p.id
            ORDER BY p.id DESC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) $r['image_path'] = $r['image_path'] ?? '';
        json_out(['success' => true, 'data' => $rows]);
    }

    // ── get ───────────────────────────────────────────────────────────
    if ($action === 'get') {
        $id = intval($_GET['id'] ?? 0);
        if (!$id) json_out(['success' => false, 'message' => 'invalid_id'], 400);

        $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$id]);
        $p = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$p) json_out(['success' => false, 'message' => 'not_found'], 404);

        $stmt = $pdo->prepare("SELECT id, image_path, sort_order FROM product_images WHERE product_id = ? ORDER BY sort_order, id");
        $stmt->execute([$id]);
        $p['images'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        json_out(['success' => true, 'data' => $p]);
    }

    // ── create / update ───────────────────────────────────────────────
    if ($action === 'create' || $action === 'update') {
        $name        = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $price       = (float)($_POST['price'] ?? 0);
        $stock       = intval($_POST['stock'] ?? 0);
        $status      = in_array($_POST['status'] ?? '', ['active', 'hidden'], true) ? $_POST['status'] : 'active';
        $is_featured = !empty($_POST['is_featured']) ? 1 : 0;

        if ($name === '') json_out(['success' => false, 'message' => 'name_required'], 422);

        if ($action === 'create') {
            $stmt = $pdo->prepare("INSERT INTO products (name, description, price, stock, status, is_featured, created_at) VALUES (?,?,?,?,?,?,NOW())");
            if (!$stmt->execute([$name, $description, $price, $stock, $status, $is_featured]))
                json_out(['success' => false, 'message' => 'insert_failed', 'error' => $stmt->errorInfo()], 500);
            $pid = (int)$pdo->lastInsertId();
        } else {
            $pid = intval($_POST['id'] ?? 0);
            if (!$pid) json_out(['success' => false, 'message' => 'invalid_id'], 400);
            $stmt = $pdo->prepare("UPDATE products SET name=?, description=?, price=?, stock=?, status=?, is_featured=?, updated_at=NOW() WHERE id=?");
            if (!$stmt->execute([$name, $description, $price, $stock, $status, $is_featured, $pid]))
                json_out(['success' => false, 'message' => 'update_failed', 'error' => $stmt->errorInfo()], 500);
        }

        // 處理圖片上傳 images[]
        if (!empty($_FILES['images']['tmp_name'])) {
            $files = $_FILES['images'];
            $count = is_array($files['tmp_name']) ? count($files['tmp_name']) : 1;
            // 統一轉成陣列格式
            if (!is_array($files['tmp_name'])) {
                foreach ($files as $k => $v) $files[$k] = [$v];
            }
            $ins = $pdo->prepare("INSERT INTO product_images (product_id, image_path, sort_order, created_at) VALUES (?,?,0,NOW())");
            for ($i = 0; $i < $count; $i++) {
                if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
                $rel = handle_upload($files['tmp_name'][$i], $uploadDir, $uploadUrl);
                if ($rel) $ins->execute([$pid, $rel]);
            }
        }

        json_out(['success' => true, 'id' => $pid]);
    }

    // ── delete ────────────────────────────────────────────────────────
    if ($action === 'delete') {
        $id = intval($_GET['id'] ?? $_POST['id'] ?? 0);
        if (!$id) json_out(['success' => false, 'message' => 'invalid_id'], 400);

        $stmt = $pdo->prepare("SELECT image_path FROM product_images WHERE product_id = ?");
        $stmt->execute([$id]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $im) {
            $abs = rtrim(realpath(__DIR__), '/\\') . DIRECTORY_SEPARATOR . ltrim($im['image_path'], '/\\');
            if (is_file($abs)) @unlink($abs);
        }
        $pdo->prepare("DELETE FROM product_images WHERE product_id = ?")->execute([$id]);
        $ok = $pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);
        json_out($ok ? ['success' => true] : ['success' => false, 'message' => 'delete_failed']);
    }

    // ── upload_image（單張，供外部呼叫）─────────────────────────────
    if ($action === 'upload_image') {
        $pid = intval($_POST['product_id'] ?? 0);
        if (!$pid) json_out(['success' => false, 'message' => 'invalid_product'], 400);
        if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK)
            json_out(['success' => false, 'message' => 'no_file'], 400);

        $rel = handle_upload($_FILES['file']['tmp_name'], $uploadDir, $uploadUrl);
        if (!$rel) json_out(['success' => false, 'message' => 'upload_failed'], 500);

        $stmt = $pdo->prepare("INSERT INTO product_images (product_id, image_path, sort_order, created_at) VALUES (?,?,0,NOW())");
        $stmt->execute([$pid, $rel]);
        json_out(['success' => true, 'id' => (int)$pdo->lastInsertId(), 'image_path' => $rel]);
    }

    // ── delete_image ──────────────────────────────────────────────────
    if ($action === 'delete_image' || $action === 'remove_image') {
        $imageId = intval($_POST['image_id'] ?? $_POST['id'] ?? 0);
        if (!$imageId) json_out(['success' => false, 'message' => 'invalid_image_id'], 400);

        $stmt = $pdo->prepare("SELECT image_path FROM product_images WHERE id = ?");
        $stmt->execute([$imageId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) json_out(['success' => false, 'message' => 'not_found'], 404);

        $pdo->prepare("DELETE FROM product_images WHERE id = ?")->execute([$imageId]);
        $abs = rtrim(realpath(__DIR__), '/\\') . DIRECTORY_SEPARATOR . ltrim($row['image_path'], '/\\');
        if (is_file($abs)) @unlink($abs);
        json_out(['success' => true]);
    }

    // ── list_images ───────────────────────────────────────────────────
    if ($action === 'list_images') {
        $pid = intval($_GET['product_id'] ?? 0);
        if (!$pid) json_out(['success' => false, 'message' => 'invalid_product'], 400);
        $stmt = $pdo->prepare("SELECT id, image_path, sort_order FROM product_images WHERE product_id = ? ORDER BY sort_order, id");
        $stmt->execute([$pid]);
        json_out(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
    }

    json_out(['success' => false, 'message' => 'unknown_action'], 400);
} catch (Throwable $e) {
    error_log("[admin_products.php] " . $e->getMessage() . "\n" . $e->getTraceAsString());
    json_out(['success' => false, 'message' => 'server_error', 'error' => $e->getMessage()], 500);
}
