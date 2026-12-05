<?php
declare(strict_types=1);
/**
 * STYLEHUB STEP 26 — PUBLIC MYSQL PRODUCT CATALOGUE
 * GET /StyleHub/api/products.php
 * Reads only active products/categories and active product variants.
 * Authentication is not required for a public product catalogue.
 * Checkout API remains authoritative for price and stock at purchase.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

require_once dirname(__DIR__) . '/config/database.php';
try {
    $pdo = stylehub_db();
    $products = $pdo->query(
        'SELECT p.product_id, p.name, p.description, p.price, p.image_path,
                c.slug AS category
         FROM products AS p
         JOIN categories AS c ON c.category_id = p.category_id
         WHERE p.is_active = 1 AND c.is_active = 1
         ORDER BY p.product_id ASC'
    )->fetchAll(PDO::FETCH_ASSOC);

    $variants = $pdo->query(
        'SELECT v.product_id, v.size, v.color, v.stock_quantity
         FROM product_variants AS v
         JOIN products AS p ON p.product_id = v.product_id
         JOIN categories AS c ON c.category_id = p.category_id
         WHERE v.is_active = 1 AND p.is_active = 1 AND c.is_active = 1
         ORDER BY v.product_id, v.variant_id'
    )->fetchAll(PDO::FETCH_ASSOC);

    $byId = [];
    foreach ($products as $product) {
        $id = (int) $product['product_id'];
        $image = (string) ($product['image_path'] ?? '');
        if (!preg_match('#^images/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-][a-zA-Z0-9._-]*\\.(?:jpg|jpeg|png|webp)$#i', $image)) {
            $image = '';
        }
        $byId[$id] = [
            'id' => $id,
            'name' => (string) $product['name'],
            'description' => (string) ($product['description'] ?? ''),
            'category' => (string) $product['category'],
            'price' => (float) $product['price'],
            'image' => $image,
            'variants' => [],
        ];
    }
    foreach ($variants as $variant) {
        $id = (int) $variant['product_id'];
        if (!isset($byId[$id])) continue;
        $byId[$id]['variants'][] = [
            'size' => (string) $variant['size'],
            'color' => (string) $variant['color'],
            'stock' => (int) $variant['stock_quantity'],
        ];
    }
    echo json_encode([
        'success' => true,
        'products' => array_values($byId),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    error_log('[StyleHub Product API Error] ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Products are temporarily unavailable.']);
}
