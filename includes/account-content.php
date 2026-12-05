<?php
/**
 * StyleHub Step 22 account content partial.
 * Include ONLY from a protected account.php, after account-data.php.
 */
if (
    !isset($accountProfile, $accountOrders, $accountOrderError)
    || !function_exists('stylehub_account_e')
) {
    http_response_code(403);
    exit('Forbidden.');
}

$fullName = (string) $accountProfile['full_name'];
$email = (string) $accountProfile['email'];
$phone = trim((string) ($accountProfile['phone'] ?? ''));
$firstName = explode(' ', trim($fullName))[0] ?: $fullName;
$joinedDate = stylehub_account_date((string) $accountProfile['created_at']);
?>
<section class="sh-account" aria-labelledby="sh-account-title">
    <div class="sh-account__heading">
        <p class="sh-account__eyebrow">YOUR STYLEHUB ACCOUNT</p>
        <h1 id="sh-account-title">Welcome, <?= stylehub_account_e($firstName) ?>.</h1>
        <p>Manage your profile and view your shopping history.</p>
    </div>

    <div class="sh-account__layout">
        <section class="sh-account__card" aria-labelledby="sh-profile-title">
            <p class="sh-account__eyebrow">CUSTOMER PROFILE</p>
            <h2 id="sh-profile-title">My Details</h2>

            <dl class="sh-account__details">
                <div>
                    <dt>Full Name</dt>
                    <dd><?= stylehub_account_e($fullName) ?></dd>
                </div>
                <div>
                    <dt>Email Address</dt>
                    <dd><?= stylehub_account_e($email) ?></dd>
                </div>
                <div>
                    <dt>Phone Number</dt>
                    <dd><?= $phone === '' ? 'Not provided' : stylehub_account_e($phone) ?></dd>
                </div>
                <div>
                    <dt>Member Since</dt>
                    <dd><?= stylehub_account_e($joinedDate) ?></dd>
                </div>
            </dl>

            <form method="post" action="auth/logout.php" class="sh-account__logout">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= stylehub_account_e((string) ($_SESSION['stylehub_logout_csrf'] ?? '')) ?>"
                >
                <button type="submit" class="sh-account__button sh-account__button--outline">
                    Sign Out
                </button>
            </form>
        </section>

        <section class="sh-account__card sh-account__orders" aria-labelledby="sh-orders-title">
            <p class="sh-account__eyebrow">SHOPPING HISTORY</p>
            <h2 id="sh-orders-title">My Orders</h2>

            <?php if ($accountOrderError): ?>
                <p role="status">Order history is temporarily unavailable. Please try again later.</p>
            <?php elseif ($accountOrders === []): ?>
                <div class="sh-account__empty">
                    <p>No orders yet.</p>
                    <p>Your orders will appear here after the secure checkout backend is connected.</p>
                    <a href="products.html" class="sh-account__button">Browse Products</a>
                </div>
            <?php else: ?>
                <div class="sh-account__table-wrap">
                    <table class="sh-account__table">
                        <thead>
                            <tr>
                                <th scope="col">Order</th>
                                <th scope="col">Date</th>
                                <th scope="col">Status</th>
                                <th scope="col">Payment</th>
                                <th scope="col">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($accountOrders as $order): ?>
                                <tr>
                                    <td><?= stylehub_account_e((string) $order['order_number']) ?></td>
                                    <td><?= stylehub_account_e(stylehub_account_date((string) $order['created_at'])) ?></td>
                                    <td><?= stylehub_account_e(ucfirst((string) $order['order_status'])) ?></td>
                                    <td><?= stylehub_account_e(ucfirst((string) $order['payment_status'])) ?></td>
                                    <td>LKR <?= number_format((float) $order['total_amount'], 2) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</section>
