<?php
/**
 * admin_orders.php
 * 訂單管理 API，提供查詢、新增、編輯、刪除訂單功能
 * 所有回應皆為 JSON 格式
 */

ini_set('display_errors', '0');
error_reporting(E_ALL);
ini_set('log_errors', '1');

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db_config.php';

/**
 * 統一 JSON 回應並結束程式
 */
function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// ── 權限驗證：只允許已登入的管理員存取 ────────────────────────────
if (empty($_SESSION['user_id']) || (int)($_SESSION['is_admin'] ?? 0) !== 1) {
    json_out(['success' => false, 'message' => 'unauthorized'], 401);
}

// ── 確認資料庫連線存在 ──────────────────────────────────────────────
if (!isset($pdo) || !($pdo instanceof PDO)) {
    json_out(['success' => false, 'message' => 'db_missing'], 500);
}

// ── 讀取 action 參數 ────────────────────────────────────────────────
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

try {

    // ── 取得訂單列表 ────────────────────────────────────────────────
    // 同時帶出會員姓名，方便顯示
    if ($action === 'list') {
        $stmt = $pdo->query("
            SELECT o.id, o.order_no, o.user_id, u.name AS user_name,
                   o.order_status, o.payment_status, o.payment_method,
                   o.fulfillment_type, o.subtotal, o.discount, o.total,
                   o.note, o.created_at, o.updated_at
            FROM orders o
            LEFT JOIN users u ON u.id = o.user_id
            ORDER BY o.id DESC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // 每筆訂單附上訂單明細
        foreach ($rows as &$order) {
            $s = $pdo->prepare("
                SELECT id, product_name, quantity, price, subtotal, note
                FROM order_items
                WHERE order_id = ?
                ORDER BY id
            ");
            $s->execute([$order['id']]);
            $order['items'] = $s->fetchAll(PDO::FETCH_ASSOC);
        }

        json_out(['success' => true, 'data' => $rows]);
    }

    // ── 取得單筆訂單詳細資料 ────────────────────────────────────────
    if ($action === 'get') {
        $id = intval($_GET['id'] ?? 0);
        if (!$id) json_out(['success' => false, 'message' => 'invalid_id'], 400);

        $stmt = $pdo->prepare("
            SELECT o.*, u.name AS user_name
            FROM orders o
            LEFT JOIN users u ON u.id = o.user_id
            WHERE o.id = ?
        ");
        $stmt->execute([$id]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) json_out(['success' => false, 'message' => 'not_found'], 404);

        // 取出該訂單的所有商品明細
        $stmt = $pdo->prepare("
            SELECT id, product_name, quantity, price, subtotal, note
            FROM order_items
            WHERE order_id = ?
            ORDER BY id
        ");
        $stmt->execute([$id]);
        $order['items'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

        json_out(['success' => true, 'data' => $order]);
    }

    // ── 新增訂單 ────────────────────────────────────────────────────
    if ($action === 'create') {
        $user_id        = intval($_POST['user_id'] ?? 0);
        $total          = (float)($_POST['total_amount'] ?? 0);
        $order_status   = $_POST['status'] ?? 'pending';
        $payment_status = 'unpaid';
        $payment_method = 'cash';
        $note           = trim($_POST['notes'] ?? '');

        if (!$user_id) json_out(['success' => false, 'message' => 'user_id_required'], 422);

        // 驗證 order_status 是否為允許的值
        $validStatus = ['pending', 'confirmed', 'ready', 'completed', 'cancelled'];
        if (!in_array($order_status, $validStatus, true)) {
            $order_status = 'pending';
        }

        // 產生唯一訂單編號（ORD + 時間戳 + 隨機4碼）
        $order_no = 'ORD' . date('YmdHis') . strtoupper(bin2hex(random_bytes(2)));

        $stmt = $pdo->prepare("
            INSERT INTO orders
                (user_id, order_no, order_status, payment_status, payment_method,
                 subtotal, discount, total, note, created_at, updated_at)
            VALUES
                (?, ?, ?, ?, ?, ?, 0, ?, ?, NOW(), NOW())
        ");
        $stmt->execute([
            $user_id, $order_no, $order_status, $payment_status,
            $payment_method, $total, $total, $note
        ]);

        $newId = (int)$pdo->lastInsertId();
        json_out(['success' => true, 'id' => $newId, 'order_no' => $order_no]);
    }

    // ── 編輯訂單 ────────────────────────────────────────────────────
    // 管理員可修改：訂單狀態、付款狀態、總金額、備註
    if ($action === 'update') {
        $id             = intval($_POST['id'] ?? 0);
        $total          = (float)($_POST['total_amount'] ?? 0);
        $order_status   = $_POST['status'] ?? 'pending';
        $note           = trim($_POST['notes'] ?? '');

        if (!$id) json_out(['success' => false, 'message' => 'invalid_id'], 400);

        // 驗證 order_status 是否為允許的值
        $validStatus = ['pending', 'confirmed', 'ready', 'completed', 'cancelled'];
        if (!in_array($order_status, $validStatus, true)) {
            $order_status = 'pending';
        }

        $stmt = $pdo->prepare("
            UPDATE orders
            SET order_status = ?, total = ?, note = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$order_status, $total, $note, $id]);

        json_out(['success' => true, 'id' => $id]);
    }

    // ── 刪除訂單 ────────────────────────────────────────────────────
    // order_items 因 FK CASCADE 會自動一併刪除
    if ($action === 'delete') {
        $id = intval($_GET['id'] ?? $_POST['id'] ?? 0);
        if (!$id) json_out(['success' => false, 'message' => 'invalid_id'], 400);

        $pdo->prepare("DELETE FROM orders WHERE id = ?")->execute([$id]);
        json_out(['success' => true]);
    }

    // 未知的 action
    json_out(['success' => false, 'message' => 'unknown_action'], 400);

} catch (Throwable $e) {
    error_log("[admin_orders.php] " . $e->getMessage());
    json_out(['success' => false, 'message' => 'server_error', 'error' => $e->getMessage()], 500);
}
