<?php
declare(strict_types=1);

/** StyleHub Step 25 — secure admin product catalogue and variant management. */
require_once __DIR__ . '/_auth.php';
$admin = sh_admin_require();
$pdo = stylehub_db();
$csrf = sh_admin_token();

$notices = [
    'product_created' => 'Product created. Add at least one size/colour stock variant below.',
    'product_saved' => 'Product details saved.',
    'variant_created' => 'Stock variant added.',
    'variant_saved' => 'Stock variant updated.',
    'duplicate' => 'That product slug, SKU or size/colour combination already exists.',
    'invalid' => 'One or more fields are invalid. Check lengths, format and required values.',
    'missing' => 'The selected product or variant was not found.',
    'error' => 'Unable to save the change. Check the Apache/PHP error log.',
];
$notice = is_string($_GET['notice'] ?? null) ? $_GET['notice'] : '';
$filter = is_string($_GET['status'] ?? null) ? $_GET['status'] : 'all';
if (!in_array($filter, ['all','active','inactive'], true)) { $filter = 'all'; }
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$search = substr($search, 0, 100);
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range'=>1]]);
$page = $page === false ? 1 : min($page, 100000);
$editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range'=>1]]);
$editId = $editId === false ? null : $editId;

try {
    $categories = $pdo->query(
        'SELECT category_id, name, is_active FROM categories ORDER BY name'
    )->fetchAll(PDO::FETCH_ASSOC);
    $summary = $pdo->query(
        'SELECT COUNT(*) AS all_count, COALESCE(SUM(is_active = 1),0) AS active_count,
                COALESCE(SUM(is_active = 0),0) AS inactive_count FROM products'
    )->fetch(PDO::FETCH_ASSOC);
    $lowStock = (int) $pdo->query(
        'SELECT COUNT(*) FROM product_variants v
         JOIN products p ON p.product_id=v.product_id
         WHERE v.is_active=1 AND p.is_active=1 AND v.stock_quantity <= 3'
    )->fetchColumn();

    $conditions = [];
    $params = [];
    if ($filter !== 'all') {
        $conditions[] = 'p.is_active = :active';
        $params['active'] = $filter === 'active' ? 1 : 0;
    }
    if ($search !== '') {
        $conditions[] = '(p.name LIKE :search_name OR p.slug LIKE :search_slug)';
        $params['search_name'] = '%' . $search . '%';
        $params['search_slug'] = '%' . $search . '%';
    }
    $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM products p' . $where);
    $countStmt->execute($params);
    $count = (int) $countStmt->fetchColumn();
    $perPage = 12;
    $maxPage = max(1, (int) ceil($count / $perPage));
    $page = min($page, $maxPage);
    $offset = ($page - 1) * $perPage;

    $listStmt = $pdo->prepare(
        'SELECT p.product_id, p.name, p.slug, p.price, p.image_path, p.is_active,
                c.name AS category_name,
                COALESCE(v.variant_count,0) AS variant_count,
                COALESCE(v.available_units,0) AS available_units
         FROM products p JOIN categories c ON c.category_id=p.category_id
         LEFT JOIN (
             SELECT product_id,
                    COUNT(*) AS variant_count,
                    SUM(CASE WHEN is_active=1 THEN stock_quantity ELSE 0 END) AS available_units
             FROM product_variants GROUP BY product_id
         ) v ON v.product_id=p.product_id' . $where .
        ' ORDER BY p.product_id DESC LIMIT :limit OFFSET :offset'
    );
    foreach ($params as $key=>$value) {
        $listStmt->bindValue(':' . $key, $value, $key==='active'?PDO::PARAM_INT:PDO::PARAM_STR);
    }
    $listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $listStmt->execute();
    $products = $listStmt->fetchAll(PDO::FETCH_ASSOC);

    $selected = null;
    $variants = [];
    if ($editId !== null) {
        $detail = $pdo->prepare('SELECT * FROM products WHERE product_id=:id LIMIT 1');
        $detail->execute(['id'=>$editId]);
        $selected = $detail->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($selected) {
            $variantStmt = $pdo->prepare(
                'SELECT variant_id, sku, size, color, stock_quantity, is_active
                 FROM product_variants WHERE product_id=:id ORDER BY size, color, variant_id'
            );
            $variantStmt->execute(['id'=>$editId]);
            $variants = $variantStmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (Throwable $exception) {
    error_log('[StyleHub Admin Products] ' . $exception->getMessage());
    http_response_code(503);
    exit('Product management is temporarily unavailable.');
}

function sh_product_url(array $overrides): string {
    $query = array_merge($_GET, $overrides);
    unset($query['notice']);
    foreach ($query as $key=>$val) { if ($val === null) unset($query[$key]); }
    return 'products.php' . ($query ? '?' . http_build_query($query) : '');
}
function sh_product_price($price): string {
    return 'LKR ' . number_format((float) $price, 2);
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Products &amp; Inventory | StyleHub Admin</title>
  <link rel="stylesheet" href="orders.css">
  <link rel="stylesheet" href="products.css">
    <link rel="stylesheet" href="../stylehub-final-ui.css?v=32">
</head>
<body>
<header class="sh-topbar">
  <a>
<span class="sh-admin-brand-content">

    <img
        src="../images/stylehub-logo-round.png"
        alt=""
        class="sh-admin-logo-img">

    <span class="sh-admin-brand-name">
        STYLE<span class="sh-admin-hub">HUB</span>
    </span>

</span>
</a>
  <nav class="sh-topnav" aria-label="Admin navigation">
    <a href="orders.php">Orders</a>
    <a href="products.php" aria-current="page">Products</a>
    <a href="messages.php">Messages</a>
    <a href="gallery.php">Gallery</a>
    <a href="../index.html" target="_blank" rel="noopener">View Store</a>
    <form action="logout.php" method="post">
      <input type="hidden" name="csrf_token" value="<?= sh_admin_h($_SESSION['stylehub_admin_logout_csrf'] ?? '') ?>">
      <button type="submit" class="sh-btn sh-btn-outline">Logout</button>
    </form>
  </nav>
</header>
<main class="sh-shell">
  <div class="sh-pageheading">
    <div>
      <p class="sh-eyebrow">CATALOGUE MANAGEMENT</p>
      <h1>Products &amp; Inventory</h1>
      <p class="sh-subtitle">Manage product details, prices, sizes, colours and available stock.</p>
    </div>
    <div class="sh-adminid">Signed in as <strong><?= sh_admin_h($admin['full_name']) ?></strong></div>
  </div>

  <?php if (isset($notices[$notice])): ?>
    <div class="sh-alert <?= in_array($notice,['product_created','product_saved','variant_created','variant_saved'],true)?'sh-alert-success':'sh-alert-error' ?>" role="status">
      <?= sh_admin_h($notices[$notice]) ?>
    </div>
  <?php endif; ?>

  <section class="sh-product-metrics" aria-label="Inventory summary">
    <a class="sh-metric" href="products.php"><span>Total Products</span><strong><?= (int)$summary['all_count'] ?></strong></a>
    <a class="sh-metric" href="products.php?status=active"><span>Active Products</span><strong><?= (int)$summary['active_count'] ?></strong></a>
    <a class="sh-metric" href="products.php?status=inactive"><span>Inactive Products</span><strong><?= (int)$summary['inactive_count'] ?></strong></a>
    <div class="sh-metric"><span>Low Stock Variants (≤3)</span><strong><?= $lowStock ?></strong></div>
  </section>

  <section class="sh-panel" aria-labelledby="catalogue-title">
    <div class="sh-panel-head">
      <div><p class="sh-eyebrow">PRODUCT CATALOGUE</p><h2 id="catalogue-title">All Products</h2></div>
      <a href="products.php#product-editor" class="sh-btn sh-btn-primary">+ Add Product</a>
    </div>
    <form class="sh-filters" action="products.php" method="get">
      <label for="search-products">Search</label>
      <input type="search" id="search-products" name="q" value="<?= sh_admin_h($search) ?>" placeholder="Name or slug">
      <label for="product-status">Status</label>
      <select id="product-status" name="status">
        <option value="all" <?= $filter==='all'?'selected':'' ?>>All</option>
        <option value="active" <?= $filter==='active'?'selected':'' ?>>Active</option>
        <option value="inactive" <?= $filter==='inactive'?'selected':'' ?>>Inactive</option>
      </select>
      <button class="sh-btn sh-btn-primary" type="submit">Apply</button>
      <a class="sh-textlink" href="products.php">Clear</a>
    </form>

    <div class="sh-table-scroll">
      <table class="sh-table sh-products-table">
        <thead><tr><th>Product</th><th>Category</th><th>Price</th><th>Variants</th><th>Available</th><th>Status</th><th>Manage</th></tr></thead>
        <tbody>
          <?php if (!$products): ?>
            <tr><td class="sh-empty" colspan="7">No products match your filter.</td></tr>
          <?php else: foreach ($products as $product): ?>
            <tr>
              <td><strong><?= sh_admin_h($product['name']) ?></strong><small><?= sh_admin_h($product['slug']) ?> · ID <?= (int)$product['product_id'] ?></small></td>
              <td><?= sh_admin_h($product['category_name']) ?></td>
              <td class="sh-nowrap"><?= sh_product_price($product['price']) ?></td>
              <td><?= (int)$product['variant_count'] ?></td>
              <td><?= (int)$product['available_units'] ?></td>
              <td><span class="sh-status <?= (int)$product['is_active']===1?'sh-status-delivered':'sh-status-cancelled' ?>"><?= (int)$product['is_active']===1?'Active':'Inactive' ?></span></td>
              <td><a class="sh-btn sh-btn-outline sh-btn-sm" href="<?= sh_admin_h(sh_product_url(['edit'=>(int)$product['product_id']])) ?>#product-editor">Edit</a></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <div class="sh-pagination">
      <span><?= $count ?> matching products · Page <?= $page ?> of <?= $maxPage ?></span>
      <div>
        <?php if ($page>1): ?><a class="sh-btn sh-btn-outline sh-btn-sm" href="<?= sh_admin_h(sh_product_url(['page'=>$page-1,'edit'=>null])) ?>">Previous</a><?php endif; ?>
        <?php if ($page<$maxPage): ?><a class="sh-btn sh-btn-outline sh-btn-sm" href="<?= sh_admin_h(sh_product_url(['page'=>$page+1,'edit'=>null])) ?>">Next</a><?php endif; ?>
      </div>
    </div>
  </section>

  <section class="sh-panel" id="product-editor" aria-labelledby="product-edit-title">
    <div class="sh-panel-head">
      <div>
        <p class="sh-eyebrow"><?= $selected?'EDIT PRODUCT':'NEW PRODUCT' ?></p>
        <h2 id="product-edit-title"><?= $selected?'Edit: '.sh_admin_h($selected['name']):'Add a Product' ?></h2>
      </div>
      <?php if ($selected): ?><a href="products.php#product-editor" class="sh-btn sh-btn-outline">+ Create New</a><?php endif; ?>
    </div>
    <?php if ($editId !== null && !$selected): ?>
      <div class="sh-alert sh-alert-error" role="alert">Product not found.</div>
    <?php endif; ?>
    <form class="sh-editform" method="post" action="product-save.php">
      <input type="hidden" name="csrf_token" value="<?= sh_admin_h($csrf) ?>">
      <input type="hidden" name="product_id" value="<?= $selected?(int)$selected['product_id']:0 ?>">
      <div class="sh-formgrid">
        <div class="sh-field"><label for="product-name">Product Name *</label><input required id="product-name" name="name" maxlength="160" value="<?= sh_admin_h($selected['name'] ?? '') ?>" placeholder="Example: Linen Overshirt"></div>
        <div class="sh-field"><label for="product-slug">URL Slug *</label><input required id="product-slug" name="slug" maxlength="180" pattern="[a-z0-9]+(-[a-z0-9]+)*" value="<?= sh_admin_h($selected['slug'] ?? '') ?>" placeholder="linen-overshirt"><small>Lowercase letters, numbers and hyphens only.</small></div>
        <div class="sh-field"><label for="product-category">Category *</label><select required id="product-category" name="category_id"><option value="">Select a category</option>
          <?php foreach ($categories as $category): ?>
          <option value="<?= (int)$category['category_id'] ?>" <?= $selected && (int)$selected['category_id']===(int)$category['category_id']?'selected':'' ?> <?= !$selected && !(int)$category['is_active']?'disabled':'' ?>><?= sh_admin_h($category['name']) ?><?= !(int)$category['is_active']?' (inactive)':'' ?></option>
          <?php endforeach; ?>
        </select></div>
        <div class="sh-field"><label for="product-price">Price (LKR) *</label><input id="product-price" name="price" required inputmode="decimal" maxlength="14" pattern="[0-9]{1,10}(\.[0-9]{1,2})?" value="<?= sh_admin_h($selected['price'] ?? '') ?>" placeholder="4500.00"></div>
        <div class="sh-field sh-field-wide"><label for="product-image">Main Image Path</label><input id="product-image" name="image_path" maxlength="255" value="<?= sh_admin_h($selected['image_path'] ?? '') ?>" placeholder="images/product-example.jpg"><small>Place the image file inside your existing StyleHub/images/ folder. No upload happens here.</small></div>
        <div class="sh-field sh-field-wide"><label for="product-description">Description</label><textarea id="product-description" name="description" rows="5" maxlength="10000" placeholder="Product details for shoppers"><?= sh_admin_h($selected['description'] ?? '') ?></textarea></div>
        <div class="sh-field"><label for="product-active">Product visibility</label><select id="product-active" name="is_active"><option value="1" <?= !$selected||(int)$selected['is_active']===1?'selected':'' ?>>Active</option><option value="0" <?= $selected && (int)$selected['is_active']===0?'selected':'' ?>>Inactive (hide from DB-powered catalogue)</option></select></div>
      </div>
      <div class="sh-formactions">
        <button class="sh-btn sh-btn-primary" type="submit"><?= $selected?'Save Product Changes':'Create Product' ?></button>
        <span>Deactivate instead of deleting. Historical orders retain product references.</span>
      </div>
    </form>
  </section>

  <?php if ($selected): ?>
    <section class="sh-panel" id="inventory" aria-labelledby="inventory-title">
      <div class="sh-panel-head"><div><p class="sh-eyebrow">PRODUCT ID <?= (int)$selected['product_id'] ?></p><h2 id="inventory-title">Sizes, Colours &amp; Stock</h2></div><span class="sh-result-count"><?= count($variants) ?> variants</span></div>
      <p class="sh-inventory-note">Available stock is the number of units you can still sell. Checkout reduces it automatically. Updating stock here sets the absolute available quantity; it does not add to the previous value.</p>
      <?php if ($variants): ?>
      <div class="sh-table-scroll"><table class="sh-table sh-variants-table"><thead><tr><th>SKU</th><th>Size</th><th>Colour</th><th>Available stock</th><th>Status</th><th>Save</th></tr></thead><tbody>
      <?php foreach ($variants as $variant): $fid = 'variant-'.(int)$variant['variant_id']; ?>
        <tr>
          <td><input form="<?= $fid ?>" name="sku" required maxlength="70" pattern="[A-Za-z0-9._-]{2,70}" value="<?= sh_admin_h($variant['sku']) ?>" aria-label="SKU"></td>
          <td><input form="<?= $fid ?>" name="size" required maxlength="30" value="<?= sh_admin_h($variant['size']) ?>" aria-label="Size"></td>
          <td><input form="<?= $fid ?>" name="color" required maxlength="50" value="<?= sh_admin_h($variant['color']) ?>" aria-label="Colour"></td>
          <td><input form="<?= $fid ?>" type="number" name="stock_quantity" min="0" max="1000000" required value="<?= (int)$variant['stock_quantity'] ?>" aria-label="Available stock"></td>
          <td><select form="<?= $fid ?>" name="is_active" aria-label="Variant status"><option value="1" <?= (int)$variant['is_active']===1?'selected':'' ?>>Active</option><option value="0" <?= (int)$variant['is_active']===0?'selected':'' ?>>Inactive</option></select></td>
          <td><form id="<?= $fid ?>" action="variant-save.php" method="post"><input type="hidden" name="csrf_token" value="<?= sh_admin_h($csrf) ?>"><input type="hidden" name="product_id" value="<?= (int)$selected['product_id'] ?>"><input type="hidden" name="variant_id" value="<?= (int)$variant['variant_id'] ?>"><button type="submit" class="sh-btn sh-btn-outline sh-btn-sm">Save</button></form></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
      <?php else: ?><div class="sh-alert">No variants yet. Add a size/colour below before allowing checkout.</div><?php endif; ?>
      <h3>Add a Stock Variant</h3>
      <form class="sh-variantnew" method="post" action="variant-save.php">
        <input type="hidden" name="csrf_token" value="<?= sh_admin_h($csrf) ?>">
        <input type="hidden" name="product_id" value="<?= (int)$selected['product_id'] ?>">
        <input type="hidden" name="variant_id" value="0">
        <div class="sh-field"><label for="new-sku">SKU *</label><input id="new-sku" name="sku" maxlength="70" pattern="[A-Za-z0-9._-]{2,70}" required placeholder="SH-LS-M"></div>
        <div class="sh-field"><label for="new-size">Size *</label><input id="new-size" name="size" maxlength="30" required placeholder="M or One Size"></div>
        <div class="sh-field"><label for="new-colour">Colour *</label><input id="new-colour" name="color" maxlength="50" required value="Standard"></div>
        <div class="sh-field"><label for="new-stock">Stock *</label><input id="new-stock" type="number" name="stock_quantity" min="0" max="1000000" value="0" required></div>
        <div class="sh-field"><label for="new-variant-status">Status</label><select id="new-variant-status" name="is_active"><option value="1">Active</option><option value="0">Inactive</option></select></div>
        <button type="submit" class="sh-btn sh-btn-primary">+ Add Variant</button>
      </form>
    </section>
  <?php endif; ?>

</main>
<footer class="sh-footer">StyleHub Admin · Local development · Product data is stored in MySQL</footer>
    <script src="../stylehub-final-ui.js?v=32" defer></script>
</body>
</html>
