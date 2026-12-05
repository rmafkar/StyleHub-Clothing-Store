<?php
require_once __DIR__ . '/includes/account-data.php';
?>



<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="description"
          content="Manage your StyleHub customer profile and view your shopping orders.">

    <meta name="robots" content="noindex, nofollow">

    <meta name="theme-color" content="#182A35">

    <title>My Account | StyleHub Clothing Store</title>

    <!-- Shared CSS -->
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="account-live.css">


    <!-- Shared JavaScript -->
    <script src="script.js" defer></script>
    <link rel="stylesheet" href="profile-live.css?v=28">
    <link rel="stylesheet" href="password-live.css?v=29">


    <link rel="stylesheet" href="stylehub-final-ui.css?v=32">
</head>

<body>

<script src="profile-handler.js?v=28" defer></script>
<script src="password-handler.js?v=29" defer></script>
    <!-- ==================================
         HEADER AND NAVIGATION
    =================================== -->

    <header class="site-header" id="site-header">

        <div class="header-container">

            <!-- Brand Logo -->
            <div class="site-logo">
                <img src="images/stylehub-logo-round.png"
                    alt="StyleHub Logo"
                    class="site-logo-icon">

                <span class="site-logo-text">
                    STYLE<span class="logo-hub">HUB</span>
                </span>
            </div>

            <!-- Mobile Menu Button -->
            <button
                type="button"
                class="mobile-menu-toggle"
                id="mobile-menu-toggle"
                aria-label="Open navigation menu"
                aria-controls="main-navigation"
                aria-expanded="false">

                <span></span>
                <span></span>
                <span></span>

            </button>

            <!-- Main Navigation -->
            <nav class="main-navigation"
                 id="main-navigation"
                 aria-label="Main Navigation">

                <ul class="navigation-list">

                    <li>
                        <a href="index.html"
                           class="nav-link">
                            Home
                        </a>
                    </li>

                    <li>
                        <a href="about.html"
                           class="nav-link">
                            About Us
                        </a>
                    </li>

                    <li>
                        <a href="products.html"
                           class="nav-link">
                            Products
                        </a>
                    </li>

                    <li>
                        <a href="cart.html"
                           class="nav-link">
                            Cart
                        </a>
                    </li>

                    <li>
                        <a href="gallery.html"
                           class="nav-link">
                            Gallery
                        </a>
                    </li>

                    <li>
                        <a href="contact.html"
                           class="nav-link">
                            Contact Us
                        </a>
                    </li>

                </ul>

            </nav>

            <!-- Header Actions -->
            <div class="header-actions">

                <a href="cart.html"
                   class="cart-link"
                   aria-label="View shopping cart">

                    <span class="cart-icon"
                          aria-hidden="true">
                        🛒
                    </span>

                    <span class="cart-count"
                          id="cart-count"
                          aria-label="Items in cart">
                        0
                    </span>

                </a>

                <!-- Public Navbar: Login Only -->
               

                

<!-- Customer Logout Button -->

<form
    action="auth/logout.php"
    method="post"
    class="header-logout-form"
>
    <input
        type="hidden"
        name="csrf_token"
        value="<?= htmlspecialchars(
            (string) (
                $_SESSION['stylehub_logout_csrf'] ?? ''
            ),
            ENT_QUOTES,
            'UTF-8'
        ) ?>"
    >

    <button
        type="submit"
        class="header-logout-button"
    >
        <span aria-hidden="true">↪</span>
        Logout
    </button>
</form>


            </div>

        </div>

    </header>



<?php
/*
 * STYLEHUB CUSTOMER ACCOUNT DASHBOARD
 *
 * Requires:
 * includes/account-data.php
 *
 * That file must be loaded at the very top
 * of account.php, before any HTML output.
 */

$accountFullName = trim(
    (string) $accountProfile['full_name']
);

$nameParts = preg_split(
    '/\s+/u',
    $accountFullName,
    2
) ?: [];

$accountFirstName = $nameParts[0] ?? 'Customer';
$accountLastName = $nameParts[1] ?? '';

$accountEmail = (string) $accountProfile['email'];

$accountPhone = (string) (
    $accountProfile['phone'] ?? ''
);

$accountMemberSince = stylehub_account_date(
    (string) $accountProfile['created_at']
);

/*
 * Get the actual total number of orders.
 *
 * The account-data.php file fetches only
 * the 20 most recent orders, so counting
 * that array would not always be accurate.
 */

$accountOrderCount = null;

if (!$accountOrderError) {
    try {
        $orderCountStatement = $pdo->prepare(
            'SELECT COUNT(*)
             FROM orders
             WHERE user_id = :user_id'
        );

        $orderCountStatement->execute([
            'user_id' => (int) $accountProfile['user_id']
        ]);

        $accountOrderCount = (int)
            $orderCountStatement->fetchColumn();

    } catch (PDOException $exception) {

        error_log(
            '[StyleHub Account Order Count] '
            . $exception->getMessage()
        );
    }
}
?>

<main id="main-content">

    <!-- ==================================
         CUSTOMER DASHBOARD
    =================================== -->

    <section class="customer-dashboard-section"
             id="customer-dashboard"
             aria-labelledby="dashboard-heading">

        <div class="section-container">

            <!-- Dashboard Welcome -->

            <div class="dashboard-welcome">

                <div class="dashboard-welcome-content">

                    <p class="section-label">
                        CUSTOMER DASHBOARD
                    </p>

                    <h2 id="dashboard-heading">

                        Welcome Back,

                        <span id="customer-display-name">
                            <?= stylehub_account_e(
                                $accountFirstName
                            ) ?>
                        </span>

                    </h2>

                    <p>
                        Manage your account details,
                        review orders and explore
                        your favourite collections.
                    </p>

                </div>

                <a href="products.html"
                   class="btn btn-primary">

                    Continue Shopping

                </a>

            </div>


            <!-- ==================================
                 DASHBOARD GRID
            =================================== -->

            <div class="dashboard-layout">

                <!-- ========================
                     DASHBOARD SIDEBAR
                ========================= -->

                <aside class="dashboard-sidebar"
                       aria-labelledby="account-menu-heading">

                    <div class="dashboard-sidebar-header">

                        <div class="customer-avatar"
                             aria-hidden="true">
                            SH
                        </div>

                        <div class="customer-sidebar-info">

                            <h3 id="customer-sidebar-name">
                                <?= stylehub_account_e(
                                    $accountFullName
                                ) ?>
                            </h3>

                            <p id="customer-sidebar-email">
                                <?= stylehub_account_e(
                                    $accountEmail
                                ) ?>
                            </p>

                        </div>

                    </div>


                    <!-- Dashboard Navigation -->

                    <nav class="dashboard-navigation"
                         aria-labelledby="account-menu-heading">

                        <h3 id="account-menu-heading"
                            class="visually-hidden">

                            Account Menu

                        </h3>

                        <ul class="dashboard-menu">

                            <li>
                                <a href="#account-overview"
                                   class="dashboard-menu-link active">

                                    Overview

                                </a>
                            </li>

                            <li>
                                <a href="#account-profile"
                                   class="dashboard-menu-link">

                                    My Profile

                                </a>
                            </li>

                            <li>
                                <a href="#account-orders"
                                   class="dashboard-menu-link">

                                    My Orders

                                </a>
                            </li>

                            <li>
                                <a href="#account-settings"
                                   class="dashboard-menu-link">

                                    Account Settings

                                </a>
                            </li>

                        </ul>

                    </nav>


                    <!-- ========================
                         SECURE CUSTOMER LOGOUT
                    ========================= -->

                    <form
                        action="auth/logout.php"
                        method="post"
                        class="dashboard-logout-form">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= stylehub_account_e(
                                (string) (
                                    $_SESSION[
                                        'stylehub_logout_csrf'
                                    ] ?? ''
                                )
                            ) ?>"
                        >

                        <button
                            type="submit"
                            id="account-logout-button"
                            class="dashboard-logout-button">

                            Logout

                        </button>

                    </form>

                </aside>


                <!-- ==================================
                     MAIN DASHBOARD CONTENT
                =================================== -->

                <div class="dashboard-main-content">

                    <!-- ====================
                         ACCOUNT OVERVIEW
                    ===================== -->

                    <section
                        class="dashboard-content-section"
                        id="account-overview"
                        aria-labelledby="overview-heading">

                        <div class="dashboard-section-heading">

                            <p class="section-label">
                                ACCOUNT SUMMARY
                            </p>

                            <h3 id="overview-heading">
                                Account Overview
                            </h3>

                            <p>
                                A quick overview of
                                your StyleHub account.
                            </p>

                        </div>


                        <!-- Overview Cards -->

                        <div class="dashboard-stats-grid">

                            <!-- Total Orders -->

                            <article class="dashboard-stat-card">

                                <p class="stat-label">
                                    Total Orders
                                </p>

                                <p class="stat-value"
                                   id="customer-total-orders">

                                    <?= $accountOrderCount === null
                                        ? '—'
                                        : $accountOrderCount ?>

                                </p>

                                <a href="#account-orders"
                                   class="stat-link">

                                    View Orders

                                </a>

                            </article>


                            <!-- Account Status -->

                            <article class="dashboard-stat-card">

                                <p class="stat-label">
                                    Account Status
                                </p>

                                <p class="stat-value"
                                   id="customer-account-status">

                                    Active

                                </p>

                                <a href="#account-settings"
                                   class="stat-link">

                                    Account Settings

                                </a>

                            </article>


                            <!-- Recent Order -->

                            <article class="dashboard-stat-card">

                                <p class="stat-label">
                                    Recent Order
                                </p>

                                <p class="stat-value"
                                   id="customer-recent-order">

                                    <?php if ($accountOrderError): ?>

                                        —

                                    <?php elseif ($accountOrders === []): ?>

                                        None yet

                                    <?php else: ?>

                                      
                                <?php
                                $fullOrderNumber = (string)
                                    $accountOrders[0]['order_number'];

                                
                                        $shortOrderNumber =
                                            strlen($fullOrderNumber) > 12
                                                ? 'SH-' . substr($fullOrderNumber, -6)
                                                : $fullOrderNumber;


                                echo stylehub_account_e($shortOrderNumber);
                                ?>


                                    <?php endif; ?>

                                </p>

                                <a href="#account-orders"
                                   class="stat-link">

                                    Order History

                                </a>

                            </article>

                        </div>


                        <!-- ========================
                             RECENT ORDER SUMMARY
                        ========================= -->

                        <div class="dashboard-recent-orders">

                            <div class="dashboard-section-title-row">

                                <h4>
                                    Recent Orders
                                </h4>

                                <a href="#account-orders">
                                    View All
                                </a>

                            </div>


                            <?php if ($accountOrderError): ?>

                                <p id="recent-orders-message"
                                   role="status">

                                    Order history is temporarily
                                    unavailable.

                                </p>

                            <?php elseif ($accountOrders === []): ?>

                                <p id="recent-orders-message">

                                    No orders yet.

                                </p>

                            <?php else: ?>

                                <p id="recent-orders-message"
                                   class="visually-hidden">

                                    Your most recent orders.

                                </p>

                                <div id="recent-orders-list"
                                     class="recent-orders-list">

                                    <?php foreach (
                                        array_slice(
                                            $accountOrders,
                                            0,
                                            3
                                        ) as $order
                                    ): ?>

                                        <div class="dashboard-stat-card">

                                            <strong>
                                                <?= stylehub_account_e(
                                                    (string)
                                                    $order['order_number']
                                                ) ?>
                                            </strong>

                                            <span>
                                                <?= stylehub_account_e(
                                                    stylehub_account_date(
                                                        (string)
                                                        $order['created_at']
                                                    )
                                                ) ?>
                                            </span>

                                            <span>
                                                <?= stylehub_account_e(
                                                    ucfirst(
                                                        (string)
                                                        $order['order_status']
                                                    )
                                                ) ?>
                                            </span>

                                            <span>
                                                LKR
                                                <?= number_format(
                                                    (float)
                                                    $order['total_amount'],
                                                    2
                                                ) ?>
                                            </span>

                                        </div>

                                    <?php endforeach; ?>

                                </div>

                            <?php endif; ?>

                        </div>

                    </section>


                    <!-- ====================
                         CUSTOMER PROFILE
                    ===================== -->

                    <section
                        class="dashboard-content-section"
                        id="account-profile"
                        aria-labelledby="profile-heading">

                        <div class="dashboard-section-heading">

                            <p class="section-label">
                                PERSONAL INFORMATION
                            </p>

                            <h3 id="profile-heading">
                                My Profile
                            </h3>

                            <p>
                                View your saved account details.
                                Editing will be added later.
                            </p>

                        </div>


                        <!-- ========================
                             REAL CUSTOMER DETAILS
                        ========================= -->

                        <div
                            id="customer-profile-form"
                            class="dashboard-profile-form">

                            <!-- Customer Name -->

                            <div class="form-row">

                                <div class="form-group">

                                    <label for="profile-first-name">
                                        First Name
                                    </label>

                                    <input
                                        type="text"
                                        id="profile-first-name"
                                        name="first_name"
                                        autocomplete="given-name"
                                        value="<?= stylehub_account_e(
                                            $accountFirstName
                                        ) ?>"
                                        readonly>

                                </div>


                                <div class="form-group">

                                    <label for="profile-last-name">
                                        Last Name
                                    </label>

                                    <input
                                        type="text"
                                        id="profile-last-name"
                                        name="last_name"
                                        autocomplete="family-name"
                                        value="<?= stylehub_account_e(
                                            $accountLastName
                                        ) ?>"
                                        readonly>

                                </div>

                            </div>


                            <!-- Email -->

                            <div class="form-group">

                                <label for="profile-email">
                                    Email Address
                                </label>

                                <input
                                    type="email"
                                    id="profile-email"
                                    name="email"
                                    autocomplete="email"
                                    value="<?= stylehub_account_e(
                                        $accountEmail
                                    ) ?>"
                                    readonly>

                            </div>


                            <!-- Phone -->

                            <div class="form-group">

                                <label for="profile-phone">
                                    Phone Number
                                </label>

                                <input
                                    type="tel"
                                    id="profile-phone"
                                    name="phone"
                                    autocomplete="tel"
                                    value="<?= stylehub_account_e(
                                        $accountPhone
                                    ) ?>"
                                    placeholder="Not provided"
                                    readonly>

                            </div>


                            <!-- Member Since -->

                            <div class="form-group">

                                <label for="profile-member-since">
                                    Member Since
                                </label>

                                <input
                                    type="text"
                                    id="profile-member-since"
                                    value="<?= stylehub_account_e(
                                        $accountMemberSince
                                    ) ?>"
                                    readonly>

                            </div>


                            <!-- Update Profile -->

                            <div class="dashboard-form-actions">

                                <button
                                    type="button"
                                    id="update-profile-button"
                                    class="btn btn-primary"
                                    disabled>

                                    Save Changes

                                </button>

                            </div>


                            <!-- Profile Feedback -->

                            <p
                                id="profile-update-message"
                                class="dashboard-form-message"
                                role="status"
                                aria-live="polite">

                                Profile editing is not available yet.

                            </p>

                        </div>

                    </section>


                    <!-- ====================
                         ORDER HISTORY
                    ===================== -->

                    <section
                        class="dashboard-content-section"
                        id="account-orders"
                        aria-labelledby="orders-heading">

                        <div class="dashboard-section-heading">

                            <p class="section-label">
                                SHOPPING HISTORY
                            </p>

                            <h3 id="orders-heading">
                                My Orders
                            </h3>

                            <p>
                                Review orders placed
                                through your StyleHub
                                customer account.
                            </p>

                        </div>


                        <?php if ($accountOrderError): ?>

                            <!-- Database Error -->

                            <p
                                id="order-history-message"
                                class="order-history-message"
                                role="status">

                                Order history is temporarily
                                unavailable. Please try
                                again later.

                            </p>


                        <?php elseif ($accountOrders === []): ?>

                            <!-- No Orders -->

                            <p
                                id="order-history-message"
                                class="order-history-message"
                                role="status">

                                No orders have been placed
                                using this account.

                            </p>

                            <div class="empty-orders"
                                 id="empty-orders">

                                <div class="empty-orders-icon"
                                     aria-hidden="true">

                                    🛍

                                </div>

                                <h4>
                                    No Orders Yet
                                </h4>

                                <p>
                                    Your orders will appear here
                                    after the checkout backend
                                    is connected.
                                </p>

                                <a href="products.html"
                                   class="btn btn-primary">

                                    Start Shopping

                                </a>

                            </div>


                        <?php else: ?>

                            <!-- Order History Table -->

                            <p id="order-history-message"
                               class="visually-hidden"
                               role="status">

                                Showing up to your 20
                                most recent orders.

                            </p>

                            <div
                                class="order-history-table-wrapper"
                                id="order-history-wrapper">

                                <table class="order-history-table">

                                    <caption class="visually-hidden">
                                        Your StyleHub Order History
                                    </caption>

                                    <thead>

                                        <tr>

                                            <th scope="col">
                                                Order Number
                                            </th>

                                            <th scope="col">
                                                Date
                                            </th>

                                            <th scope="col">
                                                Total
                                            </th>

                                            <th scope="col">
                                                Status
                                            </th>

                                        </tr>

                                    </thead>


                                    <tbody id="order-history-body">

                                        <?php foreach (
                                            $accountOrders as $order
                                        ): ?>

                                            <tr>

                                                <td>
                                                    <?= stylehub_account_e(
                                                        (string)
                                                        $order['order_number']
                                                    ) ?>
                                                </td>

                                                <td>
                                                    <?= stylehub_account_e(
                                                        stylehub_account_date(
                                                            (string)
                                                            $order['created_at']
                                                        )
                                                    ) ?>
                                                </td>

                                                <td>
                                                    LKR
                                                    <?= number_format(
                                                        (float)
                                                        $order['total_amount'],
                                                        2
                                                    ) ?>
                                                </td>

                                                <td>
                                                    <?= stylehub_account_e(
                                                        ucfirst(
                                                            (string)
                                                            $order['order_status']
                                                        )
                                                    ) ?>
                                                </td>

                                            </tr>

                                        <?php endforeach; ?>

                                    </tbody>

                                </table>

                            </div>

                        <?php endif; ?>

                    </section>


                    <!-- ====================
                         ACCOUNT SETTINGS
                    ===================== -->

                    <section
                        class="dashboard-content-section"
                        id="account-settings"
                        aria-labelledby="settings-heading">

                        <div class="dashboard-section-heading">

                            <p class="section-label">
                                ACCOUNT SECURITY
                            </p>

                            <h3 id="settings-heading">
                                Account Settings
                            </h3>

                            <p>
                                Manage your account
                                and security preferences.
                            </p>

                        </div>


                        <!-- Password Settings -->

                        <div class="account-setting-card">

                            <div class="account-setting-info">

                                <h4>
                                    Password Security
                                </h4>

                                <p>
                                    Keep your account protected
                                    by using a strong and
                                    unique password.
                                </p>

                            </div>

                            <button
                                type="button"
                                class="btn btn-outline"
                                id="change-password-button"
                                disabled>

                                Change Password

                            </button>

                        </div>


                        <!-- Contact Support -->

                        <div class="account-setting-card">

                            <div class="account-setting-info">

                                <h4>
                                    Account Assistance
                                </h4>

                                <p>
                                    Need help accessing
                                    your account or
                                    updating information?
                                </p>

                            </div>

                            <a href="contact.html"
                               class="btn btn-outline">

                                Contact Support

                            </a>

                        </div>

                    </section>

                </div>

            </div>

        </div>

    </section>


    <!-- ==================================
         SHOPPING COLLECTION CTA
    =================================== -->

    <section class="collection-banner account-cta"
             aria-labelledby="account-cta-heading">

        <div class="collection-container">

            <div class="collection-text">

                <p class="section-label">
                    DISCOVER MORE
                </p>

                <h2 id="account-cta-heading">
                    Find Your Next Favourite.
                </h2>

                <p>
                    Explore the latest StyleHub
                    clothing collections and
                    everyday accessories.
                </p>

                <a href="products.html"
                   class="btn btn-primary">

                    Explore Products

                </a>

            </div>

            <div class="collection-image">

                <img
                    
                    src="images/stylehub-account-collection.jpg"
                    alt="StyleHub everyday clothing collection"
                    width="700"
                    height="550"
                    loading="lazy">

            </div>

        </div>

    </section>

</main>



    <!-- ==================================
         FOOTER
    =================================== -->

    <footer class="site-footer">

        <div class="footer-container">

            <!-- Brand -->
            <div class="footer-brand">

                <a href="index.html"
                   class="footer-logo">
                    STYLE<span>HUB</span>
                </a>

                <p>
                    Discover clothing, everyday
                    essentials and accessories
                    for your personal style.
                </p>

            </div>


            <!-- Quick Links -->
            <div class="footer-column">

                <h3>Quick Links</h3>

                <ul>

                    <li>
                        <a href="index.html">
                            Home
                        </a>
                    </li>

                    <li>
                        <a href="about.html">
                            About Us
                        </a>
                    </li>

                    <li>
                        <a href="products.html">
                            Products
                        </a>
                    </li>

                    <li>
                        <a href="gallery.html">
                            Gallery
                        </a>
                    </li>

                </ul>

            </div>


            <!-- Customer Support -->
            <div class="footer-column">

                <h3>
                    Customer Support
                </h3>

                <ul>

                    <li>
                        <a href="contact.html">
                            Contact Us
                        </a>
                    </li>

                    <li>
                        <a href="cart.html">
                            Shopping Cart
                        </a>
                    </li>

                    <li>
                        <a href="login.html">
                            My Account
                        </a>
                    </li>

                </ul>

            </div>


            <!-- Store Information -->
            <div class="footer-column">

                <h3>StyleHub</h3>

                <p>
                    Your destination for modern
                    everyday fashion.
                </p>

                <a href="contact.html"
                   class="footer-contact-link">
                    Get in Touch
                </a>

            </div>

        </div>


        <!-- Footer Bottom -->
        <div class="footer-bottom">

            <p>
                &copy; 2026 StyleHub.
                All rights reserved.
            </p>

            <p>
                StyleHub Clothing Store
            </p>

        </div>

    </footer>


    <script src="stylehub-final-ui.js?v=32" defer></script>
</body>
</html>
