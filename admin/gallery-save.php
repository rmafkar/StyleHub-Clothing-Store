<?php
declare(strict_types=1);

/** Step 31: admin-only gallery create, update and activate/deactivate. */
require_once __DIR__ . '/_auth.php';
$admin = sh_admin_require();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method not allowed.');
}
$submittedToken = $_POST['csrf_token'] ?? null;
if (!is_string($submittedToken) || !hash_equals(sh_admin_token(), $submittedToken)) {
    http_response_code(403);
    exit('Security token invalid. No changes were saved.');
}

function sh_gallery_back(string $notice, int $id = 0): void
{
    $url = 'gallery.php?notice=' . rawurlencode($notice);
    if ($id > 0) $url .= '&edit=' . $id;
    header('Location: ' . $url . '#gallery-editor', true, 303);
    exit;
}
function sh_gallery_post(string $name): string
{
    return isset($_POST[$name]) && is_string($_POST[$name]) ? trim($_POST[$name]) : '';
}
function sh_gallery_len(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

$id = filter_var($_POST['gallery_id'] ?? '0', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 0]
]);
if ($id === false || $id === null) sh_gallery_back('invalid');
$id = (int) $id;
$action = sh_gallery_post('action');
$pdo = stylehub_db();

// A small, separate form can toggle visibility without changing any other fields.
if ($action === 'toggle') {
    $newStatus = sh_gallery_post('is_active');
    if ($id < 1 || !in_array($newStatus, ['0', '1'], true)) sh_gallery_back('invalid');
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT is_active FROM gallery_images WHERE gallery_id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $previous = $stmt->fetchColumn();
        if ($previous === false) {
            $pdo->rollBack();
            sh_gallery_back('missing');
        }
        $update = $pdo->prepare('UPDATE gallery_images SET is_active = :active WHERE gallery_id = :id');
        $update->execute(['active' => (int) $newStatus, 'id' => $id]);
        $log = $pdo->prepare(
            'INSERT INTO admin_activity_logs
             (admin_user_id, action_name, entity_type, entity_id, description)
             VALUES (:uid, :action, :type, :id, :description)'
        );
        $log->execute([
            'uid' => (int) $admin['user_id'],
            'action' => 'gallery_visibility',
            'type' => 'gallery_images',
            'id' => $id,
            'description' => 'Gallery item #' . $id . ' visibility changed to ' . ($newStatus === '1' ? 'active' : 'inactive'),
        ]);
        $pdo->commit();
        sh_gallery_back('visibility_saved');
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[StyleHub Gallery Toggle] ' . $exception->getMessage());
        sh_gallery_back('error');
    }
}
if ($action !== 'save') sh_gallery_back('invalid');

$title = sh_gallery_post('title');
$description = sh_gallery_post('description');
$altText = sh_gallery_post('alt_text');
$category = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1]
]);
$order = filter_var($_POST['sort_order'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 0, 'max_range' => 9999]
]);
$active = sh_gallery_post('is_active');

if (
    sh_gallery_len($title) < 2 || sh_gallery_len($title) > 150
    || sh_gallery_len($description) > 255
    || sh_gallery_len($altText) < 2 || sh_gallery_len($altText) > 255
    || $category === false || $category === null
    || $order === false || $order === null
    || !in_array($active, ['0', '1'], true)
) {
    sh_gallery_back('invalid', $id);
}

// Validate the image fully BEFORE moving it into the public uploads directory.
$upload = $_FILES['gallery_image'] ?? null;
$hasUpload = is_array($upload)
    && isset($upload['error'])
    && (int) $upload['error'] !== UPLOAD_ERR_NO_FILE;
$uploadData = null;
if ($hasUpload) {
    if ((int) $upload['error'] !== UPLOAD_ERR_OK) sh_gallery_back('upload_failed', $id);
    if (!isset($upload['tmp_name'], $upload['size'])
        || !is_string($upload['tmp_name'])
        || !is_uploaded_file($upload['tmp_name'])
        || (int) $upload['size'] <= 0
        || (int) $upload['size'] > 4 * 1024 * 1024) {
        sh_gallery_back('upload_invalid', $id);
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($upload['tmp_name']);
    $mimeMap = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!is_string($mime) || !isset($mimeMap[$mime])) sh_gallery_back('upload_invalid', $id);
    $size = @getimagesize($upload['tmp_name']);
    if ($size === false || ($size['mime'] ?? '') !== $mime
        || (int) $size[0] < 1 || (int) $size[1] < 1
        || (int) $size[0] > 6000 || (int) $size[1] > 6000
        || (int) $size[0] * (int) $size[1] > 24000000) {
        sh_gallery_back('upload_invalid', $id);
    }
    $uploadData = [
        'tmp' => $upload['tmp_name'],
        'ext' => $mimeMap[$mime],
    ];
} elseif ($id === 0) {
    sh_gallery_back('image_required');
}

$newAbsolutePath = null;
try {
    $pdo->beginTransaction();
    $cat = $pdo->prepare('SELECT category_id FROM categories WHERE category_id = :id AND is_active = 1');
    $cat->execute(['id' => (int) $category]);
    if ($cat->fetchColumn() === false) {
        $pdo->rollBack();
        sh_gallery_back('invalid', $id);
    }

    $previousPath = '';
    if ($id > 0) {
        $existing = $pdo->prepare('SELECT image_path FROM gallery_images WHERE gallery_id = :id FOR UPDATE');
        $existing->execute(['id' => $id]);
        $existingPath = $existing->fetchColumn();
        if ($existingPath === false) {
            $pdo->rollBack();
            sh_gallery_back('missing');
        }
        $previousPath = (string) $existingPath;
    }

    $imagePath = $previousPath;
    if ($uploadData !== null) {
        $uploadDirectory = dirname(__DIR__) . '/images/gallery/uploads';
        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
            throw new RuntimeException('Unable to create gallery upload directory.');
        }
        $newFilename = bin2hex(random_bytes(16)) . '.' . $uploadData['ext'];
        $newAbsolutePath = $uploadDirectory . DIRECTORY_SEPARATOR . $newFilename;
        if (!move_uploaded_file($uploadData['tmp'], $newAbsolutePath)) {
            throw new RuntimeException('Unable to save uploaded gallery image.');
        }
        $imagePath = 'images/gallery/uploads/' . $newFilename;
    }

    if ($id === 0) {
        $stmt = $pdo->prepare(
            'INSERT INTO gallery_images
             (category_id, title, description, image_path, alt_text, sort_order, is_active)
             VALUES (:category, :title, :description, :image, :alt, :ordering, :active)'
        );
        $stmt->execute([
            'category' => (int) $category,
            'title' => $title,
            'description' => $description === '' ? null : $description,
            'image' => $imagePath,
            'alt' => $altText,
            'ordering' => (int) $order,
            'active' => (int) $active,
        ]);
        $id = (int) $pdo->lastInsertId();
        $event = 'gallery_created';
    } else {
        $stmt = $pdo->prepare(
            'UPDATE gallery_images
             SET category_id = :category, title = :title, description = :description,
                 image_path = :image, alt_text = :alt, sort_order = :ordering, is_active = :active
             WHERE gallery_id = :id'
        );
        $stmt->execute([
            'category' => (int) $category,
            'title' => $title,
            'description' => $description === '' ? null : $description,
            'image' => $imagePath,
            'alt' => $altText,
            'ordering' => (int) $order,
            'active' => (int) $active,
            'id' => $id,
        ]);
        $event = 'gallery_updated';
    }
    $log = $pdo->prepare(
        'INSERT INTO admin_activity_logs
         (admin_user_id, action_name, entity_type, entity_id, description)
         VALUES (:uid, :event, :type, :id, :description)'
    );
    $log->execute([
        'uid' => (int) $admin['user_id'],
        'event' => $event,
        'type' => 'gallery_images',
        'id' => $id,
        'description' => ($event === 'gallery_created' ? 'Created' : 'Updated') . ' gallery image #' . $id . ': ' . $title,
    ]);
    $pdo->commit();
    sh_gallery_back($event, $id);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($newAbsolutePath !== null && is_file($newAbsolutePath)) @unlink($newAbsolutePath);
    error_log('[StyleHub Gallery Save] ' . $exception->getMessage());
    sh_gallery_back('error', $id);
}
