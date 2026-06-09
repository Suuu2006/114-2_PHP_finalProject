<?php

require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/bootstrap.php';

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
