<?php

require_once __DIR__ . '/db_config.php';

function api_json(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// function api_sample_products(): array
// {
//     $now = date('Y-m-d H:i:s');

//     return [
//         [
//             'id' => 1,
//             'name' => '草莓鮮奶油蛋糕',
//             'description' => '鬆軟海綿蛋糕搭配新鮮草莓與輕盈鮮奶油，適合生日與慶祝場合。',
//             'price' => '680.00',
//             'stock' => 12,
//             'status' => 'active',
//             'is_featured' => 1,
//             'image_path' => null,
//             'created_at' => $now,
//         ],
//         [
//             'id' => 2,
//             'name' => '法式可可千層',
//             'description' => '層層堆疊的可可薄餅，入口濃郁細緻，甜度控制剛剛好。',
//             'price' => '520.00',
//             'stock' => 8,
//             'status' => 'active',
//             'is_featured' => 1,
//             'image_path' => null,
//             'created_at' => $now,
//         ],
//         [
//             'id' => 3,
//             'name' => '焦糖海鹽布丁',
//             'description' => '滑順布丁搭配微苦焦糖，適合下午茶時段。',
//             'price' => '90.00',
//             'stock' => 36,
//             'status' => 'active',
//             'is_featured' => 0,
//             'image_path' => null,
//             'created_at' => $now,
//         ],
//     ];
// }

function api_fetch_product_images(PDO $pdo, array $productIds): array
{
    if (!$productIds) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($productIds), '?'));
    $stmt = $pdo->prepare("SELECT product_id, image_path FROM product_images WHERE product_id IN ($placeholders) ORDER BY sort_order ASC, id ASC");
    $stmt->execute(array_values($productIds));

    $images = [];
    while ($row = $stmt->fetch()) {
        $productId = (int) $row['product_id'];
        $images[$productId][] = $row['image_path'];
    }

    return $images;
}

function api_fetch_products(PDO $pdo, array $filters = []): array
{
    $where = ["p.status = 'active'"];
    $params = [];

    if (!empty($filters['query'])) {
        $where[] = '(p.name LIKE ? OR p.description LIKE ?)';
        $like = '%' . $filters['query'] . '%';
        $params[] = $like;
        $params[] = $like;
    }

    if (!empty($filters['featured'])) {
        $where[] = 'p.is_featured = 1';
    }

    $sortSql = 'ORDER BY p.is_featured DESC, p.created_at DESC';
    if (($filters['sort'] ?? '') === 'price_asc') {
        $sortSql = 'ORDER BY p.price ASC, p.created_at DESC';
    } elseif (($filters['sort'] ?? '') === 'price_desc') {
        $sortSql = 'ORDER BY p.price DESC, p.created_at DESC';
    } elseif (($filters['sort'] ?? '') === 'stock_desc') {
        $sortSql = 'ORDER BY p.stock DESC, p.created_at DESC';
    }

    $sql = 'SELECT p.id, p.name, p.description, p.price, p.stock, p.status, p.is_featured, p.created_at, p.updated_at FROM products p WHERE ' . implode(' AND ', $where) . ' ' . $sortSql;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $products = $stmt->fetchAll();

    if (!$products) {
        return api_sample_products();
    }

    $productIds = array_map(static fn(array $row): int => (int) $row['id'], $products);
    $images = api_fetch_product_images($pdo, $productIds);

    return array_map(static function (array $row) use ($images): array {
    $productId = (int) $row['id'];
    $raw = $images[$productId][0] ?? null;
    
    // 補上正確前綴
    if ($raw !== null) {
        if (!str_starts_with($raw, '/') && !str_starts_with($raw, 'http')) {
            $raw = '/final-a04/api/' . ltrim($raw, '/');
        }
    }
    
    $row['image_path'] = $raw;
    return $row;
    }, $products);
}

$database = $pdo ?? null;
if (!$database) {
    api_json(['message' => '資料庫尚未連線'], 500);
}

$query = trim((string) ($_GET['q'] ?? ''));
$sort = (string) ($_GET['sort'] ?? 'featured');

$products = api_fetch_products($database, [
    'query' => $query,
    'sort' => in_array($sort, ['featured', 'price_asc', 'price_desc', 'stock_desc'], true) ? $sort : 'featured',
]);

api_json([
    'filters' => [
        'q' => $query,
        'sort' => $sort,
    ],
    'items' => $products,
    'meta' => [
        'total' => count($products),
        'generatedAt' => date('c'),
    ],
]);
