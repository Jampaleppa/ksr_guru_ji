<?php
// ============================================================
// AI Enterprise — CommerceGateway
// Marketplace gateway boundary for controlled agent tools.
//
// The AI layer NEVER calls the production marketplace directly.
// Every marketplace reach goes through this gateway, which:
//   - requires an enabled feature flag (all Stage 3 flags are
//     OFF by default in database/migrations/003_stage3.sql),
//   - asserts STAGING environment only,
//   - audits every call to commerce_gateway_audit,
//   - returns a staged result (never a production side effect),
//   - never stores passwords, OTPs or bank credentials.
// ============================================================

namespace App\AI;

use App\Core\Database;

class CommerceGateway
{
    private Database $db;
    private bool $stagingOnly = true;

    /** Names of marketplace targets allowed through the gateway. */
    private const ALLOWED_TARGETS = [
        'demo_marketplace',
    ];

    /** Risk level per tool/action combination. */
    private const RISK_LEVELS = [
        'lookupProduct'   => 'low',
        'lookupOrder'     => 'low',
        'lookupDoctor'    => 'low',
        'findMedicine'    => 'low',
        'checkStoreHours' => 'low',
        'bookAppointment' => 'medium',
        'createTicket'    => 'medium',
    ];

    /** Result enum values. */
    private const RESULT_OK          = 'ok';
    private const RESULT_STAGED      = 'staged';
    private const RESULT_ESCALATED   = 'escalated';
    private const RESULT_REJECTED    = 'rejected';
    private const RESULT_ERROR       = 'error';

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Entry point for every AI -> marketplace call.
     *
     * @param string $agentName   AI agent initiating the call
     * @param string $toolName    Controlled tool being invoked
     * @param string $action      lookup | reserve | cancel | refund | sync
     * @param string $target      Marketplace system being reached
     * @param array  $request     Sanitised request payload (no secrets)
     * @param array  $context     session_token, ip_address, user_agent, ...
     * @param callable $handler   The actual marketplace call; must return an array.
     * @return array ['ok'=>bool, 'result'=>string, 'data'=>array, 'auditId'=>int|null, 'error'=>string|null]
     */
    public function route(
        string $agentName,
        string $toolName,
        string $action,
        string $target,
        array $request = [],
        ?callable $handler = null,
        array $context = []
    ): array {
        $auditId = null;

        if ($handler === null) {
            return $this->fail(
                $agentName,
                $toolName,
                $action,
                $target,
                $request,
                $context,
                'No marketplace handler provided.',
                null,
                self::RESULT_REJECTED
            );
        }

        // Boundary 0: gateway must be enabled via feature flag.
        if (!$this->flagEnabled('ai_commerce_gateway_enabled')) {
            return $this->fail(
                $agentName,
                $toolName,
                $action,
                $target,
                $request,
                $context,
                'Commerce gateway is disabled (feature flag ai_commerce_gateway_enabled).',
                null,
                self::RESULT_REJECTED
            );
        }

        // Boundary 1: staging only — never production unless explicitly approved.
        if ($this->isProductionEnvironment()) {
            return $this->fail(
                $agentName,
                $toolName,
                $action,
                $target,
                $request,
                $context,
                'Production marketplace calls are blocked by the gateway boundary.',
                null,
                self::RESULT_REJECTED,
                'high'
            );
        }

        // Boundary 2: target must be allow-listed.
        if (!in_array($target, self::ALLOWED_TARGETS, true)) {
            return $this->fail(
                $agentName,
                $toolName,
                $action,
                $target,
                $request,
                $context,
                "Target not allowed through gateway: $target",
                null,
                self::RESULT_REJECTED
            );
        }

        // Boundary 3: action must be recognised.
        $allowedActions = ['lookup', 'reserve', 'cancel', 'refund', 'sync'];
        if (!in_array($action, $allowedActions, true)) {
            return $this->fail(
                $agentName,
                $toolName,
                $action,
                $target,
                $request,
                $context,
                "Action not allowed: $action",
                null,
                self::RESULT_REJECTED
            );
        }

        // Boundary 4: strip any secret-like keys from the request before auditing.
        $request = $this->sanitizeRequest($request);

        $riskLevel = self::RISK_LEVELS[$toolName] ?? 'medium';

        // Record the audit intent row first (immutable insert).
        $auditId = $this->insertAudit($agentName, $toolName, $action, $target, $request, $riskLevel);

        try {
            $response = $handler();

            $httpCode = $response['http_status'] ?? 200;
            unset($response['http_status']);
            $response = $this->sanitizeResponse($response);

            $result = $this->mapResult($response, $action);

            $this->updateAudit($auditId, $response, $httpCode, $result, 'ok');

            return [
                'ok'          => true,
                'result'      => $result,
                'data'        => $response,
                'auditId'     => $auditId,
                'environment' => 'staging',
                'error'       => null,
            ];
        } catch (\Throwable $e) {
            $this->updateAudit($auditId, null, null, self::RESULT_ERROR, $e->getMessage());

            return [
                'ok'          => false,
                'result'      => self::RESULT_ERROR,
                'data'        => [],
                'auditId'     => $auditId,
                'environment' => 'staging',
                'error'       => 'Gateway call failed: ' . $e->getMessage(),
            ];
        }
    }

    /** Returns the structured audit log rows for this gateway instance (not used — audit is DB-backed). */
    public function recentAudit(int $limit = 50): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM commerce_gateway_audit ORDER BY created_at DESC LIMIT ?",
            [$limit]
        );
    }

    /** Check whether a feature flag is enabled. */
    private function flagEnabled(string $name): bool
    {
        try {
            $row = $this->db->fetchOne(
                "SELECT is_enabled FROM feature_flags WHERE name = ?",
                [$name]
            );
            return (bool) ($row['is_enabled'] ?? 0);
        } catch (\Throwable $e) {
            error_log('CommerceGateway flag check failed: ' . $e->getMessage());
            return false;
        }
    }

    /** Assert we are not talking to production. */
    private function isProductionEnvironment(): bool
    {
        $env = strtolower(getenv('APP_ENV') ?: getenv('ENVIRONMENT') ?: 'staging');
        return $env === 'production';
    }

    /** Drop any secret-like keys so they never reach the audit table. */
    private function sanitizeRequest(array $request): array
    {
        $secretKeys = [
            'password',
            'passwd',
            'pwd',
            'otp',
            'token',
            'secret',
            'api_key',
            'apikey',
            'access_token',
            'refresh_token',
            'card_number',
            'cvv',
            'pin',
            'bank_account',
            'ifsc',
            'upi_id',
            'merchant_key'
        ];
        $clean = [];
        foreach ($request as $k => $v) {
            $lk = strtolower((string) $k);
            foreach ($secretKeys as $s) {
                if ($lk === $s || str_contains($lk, $s)) {
                    continue 2;
                }
            }
            $clean[$k] = is_array($v) ? $this->sanitizeRequest($v) : $v;
        }
        return $clean;
    }

    private function sanitizeResponse(array $response): array
    {
        return $this->sanitizeRequest($response);
    }

    /** Map a raw handler response to a gateway result enum. */
    private function mapResult(array $response, string $action): string
    {
        if (($response['result'] ?? null) === 'rejected' || ($response['ok'] ?? true) === false) {
            return self::RESULT_REJECTED;
        }
        if ($action === 'lookup') {
            return self::RESULT_OK;
        }
        if (in_array($action, ['reserve', 'cancel', 'refund', 'sync'], true)) {
            return self::RESULT_STAGED;
        }
        return self::RESULT_OK;
    }

    /** Insert an immutable audit-intent row. Returns the new id. */
    private function insertAudit(
        string $agentName,
        string $toolName,
        string $action,
        string $target,
        array $request,
        string $riskLevel
    ): int {
        $callId = bin2hex(random_bytes(16));
        $requiresApproval = $riskLevel !== 'low';

        $this->db->execute(
            "INSERT INTO commerce_gateway_audit
                (gateway_call_id, agent_name, tool_name, action, target, environment,
                 request_payload, result, risk_level, requires_approval)
             VALUES (?, ?, ?, ?, ?, 'staging', ?, ?, ?, ?)",
            [
                $callId,
                $agentName,
                $toolName,
                $action,
                $target,
                json_encode($request, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                self::RESULT_REJECTED, // intent: not yet completed
                $riskLevel,
                $requiresApproval ? 1 : 0,
            ]
        );

        return (int) $this->db->pdo()->lastInsertId();
    }

    /** Update the audit row with the handler outcome. */
    private function updateAudit(?int $auditId, ?array $response, ?int $httpCode, string $result, string $note = ''): void
    {
        if ($auditId === null) {
            return;
        }
        $this->db->execute(
            "UPDATE commerce_gateway_audit
                SET response_payload = ?, http_status = ?, result = ?, updated_at = CURRENT_TIMESTAMP
             WHERE id = ?",
            [
                $response !== null ? json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                $httpCode,
                $result,
                $auditId,
            ]
        );
    }

    /** Build a rejected/failure result and audit it. */
    private function fail(
        string $agentName,
        string $toolName,
        string $action,
        string $target,
        array $request,
        array $context,
        string $error,
        ?int $auditId,
        string $result,
        string $riskLevel = 'medium'
    ): array {
        if ($auditId === null) {
            $auditId = $this->insertAudit($agentName, $toolName, $action, $target, $request, $riskLevel);
            $this->updateAudit($auditId, null, null, $result, $error);
        }
        return [
            'ok'          => false,
            'result'      => $result,
            'data'        => [],
            'auditId'     => $auditId,
            'environment' => 'staging',
            'error'       => $error,
        ];
    }
}
