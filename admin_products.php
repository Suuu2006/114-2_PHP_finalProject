<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/db_config.php'; // 必須提供 PDO $pdo

function json_out($d){ echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

// 權限檢查
if (empty($_SESSION['user_id']) || empty($_SESSION['is_admin'])) {
    json_out(['success'=>false,'message'=>'unauthorized']);
}
if (!isset($pdo) || !($pdo instanceof PDO)) json_out(['success'=>false,'message'=>'db_missing']);

$uploadDirRel = 'uploads/products/';
$uploadDir = __DIR__ . '/' . $uploadDirRel;
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

try {
    if ($action === 'list') {
        $stmt = $pdo->query("SELECT id, name, price, stock, status, is_featured, created_at FROM products ORDER BY id DESC");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        json_out(['success'=>true,'data'=>$rows]);
    }

    if ($action === 'get') {
        $id = intval($_GET['id'] ?? 0); if (!$id) json_out(['success'=>false,'message'=>'invalid_id']);
        $stmt = $pdo->prepare("SELECT * FROM products WHERE id=?");
        $stmt->execute([$id]); $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) json_out(['success'=>false,'message'=>'not_found']);
        json_out(['success'=>true,'data'=>$row]);
    }

    if ($action === 'create' || $action === 'update') {
        $id = intval($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? null);
        $price = isset($_POST['price']) ? (float)$_POST['price'] : 0.0;
        $stock = isset($_POST['stock']) ? intval($_POST['stock']) : 0;
        $status = in_array($_POST['status'] ?? '', ['active','hidden'], true) ? $_POST['status'] : 'active';
        $is_featured = !empty($_POST['is_featured']) ? 1 : 0;
        if ($name === '') json_out(['success'=>false,'message'=>'name_required']);

        if ($action === 'create') {
            $stmt = $pdo->prepare("INSERT INTO products (name, description, price, stock, status, is_featured) VALUES (?,?,?,?,?,?)");
            $ok = $stmt->execute([$name, $description, $price, $stock, $status, $is_featured]);
            if ($ok) json_out(['success'=>true,'id'=>$pdo->lastInsertId()]);
            json_out(['success'=>false,'message'=>'insert_failed']);
        } else {
            if (!$id) json_out(['success'=>false,'message'=>'invalid_id']);
            $stmt = $pdo->prepare("UPDATE products SET name=?, description=?, price=?, stock=?, status=?, is_featured=?, updated_at=NOW() WHERE id=?");
            $ok = $stmt->execute([$name, $description, $price, $stock, $status, $is_featured, $id]);
            if ($ok) json_out(['success'=>true]);
            json_out(['success'=>false,'message'=>'update_failed']);
        }
    }

    if ($action === 'delete') {
        $id = intval($_GET['id'] ?? $_POST['id'] ?? 0); if (!$id) json_out(['success'=>false,'message'=>'invalid_id']);
        // 先取出圖片路徑並刪實體檔
        $stmt = $pdo->prepare("SELECT image_path FROM product_images WHERE product_id=?");
        $stmt->execute([$id]); $imgs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach($imgs as $im){ $p = __DIR__ . '/' . ($im['image_path'] ?? ''); if ($p && is_file($p)) @unlink($p); }
        // 刪資料（product_images 有 FK ON DELETE CASCADE）
        $stmt = $pdo->prepare("DELETE FROM products WHERE id=?");
        $ok = $stmt->execute([$id]);
        if ($ok) json_out(['success'=>true]); json_out(['success'=>false,'message'=>'delete_failed']);
    }

    // 圖片：列出
    if ($action === 'list_images') {
        $pid = intval($_GET['product_id'] ?? 0); if (!$pid) json_out(['success'=>false,'message'=>'invalid_product']);
        $stmt = $pdo->prepare("SELECT id, image_path, sort_order, created_at FROM product_images WHERE product_id=? ORDER BY sort_order, id");
        $stmt->execute([$pid]); $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        // 回傳可直接給 img src 的路徑（相對專案根）
        foreach($rows as &$r) { $r['image_path'] = '/' . ltrim($r['image_path'], '/'); }
        json_out(['success'=>true,'data'=>$rows]);
    }

    // 上傳單張（或多張由前端多次呼叫）
    if ($action === 'upload_image') {
        $pid = intval($_POST['product_id'] ?? 0); if (!$pid) json_out(['success'=>false,'message'=>'invalid_product']);
        if (!isset($_FILES['file'])) json_out(['success'=>false,'message'=>'no_file']);
        $file = $_FILES['file'];
        if ($file['error'] !== UPLOAD_ERR_OK) json_out(['success'=>false,'message'=>'upload_error']);
        $finfo = finfo_open(FILEINFO_MIME_TYPE); $mime = finfo_file($finfo, $file['tmp_name']); finfo_close($finfo);
        $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
        if (!isset($allowed[$mime])) json_out(['success'=>false,'message'=>'invalid_type']);
        $ext = $allowed[$mime];
        $filename = time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $destRel = $uploadDirRel . $filename;
        $destAbs = $uploadDir . $filename;
        if (!move_uploaded_file($file['tmp_name'],$destAbs)) json_out(['success'=>false,'message'=>'move_failed']);
        // insert record
        $stmt = $pdo->prepare("INSERT INTO product_images (product_id, image_path) VALUES (?, ?)");
        $ok = $stmt->execute([$pid, $destRel]);
        if ($ok) json_out(['success'=>true,'id'=>$pdo->lastInsertId(),'path'=>'/'.$destRel]);
        // 若 DB 失敗，刪檔
        @unlink($destAbs); json_out(['success'=>false,'message'=>'db_failed']);
    }

    if ($action === 'delete_image') {
        $id = intval($_POST['id'] ?? 0); if (!$id) json_out(['success'=>false,'message'=>'invalid_id']);
        $stmt = $pdo->prepare("SELECT image_path FROM product_images WHERE id=?");
        $stmt->execute([$id]); $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) json_out(['success'=>false,'message'=>'not_found']);
        $path = __DIR__ . '/' . ($row['image_path'] ?? '');
        $stmt = $pdo->prepare("DELETE FROM product_images WHERE id=?");
        $ok = $stmt->execute([$id]);
        if ($ok) { if ($path && is_file($path)) @unlink($path); json_out(['success'=>true]); }
        json_out(['success'=>false,'message'=>'delete_failed']);
    }

    json_out(['success'=>false,'message'=>'unknown_action']);
} catch (PDOException $e) {
    json_out(['success'=>false,'message'=>'db_error','error'=>$e->getMessage()]);
} catch (Exception $e) {
    json_out(['success'=>false,'message'=>'server_error','error'=>$e->getMessage()]);
}
?>