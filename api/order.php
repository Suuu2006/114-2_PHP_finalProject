<?php

session_start();
require_once __DIR__ . '/bootstrap.php';

function api_require_login(): int
{
    if (empty($_SESSION['user_id'])) {
        api_json(['success' => false, 'message' => '請先登入'], 401);
    }
    return (int) $_SESSION['user_id'];
}

function api_request_data(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        return json_decode($raw, true) ?: [];
    }
    return array_merge($_GET, $_POST);
}

// ── 取得會員的所有訂單（含商品明細與聯絡人）─────────────────────────
function api_get_orders(PDO $pdo, int $userId): array
{
    // 1. 撈訂單主檔
    $stmt = $pdo->prepare(
        'SELECT
            o.id, o.order_no, o.fulfillment_type,
            o.order_status, o.payment_status, o.payment_method,
            o.subtotal, o.discount, o.total, o.note,
            o.contact_id, o.created_at, o.updated_at,
            c.contact_name, c.contact_phone, c.contact_email, c.delivery_address
         FROM orders o
         LEFT JOIN contacts c ON c.id = o.contact_id
         WHERE o.user_id = ?
         ORDER BY o.created_at DESC'
    );
    $stmt->execute([$userId]);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$orders) return [];

    // 2. 批次撈所有訂單的商品明細（避免 N+1）
    $orderIds = array_column($orders, 'id');
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));

    $itemStmt = $pdo->prepare(
        "SELECT order_id, product_name, quantity, price, subtotal, note
         FROM order_items
         WHERE order_id IN ($placeholders)
         ORDER BY id ASC"
    );
    $itemStmt->execute($orderIds);
    $allItems = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. 依 order_id 分組
    $itemsByOrder = [];
    foreach ($allItems as $item) {
        $itemsByOrder[$item['order_id']][] = [
            'product_name' => $item['product_name'],
            'quantity'     => (int)   $item['quantity'],
            'price'        => (float) $item['price'],
            'subtotal'     => (float) $item['subtotal'],
            'note'         => $item['note'],
        ];
    }

    // 4. 組合輸出
    return array_map(static function (array $o) use ($itemsByOrder): array {
        $contact = null;
        if ($o['contact_id']) {
            $contact = [
                'contact_name'     => $o['contact_name'],
                'contact_phone'    => $o['contact_phone'],
                'contact_email'    => $o['contact_email'],
                'delivery_address' => $o['delivery_address'],
            ];
        }

        return [
            'id'               => (int)   $o['id'],
            'order_no'         => $o['order_no'],
            'fulfillment_type' => $o['fulfillment_type'],
            'order_status'     => $o['order_status'],
            'payment_status'   => $o['payment_status'],
            'payment_method'   => $o['payment_method'],
            'subtotal'         => (float) $o['subtotal'],
            'discount'         => (float) $o['discount'],
            'total'            => (float) $o['total'],
            'note'             => $o['note'],
            'created_at'       => $o['created_at'],
            'updated_at'       => $o['updated_at'],
            'contact'          => $contact,
            'items'            => $itemsByOrder[$o['id']] ?? [],
        ];
    }, $orders);
}

// ── 取消訂單（只允許 pending 狀態）──────────────────────────────────
function api_cancel_order(PDO $pdo, int $userId, array $data): array
{
    $orderId = (int) ($data['order_id'] ?? 0);
    if ($orderId <= 0) {
        api_json(['success' => false, 'message' => '訂單編號錯誤'], 422);
    }

    // 確認訂單屬於此會員且狀態為 pending
    $stmt = $pdo->prepare(
        'SELECT id, order_status FROM orders WHERE id = ? AND user_id = ? LIMIT 1'
    );
    $stmt->execute([$orderId, $userId]);
    $order = $stmt->fetch();

    if (!$order) {
        api_json(['success' => false, 'message' => '找不到訂單'], 404);
    }

    if ($order['order_status'] !== 'pending') {
        api_json(['success' => false, 'message' => '此訂單狀態無法取消'], 422);
    }

    $pdo->beginTransaction();
    try {
        // 取消訂單
        $update = $pdo->prepare(
            "UPDATE orders SET order_status = 'cancelled', updated_at = NOW() WHERE id = ?"
        );
        $update->execute([$orderId]);

        // 還原庫存
        $itemStmt = $pdo->prepare(
            'SELECT product_id, quantity FROM order_items WHERE order_id = ? AND product_id IS NOT NULL'
        );
        $itemStmt->execute([$orderId]);
        $items = $itemStmt->fetchAll();

        $restoreStmt = $pdo->prepare('UPDATE products SET stock = stock + ? WHERE id = ?');
        foreach ($items as $item) {
            $restoreStmt->execute([$item['quantity'], $item['product_id']]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        api_json(['success' => false, 'message' => '取消失敗，請稍後再試'], 500);
    }

    return ['success' => true, 'message' => '訂單已取消'];
}

// ── 主流程 ─────────────────────────────────────────────────────────
try {
    $userId = api_require_login();

    if (!isset($pdo) || !($pdo instanceof PDO)) {
        api_json(['success' => false, 'message' => '資料庫未連線'], 500);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        api_json(['success' => true, 'orders' => api_get_orders($pdo, $userId)]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        api_json(['success' => false, 'message' => '不支援的請求方法'], 405);
    }

    $data   = api_request_data();
    $action = strtolower(trim((string) ($data['action'] ?? '')));

    match ($action) {
        'cancel' => api_json(api_cancel_order($pdo, $userId, $data)),
        default  => api_json(['success' => false, 'message' => '不支援的操作'], 422),
    };

} catch (Throwable $e) {
    error_log('[orders.php] ' . $e->getMessage());
    api_json(['success' => false, 'message' => 'server_error'], 500);
}
