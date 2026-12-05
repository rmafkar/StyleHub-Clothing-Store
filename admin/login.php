<?php
declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
stylehub_session_start();
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

if (($_SESSION['stylehub_user_role'] ?? null) === 'admin' && is_int($_SESSION['stylehub_user_id'] ?? null)) {
    // Revalidate role and enforce session expiry even on the login page.
    sh_admin_require();
    header('Location: orders.php', true, 302);
    exit;
}

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $submitted = $_POST['csrf_token'] ?? '';
    $expected = $_SESSION['stylehub_admin_login_csrf'] ?? '';
    if (!is_string($submitted) || !is_string($expected) || $expected === '' || !hash_equals($expected, $submitted)) {
        $error = 'Security token expired. Refresh the page.';
    } else {
        $time = time();
        if ($time - (int) ($_SESSION['stylehub_admin_login_window'] ?? 0) >= 900) {
            $_SESSION['stylehub_admin_login_window'] = $time;
            $_SESSION['stylehub_admin_login_failures'] = 0;
        }
        if ((int) ($_SESSION['stylehub_admin_login_failures'] ?? 0) >= 5) {
            $error = 'Too many attempts. Try again later.';
        } else {
            $email = isset($_POST['email']) && is_string($_POST['email']) ? strtolower(trim($_POST['email'])) : '';
            $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
            try {
                $user = false;
                if ($password !== '' && strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $statement = stylehub_db()->prepare(
                        "SELECT user_id, full_name, password_hash FROM users
                         WHERE email = :email AND role = 'admin' AND is_active = 1 LIMIT 1"
                    );
                    $statement->execute(['email' => $email]);
                    $user = $statement->fetch(PDO::FETCH_ASSOC);
                }
                if (!is_array($user) || !password_verify($password, (string) $user['password_hash'])) {
                    $_SESSION['stylehub_admin_login_failures'] = (int) ($_SESSION['stylehub_admin_login_failures'] ?? 0) + 1;
                    $error = 'Incorrect admin email or password.';
                } else {
                    session_regenerate_id(true);
                    $_SESSION['stylehub_user_id'] = (int) $user['user_id'];
                    $_SESSION['stylehub_user_role'] = 'admin';
                    $_SESSION['stylehub_user_name'] = (string) $user['full_name'];
                    $_SESSION['stylehub_admin_logged_at'] = time();
                    $_SESSION['stylehub_admin_last_seen'] = time();
                    $_SESSION['stylehub_admin_rotated_at'] = time();
                    $_SESSION['stylehub_admin_csrf'] = bin2hex(random_bytes(32));
                    $_SESSION['stylehub_admin_logout_csrf'] = bin2hex(random_bytes(32));
                    unset($_SESSION['stylehub_admin_login_csrf'], $_SESSION['stylehub_admin_login_failures'], $_SESSION['stylehub_admin_login_window']);
                    header('Location: orders.php', true, 303);
                    exit;
                }
            } catch (Throwable $exception) {
                error_log('[StyleHub Admin Login] ' . $exception->getMessage());
                $error = 'Admin login is temporarily unavailable.';
            }
        }
    }
} elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Method not allowed.');
}

if (empty($_SESSION['stylehub_admin_login_csrf'])) {
    $_SESSION['stylehub_admin_login_csrf'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Admin Login | StyleHub</title>
  <link rel="stylesheet" href="orders.css">
    <link rel="stylesheet" href="../stylehub-final-ui.css?v=32">
    <link rel="stylesheet" href="admin-login-redesign.css">

</head>
<
<body class="sh-admin-login-page">

    <!-- =====================================
         STYLEHUB ADMIN LOGIN LAYOUT
    ====================================== -->

    <div class="sh-admin-login-layout">

        <!-- LEFT SIDE - FASHION IMAGE -->
        <div class="sh-admin-login-photo"
             aria-hidden="true">
        </div>


        <!-- RIGHT SIDE - LOGIN FORM -->
        <div class="sh-admin-login-panel">

            <main class="sh-login-card">

                <p class="sh-eyebrow">
                    STYLEHUB · SECURE ACCESS
                </p>

                <h1>Admin Sign In</h1>

                <p class="sh-subtitle">
                    Authorized store staff only.
                </p>


                <!-- PHP LOGIN ERROR MESSAGE -->
                <?php if ($error !== ''): ?>

                    <p class="sh-alert sh-alert-error"
                       role="alert">
                        <?= sh_admin_h($error) ?>
                    </p>

                <?php endif; ?>


                <!-- ADMIN LOGIN FORM -->
                <form method="post"
                      action="login.php"
                      autocomplete="on">

                    <!-- CSRF SECURITY TOKEN -->
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= sh_admin_h($_SESSION['stylehub_admin_login_csrf']) ?>"
                    >


                    <!-- ADMIN EMAIL -->
                    <label for="admin-email">
                        Admin email
                    </label>

                    <input
                        id="admin-email"
                        name="email"
                        type="email"
                        maxlength="190"
                        autocomplete="username"
                        required
                    >


                    <!-- ADMIN PASSWORD -->
                    <label for="admin-password">
                        Password
                    </label>

                    <input
                        id="admin-password"
                        name="password"
                        type="password"
                        autocomplete="current-password"
                        required
                    >


                    <!-- SIGN IN BUTTON -->
                    <button
                        type="submit"
                        class="sh-btn sh-btn-primary sh-btn-full">
                        Sign In
                    </button>

                </form>


                <!-- BACK TO STORE -->
                <p class="sh-login-note">

                    <a href="../index.html">
                        ← Back to StyleHub Store
                    </a>

                </p>

            </main>

        </div>

    </div>


    <!-- EXISTING JAVASCRIPT -->
    <script
        src="../stylehub-final-ui.js?v=32"
        defer>
    </script>

</body>

</html>
