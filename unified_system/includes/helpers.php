<?php
/**
 * KSR GURU JI - Unified System Helper Functions
 */

// Security helpers
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION[CSRF_TOKEN_NAME])) {
        $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes((int)(CSRF_TOKEN_LENGTH / 2)));
    }
    return $_SESSION[CSRF_TOKEN_NAME];
}

function csrf_field(): string
{
    return '<input type="hidden" name="' . CSRF_TOKEN_NAME . '" value="' . e(csrf_token()) . '">';
}

function verify_csrf(string $token): bool
{
    return hash_equals($_SESSION[CSRF_TOKEN_NAME] ?? '', $token);
}

// URL helpers
function url(string $path = ''): string
{
    $base = rtrim(APP_URL, '/');
    return $base . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/'));
}

function upload_url(string $path): string
{
    return UPLOAD_URL . ltrim($path, '/');
}

// Format helpers
function money(float $amount, string $currency = ''): string
{
    $currency = $currency ?: (defined('CURRENCY_SYMBOL') ? CURRENCY_SYMBOL : '₹');
    return $currency . number_format($amount, 2);
}

function money_raw(float $amount): string
{
    return number_format($amount, 2, '.', '');
}

function format_date(string $date, string $format = 'd M Y'): string
{
    $ts = strtotime($date);
    return $ts ? date($format, $ts) : '';
}

function format_datetime(string $datetime): string
{
    return format_date($datetime, 'd M Y, h:i A');
}

function slugify(string $text): string
{
    $text = mb_strtolower(trim($text), 'UTF-8');
    $text = preg_replace('/[^\p{L}\p{N}]+/u', '-', $text);
    return trim($text, '-');
}

// Flash messages
function flash(string $key, string $message = null, string $type = 'info'): ?string
{
    if ($message !== null) {
        $_SESSION['flash'][$key] = ['message' => $message, 'type' => $type];
        return null;
    }
    
    if (!empty($_SESSION['flash'][$key])) {
        $flash = $_SESSION['flash'][$key];
        unset($_SESSION['flash'][$key]);
        return '<div class="alert alert-' . e($flash['type']) . '">' . e($flash['message']) . '</div>';
    }
    return null;
}

function has_flash(string $key): bool
{
    return !empty($_SESSION['flash'][$key]);
}

// JSON response
function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_success(array $data = [], string $message = ''): void
{
    json_response(array_merge(['success' => true, 'message' => $message], $data));
}

function json_error(string $message, int $status = 400, array $data = []): void
{
    json_response(array_merge(['success' => false, 'message' => $message], $data), $status);
}

// Redirect
function redirect(string $path, int $status = 302): void
{
    header('Location: ' . url($path), true, $status);
    exit;
}

// Authentication helpers
function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    
    $user = db()->fetch(
        "SELECT * FROM users WHERE id = ? AND account_status = 'ACTIVE'",
        [$_SESSION['user_id']]
    );
    
    if (!$user) {
        logout();
        return null;
    }
    
    return $user;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    $user = current_user();
    return $user && in_array($user['role'], ['admin'], true);
}

function is_delivery_boy(): bool
{
    $user = current_user();
    return $user && in_array($user['role'], ['delivery', 'delivery_boy'], true);
}

function require_login(): void
{
    if (!is_logged_in()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? '/';
        redirect('login.php');
    }
}

function require_admin(): void
{
    require_login();
    if (!is_admin()) {
        json_error('Unauthorized', 403);
    }
}

function require_delivery_boy(): void
{
    require_login();
    if (!is_delivery_boy()) {
        json_error('Unauthorized', 403);
    }
}

function login(array $user): void
{
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['user_name'] = $user['name'];
    session_regenerate_id(true);
}

function logout(): void
{
    session_destroy();
    session_start();
}

// Order number generator
function generate_order_number(): string
{
    $date = date('ymd');
    $random = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    return ORDER_PREFIX . $date . $random;
}

function generate_suggestion_number(): string
{
    $date = date('ymd');
    $random = strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
    return SUGGESTION_PREFIX . $date . $random;
}

// Image helpers
function product_image_url(?string $image, string $placeholder = 'placeholder-product.jpg'): string
{
    if ($image && file_exists(UPLOAD_PATH . 'products/' . $image)) {
        return upload_url('products/' . $image);
    }
    return asset('images/' . $placeholder);
}

function category_icon(string $icon): string
{
    return '<i class="fas ' . e($icon) . '"></i>';
}

// WhatsApp helpers
function whatsapp_url(string $phone, string $message): string
{
    $phone = preg_replace('/\D/', '', $phone);
    if (strlen($phone) === 10) {
        $phone = '91' . $phone;
    }
    return 'https://wa.me/' . $phone . '?text=' . urlencode($message);
}

function format_phone(string $phone): string
{
    $phone = preg_replace('/\D/', '', $phone);
    if (strlen($phone) === 10) {
        return '+91 ' . substr($phone, 0, 5) . ' ' . substr($phone, 5);
    }
    return $phone;
}

// Validation helpers
function validate_required(array $data, array $fields): array
{
    $errors = [];
    foreach ($fields as $field) {
        if (empty($data[$field])) {
            $errors[$field] = ucfirst(str_replace('_', ' ', $field)) . ' is required';
        }
    }
    return $errors;
}

function validate_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function validate_phone(string $phone): bool
{
    $phone = preg_replace('/\D/', '', $phone);
    return strlen($phone) === 10 || (strlen($phone) === 12 && substr($phone, 0, 2) === '91');
}

// Pagination
function paginate(int $total, int $page = 1, int $perPage = DEFAULT_PAGE_SIZE): array
{
    $page = max(1, $page);
    $perPage = min(max(1, $perPage), MAX_PAGE_SIZE);
    $totalPages = (int)ceil($total / $perPage);
    $page = min($page, max(1, $totalPages));
    $offset = ($page - 1) * $perPage;
    
    return [
        'page' => $page,
        'per_page' => $perPage,
        'total' => $total,
        'total_pages' => $totalPages,
        'offset' => $offset,
        'has_prev' => $page > 1,
        'has_next' => $page < $totalPages,
    ];
}

// Array helpers
function array_get(array $array, string $key, $default = null)
{
    return $array[$key] ?? $default;
}

function only(array $array, array $keys): array
{
    return array_intersect_key($array, array_flip($keys));
}

function except(array $array, array $keys): array
{
    return array_diff_key($array, array_flip($keys));
}

// Sanitize for SQL LIKE
function sql_like(string $value): string
{
    return '%' . str_replace(['%', '_'], ['\%', '\_'], $value) . '%';
}