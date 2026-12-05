<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| STYLEHUB - ADMIN DASHBOARD
|--------------------------------------------------------------------------
| File: admin/dashboard.php
|
| Only authenticated administrators may access this page.
|
| The login backend must establish these session values
| after verifying the user's credentials and database role:
|
| $_SESSION['user_id']
| $_SESSION['role'] = 'admin'
| $_SESSION['full_name']
| $_SESSION['email']
|
| Never set the admin role from a public form.
|--------------------------------------------------------------------------
*/

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/* Prevent browsers from caching protected dashboard pages. */
header(
    'Cache-Control: no-store, no-cache, must-revalidate, private'
);
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

/* Check whether a user is signed in. */
if (empty($_SESSION['user_id'])) {
    header('Location: ../login.html');
    exit;
}

/* Check the authenticated user's server-side role. */
if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);

    echo '<!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport"
              content="width=device-width, initial-scale=1.0">
        <title>Access Denied | StyleHub</title>
    </head>
    <body>
        <main>
            <h1>Access Denied</h1>
            <p>
                You do not have permission to access
                the StyleHub Admin Dashboard.
            </p>
            <a href="../index.html">
                Return to StyleHub
            </a>
        </main>
    </body>
    </html>';

    exit;
}

/* Output escaping helper. */
function escapeHtml(string $value): string
{
    return htmlspecialchars(
        $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/*
| User information originates from the authenticated
| server session, not from a URL or public HTML form.
*/
$adminName = trim(
    (string) ($_SESSION['full_name'] ?? 'Administrator')
);

if ($adminName === '') {
    $adminName = 'Administrator';
}

$adminEmail = (string) ($_SESSION['email'] ?? '');

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="robots"
          content="noindex, nofollow">

    <meta name="theme-color"
          content="#182A35">

    <title>Admin Dashboard | StyleHub</title>

    <!-- Shared Website CSS -->
    <link rel="stylesheet"
          href="../style.css">

    <!-- Shared Website JavaScript -->
    <script src="../script.js" defer></script>

</head>

<body class="admin-body">

    <!-- ==================================
         ADMIN DASHBOARD LAYOUT
    =================================== -->

    <div class="admin-layout">

        <!-- ==================================
             ADMIN SIDEBAR
        =================================== -->

        <aside class="admin-sidebar"
               id="admin-sidebar">

            <!-- Admin Brand -->
            <div class="admin-sidebar-header">

                <a href="dashboard.php"
                   class="admin-brand-logo"
                   aria-label="StyleHub Admin Dashboard">

                    STYLE<span>HUB</span>

                </a>

                <p class="admin-brand-label">
                    ADMINISTRATION
                </p>

            </div>


            <!-- Administrator Information -->
            <div class="admin-sidebar-profile">

                <div class="admin-avatar"
                     aria-hidden="true">
                    AD
                </div>

                <div class="admin-profile-info">

                    <p class="admin-profile-name">
                        <?php
                        echo escapeHtml($adminName);
                        ?>
                    </p>

                    <p class="admin-profile-role">
                        Administrator
                    </p>

                </div>

            </div>


            <!-- Sidebar Navigation -->
            <nav class="admin-navigation"
                 aria-label="Admin Navigation">

                <p class="admin-menu-heading">
                    MAIN MENU
                </p>

                <ul class="admin-menu-list">

                    <!-- Overview -->
                    <li>
                        <a href="#overview"
                           class="admin-menu-link active"
                           data-admin-section="overview">

                            <span aria-hidden="true">
                                ◫
                            </span>

                            <span>Overview</span>

                        </a>
                    </li>


                    <!-- Products -->
                    <li>
                        <a href="#products"
                           class="admin-menu-link"
                           data-admin-section="products">

                            <span aria-hidden="true">
                                ▣
                            </span>

                            <span>Products</span>

                        </a>
                    </li>


                    <!-- Orders -->
                    <li>
                        <a href="#orders"
                           class="admin-menu-link"
                           data-admin-section="orders">

                            <span aria-hidden="true">
                                ◧
                            </span>

                            <span>Orders</span>

                        </a>
                    </li>


                    <!-- Customers -->
                    <li>
                        <a href="#customers"
                           class="admin-menu-link"
                           data-admin-section="customers">

                            <span aria-hidden="true">
                                ♙
                            </span>

                            <span>Customers</span>

                        </a>
                    </li>


                    <!-- Enquiries -->
                    <li>
                        <a href="#enquiries"
                           class="admin-menu-link"
                           data-admin-section="enquiries">

                            <span aria-hidden="true">
                                ✉
                            </span>

                            <span>Enquiries</span>

                        </a>
                    </li>


                    <!-- Gallery -->
                    <li>
                        <a href="#gallery"
                           class="admin-menu-link"
                           data-admin-section="gallery">

                            <span aria-hidden="true">
                                ▧
                            </span>

                            <span>Gallery</span>

                        </a>
                    </li>


                    <!-- Settings -->
                    <li>
                        <a href="#settings"
                           class="admin-menu-link"
                           data-admin-section="settings">

                            <span aria-hidden="true">
                                ⚙
                            </span>

                            <span>Settings</span>

                        </a>
                    </li>

                </ul>


                <!-- Website Navigation -->
                <p class="admin-menu-heading">
                    WEBSITE
                </p>

                <ul class="admin-menu-list">

                    <li>
                        <a href="../index.html"
                           class="admin-menu-link">

                            <span aria-hidden="true">
                                ↗
                            </span>

                            <span>View Website</span>

                        </a>
                    </li>

                </ul>

            </nav>


            <!-- Admin Sidebar Footer -->
            <div class="admin-sidebar-footer">

                <!--
                    Logout remains disabled until
                    auth/logout.php is implemented.

                    The backend must validate CSRF
                    and invalidate the server session.
                -->

                <form action="../auth/logout.php"
                      method="post"
                      class="admin-logout-form">

                    <button
                        type="submit"
                        class="admin-logout-button"
                        disabled>

                        Logout

                    </button>

                </form>

            </div>

        </aside>


        <!-- ==================================
             ADMIN MAIN CONTENT
        =================================== -->

        <div class="admin-main-wrapper">

            <!-- ==============================
                 ADMIN TOPBAR
            =============================== -->

            <header class="admin-topbar">

                <div class="admin-topbar-left">

                    <button
                        type="button"
                        class="admin-sidebar-toggle"
                        id="admin-sidebar-toggle"
                        aria-label="Toggle admin navigation"
                        aria-controls="admin-sidebar"
                        aria-expanded="true">

                        ☰

                    </button>

                    <div class="admin-topbar-heading">

                        <p class="admin-topbar-label">
                            STYLEHUB MANAGEMENT
                        </p>

                        <h1>
                            Admin Dashboard
                        </h1>

                    </div>

                </div>


                <div class="admin-topbar-right">

                    <a href="../index.html"
                       class="admin-view-site-button">

                        View Website

                    </a>

                    <div class="admin-topbar-account">

                        <div class="admin-avatar-small"
                             aria-hidden="true">
                            AD
                        </div>

                        <span>
                            <?php
                            echo escapeHtml($adminName);
                            ?>
                        </span>

                    </div>

                </div>

            </header>


            <!-- ==============================
                 MAIN DASHBOARD SECTIONS
            =============================== -->

            <main class="admin-main-content"
                  id="admin-main-content">


                <!-- ==================================
                     01. DASHBOARD OVERVIEW
                =================================== -->

                <section class="admin-section"
                         id="overview"
                         aria-labelledby="overview-heading">

                    <!-- Welcome -->
                    <div class="admin-welcome-banner">

                        <div>

                            <p class="section-label">
                                STYLEHUB ADMIN PANEL
                            </p>

                            <h2 id="overview-heading">
                                Welcome Back,
                                <?php
                                echo escapeHtml($adminName);
                                ?>
                            </h2>

                            <p>
                                Manage your products,
                                customer orders,
                                enquiries and store content
                                from one place.
                            </p>

                        </div>

                        <a href="../index.html"
                           class="admin-secondary-button">
                            Visit Store
                        </a>

                    </div>


                    <!-- Dashboard Statistics -->
                    <div class="admin-stats-grid">

                        <!-- Total Products -->
                        <article class="admin-stat-card">

                            <div class="stat-card-header">

                                <p>
                                    Total Products
                                </p>

                                <span aria-hidden="true">
                                    ▣
                                </span>

                            </div>

                            <h3 id="admin-total-products">
                                —
                            </h3>

                            <p class="stat-description">
                                Products in the catalogue
                            </p>

                        </article>


                        <!-- Total Orders -->
                        <article class="admin-stat-card">

                            <div class="stat-card-header">

                                <p>
                                    Total Orders
                                </p>

                                <span aria-hidden="true">
                                    ◧
                                </span>

                            </div>

                            <h3 id="admin-total-orders">
                                —
                            </h3>

                            <p class="stat-description">
                                Customer orders recorded
                            </p>

                        </article>


                        <!-- Total Customers -->
                        <article class="admin-stat-card">

                            <div class="stat-card-header">

                                <p>
                                    Customers
                                </p>

                                <span aria-hidden="true">
                                    ♙
                                </span>

                            </div>

                            <h3 id="admin-total-customers">
                                —
                            </h3>

                            <p class="stat-description">
                                Registered customer accounts
                            </p>

                        </article>


                        <!-- Total Enquiries -->
                        <article class="admin-stat-card">

                            <div class="stat-card-header">

                                <p>
                                    Customer Enquiries
                                </p>

                                <span aria-hidden="true">
                                    ✉
                                </span>

                            </div>

                            <h3 id="admin-total-enquiries">
                                —
                            </h3>

                            <p class="stat-description">
                                Messages received
                            </p>

                        </article>

                    </div>


                    <!-- Overview Content -->
                    <div class="admin-overview-grid">

                        <!-- Recent Orders -->
                        <div class="admin-panel">

                            <div class="admin-panel-header">

                                <div>

                                    <p class="section-label">
                                        LATEST ACTIVITY
                                    </p>

                                    <h3>
                                        Recent Orders
                                    </h3>

                                </div>

                                <a href="#orders"
                                   class="admin-text-link">
                                    View Orders
                                </a>

                            </div>


                            <div class="admin-table-wrapper">

                                <table class="admin-table">

                                    <caption class="visually-hidden">
                                        Recent Customer Orders
                                    </caption>

                                    <thead>
                                        <tr>
                                            <th scope="col">
                                                Order
                                            </th>

                                            <th scope="col">
                                                Customer
                                            </th>

                                            <th scope="col">
                                                Total
                                            </th>

                                            <th scope="col">
                                                Status
                                            </th>
                                        </tr>
                                    </thead>

                                    <tbody id="recent-orders-body">

                                        <tr>
                                            <td colspan="4"
                                                class="admin-empty-cell">

                                                Recent orders will
                                                appear after the
                                                database is connected.

                                            </td>
                                        </tr>

                                    </tbody>

                                </table>

                            </div>

                        </div>


                        <!-- Quick Actions -->
                        <div class="admin-panel">

                            <div class="admin-panel-header">

                                <div>

                                    <p class="section-label">
                                        STORE MANAGEMENT
                                    </p>

                                    <h3>
                                        Quick Actions
                                    </h3>

                                </div>

                            </div>


                            <div class="admin-quick-actions">

                                <a href="#products"
                                   class="admin-quick-action">

                                    Manage Products

                                </a>

                                <a href="#orders"
                                   class="admin-quick-action">

                                    Review Orders

                                </a>

                                <a href="#enquiries"
                                   class="admin-quick-action">

                                    Customer Enquiries

                                </a>

                                <a href="#gallery"
                                   class="admin-quick-action">

                                    Manage Gallery

                                </a>

                            </div>

                        </div>

                    </div>

                </section>


                <!-- ==================================
                     02. PRODUCT MANAGEMENT
                =================================== -->

                <section class="admin-section"
                         id="products"
                         aria-labelledby="products-heading">

                    <div class="admin-section-header">

                        <div>

                            <p class="section-label">
                                CATALOGUE MANAGEMENT
                            </p>

                            <h2 id="products-heading">
                                Product Management
                            </h2>

                            <p>
                                Add, update and organise
                                the clothing products
                                available in the store.
                            </p>

                        </div>

                        <!--
                            Product creation will use
                            a protected PHP endpoint
                            when the database backend
                            is implemented.
                        -->

                        <button
                            type="button"
                            class="admin-primary-button"
                            id="admin-add-product"
                            disabled>

                            + Add Product

                        </button>

                    </div>


                    <!-- Product Search and Filter -->
                    <div class="admin-toolbar">

                        <div class="admin-search-wrapper">

                            <label for="admin-product-search">
                                Search Products
                            </label>

                            <input
                                type="search"
                                id="admin-product-search"
                                placeholder="Search by name or ID"
                                disabled>

                        </div>


                        <div class="admin-filter-wrapper">

                            <label for="admin-category-filter">
                                Category
                            </label>

                            <select
                                id="admin-category-filter"
                                disabled>

                                <option value="all">
                                    All Categories
                                </option>

                                <option value="men">
                                    Men's Clothing
                                </option>

                                <option value="women">
                                    Women's Clothing
                                </option>

                                <option value="accessories">
                                    Accessories
                                </option>

                            </select>

                        </div>

                    </div>


                    <!-- Product Table -->
                    <div class="admin-panel">

                        <div class="admin-table-wrapper">

                            <table class="admin-table">

                                <caption class="visually-hidden">
                                    StyleHub Product Catalogue
                                </caption>

                                <thead>

                                    <tr>
                                        <th scope="col">
                                            Product
                                        </th>

                                        <th scope="col">
                                            Category
                                        </th>

                                        <th scope="col">
                                            Price
                                        </th>

                                        <th scope="col">
                                            Stock
                                        </th>

                                        <th scope="col">
                                            Status
                                        </th>

                                        <th scope="col">
                                            Actions
                                        </th>
                                    </tr>

                                </thead>


                                <tbody id="admin-products-body">

                                    <tr>
                                        <td colspan="6"
                                            class="admin-empty-cell">

                                            Product records will
                                            appear here after
                                            MySQL integration.

                                        </td>
                                    </tr>

                                </tbody>

                            </table>

                        </div>

                    </div>


                    <!-- Product Management Information -->
                    <div class="admin-info-panel">

                        <h3>
                            Product Management Features
                        </h3>

                        <p>
                            The completed product management
                            system will allow an administrator
                            to add clothing products, edit
                            product information, manage
                            categories, update stock and
                            control product availability.
                        </p>

                        <p>
                            Product deletion should require
                            confirmation, and products
                            referenced by previous orders
                            must be handled without damaging
                            order history.
                        </p>

                    </div>

                </section>


                <!-- ==================================
                     03. ORDER MANAGEMENT
                =================================== -->

                <section class="admin-section"
                         id="orders"
                         aria-labelledby="orders-heading">

                    <div class="admin-section-header">

                        <div>

                            <p class="section-label">
                                CUSTOMER PURCHASES
                            </p>

                            <h2 id="orders-heading">
                                Order Management
                            </h2>

                            <p>
                                Review customer orders,
                                delivery information and
                                order processing status.
                            </p>

                        </div>

                    </div>


                    <!-- Order Filters -->
                    <div class="admin-toolbar">

                        <div class="admin-search-wrapper">

                            <label for="admin-order-search">
                                Search Orders
                            </label>

                            <input
                                type="search"
                                id="admin-order-search"
                                placeholder="Search order number"
                                disabled>

                        </div>


                        <div class="admin-filter-wrapper">

                            <label for="admin-order-filter">
                                Order Status
                            </label>

                            <select
                                id="admin-order-filter"
                                disabled>

                                <option value="all">
                                    All Orders
                                </option>

                                <option value="pending">
                                    Pending
                                </option>

                                <option value="confirmed">
                                    Confirmed
                                </option>

                                <option value="processing">
                                    Processing
                                </option>

                                <option value="completed">
                                    Completed
                                </option>

                                <option value="cancelled">
                                    Cancelled
                                </option>

                            </select>

                        </div>

                    </div>


                    <!-- Orders Table -->
                    <div class="admin-panel">

                        <div class="admin-table-wrapper">

                            <table class="admin-table">

                                <caption class="visually-hidden">
                                    Customer Order Management
                                </caption>

                                <thead>

                                    <tr>
                                        <th scope="col">
                                            Order ID
                                        </th>

                                        <th scope="col">
                                            Customer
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

                                        <th scope="col">
                                            Actions
                                        </th>
                                    </tr>

                                </thead>


                                <tbody id="admin-orders-body">

                                    <tr>
                                        <td colspan="6"
                                            class="admin-empty-cell">

                                            Customer orders will
                                            appear after the
                                            order database is
                                            connected.

                                        </td>
                                    </tr>

                                </tbody>

                            </table>

                        </div>

                    </div>


                    <!-- Order Status Information -->
                    <div class="admin-info-panel">

                        <h3>
                            Order Processing
                        </h3>

                        <p>
                            The order management system
                            will allow authorised staff
                            to review order details and
                            update an order's processing
                            status.
                        </p>

                        <p>
                            Orders must be retrieved from
                            the database, and every status
                            update must be validated on
                            the server.
                        </p>

                    </div>

                </section>


                <!-- ==================================
                     04. CUSTOMER MANAGEMENT
                =================================== -->

                <section class="admin-section"
                         id="customers"
                         aria-labelledby="customers-heading">

                    <div class="admin-section-header">

                        <div>

                            <p class="section-label">
                                CUSTOMER ACCOUNTS
                            </p>

                            <h2 id="customers-heading">
                                Customer Management
                            </h2>

                            <p>
                                View registered customer
                                accounts and relevant
                                account information.
                            </p>

                        </div>

                    </div>


                    <!-- Customer Search -->
                    <div class="admin-toolbar">

                        <div class="admin-search-wrapper">

                            <label for="admin-customer-search">
                                Search Customers
                            </label>

                            <input
                                type="search"
                                id="admin-customer-search"
                                placeholder="Search customer name or email"
                                disabled>

                        </div>

                    </div>


                    <!-- Customer Table -->
                    <div class="admin-panel">

                        <div class="admin-table-wrapper">

                            <table class="admin-table">

                                <caption class="visually-hidden">
                                    StyleHub Registered Customers
                                </caption>

                                <thead>

                                    <tr>
                                        <th scope="col">
                                            Customer ID
                                        </th>

                                        <th scope="col">
                                            Customer Name
                                        </th>

                                        <th scope="col">
                                            Email
                                        </th>

                                        <th scope="col">
                                            Account Status
                                        </th>

                                        <th scope="col">
                                            Actions
                                        </th>
                                    </tr>

                                </thead>


                                <tbody id="admin-customers-body">

                                    <tr>
                                        <td colspan="5"
                                            class="admin-empty-cell">

                                            Registered customers
                                            will appear here
                                            after database
                                            integration.

                                        </td>
                                    </tr>

                                </tbody>

                            </table>

                        </div>

                    </div>


                    <div class="admin-info-panel">

                        <h3>
                            Customer Data Protection
                        </h3>

                        <p>
                            Administrators should access
                            only customer information
                            necessary for managing the
                            clothing store.
                        </p>

                        <p>
                            Passwords must never be shown
                            in the dashboard. Customer
                            information must be retrieved
                            using secure, authorised
                            server-side operations.
                        </p>

                    </div>

                </section>


                <!-- ==================================
                     05. CUSTOMER ENQUIRIES
                =================================== -->

                <section class="admin-section"
                         id="enquiries"
                         aria-labelledby="enquiries-heading">

                    <div class="admin-section-header">

                        <div>

                            <p class="section-label">
                                CUSTOMER COMMUNICATION
                            </p>

                            <h2 id="enquiries-heading">
                                Customer Enquiries
                            </h2>

                            <p>
                                Review questions submitted
                                through the StyleHub
                                Contact Us page.
                            </p>

                        </div>

                    </div>


                    <!-- Enquiries Table -->
                    <div class="admin-panel">

                        <div class="admin-table-wrapper">

                            <table class="admin-table">

                                <caption class="visually-hidden">
                                    Customer Enquiries
                                </caption>

                                <thead>

                                    <tr>
                                        <th scope="col">
                                            Enquiry ID
                                        </th>

                                        <th scope="col">
                                            Customer
                                        </th>

                                        <th scope="col">
                                            Subject
                                        </th>

                                        <th scope="col">
                                            Date
                                        </th>

                                        <th scope="col">
                                            Status
                                        </th>

                                        <th scope="col">
                                            Actions
                                        </th>
                                    </tr>

                                </thead>


                                <tbody id="admin-enquiries-body">

                                    <tr>
                                        <td colspan="6"
                                            class="admin-empty-cell">

                                            Customer messages
                                            will appear after
                                            the contact form
                                            backend is connected.

                                        </td>
                                    </tr>

                                </tbody>

                            </table>

                        </div>

                    </div>


                    <div class="admin-info-panel">

                        <h3>
                            Enquiry Management
                        </h3>

                        <p>
                            The completed system will
                            allow administrators to
                            review messages and update
                            their processing status.
                        </p>

                        <p>
                            Customer-submitted messages
                            must be displayed safely
                            without interpreting their
                            contents as executable HTML.
                        </p>

                    </div>

                </section>


                <!-- ==================================
                     06. GALLERY MANAGEMENT
                =================================== -->

                <section class="admin-section"
                         id="gallery"
                         aria-labelledby="gallery-heading">

                    <div class="admin-section-header">

                        <div>

                            <p class="section-label">
                                WEBSITE CONTENT
                            </p>

                            <h2 id="gallery-heading">
                                Gallery Management
                            </h2>

                            <p>
                                Manage the clothing photographs
                                displayed on the StyleHub
                                Gallery page.
                            </p>

                        </div>


                        <button
                            type="button"
                            class="admin-primary-button"
                            id="admin-upload-image"
                            disabled>

                            + Upload Image

                        </button>

                    </div>


                    <!-- Gallery Filters -->
                    <div class="admin-toolbar">

                        <div class="admin-filter-wrapper">

                            <label for="admin-gallery-category">
                                Gallery Category
                            </label>

                            <select
                                id="admin-gallery-category"
                                disabled>

                                <option value="all">
                                    All Categories
                                </option>

                                <option value="men">
                                    Men's Fashion
                                </option>

                                <option value="women">
                                    Women's Fashion
                                </option>

                                <option value="accessories">
                                    Accessories
                                </option>

                            </select>

                        </div>

                    </div>


                    <!-- Gallery Images -->
                    <div class="admin-panel">

                        <div class="admin-gallery-grid"
                             id="admin-gallery-grid">

                            <div class="admin-empty-gallery">

                                <h3>
                                    Gallery Images
                                </h3>

                                <p>
                                    Uploaded images will
                                    appear here after
                                    the gallery backend
                                    has been connected.
                                </p>

                            </div>

                        </div>

                    </div>


                    <!-- Gallery Management Information -->
                    <div class="admin-info-panel">

                        <h3>
                            Image Management
                        </h3>

                        <p>
                            Administrators will be able
                            to upload approved images,
                            assign categories and update
                            image descriptions.
                        </p>

                        <p>
                            Image uploads must be
                            validated on the server,
                            restricted to approved
                            file types and stored
                            securely.
                        </p>

                    </div>

                </section>


                <!-- ==================================
                     07. ADMIN SETTINGS
                =================================== -->

                <section class="admin-section"
                         id="settings"
                         aria-labelledby="settings-heading">

                    <div class="admin-section-header">

                        <div>

                            <p class="section-label">
                                STORE CONFIGURATION
                            </p>

                            <h2 id="settings-heading">
                                Admin Settings
                            </h2>

                            <p>
                                Manage administrator
                                account information
                                and store configuration.
                            </p>

                        </div>

                    </div>


                    <!-- Administrator Profile -->
                    <div class="admin-panel">

                        <div class="admin-panel-header">

                            <div>

                                <p class="section-label">
                                    ACCOUNT DETAILS
                                </p>

                                <h3>
                                    Administrator Profile
                                </h3>

                            </div>

                        </div>


                        <div class="admin-profile-details">

                            <div class="admin-detail-row">

                                <span>
                                    Name
                                </span>

                                <strong>
                                    <?php
                                    echo escapeHtml($adminName);
                                    ?>
                                </strong>

                            </div>


                            <div class="admin-detail-row">

                                <span>
                                    Email
                                </span>

                                <strong>
                                    <?php
                                    echo escapeHtml(
                                        $adminEmail !== ''
                                            ? $adminEmail
                                            : 'Not available'
                                    );
                                    ?>
                                </strong>

                            </div>


                            <div class="admin-detail-row">

                                <span>
                                    Account Role
                                </span>

                                <strong>
                                    Administrator
                                </strong>

                            </div>

                        </div>

                    </div>


                    <!-- Store Configuration -->
                    <div class="admin-panel">

                        <div class="admin-panel-header">

                            <div>

                                <p class="section-label">
                                    STORE INFORMATION
                                </p>

                                <h3>
                                    Website Settings
                                </h3>

                            </div>

                        </div>


                        <div class="admin-settings-grid">

                            <div class="form-group">

                                <label for="admin-store-name">
                                    Store Name
                                </label>

                                <input
                                    type="text"
                                    id="admin-store-name"
                                    value="StyleHub Clothing Store"
                                    disabled>

                            </div>


                            <div class="form-group">

                                <label for="admin-store-currency">
                                    Store Currency
                                </label>

                                <input
                                    type="text"
                                    id="admin-store-currency"
                                    value="LKR"
                                    disabled>

                            </div>


                            <div class="form-group">

                                <label for="admin-store-email">
                                    Store Email
                                </label>

                                <input
                                    type="text"
                                    id="admin-store-email"
                                    placeholder="Not configured"
                                    disabled>

                            </div>


                            <div class="form-group">

                                <label for="admin-store-phone">
                                    Store Phone
                                </label>

                                <input
                                    type="text"
                                    id="admin-store-phone"
                                    placeholder="Not configured"
                                    disabled>

                            </div>

                        </div>


                        <button
                            type="button"
                            id="admin-save-settings"
                            class="admin-primary-button"
                            disabled>

                            Save Settings

                        </button>

                    </div>


                    <!-- Security Settings -->
                    <div class="admin-panel">

                        <div class="admin-panel-header">

                            <div>

                                <p class="section-label">
                                    SECURITY
                                </p>

                                <h3>
                                    Account Security
                                </h3>

                            </div>

                        </div>

                        <p>
                            Administrative accounts
                            must be protected using
                            secure authentication,
                            role-based authorisation
                            and session management.
                        </p>

                        <button
                            type="button"
                            id="admin-change-password"
                            class="admin-secondary-button"
                            disabled>

                            Change Password

                        </button>

                    </div>

                </section>


            </main>


            <!-- ==================================
                 ADMIN FOOTER
            =================================== -->

            <footer class="admin-footer">

                <p>
                    &copy; 2026 StyleHub.
                    Admin Management System.
                </p>

                <p>
                    Authorised Access Only
                </p>

            </footer>

        </div>

    </div>

</body>
</html>
