<?php
declare(strict_types=1);

/** StyleHub Step 30: admin-only contact inbox. */
require_once __DIR__ . '/_auth.php';
$admin = sh_admin_require();
$pdo = stylehub_db();
$csrfToken = sh_admin_token();

$statuses = ['unread', 'read', 'replied', 'archived'];
$statusFilter = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : 'all';
if ($statusFilter !== 'all' && !in_array($statusFilter, $statuses, true)) {
    $statusFilter = 'all';
}
$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$search = substr($search, 0, 100);
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$page = $page === false ? 1 : min($page, 100000);
$view = filter_var($_GET['view'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$view = $view === false ? null : $view;
$notice = isset($_GET['notice']) && is_string($_GET['notice']) ? $_GET['notice'] : '';
$notices = [
    'updated' => 'Message status updated successfully.',
    'unchanged' => 'Message status was already set to that value.',
    'invalid' => 'Invalid message or status.',
    'not_found' => 'Message no longer exists.',
    'error' => 'Unable to update message status. See PHP error log.'
];

$conditions = [];
$params = [];
if ($statusFilter !== 'all') {
    $conditions[] = 'status = :status';
    $params['status'] = $statusFilter;
}
if ($search !== '') {
    $conditions[] = '(sender_name LIKE :name OR sender_email LIKE :email OR subject LIKE :subject)';
    $pattern = '%' . $search . '%';
    $params['name'] = $pattern;
    $params['email'] = $pattern;
    $params['subject'] = $pattern;
}
$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';

try {
    $summary = array_fill_keys($statuses, 0);
    $counts = $pdo->query('SELECT status, COUNT(*) AS total FROM contact_messages GROUP BY status');
    foreach ($counts->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $summary[(string) $row['status']] = (int) $row['total'];
    }
    $allCount = array_sum($summary);

    $count = $pdo->prepare('SELECT COUNT(*) FROM contact_messages' . $where);
    $count->execute($params);
    $matching = (int) $count->fetchColumn();
    $pageSize = 15;
    $maxPages = max(1, (int) ceil($matching / $pageSize));
    $page = min($page, $maxPages);
    $offset = ($page - 1) * $pageSize;

    $stmt = $pdo->prepare(
        'SELECT message_id, sender_name, sender_email, subject, status, created_at
         FROM contact_messages' . $where .
        ' ORDER BY created_at DESC, message_id DESC LIMIT :limit OFFSET :offset'
    );
    foreach ($params as $key => $value) {
        $stmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $pageSize, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $selected = null;
    if ($view !== null) {
        $detail = $pdo->prepare(
            'SELECT message_id, user_id, sender_name, sender_email, subject, message, status, created_at
             FROM contact_messages WHERE message_id = :id LIMIT 1'
        );
        $detail->execute(['id' => $view]);
        $selected = $detail->fetch(PDO::FETCH_ASSOC) ?: null;
    }
} catch (Throwable $exception) {
    error_log('[StyleHub Admin Messages] ' . $exception->getMessage());
    http_response_code(503);
    exit('Contact inbox is temporarily unavailable.');
}

function sh_msg_url(array $updates): string
{
    $params = array_merge($_GET, $updates);
    unset($params['notice']);
    foreach ($params as $key => $value) {
        if ($value === null || $value === '') unset($params[$key]);
    }
    return 'messages.php' . ($params ? '?' . http_build_query($params) : '');
}
function sh_msg_date(string $value): string
{
    $timestamp = strtotime($value);
    return $timestamp === false ? '—' : date('d M Y, H:i', $timestamp);
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Contact Messages | StyleHub Admin</title>
  <link rel="stylesheet" href="orders.css">
  <link rel="stylesheet" href="messages.css">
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
    <a href="messages.php" aria-current="page">Messages</a>
    <a href="gallery.php">Gallery</a>
    <a href="../index.html" target="_blank" rel="noopener">View Store</a>
    <form method="post" action="logout.php">
      <input type="hidden" name="csrf_token" value="<?= sh_admin_h($_SESSION['stylehub_admin_logout_csrf'] ?? '') ?>">
      <button type="submit" class="sh-btn sh-btn-outline">Logout</button>
    </form>
  </nav>
</header>

<main class="sh-shell sh-message-page">
  <div class="sh-pageheading">
    <div>
      <p class="sh-eyebrow">CUSTOMER COMMUNICATION</p>
      <h1>Contact Messages</h1>
      <p class="sh-subtitle">Read website enquiries and manage their status.</p>
    </div>
    <div class="sh-adminid">Signed in as <strong><?= sh_admin_h($admin['full_name']) ?></strong></div>
  </div>

  <?php if (isset($notices[$notice])): ?>
    <div class="sh-alert <?= $notice === 'updated' ? 'sh-alert-success' : ($notice === 'unchanged' ? 'sh-alert-success' : 'sh-alert-error') ?>" role="status">
      <?= sh_admin_h($notices[$notice]) ?>
    </div>
  <?php endif; ?>

  <section class="sh-metrics sh-message-metrics" aria-label="Message statistics">
    <a class="sh-metric" href="messages.php"><span>All Messages</span><strong><?= $allCount ?></strong></a>
    <?php foreach ($statuses as $status): ?>
      <a class="sh-metric" href="<?= sh_admin_h('messages.php?status=' . $status) ?>">
        <span><?= sh_admin_h(ucfirst($status)) ?></span>
        <strong><?= (int) $summary[$status] ?></strong>
      </a>
    <?php endforeach; ?>
  </section>

  <section class="sh-panel" aria-labelledby="messages-heading">
    <div class="sh-panel-head">
      <div><p class="sh-eyebrow">INBOX</p><h2 id="messages-heading">Message List</h2></div>
      <span class="sh-result-count"><?= $matching ?> matching message<?= $matching === 1 ? '' : 's' ?></span>
    </div>

    <form action="messages.php" method="get" class="sh-filters sh-message-filters">
      <label for="message-status-filter">Status</label>
      <select id="message-status-filter" name="status">
        <option value="all">All statuses</option>
        <?php foreach ($statuses as $status): ?>
          <option value="<?= sh_admin_h($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= sh_admin_h(ucfirst($status)) ?></option>
        <?php endforeach; ?>
      </select>
      <label for="message-search">Search</label>
      <input type="search" id="message-search" name="q" value="<?= sh_admin_h($search) ?>" placeholder="Name, email or subject">
      <button type="submit" class="sh-btn sh-btn-primary">Search</button>
      <a class="sh-message-reset" href="messages.php">Reset</a>
    </form>

    <?php if ($messages === []): ?>
      <div class="sh-message-empty">No contact messages match these filters yet.</div>
    <?php else: ?>
      <div class="sh-message-table-scroll">
        <table class="sh-message-table">
          <thead><tr><th scope="col">ID</th><th scope="col">Customer</th><th scope="col">Subject</th><th scope="col">Date</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead>
          <tbody>
          <?php foreach ($messages as $item): ?>
            <tr>
              <td>#<?= (int) $item['message_id'] ?></td>
              <td>
                <strong><?= sh_admin_h($item['sender_name']) ?></strong>
                <small><?= sh_admin_h($item['sender_email']) ?></small>
              </td>
              <td><?= sh_admin_h($item['subject']) ?></td>
              <td><?= sh_admin_h(sh_msg_date((string) $item['created_at'])) ?></td>
              <td><span class="sh-msg-status sh-msg-<?= sh_admin_h($item['status']) ?>"><?= sh_admin_h(ucfirst((string) $item['status'])) ?></span></td>
              <td><a class="sh-message-view" href="<?= sh_admin_h(sh_msg_url(['view' => (int) $item['message_id']])) ?>#message-detail">View</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <div class="sh-message-pagination">
      <span>Page <?= $page ?> of <?= $maxPages ?></span>
      <div>
        <?php if ($page > 1): ?><a href="<?= sh_admin_h(sh_msg_url(['page' => $page - 1, 'view' => null])) ?>">Previous</a><?php endif; ?>
        <?php if ($page < $maxPages): ?><a href="<?= sh_admin_h(sh_msg_url(['page' => $page + 1, 'view' => null])) ?>">Next</a><?php endif; ?>
      </div>
    </div>
  </section>

  <?php if ($selected): ?>
  <section class="sh-panel sh-message-detail" id="message-detail" aria-labelledby="selected-heading">
    <div class="sh-panel-head">
      <div><p class="sh-eyebrow">MESSAGE #<?= (int) $selected['message_id'] ?></p><h2 id="selected-heading"><?= sh_admin_h($selected['subject']) ?></h2></div>
      <a class="sh-message-close" href="<?= sh_admin_h(sh_msg_url(['view' => null])) ?>">Close</a>
    </div>
    <dl class="sh-message-meta">
      <div><dt>From</dt><dd><?= sh_admin_h($selected['sender_name']) ?></dd></div>
      <div><dt>Email</dt><dd><?= sh_admin_h($selected['sender_email']) ?></dd></div>
      <div><dt>Received</dt><dd><?= sh_admin_h(sh_msg_date((string) $selected['created_at'])) ?></dd></div>
      <div><dt>Linked User ID</dt><dd><?= $selected['user_id'] === null ? 'Guest' : (int) $selected['user_id'] ?></dd></div>
    </dl>
    <div class="sh-message-body"><?= nl2br(sh_admin_h($selected['message'])) ?></div>

    <form class="sh-message-update" action="update-message.php" method="post">
      <input type="hidden" name="csrf_token" value="<?= sh_admin_h($csrfToken) ?>">
      <input type="hidden" name="message_id" value="<?= (int) $selected['message_id'] ?>">
      <label for="new-message-status">Set status</label>
      <select id="new-message-status" name="status">
        <?php foreach ($statuses as $status): ?>
          <option value="<?= sh_admin_h($status) ?>" <?= $selected['status'] === $status ? 'selected' : '' ?>><?= sh_admin_h(ucfirst($status)) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="sh-btn sh-btn-primary">Save Status</button>
    </form>
    <p class="sh-message-hint"><strong>Note:</strong> Marking a message as “Replied” does not send an email. Reply to the customer separately and then update the status.</p>
  </section>
  <?php elseif ($view !== null): ?>
    <div class="sh-alert sh-alert-error" role="status">The selected message was not found.</div>
  <?php endif; ?>
</main>
    <script src="../stylehub-final-ui.js?v=32" defer></script>
</body>
</html>
