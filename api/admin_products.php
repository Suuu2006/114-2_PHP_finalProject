<?php
ini_set('display_errors', '0');
error_reporting(E_ALL);
ini_set('log_errors', '1');

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db_config.php';

function json_out($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function handle_upload(string $tmp, string $uploadDir, string $uploadUrl): ?string {
    if (!is_uploaded_file($tmp)) return null;

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $tmp);
    finfo_close($finfo);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    if (!isset($allowed[$mime])) return null;

    $filename = time() . '_' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
    $destPath = $uploadDir . $filename;

    if (!move_uploaded_file($tmp, $destPath)) {
        error_log("[upload] failed: $destPath | writable: " . (is_writable($uploadDir) ? 'yes' : 'no'));
        return null;
    }
    return $uploadUrl . $filename;
}

if (empty($_SESSION['user_id']) || (int)($_SESSION['is_admin'] ?? 0) !== 1) {
    json_out(['success' => false, 'message' => 'unauthorized'], 401);
}
if (!isset($pdo) || !($pdo instanceof PDO)) {
    json_out(['success' => false, 'message' => 'db_missing'], 500);
}

$action    = $_GET['action'] ?? $_POST['action'] ?? 'list';
$uploadUrl = '/final-a04/api/uploads/products/';
$uploadDir = __DIR__ . '/uploads/products/';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

try {

    if ($action === 'list') {
        $stmt = $pdo->query("
            SELECT p.*,
                    (SELECT image_path FROM product_images
                    WHERE product_id = p.id
                    ORDER BY sort_order, id LIMIT 1) AS image_path
            FROM products p
            ORDER BY p.id DESC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) $r['image_path'] = $r['image_path'] ?? '';
        json_out(['success' => true, 'data' => $rows]);
    }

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
            $stmt->execute([$name, $description, $price, $stock, $status, $is_featured]);
            $pid = (int)$pdo->lastInsertId();
        } else {
            $pid = intval($_POST['id'] ?? 0);
            if (!$pid) json_out(['success' => false, 'message' => 'invalid_id'], 400);
            $stmt = $pdo->prepare("UPDATE products SET name=?, description=?, price=?, stock=?, status=?, is_featured=?, updated_at=NOW() WHERE id=?");
            $stmt->execute([$name, $description, $price, $stock, $status, $is_featured, $pid]);
        }

        if (!empty($_FILES['images']['name'][0])) {
            $files = $_FILES['images'];
            $count = count($files['name']);
            $ins   = $pdo->prepare("INSERT INTO product_images (product_id, image_path, sort_order, created_at) VALUES (?,?,0,NOW())");
            for ($i = 0; $i < $count; $i++) {
                if ($files['error'][$i] !== UPLOAD_ERR_OK) continue;
                $url = handle_upload($files['tmp_name'][$i], $uploadDir, $uploadUrl);
                if ($url) $ins->execute([$pid, $url]);
            }
        }

        json_out(['success' => true, 'id' => $pid]);
    }

    if ($action === 'delete') {
        $id = intval($_GET['id'] ?? $_POST['id'] ?? 0);
        if (!$id) json_out(['success' => false, 'message' => 'invalid_id'], 400);
        $stmt = $pdo->prepare("SELECT image_path FROM product_images WHERE product_id = ?");
        $stmt->execute([$id]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $im) {
            $abs = __DIR__ . '/' . ltrim(str_replace('/final-a04/api/', '', $im['image_path']), '/');
            if (is_file($abs)) @unlink($abs);
        }
        $pdo->prepare("DELETE FROM product_images WHERE product_id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);
        json_out(['success' => true]);
    }

    if ($action === 'delete_image') {
        $imageId = intval($_POST['image_id'] ?? 0);
        if (!$imageId) json_out(['success' => false, 'message' => 'invalid_image_id'], 400);
        $stmt = $pdo->prepare("SELECT image_path FROM product_images WHERE id = ?");
        $stmt->execute([$imageId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) json_out(['success' => false, 'message' => 'not_found'], 404);
        $pdo->prepare("DELETE FROM product_images WHERE id = ?")->execute([$imageId]);
        $abs = __DIR__ . '/' . ltrim(str_replace('/final-a04/api/', '', $row['image_path']), '/');
        if (is_file($abs)) @unlink($abs);
        json_out(['success' => true]);
    }

    if ($action === 'list_images') {
        $pid = intval($_GET['product_id'] ?? 0);
        if (!$pid) json_out(['success' => false, 'message' => 'invalid_product'], 400);
        $stmt = $pdo->prepare("SELECT id, image_path, sort_order FROM product_images WHERE product_id = ? ORDER BY sort_order, id");
        $stmt->execute([$pid]);
        json_out(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
    }

    json_out(['success' => false, 'message' => 'unknown_action'], 400);

} catch (Throwable $e) {
    error_log("[admin_products.php] " . $e->getMessage());
    json_out(['success' => false, 'message' => 'server_error', 'error' => $e->getMessage()], 500);
}
?>