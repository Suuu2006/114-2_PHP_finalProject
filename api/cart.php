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

function api_get_user(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare('SELECT id, name, email, phone, is_admin, status FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();

    if (!$user) {
        api_json(['success' => false, 'message' => '找不到使用者資料'], 404);
    }

    return $user;
}

function api_get_or_create_cart(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare('SELECT id, user_id, status, created_at, updated_at FROM carts WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $cart = $stmt->fetch();

    if ($cart) {
        return $cart;
    }

    $insert = $pdo->prepare('INSERT INTO carts (user_id, status) VALUES (?, \'active\')');
    $insert->execute([$userId]);

    return [
        'id' => (int) $pdo->lastInsertId(),
        'user_id' => $userId,
        'status' => 'active',
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ];
}

function api_fetch_cart_items(PDO $pdo, int $cartId): array
{
    $stmt = $pdo->prepare(
        'SELECT
            ci.id AS cart_item_id,
            ci.product_id,
            ci.quantity,
            ci.price AS unit_price,
            ci.note,
            p.name,
            p.description,
            p.price AS current_price,
            p.stock,
            p.status,
            (
                SELECT pi.image_path
                FROM product_images pi
                WHERE pi.product_id = p.id
                ORDER BY pi.sort_order ASC, pi.id ASC
                LIMIT 1
            ) AS image_path
        FROM cart_items ci
        INNER JOIN products p ON p.id = ci.product_id
        WHERE ci.cart_id = ?
        ORDER BY ci.id ASC'
    );
    $stmt->execute([$cartId]);
    return $stmt->fetchAll();
}

function api_cart_summary(array $items): array
{
    $itemCount = 0;
    $subtotal = 0.0;

    foreach ($items as $item) {
        $quantity = (int) $item['quantity'];
        $price = (float) $item['unit_price'];
        $itemCount += $quantity;
        $subtotal += $quantity * $price;
    }

    return [
        'item_count' => $itemCount,
        'subtotal' => number_format($subtotal, 2, '.', ''),
        'total' => number_format($subtotal, 2, '.', ''),
    ];
}

function api_response_payload(PDO $pdo, int $userId): array
{
    $user = api_get_user($pdo, $userId);
    $cart = api_get_or_create_cart($pdo, $userId);
    $items = api_fetch_cart_items($pdo, (int) $cart['id']);

    return [
        'success' => true,
        'user' => [
            'id' => (int) $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'phone' => $user['phone'],
            'address' => $user['address'] ?? '',
        ],
        'cart' => [
            'id' => (int) $cart['id'],
            'status' => $cart['status'],
        ],
        'items' => array_map(static function (array $item): array {
            $unitPrice = (float) $item['unit_price'];
            $quantity = (int) $item['quantity'];
            return [
                'cart_item_id' => (int) $item['cart_item_id'],
                'product_id' => (int) $item['product_id'],
                'name' => $item['name'],
                'description' => $item['description'],
                'image_path' => $item['image_path'],
                'quantity' => $quantity,
                'unit_price' => number_format($unitPrice, 2, '.', ''),
                'subtotal' => number_format($unitPrice * $quantity, 2, '.', ''),
                'stock' => (int) $item['stock'],
                'note' => $item['note'],
            ];
        }, $items),
        'summary' => api_cart_summary($items),
        'checkout_defaults' => [
            'fulfillment_type' => 'pickup',
            'payment_method' => 'cash',
            'contact_name' => $user['name'],
            'contact_phone' => $user['phone'] ?? '',
            'contact_email' => $user['email'],
            'delivery_address' => $user['address'] ?? '',
        ],
    ];
}

function api_get_product_by_id(PDO $pdo, int $productId): array
{
    $stmt = $pdo->prepare('SELECT id, name, price, stock, status FROM products WHERE id = ? LIMIT 1');
    $stmt->execute([$productId]);
    $product = $stmt->fetch();

    if (!$product) {
        api_json(['success' => false, 'message' => '商品不存在'], 404);
    }

    return $product;
}

function api_validate_fulfillment(array $data): array
{
    $fulfillmentType = strtolower(trim((string) ($data['fulfillment_type'] ?? 'pickup')));
    $paymentMethod = strtolower(trim((string) ($data['payment_method'] ?? 'cash')));

    if (!in_array($fulfillmentType, ['pickup', 'delivery'], true)) {
        api_json(['success' => false, 'message' => '請選擇取貨或外送'], 422);
    }

    if (!in_array($paymentMethod, ['cash', 'card', 'transfer', 'line_pay'], true)) {
        api_json(['success' => false, 'message' => '請選擇付款方式'], 422);
    }

    $contactName = trim((string) ($data['contact_name'] ?? ''));
    $contactPhone = trim((string) ($data['contact_phone'] ?? ''));
    $contactEmail = trim((string) ($data['contact_email'] ?? ''));
    $deliveryAddress = trim((string) ($data['delivery_address'] ?? ''));
    $note = trim((string) ($data['note'] ?? ''));

    if ($contactName === '' || $contactPhone === '') {
        api_json(['success' => false, 'message' => '請填寫聯絡人姓名與電話'], 422);
    }

    if ($fulfillmentType === 'delivery' && $deliveryAddress === '') {
        api_json(['success' => false, 'message' => '外送請填寫地址'], 422);
    }

    return [
        'fulfillment_type' => $fulfillmentType,
        'payment_method' => $paymentMethod,
        'contact_name' => $contactName,
        'contact_phone' => $contactPhone,
        'contact_email' => $contactEmail,
        'delivery_address' => $deliveryAddress,
        'note' => $note,
    ];
}

function api_action_add(PDO $pdo, int $userId, array $data): array
{
    $productId = (int) ($data['product_id'] ?? 0);
    $quantity = max(1, (int) ($data['quantity'] ?? 1));

    if ($productId <= 0) {
        api_json(['success' => false, 'message' => '商品編號錯誤'], 422);
    }

    $product = api_get_product_by_id($pdo, $productId);
    if (($product['status'] ?? 'hidden') !== 'active') {
        api_json(['success' => false, 'message' => '商品目前不可購買'], 422);
    }

    $cart = api_get_or_create_cart($pdo, $userId);
    $cartId = (int) $cart['id'];

    $itemStmt = $pdo->prepare('SELECT id, quantity FROM cart_items WHERE cart_id = ? AND product_id = ? LIMIT 1');
    $itemStmt->execute([$cartId, $productId]);
    $existing = $itemStmt->fetch();

    $currentQuantity = $existing ? (int) $existing['quantity'] : 0;
    $newQuantity = $currentQuantity + $quantity;

    if ($newQuantity > (int) $product['stock']) {
        api_json(['success' => false, 'message' => '商品庫存不足'], 409);
    }

    if ($existing) {
        $update = $pdo->prepare('UPDATE cart_items SET quantity = ?, price = ? WHERE id = ?');
        $update->execute([$newQuantity, $product['price'], $existing['id']]);
    } else {
        $insert = $pdo->prepare('INSERT INTO cart_items (cart_id, product_id, quantity, price) VALUES (?, ?, ?, ?)');
        $insert->execute([$cartId, $productId, $quantity, $product['price']]);
    }

    return api_response_payload($pdo, $userId);
}

function api_action_update(PDO $pdo, int $userId, array $data): array
{
    $cartItemId = (int) ($data['cart_item_id'] ?? 0);
    $quantity = (int) ($data['quantity'] ?? 0);

    if ($cartItemId <= 0) {
        api_json(['success' => false, 'message' => '購物車項目錯誤'], 422);
    }

    $cart = api_get_or_create_cart($pdo, $userId);
    $stmt = $pdo->prepare('SELECT ci.id, ci.product_id, p.stock, p.price FROM cart_items ci INNER JOIN products p ON p.id = ci.product_id WHERE ci.id = ? AND ci.cart_id = ? LIMIT 1');
    $stmt->execute([$cartItemId, $cart['id']]);
    $item = $stmt->fetch();

    if (!$item) {
        api_json(['success' => false, 'message' => '找不到購物車項目'], 404);
    }

    if ($quantity <= 0) {
        $delete = $pdo->prepare('DELETE FROM cart_items WHERE id = ?');
        $delete->execute([$cartItemId]);
        return api_response_payload($pdo, $userId);
    }

    if ($quantity > (int) $item['stock']) {
        api_json(['success' => false, 'message' => '商品庫存不足'], 409);
    }

    $update = $pdo->prepare('UPDATE cart_items SET quantity = ?, price = ? WHERE id = ?');
    $update->execute([$quantity, $item['price'], $cartItemId]);

    return api_response_payload($pdo, $userId);
}

function api_action_remove(PDO $pdo, int $userId, array $data): array
{
    $cartItemId = (int) ($data['cart_item_id'] ?? 0);
    if ($cartItemId <= 0) {
        api_json(['success' => false, 'message' => '購物車項目錯誤'], 422);
    }

    $cart = api_get_or_create_cart($pdo, $userId);
    $delete = $pdo->prepare('DELETE FROM cart_items WHERE id = ? AND cart_id = ?');
    $delete->execute([$cartItemId, $cart['id']]);

    return api_response_payload($pdo, $userId);
}

function api_action_clear(PDO $pdo, int $userId): array
{
    $cart = api_get_or_create_cart($pdo, $userId);
    $delete = $pdo->prepare('DELETE FROM cart_items WHERE cart_id = ?');
    $delete->execute([$cart['id']]);

    return api_response_payload($pdo, $userId);
}

function api_action_checkout(PDO $pdo, int $userId, array $data): array
{
    $user = api_get_user($pdo, $userId);
    $cart = api_get_or_create_cart($pdo, $userId);
    $cartId = (int) $cart['id'];
    $items = api_fetch_cart_items($pdo, $cartId);

    if (!$items) {
        api_json(['success' => false, 'message' => '購物車是空的'], 422);
    }

    $checkout = api_validate_fulfillment($data);
    $subtotal = 0.0;
    $orderItems = [];
    $orderNo = '';
    $orderId = 0;

    $pdo->beginTransaction();

    try {
        foreach ($items as $item) {
            $productId = (int) $item['product_id'];
            $quantity = (int) $item['quantity'];
            $price = (float) $item['unit_price'];

            $productStmt = $pdo->prepare('SELECT id, name, stock, status FROM products WHERE id = ? FOR UPDATE');
            $productStmt->execute([$productId]);
            $product = $productStmt->fetch();

            if (!$product || ($product['status'] ?? 'hidden') !== 'active') {
                throw new RuntimeException('商品已下架，請重新整理購物車');
            }

            if ((int) $product['stock'] < $quantity) {
                throw new RuntimeException($product['name'] . ' 庫存不足');
            }

            $subtotal += $price * $quantity;
            $orderItems[] = [
                'product_id' => $productId,
                'product_name' => $product['name'],
                'quantity' => $quantity,
                'price' => $price,
                'subtotal' => $price * $quantity,
                'note' => $item['note'],
            ];

            $stockUpdate = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ?');
            $stockUpdate->execute([$quantity, $productId]);
        }

        $contactStmt = $pdo->prepare('INSERT INTO contacts (user_id, contact_name, contact_phone, contact_email, delivery_address, is_default) VALUES (?, ?, ?, ?, ?, 0)');
        $contactStmt->execute([
            $userId,
            $checkout['contact_name'],
            $checkout['contact_phone'],
            $checkout['contact_email'] ?: null,
            $checkout['delivery_address'] ?: null,
        ]);
        $contactId = (int) $pdo->lastInsertId();

        $orderNo = 'ORD' . date('YmdHis') . strtoupper(bin2hex(random_bytes(3)));
        $orderStmt = $pdo->prepare(
            'INSERT INTO orders (user_id, contact_id, fulfillment_type, order_no, order_status, payment_status, payment_method, subtotal, discount, total, note)
             VALUES (?, ?, ?, ?, \'pending\', \'unpaid\', ?, ?, 0.00, ?, ?)'
        );
        $orderStmt->execute([
            $userId,
            $contactId,
            $checkout['fulfillment_type'],
            $orderNo,
            $checkout['payment_method'],
            $subtotal,
            $subtotal,
            $checkout['note'] ?: null,
        ]);
        $orderId = (int) $pdo->lastInsertId();

        $orderItemStmt = $pdo->prepare(
            'INSERT INTO order_items (order_id, product_id, product_name, quantity, price, subtotal, note)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($orderItems as $orderItem) {
            $orderItemStmt->execute([
                $orderId,
                $orderItem['product_id'],
                $orderItem['product_name'],
                $orderItem['quantity'],
                $orderItem['price'],
                $orderItem['subtotal'],
                $orderItem['note'],
            ]);
        }

        $clearCart = $pdo->prepare('DELETE FROM cart_items WHERE cart_id = ?');
        $clearCart->execute([$cartId]);

        $markCart = $pdo->prepare('UPDATE carts SET status = \'checked_out\' WHERE id = ?');
        $markCart->execute([$cartId]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        api_json(['success' => false, 'message' => $e->getMessage()], 422);
    }

    return [
        'success' => true,
        'message' => '訂單已成立',
        'order' => [
            'order_no' => $orderNo,
            'order_id' => $orderId,
            'fulfillment_type' => $checkout['fulfillment_type'],
            'payment_method' => $checkout['payment_method'],
            'subtotal' => number_format($subtotal, 2, '.', ''),
            'total' => number_format($subtotal, 2, '.', ''),
            'contact_name' => $checkout['contact_name'],
            'contact_phone' => $checkout['contact_phone'],
            'contact_email' => $checkout['contact_email'],
            'delivery_address' => $checkout['delivery_address'],
            'note' => $checkout['note'],
        ],
    ];
}

try {
    $userId = api_require_login();

    $database = $pdo;

    if (!($database instanceof PDO)) {
        api_json(['success' => false, 'message' => '資料庫尚未連線'], 500);
    }

    /** @var PDO $database */

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        api_json(api_response_payload($database, $userId));
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        api_json(['success' => false, 'message' => '不支援的請求方法'], 405);
    }

    $data = api_request_data();
    $action = strtolower(trim((string) ($data['action'] ?? '')));

    if ($action === '' && isset($data['product_id'])) {
        $action = 'add';
    }

    switch ($action) {
        case 'add':
            api_json(api_action_add($database, $userId, $data));
        case 'update':
            api_json(api_action_update($database, $userId, $data));
        case 'remove':
            api_json(api_action_remove($database, $userId, $data));
        case 'clear':
            api_json(api_action_clear($database, $userId));
        case 'checkout':
            api_json(api_action_checkout($database, $userId, $data));
        default:
            api_json(['success' => false, 'message' => '請提供正確操作 action'], 422);
    }
} catch (Throwable $e) {
    error_log('[cart.php] ' . $e->getMessage());
    api_json(['success' => false, 'message' => 'server_error'], 500);
}
