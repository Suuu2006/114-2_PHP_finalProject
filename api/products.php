<?php

require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/bootstrap.php';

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
