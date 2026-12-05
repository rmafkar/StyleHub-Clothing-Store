<?php
declare(strict_types=1);

/*
 * STYLEHUB PHP COMPATIBILITY FIX
 *
 * array_is_list() was introduced in PHP 8.1.
 * This fallback supports older PHP versions.
 */

if (!function_exists('array_is_list')) {

    function array_is_list(array $array): bool
    {
        $expectedKey = 0;

        foreach ($array as $key => $value) {

            if ($key !== $expectedKey) {
                return false;
            }

            $expectedKey++;
        }

        return true;
    }
}


/**
 * StyleHub Step 23 — authenticated checkout API.
 * POST JSON { action: "quote" | "place", cart: [...], request_id?, shipping? }
 * X-CSRF-Token must match checkout.php's session token.
 * Server owns price, stock, status, order totals, and customer identity.
 */
require_once dirname(__DIR__) . '/auth/session.php';
require_once dirname(__DIR__) . '/config/database.php';

stylehub_session_start();

final class CheckoutInputError extends RuntimeException
{
    public function __construct(string $message, public int $status = 422)
    {
        parent::__construct($message);
    }
}

function checkout_text(mixed $value, int $limit, bool $required = true): string
{
    if (!is_string($value)) {
        throw new CheckoutInputError('Please complete all required checkout fields.');
    }
    $value = trim($value);
    $size = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    if (($required && $value === '') || $size > $limit) {
        throw new CheckoutInputError('Please check your delivery information.');
    }
    return $value;
}

function checkout_cents(string $amount): int
{
    if (!preg_match('/^\d{1,10}\.\d{2}$/', $amount)) {
        throw new RuntimeException('Unexpected product price format.');
    }
    [$whole, $decimal] = explode('.', $amount, 2);
    return ((int) $whole * 100) + (int) $decimal;
}

function checkout_money(int $cents): string
{
    return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
}

function checkout_cart(mixed $raw): array
{
    if (!is_array($raw) || !array_is_list($raw) || count($raw) === 0 || count($raw) > 20) {
        throw new CheckoutInputError('Your cart must contain 1 to 20 products.');
    }
    $items = [];
    foreach ($raw as $row) {
        if (!is_array($row)) {
            throw new CheckoutInputError('Invalid cart item.');
        }
        $productId = filter_var($row['id'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $quantity = filter_var($row['quantity'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 99],
        ]);
        $size = checkout_text($row['size'] ?? null, 30);
        $color = checkout_text($row['color'] ?? 'Standard', 50, false);
        $color = $color === '' ? 'Standard' : $color;

        if ($productId === false || $quantity === false) {
            throw new CheckoutInputError('Invalid product or quantity.');
        }
        $key = $productId . "\x1f" . $size . "\x1f" . $color;
        if (isset($items[$key])) {
            if ($items[$key]['quantity'] + $quantity > 99) {
                throw new CheckoutInputError('Maximum 99 units of each variant.');
            }
            $items[$key]['quantity'] += $quantity;
        } else {
            $items[$key] = [
                'id' => (int) $productId,
                'size' => $size,
                'color' => $color,
                'quantity' => (int) $quantity,
            ];
        }
    }
    if (count($items) > 20) {
        throw new CheckoutInputError('Too many different cart items.');
    }
    ksort($items, SORT_STRING); // Stable locking order reduces deadlock risk.
    return array_values($items);
}

/** Retrieve current prices and available variants. For placement, called in a transaction with row locks. */
function checkout_quote(PDO $pdo, array $cart, bool $lock): array
{
    $sql = 'SELECT p.product_id, p.name, p.price, p.is_active AS product_active,
                   v.variant_id, v.sku, v.size, v.color, v.stock_quantity,
                   v.is_active AS variant_active
            FROM product_variants AS v
            JOIN products AS p ON p.product_id = v.product_id
            WHERE v.product_id = :product_id AND v.size = :size AND v.color = :color';
    if ($lock) {
        $sql .= ' FOR UPDATE';
    }
    $statement = $pdo->prepare($sql);
    $total = 0;
    $lines = [];

    foreach ($cart as $item) {
        $statement->execute([
            'product_id' => $item['id'],
            'size' => $item['size'],
            'color' => $item['color'],
        ]);
        $product = $statement->fetch(PDO::FETCH_ASSOC);
        $statement->closeCursor();
        if (!$product || !(int)$product['product_active'] || !(int)$product['variant_active']) {
            throw new CheckoutInputError(
                'A selected product, size or colour is unavailable. Please update your cart.', 409
            );
        }
        if ((int) $product['stock_quantity'] < $item['quantity']) {
            throw new CheckoutInputError(
                'Not enough stock for ' . $product['name'] . ' (' . $item['size'] . ').', 409
            );
        }
        $unitCents = checkout_cents((string) $product['price']);
        $lineCents = $unitCents * $item['quantity'];
        $total += $lineCents;
        if ($total > 999999999999) { // DECIMAL(12,2) limit.
            throw new CheckoutInputError('Order total exceeds the supported limit.');
        }
        $lines[] = [
            'product_id' => (int) $product['product_id'],
            'variant_id' => (int) $product['variant_id'],
            'name' => (string) $product['name'],
            'sku' => (string) $product['sku'],
            'size' => (string) $product['size'],
            'color' => (string) $product['color'],
            'quantity' => $item['quantity'],
            'unit_price' => checkout_money($unitCents),
            'line_total' => checkout_money($lineCents),
        ];
    }

    return [
        'currency' => 'LKR',
        'items' => $lines,
        'subtotal' => checkout_money($total),
        // Assignment demo: shipping is deliberately zero, not a real delivery quote.
        'shipping_fee' => '0.00',
        'total' => checkout_money($total),
    ];
}

// A same-origin checkout page requests a CSRF token after customer login.
// CSRF tokens are not authentication credentials and must not be exposed to other origins.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
    && ($_GET['action'] ?? '') === 'csrf') {
    $userId = $_SESSION['stylehub_user_id'] ?? null;
    if (!is_int($userId) || $userId < 1
        || ($_SESSION['stylehub_user_role'] ?? '') !== 'customer') {
        stylehub_json(401, ['success' => false, 'message' => 'Sign in to checkout.']);
    }
    try {
        $userCheck = stylehub_db()->prepare(
            "SELECT user_id FROM users WHERE user_id = ? AND role = 'customer' AND is_active = 1 LIMIT 1"
        );
        $userCheck->execute([$userId]);
        if (!$userCheck->fetchColumn()) {
            stylehub_json(401, ['success' => false, 'message' => 'Your account is unavailable.']);
        }
    } catch (Throwable $exception) {
        error_log('[StyleHub Checkout Session Error] ' . $exception->getMessage());
        stylehub_json(500, ['success' => false, 'message' => 'Checkout is temporarily unavailable.']);
    }
    if (empty($_SESSION['stylehub_checkout_csrf'])) {
        $_SESSION['stylehub_checkout_csrf'] = bin2hex(random_bytes(32));
    }
    stylehub_json(200, [
        'success' => true,
        'csrf_token' => $_SESSION['stylehub_checkout_csrf'],
    ]);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: GET, POST');
    stylehub_json(405, ['success' => false, 'message' => 'Method not allowed.']);
}

$customerId = $_SESSION['stylehub_user_id'] ?? null;
if (!is_int($customerId) || $customerId < 1 || ($_SESSION['stylehub_user_role'] ?? '') !== 'customer') {
    stylehub_json(401, ['success' => false, 'message' => 'Please sign in before checkout.', 'redirect' => 'login.html']);
}

$contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
if ($contentType !== 'application/json') {
    stylehub_json(415, ['success' => false, 'message' => 'JSON required.']);
}
$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
$expected = $_SESSION['stylehub_checkout_csrf'] ?? '';
if (!is_string($csrf) || !is_string($expected) || !$expected || !hash_equals($expected, $csrf)) {
    stylehub_json(403, ['success' => false, 'message' => 'Security token expired. Refresh checkout.']);
}

$rawBody = file_get_contents('php://input');
if (!is_string($rawBody) || strlen($rawBody) > 40000) {
    stylehub_json(413, ['success' => false, 'message' => 'Request too large.']);
}
try {
    $payload = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($payload)) {
        throw new CheckoutInputError('Invalid request.');
    }
    $action = $payload['action'] ?? '';
    if ($action !== 'quote' && $action !== 'place') {
        throw new CheckoutInputError('Invalid checkout action.');
    }
    $cart = checkout_cart($payload['cart'] ?? null);

    $pdo = stylehub_db();
    if ($action === 'quote') {
        // Verify the session's customer still exists and remains active.
        $user = $pdo->prepare("SELECT user_id FROM users WHERE user_id = ? AND role = 'customer' AND is_active = 1");
        $user->execute([$customerId]);
        if (!$user->fetchColumn()) {
            stylehub_json(401, ['success' => false, 'message' => 'Account is no longer available.']);
        }
        stylehub_json(200, ['success' => true, 'quote' => checkout_quote($pdo, $cart, false)]);
    }

    $requestId = $payload['request_id'] ?? null;
    if (!is_string($requestId) || !preg_match('/^[a-f0-9]{32}$/D', $requestId)) {
        throw new CheckoutInputError('Invalid checkout request. Refresh the page.');
    }
    $expectedTotal = $payload['expected_total'] ?? null;
    if (!is_string($expectedTotal) || !preg_match('/^\d{1,10}\.\d{2}$/D', $expectedTotal)) {
        throw new CheckoutInputError('Verify your order total before placing the order.');
    }
    $shipping = $payload['shipping'] ?? null;
    if (!is_array($shipping)) {
        throw new CheckoutInputError('Delivery details are required.');
    }
    $recipient = checkout_text($shipping['recipient_name'] ?? null, 120);
    $phone = checkout_text($shipping['phone'] ?? null, 25);
    if (!preg_match('/^\+?[0-9\s().-]{7,25}$/D', $phone)) {
        throw new CheckoutInputError('Enter a valid phone number.');
    }
    $address1 = checkout_text($shipping['address_line1'] ?? null, 190);
    $address2 = checkout_text($shipping['address_line2'] ?? '', 190, false);
    $city = checkout_text($shipping['city'] ?? null, 100);
    $district = checkout_text($shipping['district'] ?? '', 100, false);
    $postal = checkout_text($shipping['postal_code'] ?? '', 20, false);
    $notes = checkout_text($shipping['customer_notes'] ?? '', 2000, false);
    if (($shipping['payment_method'] ?? '') !== 'cash_on_delivery') {
        throw new CheckoutInputError('Only cash on delivery is available in this demo.');
    }

    $orderNumber = 'SH-' . strtoupper($requestId);
    $pdo->beginTransaction();
    try {
        // For safe retries, a request ID can only create one order.
        $existing = $pdo->prepare(
            'SELECT order_id, user_id FROM orders WHERE order_number = :number LIMIT 1 FOR UPDATE'
        );
        $existing->execute(['number' => $orderNumber]);
        $prior = $existing->fetch(PDO::FETCH_ASSOC);
        if ($prior) {
            if ((int)$prior['user_id'] !== $customerId) {
                throw new CheckoutInputError('Checkout request ID conflict.', 409);
            }
            $pdo->commit();
            stylehub_json(200, [
                'success' => true,
                'order_number' => $orderNumber,
                'already_placed' => true,
                'message' => 'This order was already placed. No duplicate order was created.',
            ]);
        }

        $customer = $pdo->prepare(
            "SELECT email FROM users WHERE user_id = ? AND role = 'customer' AND is_active = 1 LIMIT 1 FOR UPDATE"
        );
        $customer->execute([$customerId]);
        $email = $customer->fetchColumn();
        if (!$email) {
            throw new CheckoutInputError('Your account is unavailable. Please sign in again.', 401);
        }

        $quote = checkout_quote($pdo, $cart, true);
        if ($quote['total'] !== $expectedTotal) {
            throw new CheckoutInputError('Product price changed. Review the updated total and try again.', 409);
        }
        $insertOrder = $pdo->prepare(
            'INSERT INTO orders (order_number, user_id, recipient_name, customer_email, phone,
                address_line1, address_line2, city, district, postal_code, customer_notes,
                payment_method, payment_status, order_status, subtotal, shipping_fee, total_amount)
             VALUES (:order_number, :user_id, :recipient_name, :customer_email, :phone,
                :address_line1, :address_line2, :city, :district, :postal_code, :customer_notes,
                :payment_method, :payment_status, :order_status, :subtotal, :shipping_fee, :total_amount)'
        );
        $insertOrder->execute([
            'order_number' => $orderNumber,
            'user_id' => $customerId,
            'recipient_name' => $recipient,
            'customer_email' => $email,
            'phone' => $phone,
            'address_line1' => $address1,
            'address_line2' => $address2 ?: null,
            'city' => $city,
            'district' => $district ?: null,
            'postal_code' => $postal ?: null,
            'customer_notes' => $notes ?: null,
            'payment_method' => 'cash_on_delivery',
            'payment_status' => 'unpaid',
            'order_status' => 'pending',
            'subtotal' => $quote['subtotal'],
            'shipping_fee' => $quote['shipping_fee'],
            'total_amount' => $quote['total'],
        ]);
        $orderId = (int) $pdo->lastInsertId();
        $insertLine = $pdo->prepare(
            'INSERT INTO order_items (order_id, product_id, variant_id, product_name, sku,
                selected_size, selected_color, quantity, unit_price, line_total)
             VALUES (:order_id, :product_id, :variant_id, :product_name, :sku,
                :size, :color, :quantity, :unit_price, :line_total)'
        );
        $decrementStock = $pdo->prepare(
            'UPDATE product_variants SET stock_quantity = stock_quantity - :quantity
             WHERE variant_id = :variant_id AND stock_quantity >= :minimum'
        );

        foreach ($quote['items'] as $line) {
            $decrementStock->execute([
                'quantity' => $line['quantity'],
                'minimum' => $line['quantity'],
                'variant_id' => $line['variant_id'],
            ]);
            if ($decrementStock->rowCount() !== 1) {
                throw new CheckoutInputError('Stock changed. Please try again.', 409);
            }
            $insertLine->execute([
                'order_id' => $orderId,
                'product_id' => $line['product_id'],
                'variant_id' => $line['variant_id'],
                'product_name' => $line['name'],
                'sku' => $line['sku'],
                'size' => $line['size'],
                'color' => $line['color'],
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'line_total' => $line['line_total'],
            ]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // A concurrent retry may race on the unique order_number index.
        if ($exception instanceof PDOException && $exception->getCode() === '23000') {
            $previous = $pdo->prepare(
                'SELECT user_id FROM orders WHERE order_number = ? LIMIT 1'
            );
            $previous->execute([$orderNumber]);
            if ((int)$previous->fetchColumn() === $customerId) {
                stylehub_json(200, [
                    'success' => true, 'order_number' => $orderNumber, 'already_placed' => true,
                    'message' => 'This order was already placed.',
                ]);
            }
        }
        throw $exception;
    }
    stylehub_json(201, [
        'success' => true,
        'order_number' => $orderNumber,
        'already_placed' => false,
        'message' => 'Order saved successfully. Payment is still unpaid.',
    ]);
} catch (CheckoutInputError $exception) {
    stylehub_json($exception->status, ['success' => false, 'message' => $exception->getMessage()]);
} catch (Throwable $exception) {
    error_log('[StyleHub Checkout Error] ' . $exception->getMessage());
    stylehub_json(500, ['success' => false, 'message' => 'Unable to place your order. Please try again.']);
}
