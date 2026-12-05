<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
$admin = sh_admin_require();
$pdo = stylehub_db();
$csrfToken = sh_admin_token();

$statuses = ['pending', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled'];
$transitions = [
    'pending' => ['confirmed', 'cancelled'],
    'confirmed' => ['processing', 'cancelled'],
    'processing' => ['shipped', 'cancelled'],
    'shipped' => ['delivered'],
    'delivered' => [],
    'cancelled' => [],
];

$filter = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : 'all';
if ($filter !== 'all' && !in_array($filter, $statuses, true)) {
    $filter = 'all';
}
$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$search = substr($search, 0, 100);
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$page = $page === false ? 1 : min($page, 100000);
$viewId = filter_var($_GET['view'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$viewId = $viewId === false ? null : $viewId;
$notice = isset($_GET['notice']) && is_string($_GET['notice']) ? $_GET['notice'] : '';
$messages = [
    'updated' => 'Order status updated successfully.',
    'invalid_transition' => 'This status change is not allowed. Refresh to see the latest status.',
    'paid_cancellation' => 'A paid order cannot be cancelled automatically. Resolve payment/refund first.',
    'not_found' => 'Order not found.',
    'error' => 'Unable to update the order. Check the server error log.',
];

$where = [];
$params = [];
if ($filter !== 'all') {
    $where[] = 'order_status = :status';
    $params['status'] = $filter;
}
if ($search !== '') {
    $where[] = '(order_number LIKE :q1 OR customer_email LIKE :q2 OR recipient_name LIKE :q3)';
    $pattern = '%' . $search . '%';
    $params['q1'] = $pattern;
    $params['q2'] = $pattern;
    $params['q3'] = $pattern;
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

try {
    $summary = array_fill_keys($statuses, 0);
    $summaryQuery = $pdo->query('SELECT order_status, COUNT(*) AS count FROM orders GROUP BY order_status');
    foreach ($summaryQuery->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $summary[(string) $row['order_status']] = (int) $row['count'];
    }
    $allCount = array_sum($summary);

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM orders' . $whereSql);
    $countStmt->execute($params);
    $count = (int) $countStmt->fetchColumn();
    $perPage = 20;
    $maxPage = max(1, (int) ceil($count / $perPage));
    $page = min($page, $maxPage);
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare(
        'SELECT order_id, order_number, recipient_name, customer_email,
                total_amount, payment_status, order_status, created_at
         FROM orders' . $whereSql .
        ' ORDER BY created_at DESC, order_id DESC LIMIT :limit OFFSET :offset'
    );
    foreach ($params as $name => $value) {
        $stmt->bindValue(':' . $name, $value, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $selected = null;
    $selectedItems = [];
    if ($viewId !== null) {
        $detail = $pdo->prepare('SELECT * FROM orders WHERE order_id = :id LIMIT 1');
        $detail->execute(['id' => $viewId]);
        $selected = $detail->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($selected) {
            $items = $pdo->prepare('SELECT product_name, sku, selected_size, selected_color,
                    quantity, unit_price, line_total
                FROM order_items WHERE order_id = :id ORDER BY order_item_id');
            $items->execute(['id' => $viewId]);
            $selectedItems = $items->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (Throwable $exception) {
    error_log('[StyleHub Admin Orders] ' . $exception->getMessage());
    http_response_code(503);
    exit('Admin orders are temporarily unavailable.');
}

function sh_admin_date(string $value): string
{
    $time = strtotime($value);
    return $time === false ? '—' : date('d M Y · H:i', $time);
}
function sh_admin_money($value): string
{
    return 'LKR ' . number_format((float) $value, 2);
}
function sh_admin_url(array $updates): string
{
    $query = array_merge($_GET, $updates);
    unset($query['notice']);
    return 'orders.php?' . http_build_query($query);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Manage Orders | StyleHub Admin</title>
  <link rel="stylesheet" href="orders.css">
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
      <a href="orders.php" aria-current="page">Orders</a>
      <a href="products.php">Products</a>
      <a href="messages.php">Messages</a>
      <a href="gallery.php">Gallery</a>
      <a href="../index.html">View Store</a>
      <form action="logout.php" method="post">
        <input type="hidden" name="csrf_token" value="<?= sh_admin_h($_SESSION['stylehub_admin_logout_csrf'] ?? '') ?>">
        <button type="submit" class="sh-btn sh-btn-outline">Logout</button>
      </form>
    </nav>
  </header>

  <main class="sh-shell">
    <div class="sh-pageheading">
      <div>
        <p class="sh-eyebrow">STORE MANAGEMENT</p>
        <h1>Customer Orders</h1>
        <p class="sh-subtitle">Review orders, inspect products and update fulfilment status.</p>
      </div>
      <div class="sh-adminid">Signed in as <strong><?= sh_admin_h($admin['full_name']) ?></strong></div>
    </div>

    <?php if (isset($messages[$notice])): ?>
      <div class="sh-alert <?= $notice === 'updated' ? 'sh-alert-success' : 'sh-alert-error' ?>" role="status">
        <?= sh_admin_h($messages[$notice]) ?>
      </div>
    <?php endif; ?>

    <section class="sh-metrics" aria-label="Order summary">
      <a class="sh-metric" href="orders.php"><span>All Orders</span><strong><?= $allCount ?></strong></a>
      <a class="sh-metric" href="orders.php?status=pending"><span>Pending</span><strong><?= $summary['pending'] ?></strong></a>
      <a class="sh-metric" href="orders.php?status=confirmed"><span>Confirmed</span><strong><?= $summary['confirmed'] ?></strong></a>
      <a class="sh-metric" href="orders.php?status=processing"><span>Processing</span><strong><?= $summary['processing'] ?></strong></a>
      <a class="sh-metric" href="orders.php?status=shipped"><span>Shipped</span><strong><?= $summary['shipped'] ?></strong></a>
      <a class="sh-metric" href="orders.php?status=delivered"><span>Delivered</span><strong><?= $summary['delivered'] ?></strong></a>
    </section>

    <section class="sh-panel" aria-labelledby="orders-title">
      <div class="sh-panel-head">
        <div><p class="sh-eyebrow">ORDERS</p><h2 id="orders-title">Order List</h2></div>
        <span class="sh-result-count"><?= $count ?> matching order<?= $count === 1 ? '' : 's' ?></span>
      </div>
      <form class="sh-filters" action="orders.php" method="get">
        <label for="filter-status">Status</label>
        <select name="status" id="filter-status">
          <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>All statuses</option>
          <?php foreach ($statuses as $status): ?>
            <option value="<?= sh_admin_h($status) ?>" <?= $filter === $status ? 'selected' : '' ?>><?= sh_admin_h(ucfirst($status)) ?></option>
          <?php endforeach; ?>
        </select>
        <label for="filter-search">Search</label>
        <input id="filter-search" name="q" type="search" value="<?= sh_admin_h($search) ?>" placeholder="Order number, name or email">
        <button class="sh-btn sh-btn-primary" type="submit">Apply Filters</button>
        <a class="sh-textlink" href="orders.php">Clear</a>
      </form>
      <div class="sh-table-scroll">
        <table class="sh-table">
          <thead><tr><th>Order</th><th>Customer</th><th>Date</th><th>Total</th><th>Payment</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php if (!$orders): ?>
              <tr><td colspan="7" class="sh-empty">No orders found.</td></tr>
            <?php else: ?>
              <?php foreach ($orders as $order): ?>
                <tr>
                  <td><strong>#<?= (int) $order['order_id'] ?></strong><small title="<?= sh_admin_h($order['order_number']) ?>">SH-<?= sh_admin_h(substr((string) $order['order_number'], -6)) ?></small></td>
                  <td><strong><?= sh_admin_h($order['recipient_name']) ?></strong><small><?= sh_admin_h($order['customer_email']) ?></small></td>
                  <td><?= sh_admin_h(sh_admin_date((string) $order['created_at'])) ?></td>
                  <td class="sh-nowrap"><?= sh_admin_h(sh_admin_money($order['total_amount'])) ?></td>
                  <td><?= sh_admin_h(ucfirst((string) $order['payment_status'])) ?></td>
                  <td><span class="sh-status sh-status-<?= sh_admin_h($order['order_status']) ?>"><?= sh_admin_h(ucfirst((string) $order['order_status'])) ?></span></td>
                  <td><a class="sh-btn sh-btn-outline sh-btn-sm" href="<?= sh_admin_h(sh_admin_url(['view' => (int) $order['order_id']])) ?>#order-details">View</a></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
      <div class="sh-pagination">
        <span>Page <?= $page ?> of <?= $maxPage ?></span>
        <div>
          <?php if ($page > 1): ?><a class="sh-btn sh-btn-outline sh-btn-sm" href="<?= sh_admin_h(sh_admin_url(['page' => $page - 1, 'view' => null])) ?>">Previous</a><?php endif; ?>
          <?php if ($page < $maxPage): ?><a class="sh-btn sh-btn-outline sh-btn-sm" href="<?= sh_admin_h(sh_admin_url(['page' => $page + 1, 'view' => null])) ?>">Next</a><?php endif; ?>
        </div>
      </div>
    </section>

    <?php if ($viewId !== null): ?>
    <section class="sh-panel" id="order-details" aria-labelledby="details-heading">
      <?php if ($selected === null): ?>
        <h2 id="details-heading">Order not found</h2>
      <?php else: ?>
        <div class="sh-panel-head">
          <div><p class="sh-eyebrow">ORDER #<?= (int) $selected['order_id'] ?></p><h2 id="details-heading">Order Details</h2></div>
          <a class="sh-textlink" href="orders.php">Close details ×</a>
        </div>
        <p class="sh-full-number"><strong>Order reference:</strong> <code><?= sh_admin_h($selected['order_number']) ?></code></p>
        <div class="sh-detailgrid">
          <div><span>Customer</span><strong><?= sh_admin_h($selected['recipient_name']) ?></strong></div>
          <div><span>Email</span><strong><?= sh_admin_h($selected['customer_email']) ?></strong></div>
          <div><span>Phone</span><strong><?= sh_admin_h($selected['phone']) ?></strong></div>
          <div><span>Placed</span><strong><?= sh_admin_h(sh_admin_date((string) $selected['created_at'])) ?></strong></div>
          <div><span>Delivery address</span><strong><?= sh_admin_h($selected['address_line1']) ?><?= $selected['address_line2'] ? ', ' . sh_admin_h($selected['address_line2']) : '' ?>, <?= sh_admin_h($selected['city']) ?><?= $selected['district'] ? ', ' . sh_admin_h($selected['district']) : '' ?><?= $selected['postal_code'] ? ', ' . sh_admin_h($selected['postal_code']) : '' ?></strong></div>
          <div><span>Payment method / status</span><strong><?= sh_admin_h($selected['payment_method'] ?: 'Not specified') ?> / <?= sh_admin_h($selected['payment_status']) ?></strong></div>
          <div><span>Order status</span><strong><?= sh_admin_h(ucfirst($selected['order_status'])) ?></strong></div>
          <div><span>Order total</span><strong><?= sh_admin_h(sh_admin_money($selected['total_amount'])) ?></strong></div>
        </div>
        <?php if ($selected['customer_notes']): ?>
          <div class="sh-notes"><strong>Customer notes</strong><p><?= nl2br(sh_admin_h($selected['customer_notes'])) ?></p></div>
        <?php endif; ?>
        <h3>Ordered Items</h3>
        <div class="sh-table-scroll">
          <table class="sh-table">
            <thead><tr><th>Product</th><th>Size / Colour</th><th>Qty</th><th>Unit price</th><th>Line total</th></tr></thead>
            <tbody>
              <?php foreach ($selectedItems as $item): ?>
                <tr>
                  <td><strong><?= sh_admin_h($item['product_name']) ?></strong><small>SKU: <?= sh_admin_h($item['sku']) ?></small></td>
                  <td><?= sh_admin_h($item['selected_size']) ?> / <?= sh_admin_h($item['selected_color']) ?></td>
                  <td><?= (int) $item['quantity'] ?></td>
                  <td><?= sh_admin_h(sh_admin_money($item['unit_price'])) ?></td>
                  <td><?= sh_admin_h(sh_admin_money($item['line_total'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="sh-updatebox">
          <div>
            <h3>Update Order Status</h3>
            <p class="sh-subtitle">Changes are logged. Cancelling an unpaid order restores its reserved stock. Paid orders need manual refund review.</p>
          </div>
          <?php $options = $transitions[(string) $selected['order_status']] ?? []; ?>
          <?php if ($options): ?>
            <form action="update-order.php" method="post" class="sh-updateform">
              <input type="hidden" name="csrf_token" value="<?= sh_admin_h($csrfToken) ?>">
              <input type="hidden" name="order_id" value="<?= (int) $selected['order_id'] ?>">
              <label for="new-status">Next status</label>
              <select id="new-status" name="new_status" required>
                <?php foreach ($options as $next): ?>
                  <?php if ($next === 'cancelled' && $selected['payment_status'] !== 'unpaid') continue; ?>
                  <option value="<?= sh_admin_h($next) ?>"><?= sh_admin_h(ucfirst($next)) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="sh-btn sh-btn-primary">Save Status</button>
            </form>
          <?php else: ?>
            <p class="sh-alert">This order is final. No further status changes are allowed.</p>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </main>
  <footer class="sh-footer">StyleHub · Admin management · Local assignment environment</footer>
    <script src="../stylehub-final-ui.js?v=32" defer></script>
</body>
</html>
