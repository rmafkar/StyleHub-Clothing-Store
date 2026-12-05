<?php
declare(strict_types=1);

/** Step 31: admin-only gallery content management. */
require_once __DIR__ . '/_auth.php';
$admin = sh_admin_require();
$pdo = stylehub_db();
$csrfToken = sh_admin_token();

$notices = [
    'gallery_created' => 'Gallery image uploaded and created successfully.',
    'gallery_updated' => 'Gallery image details saved.',
    'visibility_saved' => 'Gallery visibility updated.',
    'invalid' => 'Invalid details. Check the form values.',
    'missing' => 'That gallery image no longer exists.',
    'image_required' => 'Choose an image to create a new gallery item.',
    'upload_failed' => 'Image upload failed. Check the PHP upload size settings.',
    'upload_invalid' => 'Choose a valid JPG, PNG or WebP image (maximum 4 MB, 6000 px).',
    'error' => 'Unable to save changes. Check the Apache/PHP error log.',
];
$notice = is_string($_GET['notice'] ?? null) ? $_GET['notice'] : '';
$status = is_string($_GET['status'] ?? null) ? $_GET['status'] : 'all';
if (!in_array($status, ['all', 'active', 'inactive'], true)) $status = 'all';
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$search = substr($search, 0, 100);
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$page = $page === false ? 1 : min((int) $page, 100000);
$editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$editId = $editId === false ? null : $editId;

try {
    $categories = $pdo->query(
        'SELECT category_id, name, slug FROM categories WHERE is_active = 1 ORDER BY name'
    )->fetchAll(PDO::FETCH_ASSOC);
    $summary = $pdo->query(
        'SELECT COUNT(*) AS total, COALESCE(SUM(is_active = 1),0) AS active,
                COALESCE(SUM(is_active = 0),0) AS inactive FROM gallery_images'
    )->fetch(PDO::FETCH_ASSOC);
    $where = [];
    $params = [];
    if ($status !== 'all') {
        $where[] = 'g.is_active = :active';
        $params['active'] = $status === 'active' ? 1 : 0;
    }
    if ($search !== '') {
        $where[] = '(g.title LIKE :title OR g.alt_text LIKE :alt OR c.name LIKE :cat)';
        $like = '%' . $search . '%';
        $params['title'] = $like;
        $params['alt'] = $like;
        $params['cat'] = $like;
    }
    $sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $from = ' FROM gallery_images g INNER JOIN categories c ON c.category_id = g.category_id ';
    $countStmt = $pdo->prepare('SELECT COUNT(*)' . $from . $sqlWhere);
    $countStmt->execute($params);
    $matching = (int) $countStmt->fetchColumn();
    $perPage = 12;
    $pages = max(1, (int) ceil($matching / $perPage));
    $page = min($page, $pages);
    $offset = ($page - 1) * $perPage;

    $listStmt = $pdo->prepare(
        'SELECT g.gallery_id, g.title, g.alt_text, g.image_path, g.sort_order,
                g.is_active, c.name AS category_name '
        . $from . $sqlWhere .
        ' ORDER BY g.sort_order ASC, g.gallery_id DESC LIMIT :limit OFFSET :offset'
    );
    foreach ($params as $name => $value) {
        $listStmt->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $listStmt->execute();
    $items = $listStmt->fetchAll(PDO::FETCH_ASSOC);

    $editing = null;
    if ($editId !== null) {
        $editStmt = $pdo->prepare('SELECT * FROM gallery_images WHERE gallery_id = :id');
        $editStmt->execute(['id' => $editId]);
        $editing = $editStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
} catch (Throwable $exception) {
    error_log('[StyleHub Admin Gallery] ' . $exception->getMessage());
    http_response_code(503);
    exit('Gallery management is temporarily unavailable.');
}

function sh_gallery_image_src(string $path): string
{
    if (preg_match('~^images/[A-Za-z0-9_./-]+\.(?:jpe?g|png|webp)$~i', $path) !== 1
        || strpos($path, '..') !== false || strpos($path, '//') !== false) {
        return '';
    }
    return '../' . $path;
}
function sh_gallery_page_url(array $changes): string
{
    $query = array_merge($_GET, $changes);
    unset($query['notice']);
    foreach ($query as $key => $value) {
        if ($value === null || $value === '') unset($query[$key]);
    }
    return 'gallery.php' . ($query ? '?' . http_build_query($query) : '');
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Gallery Management | StyleHub Admin</title>
  <link rel="stylesheet" href="orders.css">
  <link rel="stylesheet" href="gallery.css">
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
    <a href="products.php">Products</a>
    <a href="messages.php">Messages</a>
    <a href="gallery.php" aria-current="page">Gallery</a>
    <a href="../index.html" target="_blank" rel="noopener">View Store</a>
    <form action="logout.php" method="post">
      <input type="hidden" name="csrf_token" value="<?= sh_admin_h($_SESSION['stylehub_admin_logout_csrf'] ?? '') ?>">
      <button type="submit" class="sh-btn sh-btn-outline">Logout</button>
    </form>
  </nav>
</header>

<main class="sh-shell sh-gal-page">
  <div class="sh-pageheading">
    <div>
      <p class="sh-eyebrow">CONTENT MANAGEMENT</p>
      <h1>Gallery Management</h1>
      <p class="sh-subtitle">Upload and curate the customer lookbook. Only active images appear on the website.</p>
    </div>
    <div class="sh-adminid">Signed in as <strong><?= sh_admin_h($admin['full_name']) ?></strong></div>
  </div>

  <?php if (isset($notices[$notice])): ?>
    <div class="sh-alert <?= in_array($notice, ['gallery_created', 'gallery_updated', 'visibility_saved'], true) ? 'sh-alert-success' : 'sh-alert-error' ?>" role="status">
      <?= sh_admin_h($notices[$notice]) ?>
    </div>
  <?php endif; ?>

  <div class="sh-gal-stats" aria-label="Gallery metrics">
    <div class="sh-gal-stat"><span>Total photos</span><strong><?= (int) $summary['total'] ?></strong></div>
    <div class="sh-gal-stat"><span>Active</span><strong><?= (int) $summary['active'] ?></strong></div>
    <div class="sh-gal-stat"><span>Inactive</span><strong><?= (int) $summary['inactive'] ?></strong></div>
    <a class="sh-btn sh-btn-primary" href="gallery.php#gallery-editor">+ Add Gallery Photo</a>
  </div>

  <section class="sh-panel" aria-labelledby="gallery-list-title">
    <div class="sh-panel-head">
      <div><p class="sh-eyebrow">LOOKBOOK</p><h2 id="gallery-list-title">Gallery Photos</h2></div>
      <span class="sh-result-count"><?= $matching ?> matching item<?= $matching === 1 ? '' : 's' ?></span>
    </div>
    <form class="sh-filters" method="get" action="gallery.php">
      <label for="sh-gal-search">Search</label>
      <input type="search" id="sh-gal-search" name="q" value="<?= sh_admin_h($search) ?>" placeholder="Title or category">
      <label for="sh-gal-filter">Visibility</label>
      <select id="sh-gal-filter" name="status">
        <option value="all">All</option>
        <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
        <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
      </select>
      <button class="sh-btn sh-btn-primary" type="submit">Filter</button>
      <a class="sh-btn sh-btn-outline" href="gallery.php">Reset</a>
    </form>

    <?php if ($items === []): ?>
      <p class="sh-gal-empty">No gallery photos found. Use the editor below to upload your first photo.</p>
    <?php else: ?>
      <div class="sh-gal-grid">
        <?php foreach ($items as $item): ?>
          <article class="sh-gal-card">
            <div class="sh-gal-photo">
              <?php $src = sh_gallery_image_src((string) $item['image_path']); ?>
              <?php if ($src !== ''): ?>
                <img src="<?= sh_admin_h($src) ?>" alt="<?= sh_admin_h($item['alt_text']) ?>" loading="lazy">
              <?php else: ?>
                <span class="sh-gal-no-photo">Invalid image path</span>
              <?php endif; ?>
            </div>
            <div class="sh-gal-card-content">
              <div class="sh-gal-meta"><span><?= sh_admin_h($item['category_name']) ?></span><span>Sort: <?= (int) $item['sort_order'] ?></span></div>
              <h3><?= sh_admin_h($item['title']) ?></h3>
              <span class="sh-gal-badge <?= (int) $item['is_active'] === 1 ? 'sh-gal-active' : 'sh-gal-inactive' ?>">
                <?= (int) $item['is_active'] === 1 ? 'Active' : 'Inactive' ?>
              </span>
              <div class="sh-gal-actions">
                <a class="sh-btn sh-btn-outline sh-btn-sm" href="<?= sh_admin_h(sh_gallery_page_url(['edit' => (int) $item['gallery_id']])) ?>#gallery-editor">Edit</a>
                <form action="gallery-save.php" method="post">
                  <input type="hidden" name="csrf_token" value="<?= sh_admin_h($csrfToken) ?>">
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="gallery_id" value="<?= (int) $item['gallery_id'] ?>">
                  <input type="hidden" name="is_active" value="<?= (int) $item['is_active'] === 1 ? '0' : '1' ?>">
                  <button class="sh-btn sh-btn-sm <?= (int) $item['is_active'] === 1 ? 'sh-gal-danger' : 'sh-btn-primary' ?>" type="submit">
                    <?= (int) $item['is_active'] === 1 ? 'Deactivate' : 'Activate' ?>
                  </button>
                </form>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <div class="sh-pagination">
      <span>Page <?= $page ?> of <?= $pages ?></span>
      <div>
        <?php if ($page > 1): ?><a href="<?= sh_admin_h(sh_gallery_page_url(['page' => $page - 1, 'edit' => null])) ?>">Previous</a><?php endif; ?>
        <?php if ($page < $pages): ?><a href="<?= sh_admin_h(sh_gallery_page_url(['page' => $page + 1, 'edit' => null])) ?>">Next</a><?php endif; ?>
      </div>
    </div>
  </section>

  <section class="sh-panel" id="gallery-editor" aria-labelledby="sh-gal-editor-title">
    <div class="sh-panel-head">
      <div>
        <p class="sh-eyebrow">IMAGE EDITOR</p>
        <h2 id="sh-gal-editor-title"><?= $editing ? 'Edit Gallery Photo' : 'Add Gallery Photo' ?></h2>
      </div>
      <?php if ($editing): ?><a class="sh-btn sh-btn-outline" href="gallery.php#gallery-editor">+ New Image</a><?php endif; ?>
    </div>
    <p class="sh-subtitle sh-gal-editor-note">JPG, PNG or WebP only. Max 4 MB. Recommended landscape or portrait image, up to 6000 px.</p>
    <form action="gallery-save.php" method="post" enctype="multipart/form-data" class="sh-gal-editor-form">
      <input type="hidden" name="csrf_token" value="<?= sh_admin_h($csrfToken) ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="gallery_id" value="<?= $editing ? (int) $editing['gallery_id'] : 0 ?>">
      <div class="sh-gal-field-row">
        <label>Photo title
          <input name="title" type="text" maxlength="150" required value="<?= sh_admin_h($editing['title'] ?? '') ?>" placeholder="Summer Linen Collection">
        </label>
        <label>Category
          <select name="category_id" required>
            <option value="">Select category</option>
            <?php foreach ($categories as $category): ?>
              <option value="<?= (int) $category['category_id'] ?>" <?= $editing && (int) $editing['category_id'] === (int) $category['category_id'] ? 'selected' : '' ?>>
                <?= sh_admin_h($category['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
      <label>Image alt text (accessibility)
        <input name="alt_text" type="text" maxlength="255" required value="<?= sh_admin_h($editing['alt_text'] ?? '') ?>" placeholder="Model in beige linen shirt outdoors">
      </label>
      <label>Short description (optional)
        <textarea name="description" maxlength="255" rows="3" placeholder="Describe the photo..." ><?= sh_admin_h($editing['description'] ?? '') ?></textarea>
      </label>
      <div class="sh-gal-field-row">
        <label>Sort order (0 first)
          <input name="sort_order" type="number" min="0" max="9999" value="<?= $editing ? (int) $editing['sort_order'] : 100 ?>" required>
        </label>
        <label>Visibility
          <select name="is_active">
            <option value="1" <?= !$editing || (int) $editing['is_active'] === 1 ? 'selected' : '' ?>>Active – visible on website</option>
            <option value="0" <?= $editing && (int) $editing['is_active'] === 0 ? 'selected' : '' ?>>Inactive – hidden</option>
          </select>
        </label>
      </div>
      <?php if ($editing): ?>
        <?php $currentImage = sh_gallery_image_src((string) $editing['image_path']); ?>
        <p class="sh-gal-current-image">Current image: <code><?= sh_admin_h($editing['image_path']) ?></code></p>
        <?php if ($currentImage !== ''): ?><img class="sh-gal-editor-preview" src="<?= sh_admin_h($currentImage) ?>" alt="Current gallery image" loading="lazy"><?php endif; ?>
      <?php endif; ?>
      <label><?= $editing ? 'Replace image (optional)' : 'Upload image (required)' ?>
        <input name="gallery_image" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" <?= $editing ? '' : 'required' ?>>
      </label>
      <div class="sh-gal-editor-actions">
        <button type="submit" class="sh-btn sh-btn-primary"><?= $editing ? 'Save Changes' : 'Upload & Create' ?></button>
        <a class="sh-btn sh-btn-outline" href="gallery.php">Cancel</a>
      </div>
    </form>
  </section>
</main>
<footer class="sh-footer">StyleHub Admin · Gallery content management</footer>
    <script src="../stylehub-final-ui.js?v=32" defer></script>
</body>
</html>
