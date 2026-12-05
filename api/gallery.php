<?php
declare(strict_types=1);

/** Step 31: public read-only active gallery endpoint. */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

try {
    require_once dirname(__DIR__) . '/config/database.php';
    $pdo = stylehub_db();
    $stmt = $pdo->query(
        'SELECT g.gallery_id, g.title, g.description, g.image_path,
                g.alt_text, g.sort_order, c.slug AS category
         FROM gallery_images g
         INNER JOIN categories c ON c.category_id = g.category_id
         WHERE g.is_active = 1 AND c.is_active = 1
         ORDER BY g.sort_order ASC, g.gallery_id DESC
         LIMIT 200'
    );
    $items = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $path = (string) $row['image_path'];
        // Never output arbitrary URL schemes, path traversal or an external image URL.
        if (
            !preg_match('~^images/[A-Za-z0-9_./-]+\.(?:jpe?g|png|webp)$~i', $path)
            || strpos($path, '..') !== false
            || strpos($path, '//') !== false
        ) {
            continue;
        }
        $items[] = [
            'id' => (int) $row['gallery_id'],
            'title' => (string) $row['title'],
            'description' => (string) ($row['description'] ?? ''),
            'image' => $path,
            'alt' => (string) $row['alt_text'],
            'category' => (string) $row['category'],
            'sort_order' => (int) $row['sort_order'],
        ];
    }
    echo json_encode(
        ['success' => true, 'images' => $items],
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
} catch (Throwable $exception) {
    error_log('[StyleHub Gallery API] ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode([
        'success' => false,
        'message' => 'Gallery is temporarily unavailable.'
    ]);
}
