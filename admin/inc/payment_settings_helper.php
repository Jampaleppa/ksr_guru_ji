<?php
declare(strict_types=1);

/**
 * Shared helpers for KSR PAY admin payment configuration pages
 * (admin/payments/settings.php, admin/payments/cod.php, etc.).
 */

if (!function_exists('ksrAdminIsSqlite')) {
    function ksrAdminIsSqlite(\PDO $pdo): bool
    {
        return $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite';
    }
}

if (!function_exists('ksrAdminUpsertGatewaySetting')) {
    function ksrAdminUpsertGatewaySetting(
        \PDO $pdo,
        string $gatewayCode,
        string $key,
        string $value,
        int $adminId,
        int $isSecret = 0
    ): void {
        if (ksrAdminIsSqlite($pdo)) {
            $stmt = $pdo->prepare(
                "INSERT INTO payment_gateway_settings (gateway_code, setting_key, setting_value, is_secret, updated_by)
                 VALUES (?, ?, ?, ?, ?)
                 ON CONFLICT(gateway_code, setting_key) DO UPDATE SET
                   setting_value = excluded.setting_value,
                   is_secret = excluded.is_secret,
                   updated_by = excluded.updated_by"
            );
            $stmt->execute([$gatewayCode, $key, $value, $isSecret, $adminId > 0 ? $adminId : null]);
        } else {
            $stmt = $pdo->prepare(
                "INSERT INTO payment_gateway_settings (gateway_code, setting_key, setting_value, is_secret, updated_by)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                   setting_value = VALUES(setting_value),
                   is_secret = VALUES(is_secret),
                   updated_by = VALUES(updated_by)"
            );
            $stmt->execute([$gatewayCode, $key, $value, $isSecret, $adminId > 0 ? $adminId : null]);
        }
    }
}

if (!function_exists('ksrAdminLoadGatewaySettings')) {
    function ksrAdminLoadGatewaySettings(\PDO $pdo): array
    {
        $settings  = [];
        $hasSecret = [];

        try {
            $stmt = $pdo->query(
                "SELECT gateway_code, setting_key, setting_value, is_secret
                   FROM payment_gateway_settings
                  ORDER BY gateway_code, setting_key"
            );
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $gw  = strtolower((string)($r['gateway_code'] ?? ''));
                $key = (string)($r['setting_key'] ?? '');
                if ($gw === '' || $key === '') {
                    continue;
                }
                if ((int)($r['is_secret'] ?? 0) === 1) {
                    $hasSecret[$gw][$key] = trim((string)($r['setting_value'] ?? '')) !== '';
                } else {
                    $settings[$gw][$key] = (string)($r['setting_value'] ?? '');
                }
            }
        } catch (\Throwable $e) {
            // Table may not exist on minimal setups
        }

        return ['settings' => $settings, 'has_secret' => $hasSecret];
    }
}

if (!function_exists('ksrAdminDetectSettingsSchema')) {
    /**
     * Detect `settings` table column layout:
     * - 'setting_key_cat': (setting_key, setting_value, category)
     * - 'setting_key':     (setting_key, setting_value)
     * - 'key_val':         (key, value)
     * - 'none':            table unavailable
     */
    function ksrAdminDetectSettingsSchema(\PDO $pdo): string
    {
        try {
            $pdo->query("SELECT setting_key, setting_value, category FROM settings LIMIT 1");
            return 'setting_key_cat';
        } catch (\Throwable $e) {
            try {
                $pdo->query("SELECT setting_key, setting_value FROM settings LIMIT 1");
                return 'setting_key';
            } catch (\Throwable $e2) {
                try {
                    $pdo->query("SELECT `key`, `value` FROM settings LIMIT 1");
                    return 'key_val';
                } catch (\Throwable $e3) {
                    return 'none';
                }
            }
        }
    }
}

if (!function_exists('ksrAdminLoadGlobalSettings')) {
    function ksrAdminLoadGlobalSettings(\PDO $pdo): array
    {
        $schema = ksrAdminDetectSettingsSchema($pdo);
        $out    = [];

        if ($schema === 'setting_key_cat' || $schema === 'setting_key') {
            $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $k = (string)($r['setting_key'] ?? '');
                if ($k !== '') {
                    $out[$k] = (string)($r['setting_value'] ?? '');
                }
            }
        } elseif ($schema === 'key_val') {
            $stmt = $pdo->query("SELECT `key` AS setting_key, `value` AS setting_value FROM settings");
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $k = (string)($r['setting_key'] ?? '');
                if ($k !== '') {
                    $out[$k] = (string)($r['setting_value'] ?? '');
                }
            }
        }

        return $out;
    }
}

if (!function_exists('ksrAdminUpsertGlobalSetting')) {
    function ksrAdminUpsertGlobalSetting(\PDO $pdo, string $key, string $value, string $category = 'payment'): bool
    {
        $schema   = ksrAdminDetectSettingsSchema($pdo);
        $isSqlite = ksrAdminIsSqlite($pdo);

        if ($schema === 'setting_key_cat') {
            $sql = $isSqlite
                ? "INSERT INTO settings (setting_key, setting_value, category) VALUES (?, ?, ?)
                   ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value, category = excluded.category"
                : "INSERT INTO settings (setting_key, setting_value, category) VALUES (?, ?, ?)
                   ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), category = VALUES(category)";
            $pdo->prepare($sql)->execute([$key, $value, $category]);
            return true;
        }

        if ($schema === 'setting_key') {
            $sql = $isSqlite
                ? "INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                   ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value"
                : "INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                   ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)";
            $pdo->prepare($sql)->execute([$key, $value]);
            return true;
        }

        if ($schema === 'key_val') {
            $sql = $isSqlite
                ? "INSERT INTO settings (`key`, `value`) VALUES (?, ?)
                   ON CONFLICT(`key`) DO UPDATE SET `value` = excluded.`value`"
                : "INSERT INTO settings (`key`, `value`) VALUES (?, ?)
                   ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)";
            $pdo->prepare($sql)->execute([$key, $value]);
            return true;
        }

        return false;
    }
}

if (!function_exists('ksrAdminDeleteGlobalSetting')) {
    function ksrAdminDeleteGlobalSetting(\PDO $pdo, string $key): void
    {
        $schema = ksrAdminDetectSettingsSchema($pdo);
        if ($schema === 'setting_key_cat' || $schema === 'setting_key') {
            $pdo->prepare("DELETE FROM settings WHERE setting_key = ?")->execute([$key]);
        } elseif ($schema === 'key_val') {
            $pdo->prepare("DELETE FROM settings WHERE `key` = ?")->execute([$key]);
        }
    }
}

if (!function_exists('ksrAdminSyncMethodEnabled')) {
    function ksrAdminSyncMethodEnabled(\PDO $pdo, string $code, bool $enabled): void
    {
        $code = strtolower(trim($code));
        $flag = $enabled ? '1' : '0';

        // Update payment_methods row if it exists
        try {
            $pdo->prepare("UPDATE payment_methods SET is_enabled = ? WHERE code = ?")
                ->execute([$enabled ? 1 : 0, $code]);
        } catch (\Throwable $e) {
            // ignore
        }

        // Keep settings override in sync (or remove stale override except razorpay_enabled)
        if ($code === 'razorpay') {
            ksrAdminUpsertGlobalSetting($pdo, 'razorpay_enabled', $flag, 'payment');
        } else {
            ksrAdminDeleteGlobalSetting($pdo, $code . '_enabled');
        }
    }
}

if (!function_exists('ksrAdminSaveMethodConditions')) {
    /**
     * Save per-method conditions to payment_methods + payment_gateway_settings
     * and clear conflicting legacy overrides in `settings`.
     *
     * @return array{ok:bool, error?:string}
     */
    function ksrAdminSaveMethodConditions(\PDO $pdo, string $code, int $adminId, array $input): array
    {
        $code      = strtolower(trim($code));
        $isEnabled = !empty($input['is_enabled']);
        $guestOk   = !empty($input['guest_allowed']);
        $maintMode = !empty($input['maintenance_mode']);
        $maintMsg  = trim((string)($input['maintenance_message'] ?? ''));
        $cutStart  = trim((string)($input['cutoff_start'] ?? ''));
        $cutEnd    = trim((string)($input['cutoff_end'] ?? ''));

        $minRaw = trim((string)($input['min_amount_inr'] ?? ''));
        $maxRaw = trim((string)($input['max_amount_inr'] ?? ''));

        if ($minRaw !== '' && (!is_numeric($minRaw) || (float)$minRaw < 0)) {
            return ['ok' => false, 'error' => strtoupper($code) . ': Minimum amount must be a valid non-negative number.'];
        }
        if ($maxRaw !== '' && (!is_numeric($maxRaw) || (float)$maxRaw < 0)) {
            return ['ok' => false, 'error' => strtoupper($code) . ': Maximum amount must be a valid non-negative number.'];
        }

        $minPaise = $minRaw !== '' ? (int)round((float)$minRaw * 100) : 100;
        $maxPaise = ($maxRaw !== '' && (float)$maxRaw > 0) ? (int)round((float)$maxRaw * 100) : 0;

        if ($maxPaise > 0 && $minPaise > $maxPaise) {
            return ['ok' => false, 'error' => strtoupper($code) . ': Minimum amount cannot exceed maximum amount.'];
        }

        if (!ksrAdminValidateTimeHHMM($cutStart) || !ksrAdminValidateTimeHHMM($cutEnd)) {
            return ['ok' => false, 'error' => strtoupper($code) . ': Cutoff window times must be in HH:MM (24-hour) format.'];
        }
        if (($cutStart !== '' && $cutEnd === '') || ($cutStart === '' && $cutEnd !== '')) {
            return ['ok' => false, 'error' => strtoupper($code) . ': Both cutoff start and cutoff end must be set together.'];
        }

        // Update optional metadata on payment_methods if provided
        if (isset($input['label']) || isset($input['description']) || isset($input['display_order']) || isset($input['icon'])) {
            $label = trim((string)($input['label'] ?? ''));
            $desc  = trim((string)($input['description'] ?? ''));
            $icon  = preg_replace('/[^a-zA-Z0-9\-_ ]/', '', trim((string)($input['icon'] ?? 'fa-credit-card')));
            if ($icon === '') {
                $icon = 'fa-credit-card';
            }
            $order = max(1, min(255, (int)($input['display_order'] ?? 10)));
            if ($label !== '') {
                try {
                    $pdo->prepare(
                        "UPDATE payment_methods
                            SET label = ?, description = ?, icon = ?, display_order = ?, is_enabled = ?
                          WHERE code = ?"
                    )->execute([$label, $desc, $icon, $order, $isEnabled ? 1 : 0, $code]);
                } catch (\Throwable $e) {
                    // ignore
                }
            }
        }

        ksrAdminSyncMethodEnabled($pdo, $code, $isEnabled);

        ksrAdminUpsertGatewaySetting($pdo, $code, 'min_amount_paise', (string)$minPaise, $adminId);
        ksrAdminUpsertGatewaySetting($pdo, $code, 'max_amount_paise', (string)$maxPaise, $adminId);
        ksrAdminUpsertGatewaySetting($pdo, $code, 'guest_allowed', $guestOk ? '1' : '0', $adminId);
        ksrAdminUpsertGatewaySetting($pdo, $code, 'maintenance_mode', $maintMode ? '1' : '0', $adminId);
        ksrAdminUpsertGatewaySetting($pdo, $code, 'maintenance_message', $maintMsg, $adminId);
        ksrAdminUpsertGatewaySetting($pdo, $code, 'cutoff_start', $cutStart, $adminId);
        ksrAdminUpsertGatewaySetting($pdo, $code, 'cutoff_end', $cutEnd, $adminId);

        // Clear any legacy per-method overrides in `settings` so payment_gateway_settings is authoritative
        foreach (['_min_amount', '_max_amount', '_maintenance_mode', '_maintenance_message', '_cutoff_start', '_cutoff_end', '_guest_allowed'] as $suffix) {
            ksrAdminDeleteGlobalSetting($pdo, $code . $suffix);
        }

        return ['ok' => true];
    }
}

if (!function_exists('ksrAdminCreatePaymentMethod')) {
    /**
     * Insert a new payment_methods row with validation.
     *
     * @return array{ok:bool, error?:string}
     */
    function ksrAdminCreatePaymentMethod(\PDO $pdo, array $input): array
    {
        $code  = strtolower(trim((string)($input['code'] ?? '')));
        $label = trim((string)($input['label'] ?? ''));
        $desc  = trim((string)($input['description'] ?? ''));
        $icon  = preg_replace('/[^a-zA-Z0-9\-_ ]/', '', trim((string)($input['icon'] ?? 'fa-credit-card')));
        if ($icon === '') {
            $icon = 'fa-credit-card';
        }
        $order     = max(1, min(255, (int)($input['display_order'] ?? 20)));
        $isEnabled = !empty($input['is_enabled']) ? 1 : 0;

        if (!preg_match('/^[a-z][a-z0-9_]{1,29}$/', $code)) {
            return ['ok' => false, 'error' => 'Method code must be 2–30 lowercase letters, digits, or underscores (starting with a letter).'];
        }
        if ($label === '' || mb_strlen($label) > 100) {
            return ['ok' => false, 'error' => 'Display label is required (max 100 characters).'];
        }

        try {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM payment_methods WHERE code = ?");
            $chk->execute([$code]);
            if ((int)$chk->fetchColumn() > 0) {
                return ['ok' => false, 'error' => "Payment method '{$code}' already exists."];
            }

            $stmt = $pdo->prepare(
                "INSERT INTO payment_methods (code, label, description, icon, is_enabled, display_order)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([$code, $label, $desc, $icon, $isEnabled, $order]);
            return ['ok' => true];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'Database error: ' . $e->getMessage()];
        }
    }
}

if (!function_exists('ksrAdminValidateTimeHHMM')) {
    function ksrAdminValidateTimeHHMM(string $val): bool
    {
        if ($val === '') {
            return true;
        }
        return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $val);
    }
}

if (!function_exists('ksrAdminNormalizePincodes')) {
    /**
     * Normalize and validate comma/whitespace-separated 6-digit pincodes.
     *
     * @return array{ok:bool, value:string, invalid:array<int,string>}
     */
    function ksrAdminNormalizePincodes(string $raw): array
    {
        $tokens = preg_split('/[\s,;]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $valid  = [];
        $bad    = [];

        foreach ($tokens as $tok) {
            $t = trim($tok);
            if ($t === '') {
                continue;
            }
            if (preg_match('/^[1-9][0-9]{5}$/', $t)) {
                $valid[$t] = true;
            } else {
                $bad[] = $t;
            }
        }

        return [
            'ok'      => empty($bad),
            'value'   => implode(',', array_keys($valid)),
            'invalid' => $bad,
        ];
    }
}
