<?php
/**
 * Shared HMAC Invoice Token & URL helper for KSR GURU JI.
 * Allows delivery partners and customers to securely view & share order invoices.
 */

if (!function_exists('ksr_invoice_secret')) {
    function ksr_invoice_secret(): string
    {
        foreach (['APP_SECRET', 'KSR_HMAC_SECRET', 'RAZORPAY_KEY_SECRET', 'KSR_INTERNAL_API_KEY'] as $envKey) {
            $val = trim((string) (getenv($envKey) ?: ''));
            if ($val !== '') {
                return $val;
            }
        }
        return 'ksr-guru-ji-invoice-hmac-v1';
    }
}

if (!function_exists('ksr_invoice_token')) {
    function ksr_invoice_token(array $order): string
    {
        $payload = (int) ($order['id'] ?? 0)
            . '|' . (string) ($order['order_number'] ?? '')
            . '|' . (string) ($order['created_at'] ?? '');
        return substr(hash_hmac('sha256', $payload, ksr_invoice_secret()), 0, 24);
    }
}

if (!function_exists('ksr_invoice_url')) {
    function ksr_invoice_url(array $order, bool $absolute = true): string
    {
        $orderRef = trim((string) ($order['order_number'] ?? ''));
        $query = $orderRef !== ''
            ? ('order=' . rawurlencode($orderRef))
            : ('id=' . (int) ($order['id'] ?? 0));
        $rel = '/invoice.php?' . $query . '&token=' . rawurlencode(ksr_invoice_token($order));
        if (!$absolute) {
            return $rel;
        }
        $trustedProxyHosts = [
            'ksrguruji.vercel.app',
            'ksrguruji-3rpi.vercel.app',
            'ksr-guru-ji.netlify.app',
            'ksr-guru-ji.pages.dev',
        ];
        $originHost = strtolower(trim((string) ($_SERVER['HTTP_X_KSR_ORIGIN_HOST'] ?? '')));
        $forwardedHost = trim((string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? ''));
        if ($forwardedHost !== '') {
            $forwardedHost = strtolower(trim(explode(',', $forwardedHost)[0]));
        }
        $host = '';
        if ($originHost !== '' && in_array($originHost, $trustedProxyHosts, true)) {
            $host = $originHost;
        } elseif ($forwardedHost !== '' && preg_match('/^[a-z0-9.\-:]+$/i', $forwardedHost)) {
            $host = $forwardedHost;
        } elseif (!empty($_SERVER['HTTP_HOST']) && preg_match('/^[a-z0-9.\-:]+$/i', (string) $_SERVER['HTTP_HOST'])) {
            $host = (string) $_SERVER['HTTP_HOST'];
        }
        if ($host === '') {
            return $rel;
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_KSR_ORIGIN_PROTO'] ?? '') === 'https')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $scheme = $isHttps ? 'https' : 'http';
        return $scheme . '://' . $host . $rel;
    }
}
