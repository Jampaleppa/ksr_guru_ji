<?php
// ============================================================================
// marketplace/config/error_handler.php
// Unified error handler: JSON responses for APIs, HTML for page views.
// Never leaks stack traces or credentials to the client.
// ============================================================================
declare(strict_types=1);

if (!function_exists('sendJson')) {
    function sendJson(array $data, int $status = 200): void
    {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($status);
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

if (!function_exists('errorJson')) {
    function errorJson(string $message, int $status = 400, array $extra = []): void
    {
        sendJson(array_merge(['error' => true, 'message' => $message], $extra), $status);
    }
}

// Convert PHP errors/warnings into exceptions so they are caught centrally
set_error_handler(function (int $severity, string $message, string $file = '', int $line = 0): bool {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

set_exception_handler(function (Throwable $e): void {
    // CLI: just print and exit; don't send HTTP headers
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "{$e->getMessage()} in {$e->getFile()}:{$e->getLine()}\n");
        exit(1);
    }
    $message = $e->getMessage();
    // Never leak internals in production
    if (!isset($_ENV['MKT_DEBUG']) || $_ENV['MKT_DEBUG'] !== '1') {
        $message = 'Server error';
    }
    error_log("UNHANDLED: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());

    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    if (strpos($accept, 'application/json') !== false || strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') === 0) {
        errorJson($message, 500);
    }
    header('Content-Type: text/html; charset=utf-8');
    http_response_code(500);
    echo '<h1>Server Error</h1><p>' . htmlspecialchars($message, ENT_QUOTES) . '</p>';
    exit;
});

if (!function_exists('requirePost')) {
    function requirePost(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            errorJson('Method not allowed. Use POST.', 405);
        }
    }
}

if (!function_exists('validateRequired')) {
    /** Ensure all required fields are present and non-empty in $_POST */
    function validateRequired(array $fields): void
    {
        foreach ($fields as $field) {
            $value = $_POST[$field] ?? null;
            if ($value === null || $value === '') {
                errorJson("$field is required.", 400);
            }
        }
    }
}

if (!function_exists('mobileValid')) {
    function mobileValid(string $mobile): bool
    {
        return (bool) preg_match('/^[6-9]\d{9}$/', $mobile);
    }
}

if (!function_exists('emailValid')) {
    function emailValid(?string $email): bool
    {
        if ($email === null || $email === '') {
            return true; // optional
        }
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}

if (!function_exists('pincodeValid')) {
    function pincodeValid(?string $pincode): bool
    {
        if ($pincode === null || $pincode === '') {
            return true;
        }
        return (bool) preg_match('/^\d{6}$/', $pincode);
    }
}
