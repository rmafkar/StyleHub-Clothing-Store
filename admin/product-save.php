<?php
declare(strict_types=1);

/** Save StyleHub product details. Step 25. POST-only, admin-only, CSRF protected. */
require_once __DIR__ . '/_auth.php';
$admin = sh_admin_require();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST'); http_response_code(405); exit('Method not allowed.');
}

$expected = sh_admin_token();
$submitted = $_POST['csrf_token'] ?? null;
if (!is_string($submitted) || !hash_equals($expected, $submitted)) {
    http_response_code(403); exit('Security token expired. Refresh the admin page.');
}

function sh_prod_field(string $name): string {
    return isset($_POST[$name]) && is_string($_POST[$name]) ? trim($_POST[$name]) : '';
}
function sh_prod_length(string $value): int {
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}
function sh_prod_back(int $productId, string $notice): void {
    $url = 'products.php?notice=' . rawurlencode($notice);
    if ($productId > 0) $url .= '&edit=' . $productId;
    header('Location: ' . $url . '#product-editor', true, 303);
    exit;
}

$idRaw = sh_prod_field('product_id');
$id = filter_var($idRaw, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
if ($id === false || $id === null) sh_prod_back(0, 'invalid');
$id = (int) $id;
$name = sh_prod_field('name');
$slug = sh_prod_field('slug');
$categoryRaw = sh_prod_field('category_id');
$categoryId = filter_var($categoryRaw, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$price = sh_prod_field('price');
$description = sh_prod_field('description');
$image = sh_prod_field('image_path');
$isActiveRaw = sh_prod_field('is_active');

$valid = (
    sh_prod_length($name) >= 2 && sh_prod_length($name) <= 160 &&
    preg_match('/[\p{L}\p{N}]/u', $name) === 1 &&
    strlen($slug) <= 180 && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) === 1 &&
    $categoryId !== false && $categoryId !== null &&
    preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $price) === 1 &&
    sh_prod_length($description) <= 10000 &&
    in_array($isActiveRaw, ['0', '1'], true) &&
    (
        $image === '' ||
        (strlen($image) <= 255 && preg_match(
            '#^images/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-][A-Za-z0-9._-]*\.(?:jpg|jpeg|png|webp)$#i',
            $image
        ) === 1)
    )
);
if (!$valid) sh_prod_back($id, 'invalid');

$pdo = stylehub_db();
try {
    $pdo->beginTransaction();
    $categoryStmt = $pdo->prepare('SELECT is_active FROM categories WHERE category_id=:id');
    $categoryStmt->execute(['id'=>(int)$categoryId]);
    $category = $categoryStmt->fetch(PDO::FETCH_ASSOC);
    if (!$category) { $pdo->rollBack(); sh_prod_back($id,'invalid'); }

    if ($id === 0) {
        if ((int)$category['is_active'] !== 1) {
            $pdo->rollBack(); sh_prod_back(0,'invalid');
        }
        $save = $pdo->prepare(
            'INSERT INTO products (category_id, name, slug, description, price, image_path, is_active)
             VALUES (:category, :name, :slug, :description, :price, :image, :active)'
        );
        $save->execute([
            'category'=>(int)$categoryId,'name'=>$name,'slug'=>$slug,
            'description'=>$description === '' ? null : $description,
            'price'=>$price,'image'=>$image === '' ? null : $image,
            'active'=>(int)$isActiveRaw,
        ]);
        $savedId = (int)$pdo->lastInsertId();
        $notice = 'product_created';
    } else {
        $exists = $pdo->prepare('SELECT product_id FROM products WHERE product_id=:id FOR UPDATE');
        $exists->execute(['id'=>$id]);
        if (!$exists->fetchColumn()) {
            $pdo->rollBack(); sh_prod_back($id,'missing');
        }
        $save = $pdo->prepare(
            'UPDATE products SET category_id=:category, name=:name, slug=:slug,
             description=:description, price=:price, image_path=:image, is_active=:active
             WHERE product_id=:id'
        );
        $save->execute([
            'category'=>(int)$categoryId,'name'=>$name,'slug'=>$slug,
            'description'=>$description === '' ? null : $description,
            'price'=>$price,'image'=>$image === '' ? null : $image,
            'active'=>(int)$isActiveRaw,'id'=>$id,
        ]);
        $savedId = $id;
        $notice = 'product_saved';
    }
    $log = $pdo->prepare(
        'INSERT INTO admin_activity_logs
         (admin_user_id, action_name, entity_type, entity_id, description)
         VALUES (:admin, :action, :entity_type, :entity_id, :description)'
    );
    $log->execute([
        'admin'=>(int)$admin['user_id'],
        'action'=>$notice,
        'entity_type'=>'product',
        'entity_id'=>$savedId,
        'description'=>'Product ' . $slug . ' · active=' . $isActiveRaw . ' · price=' . $price,
    ]);
    $pdo->commit();
    sh_prod_back($savedId, $notice);
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($exception->getCode() === '23000') sh_prod_back($id,'duplicate');
    error_log('[StyleHub Admin Product Save] ' . $exception->getMessage());
    sh_prod_back($id,'error');
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[StyleHub Admin Product Save] ' . $exception->getMessage());
    sh_prod_back($id,'error');
}
