<?php
declare(strict_types=1);

/**
 * payment-methods/upi/config.php
 * Server-controlled UPI & Merchant Bank Transfer configuration helpers.
 *
 * Priority order:
 *  1. Database table `payment_gateway_settings` (managed via Admin Payment Settings)
 *  2. Server environment variables (`KSR_UPI_*` / `KSR_BANK_*`)
 *  3. Safe neutral unconfigured defaults (no personal banking or UPI credentials in source)
 */

if (!function_exists('ksrIsConfiguredPaymentValue')) {
    function ksrIsConfiguredPaymentValue(?string $value): bool
    {
        $val = trim((string)$value);
        if ($val === '') {
            return false;
        }
        $upper = strtoupper($val);
        if (
            in_array($upper, ['PLACEHOLDER', 'NOT_CONFIGURED', 'UNCONFIGURED', 'NONE', 'N/A'], true)
            || str_starts_with($upper, 'PLACEHOLDER')
            || str_starts_with($upper, 'YOUR_')
        ) {
            return false;
        }
        return true;
    }
}

if (!function_exists('ksrLoadGatewaySettings')) {
    /**
     * Load configured key/value pairs for a gateway from `payment_gateway_settings`.
     *
     * @return array<string, string>
     */
    function ksrLoadGatewaySettings(?\PDO $pdo, string $gatewayCode): array
    {
        if (!$pdo instanceof \PDO) {
            return [];
        }
        try {
            $stmt = $pdo->prepare(
                "SELECT setting_key, setting_value
                 FROM payment_gateway_settings
                 WHERE gateway_code = ?"
            );
            $stmt->execute([$gatewayCode]);
            $rows = $stmt->fetchAll(\PDO::FETCH_KEY_PAIR);
            return is_array($rows) ? $rows : [];
        } catch (\Throwable $e) {
            error_log('ksrLoadGatewaySettings(' . $gatewayCode . ') error: ' . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('ksrPickConfigSetting')) {
    function ksrPickConfigSetting(array $dbRows, string $dbKey, string $envKey, string $fallback = ''): string
    {
        if (isset($dbRows[$dbKey]) && ksrIsConfiguredPaymentValue((string)$dbRows[$dbKey])) {
            return trim((string)$dbRows[$dbKey]);
        }
        $envVal = getenv($envKey);
        if ($envVal !== false && ksrIsConfiguredPaymentValue($envVal)) {
            return trim($envVal);
        }
        return $fallback;
    }
}

if (!function_exists('getUpiConfig')) {
    function getUpiConfig(?\PDO $pdo = null): array
    {
        $db = ksrLoadGatewaySettings($pdo, 'upi');

        $upiId = ksrPickConfigSetting($db, 'upi_id', 'KSR_UPI_ID', '');
        if ($upiId === '' && isset($db['vpa']) && ksrIsConfiguredPaymentValue((string)$db['vpa'])) {
            $upiId = trim((string)$db['vpa']);
        }

        $merchantName = ksrPickConfigSetting($db, 'merchant_name', 'KSR_UPI_MERCHANT_NAME', 'KSR GURU JI');
        $displayName  = ksrPickConfigSetting($db, 'display_name', 'KSR_UPI_DISPLAY_NAME', 'KSR GURU JI PAY');
        $qrPath       = ksrPickConfigSetting($db, 'qr_image_path', 'KSR_UPI_QR_IMAGE_PATH', '');
        $mcc          = ksrPickConfigSetting($db, 'mcc', 'KSR_UPI_MCC', '5411');

        return [
            'merchant_name' => $merchantName,
            'upi_id'        => $upiId,
            'vpa'           => $upiId,
            'display_name'  => $displayName,
            'qr_image_path' => $qrPath,
            'mcc'           => $mcc,
            'is_configured' => ksrIsConfiguredPaymentValue($upiId),
        ];
    }
}

if (!function_exists('getBankTransferConfig')) {
    function getBankTransferConfig(?\PDO $pdo = null): array
    {
        $db = ksrLoadGatewaySettings($pdo, 'bank_transfer');

        $holder = ksrPickConfigSetting($db, 'account_holder', 'KSR_BANK_ACCOUNT_HOLDER', '');
        if ($holder === '' && isset($db['account_name']) && ksrIsConfiguredPaymentValue((string)$db['account_name'])) {
            $holder = trim((string)$db['account_name']);
        }

        $bankName      = ksrPickConfigSetting($db, 'bank_name', 'KSR_BANK_NAME', 'Merchant Bank (Pending Setup)');
        $accountNumber = ksrPickConfigSetting($db, 'account_number', 'KSR_BANK_ACCOUNT_NUMBER', '');
        $ifsc          = strtoupper(ksrPickConfigSetting($db, 'ifsc', 'KSR_BANK_IFSC', ''));
        $accountType   = ksrPickConfigSetting($db, 'account_type', 'KSR_BANK_ACCOUNT_TYPE', 'Current');
        $branch        = ksrPickConfigSetting($db, 'branch', 'KSR_BANK_BRANCH', '');

        $isConfigured = ksrIsConfiguredPaymentValue($accountNumber) && ksrIsConfiguredPaymentValue($ifsc);

        return [
            'account_holder' => $holder,
            'bank_name'      => $bankName,
            'account_number' => $accountNumber,
            'ifsc'           => $ifsc,
            'account_type'   => $accountType,
            'branch'         => $branch,
            'is_configured'  => $isConfigured,
        ];
    }
}

if (!function_exists('getCheckoutUpiAccounts')) {
    /**
     * Return configured merchant UPI accounts indexed cleanly for UI/deep links.
     * Supports JSON config in `payment_gateway_settings` (`upi.app_accounts`)
     * or `KSR_UPI_APP_ACCOUNTS` env var; otherwise wraps the primary merchant UPI ID.
     *
     * @return array<int, array{key: string, name: string, id: string}>
     */
    function getCheckoutUpiAccounts(?\PDO $pdo = null): array
    {
        $db  = ksrLoadGatewaySettings($pdo, 'upi');
        $raw = $db['app_accounts'] ?? (getenv('KSR_UPI_APP_ACCOUNTS') ?: '');
        $accounts = [];

        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                foreach ($decoded as $k => $entry) {
                    if (is_string($entry) && ksrIsConfiguredPaymentValue($entry)) {
                        $key = is_string($k) ? strtolower(trim($k)) : 'upi';
                        $accounts[] = ['key' => $key, 'name' => strtoupper($key) . ' Merchant UPI', 'id' => trim($entry)];
                    } elseif (is_array($entry) && ksrIsConfiguredPaymentValue((string)($entry['id'] ?? ''))) {
                        $accounts[] = [
                            'key'  => strtolower(trim((string)($entry['key'] ?? ($entry['app'] ?? 'upi')))),
                            'name' => trim((string)($entry['name'] ?? 'Merchant UPI')),
                            'id'   => trim((string)$entry['id']),
                        ];
                    }
                }
            }
        }

        if (empty($accounts)) {
            $upi = getUpiConfig($pdo);
            if (!empty($upi['is_configured'])) {
                $accounts[] = [
                    'key'  => 'upi',
                    'name' => (string)($upi['display_name'] ?: 'Merchant UPI'),
                    'id'   => (string)$upi['upi_id'],
                ];
            }
        }

        return $accounts;
    }
}

if (!function_exists('ksrBuildUpiPayUri')) {
    function ksrBuildUpiPayUri(
        string $upiId,
        string $merchantName,
        float|string $amount,
        string $note = 'KSR GURU JI Order',
        string $txnRef = '',
        string $mcc = ''
    ): string {
        if (!ksrIsConfiguredPaymentValue($upiId)) {
            return '';
        }
        $params = [
            'pa' => trim($upiId),
            'pn' => trim($merchantName) !== '' ? trim($merchantName) : 'KSR GURU JI',
            'am' => number_format((float)$amount, 2, '.', ''),
            'cu' => 'INR',
            'tn' => $note,
        ];
        if ($txnRef !== '') {
            $params['tr'] = $txnRef;
        }
        if ($mcc !== '') {
            $params['mc'] = $mcc;
        }
        return 'upi://pay?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }
}
