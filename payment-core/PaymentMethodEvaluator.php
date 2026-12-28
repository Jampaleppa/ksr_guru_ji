<?php
declare(strict_types=1);

namespace KsrPay;

/**
 * PaymentMethodEvaluator — Real-time all-condition evaluator for payment methods.
 *
 * Single source of truth used by both:
 *  - GET/POST /api/payment/methods.php (checkout & UI real-time availability)
 *  - POST     /api/payment/create.php  (server-side enforcement)
 *  - PaymentRouter::isMethodEligible() (legacy /payment/create_payment.php)
 */
class PaymentMethodEvaluator
{
    public const DEFAULT_COD_MAX_PAISE = 200000; // ₹2,000.00
    public const DEFAULT_MIN_PAISE     = 100;    // ₹1.00

    private array $settingsCache = [];
    private array $gatewaySettingsCache = [];
    private bool $cachesLoaded = false;

    public function __construct(private readonly \PDO $pdo) {}

    /**
     * Evaluate all configured payment methods against real-time context.
     *
     * Context keys (all optional):
     *  - amount_paise (int)
     *  - amount       (float|int|string, INR — used if amount_paise not given)
     *  - currency     (string, default 'INR')
     *  - user_id      (int, 0 = guest)
     *  - is_guest     (bool)
     *  - pincode      (string)
     *  - service_type (string: grocery, doctor_consultation, doctor_assist, telehealth, etc.)
     *  - shipping_state (string: standard, express, digital, pickup, etc.)
     *  - cod_serviceable (bool|null)
     *  - now          (int unix timestamp, for testing cutoff windows)
     *
     * @return array{
     *   methods: array<int, array<string, mixed>>,
     *   context: array<string, mixed>,
     *   health: array<string, mixed>
     * }
     */
    public function evaluateAll(array $context = []): array
    {
        $this->loadCaches();

        $normalizedCtx = $this->normalizeContext($context);
        $methodRows    = $this->loadMethodRows();
        $globalMaint   = $this->checkGlobalMaintenance($normalizedCtx['now']);

        $evaluated = [];
        $anyAvailable = false;

        foreach ($methodRows as $row) {
            $item = $this->evaluateRow($row, $normalizedCtx, $globalMaint);
            if ($item['available']) {
                $anyAvailable = true;
            }
            $evaluated[] = $item;
        }

        return [
            'methods' => $evaluated,
            'context' => [
                'amount_paise'   => $normalizedCtx['amount_paise'],
                'amount_inr'     => $normalizedCtx['amount_paise'] > 0
                    ? AmountCalculator::formatINR($normalizedCtx['amount_paise'])
                    : null,
                'currency'       => $normalizedCtx['currency'],
                'is_guest'       => $normalizedCtx['is_guest'],
                'user_id'        => $normalizedCtx['user_id'],
                'pincode'        => $normalizedCtx['pincode'],
                'service_type'   => $normalizedCtx['service_type'],
                'shipping_state' => $normalizedCtx['shipping_state'],
                'evaluated_at'   => date('c', $normalizedCtx['now']),
            ],
            'health' => [
                'ok'               => $anyAvailable && $globalMaint === null,
                'maintenance_mode' => $globalMaint !== null,
                'maintenance_msg'  => $globalMaint['reason'] ?? '',
                'available_count'  => count(array_filter($evaluated, static fn(array $m): bool => $m['available'])),
                'total_count'      => count($evaluated),
            ],
        ];
    }

    /**
     * Evaluate a single payment method code against real-time context.
     * Returns the evaluated method array, or an unavailable stub if unknown.
     */
    public function evaluateOne(string $methodCode, array $context = []): array
    {
        $code = strtolower(trim($methodCode));
        $all  = $this->evaluateAll($context);

        foreach ($all['methods'] as $m) {
            if ($m['code'] === $code) {
                return $m;
            }
        }

        return [
            'code'              => $code,
            'label'             => strtoupper($code),
            'description'       => '',
            'icon'              => 'fa-credit-card',
            'display_order'     => 999,
            'is_enabled'        => false,
            'available'         => false,
            'reason_code'       => 'UNKNOWN_METHOD',
            'reason'            => "Payment method '{$code}' is not supported.",
            'condition_message' => "Payment method '{$code}' is not supported.",
            'min_amount_paise'  => self::DEFAULT_MIN_PAISE,
            'max_amount_paise'  => null,
            'min_amount'        => 1.0,
            'max_amount'        => null,
            'gateway_ready'     => false,
            'gateway_status'    => 'unknown',
            'gateway_mode'      => 'unknown',
            'checks'            => [],
        ];
    }

    /**
     * Evaluate a single method row.
     */
    private function evaluateRow(array $row, array $ctx, ?array $globalMaint): array
    {
        $code         = strtolower(trim((string)$row['code']));
        $label        = (string)($row['label'] ?? strtoupper($code));
        $description  = (string)($row['description'] ?? '');
        $icon         = (string)($row['icon'] ?? 'fa-credit-card');
        $displayOrder = (int)($row['display_order'] ?? 10);
        $dbEnabled    = (bool)($row['is_enabled'] ?? false);

        // Settings override for enabled flag (e.g. cod_enabled = 0, razorpay_enabled = 1)
        $settingEnabledKey = $code . '_enabled';
        if (array_key_exists($settingEnabledKey, $this->settingsCache)) {
            $dbEnabled = $this->parseBool($this->settingsCache[$settingEnabledKey], $dbEnabled);
        }

        $limits = $this->resolveLimits($code);
        $gw     = $this->evaluateGatewayHealth($code);

        $checks = [
            'enabled'     => $dbEnabled,
            'gateway'     => $gw['ready'],
            'currency'    => ($ctx['currency'] === 'INR'),
            'maintenance' => ($globalMaint === null),
            'guest'       => true,
            'service'     => true,
            'pincode'     => true,
            'amount'      => true,
        ];

        $available  = true;
        $reasonCode = 'OK';
        $reason     = '';

        // 1. Global maintenance / cutoff window
        if ($globalMaint !== null) {
            $available  = false;
            $reasonCode = $globalMaint['code'];
            $reason     = $globalMaint['reason'];
        }

        // 2. Method enabled flag
        if ($available && !$dbEnabled) {
            $available  = false;
            $reasonCode = 'METHOD_DISABLED';
            $reason     = "{$label} is currently disabled.";
        }

        // 3. Method-level maintenance / cutoff window
        if ($available) {
            $methodMaint = $this->checkMethodMaintenance($code, $label, $ctx['now']);
            if ($methodMaint !== null) {
                $available             = false;
                $reasonCode            = $methodMaint['code'];
                $reason                = $methodMaint['reason'];
                $checks['maintenance'] = false;
            }
        }

        // 4. Gateway credentials / readiness
        if ($available && !$gw['ready']) {
            $available  = false;
            $reasonCode = 'GATEWAY_UNCONFIGURED';
            $reason     = $gw['message'] ?: "{$label} gateway is currently unavailable.";
        }

        // 5. Currency check
        if ($available && $ctx['currency'] !== 'INR') {
            $available  = false;
            $reasonCode = 'UNSUPPORTED_CURRENCY';
            $reason     = "Currency '{$ctx['currency']}' is not supported. Only INR is accepted.";
        }

        // 6. User / guest check
        $guestAllowed = $this->isGuestAllowed($code);
        if ($ctx['is_guest'] && !$guestAllowed) {
            $checks['guest'] = false;
            if ($available) {
                $available  = false;
                $reasonCode = 'LOGIN_REQUIRED';
                $reason     = "Please sign in to pay using {$label}.";
            }
        }

        // 7. Service / shipping type rules
        if ($code === 'cod') {
            if (in_array($ctx['service_type'], ['doctor_consultation', 'doctor_assist', 'telehealth'], true)) {
                $checks['service'] = false;
                if ($available) {
                    $available  = false;
                    $reasonCode = 'SERVICE_PREPAID_ONLY';
                    $reason     = 'Doctor consultations require prepaid payment.';
                }
            } elseif (in_array($ctx['shipping_state'], ['digital', 'virtual', 'prepaid_only'], true)) {
                $checks['service'] = false;
                if ($available) {
                    $available  = false;
                    $reasonCode = 'DIGITAL_PREPAID_ONLY';
                    $reason     = 'Cash on Delivery is not available for digital or prepaid-only orders.';
                }
            }
        }

        // 8. Pincode / delivery eligibility (COD)
        if ($code === 'cod') {
            $pinCheck = $this->checkCodPincode($ctx['pincode'], $ctx['cod_serviceable']);
            if (!$pinCheck['ok']) {
                $checks['pincode'] = false;
                if ($available) {
                    $available  = false;
                    $reasonCode = $pinCheck['code'];
                    $reason     = $pinCheck['reason'];
                }
            }
        }

        // 9. Amount limits (only enforced when amount > 0 or order_amount_invalid)
        if ($ctx['has_amount']) {
            $amtPaise = $ctx['amount_paise'];
            if ($amtPaise <= 0) {
                $checks['amount'] = false;
                if ($available) {
                    $available  = false;
                    $reasonCode = 'INVALID_AMOUNT';
                    $reason     = 'Order amount must be greater than ₹0.00.';
                }
            } elseif ($limits['min_paise'] > 0 && $amtPaise < $limits['min_paise']) {
                $checks['amount'] = false;
                if ($available) {
                    $available  = false;
                    $reasonCode = 'BELOW_MIN_AMOUNT';
                    $minInr     = AmountCalculator::formatINR($limits['min_paise']);
                    $reason     = "{$label} requires a minimum order of {$minInr}.";
                }
            } elseif ($limits['max_paise'] !== null && $limits['max_paise'] > 0 && $amtPaise > $limits['max_paise']) {
                $checks['amount'] = false;
                if ($available) {
                    $available  = false;
                    $reasonCode = 'ABOVE_MAX_AMOUNT';
                    $maxInr     = AmountCalculator::formatINR($limits['max_paise']);
                    $reason     = $code === 'cod'
                        ? "Cash on Delivery is limited to orders up to {$maxInr}. Please choose UPI or Bank Transfer."
                        : "{$label} is limited to orders up to {$maxInr}.";
                }
            }
        }

        $conditionMessage = $reason !== '' ? $reason : $this->defaultReadyMessage($code, $limits);

        return [
            'code'              => $code,
            'label'             => $label,
            'description'       => $description,
            'icon'              => $icon,
            'display_order'     => $displayOrder,
            'is_enabled'        => $dbEnabled,
            'available'         => $available,
            'reason_code'       => $reasonCode,
            'reason'            => $reason,
            'condition_message' => $conditionMessage,
            'min_amount_paise'  => $limits['min_paise'],
            'max_amount_paise'  => $limits['max_paise'],
            'min_amount'        => round($limits['min_paise'] / 100, 2),
            'max_amount'        => $limits['max_paise'] !== null ? round($limits['max_paise'] / 100, 2) : null,
            'gateway_ready'     => $gw['ready'],
            'gateway_status'    => $gw['status'],
            'gateway_mode'      => $gw['mode'],
            'checks'            => $checks,
        ];
    }

    /**
     * Normalize incoming context array + fall back to active PHP session for user_id/is_guest.
     */
    private function normalizeContext(array $ctx): array
    {
        $hasAmount   = false;
        $amountPaise = 0;

        if (isset($ctx['amount_paise']) && $ctx['amount_paise'] !== '' && $ctx['amount_paise'] !== null) {
            $hasAmount   = true;
            $amountPaise = (int)$ctx['amount_paise'];
        } elseif (isset($ctx['amount']) && $ctx['amount'] !== '' && $ctx['amount'] !== null) {
            $hasAmount   = true;
            $amountPaise = AmountCalculator::toPaise((float)$ctx['amount']);
        }

        $currency = strtoupper(trim((string)($ctx['currency'] ?? 'INR')));
        if ($currency === '') {
            $currency = 'INR';
        }

        $userId = isset($ctx['user_id'])
            ? (int)$ctx['user_id']
            : SecurityManager::getActiveUserId();

        $isGuest = array_key_exists('is_guest', $ctx)
            ? (bool)$ctx['is_guest']
            : ($userId < 1);

        $pincode         = preg_replace('/[^0-9A-Za-z]/', '', trim((string)($ctx['pincode'] ?? '')));
        $serviceType     = strtolower(trim((string)($ctx['service_type'] ?? 'grocery')));
        $shippingState   = strtolower(trim((string)($ctx['shipping_state'] ?? 'standard')));
        $codServiceable  = array_key_exists('cod_serviceable', $ctx) && $ctx['cod_serviceable'] !== null
            ? (bool)$ctx['cod_serviceable']
            : null;
        $now             = isset($ctx['now']) ? (int)$ctx['now'] : time();

        return [
            'has_amount'      => $hasAmount,
            'amount_paise'    => $amountPaise,
            'currency'        => $currency,
            'user_id'         => $userId,
            'is_guest'        => $isGuest,
            'pincode'         => $pincode,
            'service_type'    => $serviceType !== '' ? $serviceType : 'grocery',
            'shipping_state'  => $shippingState !== '' ? $shippingState : 'standard',
            'cod_serviceable' => $codServiceable,
            'now'             => $now,
        ];
    }

    /**
     * Load payment_methods rows, synthesizing razorpay if configured in settings/env.
     */
    private function loadMethodRows(): array
    {
        $rows = [];
        try {
            $stmt = $this->pdo->query(
                "SELECT code, label, description, icon, is_enabled, display_order
                   FROM payment_methods
                  ORDER BY display_order ASC, id ASC"
            );
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            error_log('PaymentMethodEvaluator loadMethodRows error: ' . $e->getMessage());
        }

        $codes = array_map(static fn(array $r): string => strtolower((string)$r['code']), $rows);

        // Include razorpay if present in settings/env even if not seeded in payment_methods
        if (!in_array('razorpay', $codes, true)) {
            $rzpConfigured = isset($this->settingsCache['razorpay_enabled'])
                || !empty($this->settingsCache['razorpay_key_id'])
                || !empty(getenv('RAZORPAY_KEY_ID'));
            if ($rzpConfigured) {
                $rows[] = [
                    'code'          => 'razorpay',
                    'label'         => 'Razorpay (Cards / UPI / NetBanking)',
                    'description'   => 'Pay securely online via Razorpay',
                    'icon'          => 'fa-bolt',
                    'is_enabled'    => $this->parseBool($this->settingsCache['razorpay_enabled'] ?? '1', true) ? 1 : 0,
                    'display_order' => 5,
                ];
            }
        }

        usort($rows, static fn(array $a, array $b): int => ((int)($a['display_order'] ?? 10)) <=> ((int)($b['display_order'] ?? 10)));
        return $rows;
    }

    /**
     * Load `settings` and `payment_gateway_settings` once per evaluator instance.
     */
    private function loadCaches(): void
    {
        if ($this->cachesLoaded) {
            return;
        }
        $this->cachesLoaded = true;

        try {
            $stmt = $this->pdo->query("SELECT setting_key, setting_value FROM settings");
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $k = (string)($r['setting_key'] ?? '');
                if ($k !== '') {
                    $this->settingsCache[$k] = (string)($r['setting_value'] ?? '');
                }
            }
        } catch (\Throwable $e) {
            // Fallback if table uses `key`/`value` columns
            try {
                $stmt = $this->pdo->query("SELECT `key` AS setting_key, `value` AS setting_value FROM settings");
                foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                    $k = (string)($r['setting_key'] ?? '');
                    if ($k !== '') {
                        $this->settingsCache[$k] = (string)($r['setting_value'] ?? '');
                    }
                }
            } catch (\Throwable $e2) {
                // ignore
            }
        }

        try {
            $stmt = $this->pdo->query("SELECT gateway_code, setting_key, setting_value FROM payment_gateway_settings");
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $gw  = strtolower((string)($r['gateway_code'] ?? ''));
                $key = (string)($r['setting_key'] ?? '');
                if ($gw !== '' && $key !== '') {
                    $this->gatewaySettingsCache[$gw][$key] = (string)($r['setting_value'] ?? '');
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }

    private function resolveLimits(string $code): array
    {
        $minPaise = self::DEFAULT_MIN_PAISE;
        $maxPaise = ($code === 'cod') ? self::DEFAULT_COD_MAX_PAISE : null;

        // Check payment_gateway_settings (paise or INR)
        $gw = $this->gatewaySettingsCache[$code] ?? [];
        if (isset($gw['min_amount_paise']) && is_numeric($gw['min_amount_paise'])) {
            $minPaise = max(0, (int)$gw['min_amount_paise']);
        } elseif (isset($gw['min_amount']) && is_numeric($gw['min_amount'])) {
            $minPaise = max(0, AmountCalculator::toPaise((float)$gw['min_amount']));
        }

        if (isset($gw['max_amount_paise']) && is_numeric($gw['max_amount_paise']) && (int)$gw['max_amount_paise'] > 0) {
            $maxPaise = (int)$gw['max_amount_paise'];
        } elseif (isset($gw['max_amount']) && is_numeric($gw['max_amount']) && (float)$gw['max_amount'] > 0) {
            $maxPaise = AmountCalculator::toPaise((float)$gw['max_amount']);
        }

        // Check settings table overrides (in INR, e.g. cod_min_amount, cod_max_amount)
        if (isset($this->settingsCache[$code . '_min_amount']) && is_numeric($this->settingsCache[$code . '_min_amount'])) {
            $minPaise = max(0, AmountCalculator::toPaise((float)$this->settingsCache[$code . '_min_amount']));
        }
        if (isset($this->settingsCache[$code . '_max_amount']) && is_numeric($this->settingsCache[$code . '_max_amount'])) {
            $val = (float)$this->settingsCache[$code . '_max_amount'];
            $maxPaise = $val > 0 ? AmountCalculator::toPaise($val) : null;
        }

        return [
            'min_paise' => $minPaise,
            'max_paise' => $maxPaise,
        ];
    }

    private function evaluateGatewayHealth(string $code): array
    {
        $gw = $this->gatewaySettingsCache[$code] ?? [];

        if ($code === 'cod') {
            return [
                'ready'   => true,
                'status'  => 'ready',
                'mode'    => 'offline',
                'message' => '',
            ];
        }

        if ($code === 'upi') {
            $vpa = trim((string)($gw['upi_id'] ?? $gw['vpa'] ?? getenv('KSR_UPI_ID') ?: ''));
            $qr  = trim((string)($gw['qr_image_path'] ?? getenv('KSR_UPI_QR_IMAGE_PATH') ?: ''));
            $vpaOk = ($vpa !== '' && strtoupper($vpa) !== 'PLACEHOLDER' && str_contains($vpa, '@'));
            $qrOk  = ($qr !== '' && strtoupper($qr) !== 'PLACEHOLDER');
            if ($vpaOk || $qrOk) {
                return [
                    'ready'   => true,
                    'status'  => 'ready',
                    'mode'    => 'manual',
                    'message' => '',
                ];
            }
            return [
                'ready'   => false,
                'status'  => 'unconfigured',
                'mode'    => 'unconfigured',
                'message' => 'UPI merchant VPA/QR is not configured yet.',
            ];
        }

        if ($code === 'bank_transfer') {
            $acc  = trim((string)($gw['account_number'] ?? getenv('KSR_BANK_ACCOUNT_NUMBER') ?: ''));
            $ifsc = trim((string)($gw['ifsc'] ?? getenv('KSR_BANK_IFSC') ?: ''));
            $accOk  = ($acc !== '' && strtoupper($acc) !== 'PLACEHOLDER');
            $ifscOk = ($ifsc !== '' && strtoupper($ifsc) !== 'PLACEHOLDER');
            if ($accOk && $ifscOk) {
                return [
                    'ready'   => true,
                    'status'  => 'ready',
                    'mode'    => 'manual',
                    'message' => '',
                ];
            }
            return [
                'ready'   => false,
                'status'  => 'unconfigured',
                'mode'    => 'unconfigured',
                'message' => 'Merchant bank account details are not configured yet.',
            ];
        }

        if (in_array($code, ['razorpay', 'card', 'netbanking'], true)) {
            $helperPath = dirname(__DIR__) . '/razorpay_helper.php';
            if (file_exists($helperPath)) {
                require_once $helperPath;
            }
            if (class_exists('\RazorpayHelper')) {
                \RazorpayHelper::reset();
                $keyId   = \RazorpayHelper::getKeyId();
                $secret  = \RazorpayHelper::getKeySecret();
                $enabled = \RazorpayHelper::isEnabled();
                $mock    = \RazorpayHelper::isMockMode();
                if ($enabled) {
                    return [
                        'ready'   => true,
                        'status'  => 'ready',
                        'mode'    => $mock ? 'test' : 'live',
                        'message' => '',
                    ];
                }
                if (!empty($keyId) && !empty($secret)) {
                    return [
                        'ready'   => false,
                        'status'  => 'disabled',
                        'mode'    => $mock ? 'test' : 'live',
                        'message' => 'Razorpay gateway is currently disabled in settings.',
                    ];
                }
            }
            return [
                'ready'   => false,
                'status'  => 'unconfigured',
                'mode'    => 'unconfigured',
                'message' => 'Online payment gateway credentials are not configured.',
            ];
        }

        return [
            'ready'   => true,
            'status'  => 'ready',
            'mode'    => 'manual',
            'message' => '',
        ];
    }

    private function checkGlobalMaintenance(int $now): ?array
    {
        if ($this->parseBool($this->settingsCache['payment_maintenance_mode'] ?? '0', false)) {
            $msg = trim((string)($this->settingsCache['payment_maintenance_message'] ?? ''));
            return [
                'code'   => 'MAINTENANCE',
                'reason' => $msg !== '' ? $msg : 'Payments are temporarily paused for scheduled maintenance.',
            ];
        }

        $start = trim((string)($this->settingsCache['payment_cutoff_start'] ?? ''));
        $end   = trim((string)($this->settingsCache['payment_cutoff_end'] ?? ''));
        if ($start !== '' && $end !== '' && $this->isInTimeWindow($now, $start, $end)) {
            return [
                'code'   => 'CUTOFF_WINDOW',
                'reason' => "Payments are paused during daily settlement window ({$start}–{$end}).",
            ];
        }

        return null;
    }

    private function checkMethodMaintenance(string $code, string $label, int $now): ?array
    {
        $gw = $this->gatewaySettingsCache[$code] ?? [];
        $maintFlag = $gw['maintenance_mode'] ?? ($this->settingsCache[$code . '_maintenance_mode'] ?? '0');
        if ($this->parseBool($maintFlag, false)) {
            $msg = trim((string)($gw['maintenance_message'] ?? $this->settingsCache[$code . '_maintenance_message'] ?? ''));
            return [
                'code'   => 'METHOD_MAINTENANCE',
                'reason' => $msg !== '' ? $msg : "{$label} is temporarily unavailable for maintenance.",
            ];
        }

        $start = trim((string)($gw['cutoff_start'] ?? $this->settingsCache[$code . '_cutoff_start'] ?? ''));
        $end   = trim((string)($gw['cutoff_end'] ?? $this->settingsCache[$code . '_cutoff_end'] ?? ''));
        if ($start !== '' && $end !== '' && $this->isInTimeWindow($now, $start, $end)) {
            return [
                'code'   => 'METHOD_CUTOFF',
                'reason' => "{$label} is unavailable during cutoff window ({$start}–{$end}).",
            ];
        }

        return null;
    }

    private function isGuestAllowed(string $code): bool
    {
        $gw = $this->gatewaySettingsCache[$code] ?? [];
        if (array_key_exists('guest_allowed', $gw)) {
            return $this->parseBool($gw['guest_allowed'], true);
        }
        if (array_key_exists($code . '_guest_allowed', $this->settingsCache)) {
            return $this->parseBool($this->settingsCache[$code . '_guest_allowed'], true);
        }
        return true;
    }

    private function checkCodPincode(string $pincode, ?bool $explicitServiceable): array
    {
        if ($explicitServiceable === false) {
            return [
                'ok'     => false,
                'code'   => 'PINCODE_NOT_SERVICEABLE',
                'reason' => 'Cash on Delivery is not available for your delivery address.',
            ];
        }

        if ($pincode === '') {
            return ['ok' => true, 'code' => 'OK', 'reason' => ''];
        }

        $gw      = $this->gatewaySettingsCache['cod'] ?? [];
        $blocked = trim((string)($gw['blocked_pincodes'] ?? $this->settingsCache['cod_blocked_pincodes'] ?? ''));
        if ($blocked !== '') {
            $list = array_filter(array_map('trim', explode(',', $blocked)));
            if (in_array($pincode, $list, true)) {
                return [
                    'ok'     => false,
                    'code'   => 'PINCODE_BLOCKED',
                    'reason' => "Cash on Delivery is not available for pincode {$pincode}.",
                ];
            }
        }

        $allowed = trim((string)($gw['allowed_pincodes'] ?? $this->settingsCache['cod_allowed_pincodes'] ?? ''));
        if ($allowed !== '') {
            $list = array_filter(array_map('trim', explode(',', $allowed)));
            if (!in_array($pincode, $list, true)) {
                return [
                    'ok'     => false,
                    'code'   => 'PINCODE_NOT_SERVICEABLE',
                    'reason' => "Cash on Delivery is not serviceable at pincode {$pincode}.",
                ];
            }
        }

        return ['ok' => true, 'code' => 'OK', 'reason' => ''];
    }

    private function defaultReadyMessage(string $code, array $limits): string
    {
        if ($code === 'cod' && $limits['max_paise'] !== null) {
            return 'Available for orders up to ' . AmountCalculator::formatINR($limits['max_paise']) . '.';
        }
        if ($limits['max_paise'] !== null) {
            return 'Available (' . AmountCalculator::formatINR($limits['min_paise']) . ' – ' . AmountCalculator::formatINR($limits['max_paise']) . ').';
        }
        return 'Available for instant checkout.';
    }

    private function isInTimeWindow(int $now, string $startHHMM, string $endHHMM): bool
    {
        if (!preg_match('/^\d{1,2}:\d{2}$/', $startHHMM) || !preg_match('/^\d{1,2}:\d{2}$/', $endHHMM)) {
            return false;
        }
        [$sh, $sm] = array_map('intval', explode(':', $startHHMM));
        [$eh, $em] = array_map('intval', explode(':', $endHHMM));
        $curMins   = (int)date('G', $now) * 60 + (int)date('i', $now);
        $startMins = $sh * 60 + $sm;
        $endMins   = $eh * 60 + $em;

        if ($startMins <= $endMins) {
            return $curMins >= $startMins && $curMins <= $endMins;
        }
        // Overnight window (e.g. 23:30 to 00:30)
        return $curMins >= $startMins || $curMins <= $endMins;
    }

    private function parseBool(mixed $val, bool $default = false): bool
    {
        if (is_bool($val)) {
            return $val;
        }
        $s = strtolower(trim((string)$val));
        if ($s === '') {
            return $default;
        }
        if (in_array($s, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }
        if (in_array($s, ['0', 'false', 'no', 'off'], true)) {
            return false;
        }
        return $default;
    }
}
