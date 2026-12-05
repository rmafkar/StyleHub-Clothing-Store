<?php
declare(strict_types=1);

/** Save StyleHub size / colour / available stock. Step 25. */
require_once __DIR__ . '/_auth.php';
$admin = sh_admin_require();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST'); http_response_code(405); exit('Method not allowed.');
}
$submitted = $_POST['csrf_token'] ?? null;
if (!is_string($submitted) || !hash_equals(sh_admin_token(), $submitted)) {
    http_response_code(403); exit('Security token expired. Refresh the admin page.');
}
function sh_variant_text(string $key): string {
    return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
}
function sh_variant_length(string $value): int {
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}
function sh_variant_back(int $productId, string $notice): void {
    header('Location: products.php?edit=' . $productId . '&notice=' . rawurlencode($notice) . '#inventory', true, 303);
    exit;
}
$productRaw = sh_variant_text('product_id');
$productId = filter_var($productRaw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if ($productId === false || $productId === null) {
    http_response_code(400); exit('Invalid product ID.');
}
$productId = (int)$productId;
$variantRaw = sh_variant_text('variant_id');
$variantId = filter_var($variantRaw,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
$sku = sh_variant_text('sku');
$size = sh_variant_text('size');
$color = sh_variant_text('color');
$stockRaw = sh_variant_text('stock_quantity');
$stock = filter_var($stockRaw,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>1000000]]);
$isActive = sh_variant_text('is_active');
if (
    $variantId === false || $variantId === null ||
    $stock === false || $stock === null ||
    preg_match('/^[A-Za-z0-9._-]{2,70}$/',$sku)!==1 ||
    sh_variant_length($size)<1 || sh_variant_length($size)>30 ||
    sh_variant_length($color)<1 || sh_variant_length($color)>50 ||
    !in_array($isActive,['0','1'],true)
) sh_variant_back($productId,'invalid');
$variantId = (int)$variantId;

$pdo = stylehub_db();
try {
    $pdo->beginTransaction();
    $parent = $pdo->prepare('SELECT product_id FROM products WHERE product_id=:id FOR UPDATE');
    $parent->execute(['id'=>$productId]);
    if (!$parent->fetchColumn()) {
        $pdo->rollBack(); sh_variant_back($productId,'missing');
    }
    if ($variantId === 0) {
        $save = $pdo->prepare(
            'INSERT INTO product_variants (product_id,sku,size,color,stock_quantity,is_active)
             VALUES (:product,:sku,:size,:color,:stock,:active)'
        );
        $save->execute([
            'product'=>$productId,'sku'=>$sku,'size'=>$size,'color'=>$color,
            'stock'=>(int)$stock,'active'=>(int)$isActive,
        ]);
        $savedVariant = (int)$pdo->lastInsertId();
        $notice = 'variant_created';
    } else {
        $old = $pdo->prepare(
            'SELECT variant_id FROM product_variants WHERE variant_id=:id AND product_id=:product FOR UPDATE'
        );
        $old->execute(['id'=>$variantId,'product'=>$productId]);
        if (!$old->fetchColumn()) {
            $pdo->rollBack(); sh_variant_back($productId,'missing');
        }
        $save = $pdo->prepare(
            'UPDATE product_variants SET sku=:sku,size=:size,color=:color,
             stock_quantity=:stock,is_active=:active
             WHERE variant_id=:id AND product_id=:product'
        );
        $save->execute([
            'sku'=>$sku,'size'=>$size,'color'=>$color,'stock'=>(int)$stock,
            'active'=>(int)$isActive,'id'=>$variantId,'product'=>$productId,
        ]);
        $savedVariant = $variantId;
        $notice = 'variant_saved';
    }
    $log = $pdo->prepare(
        'INSERT INTO admin_activity_logs
         (admin_user_id,action_name,entity_type,entity_id,description)
         VALUES (:admin,:action,:type,:id,:description)'
    );
    $log->execute([
        'admin'=>(int)$admin['user_id'],
        'action'=>$notice,
        'type'=>'product_variant',
        'id'=>$savedVariant,
        'description'=>'Product #' . $productId . ' · ' . $sku . ' · ' . $size . ' / ' . $color . ' · available stock=' . $stock . ' · active=' . $isActive,
    ]);
    $pdo->commit();
    sh_variant_back($productId,$notice);
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($exception->getCode()==='23000') sh_variant_back($productId,'duplicate');
    error_log('[StyleHub Admin Variant Save] ' . $exception->getMessage());
    sh_variant_back($productId,'error');
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[StyleHub Admin Variant Save] ' . $exception->getMessage());
    sh_variant_back($productId,'error');
}
