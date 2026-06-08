<?php

require_once __DIR__ . '/db_config.php';

function api_json(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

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

    $productIds = array_map(static fn(array $row): int => (int) $row['id'], $products);
    $images = api_fetch_product_images($pdo, $productIds);

    return array_map(static function (array $row) use ($images): array {
        $productId = (int) $row['id'];
        $raw = $images[$productId][0] ?? null;
        if ($raw !== null && !str_starts_with($raw, '/') && !str_starts_with($raw, 'http')) {
            $raw = '/final-a04/api/' . ltrim($raw, '/');
        }

        $row['image_path'] = $raw;
        return $row;
    }, $products);
}

// 使用共用的 PDO 實例（由 api/db_config.php 建立）
$database = $pdo ?? null;
if (!$database) {
    api_json(['message' => '資料庫尚未連線'], 500);
}

$bannerStmt = $database->prepare('SELECT id, title, image_path, link_url, is_active, sort_order, created_at FROM banners WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 6');
$bannerStmt->execute();
$banners = $bannerStmt->fetchAll() ?: [];

$banners = array_map(function ($b) {
    if (!empty($b['image_path']) && !str_starts_with($b['image_path'], '/') && !str_starts_with($b['image_path'], 'http')) {
        $b['image_path'] = '../final-a04/api/' . ltrim($b['image_path'], '/');
    }
    return $b;
}, $banners);

$featuredProducts = array_slice(api_fetch_products($database, ['featured' => true]), 0, 6);

api_json([
    'banners' => $banners,
    'featuredProducts' => $featuredProducts,
]);
