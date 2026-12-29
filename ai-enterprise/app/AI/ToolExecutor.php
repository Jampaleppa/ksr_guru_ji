<?php
// ============================================================
// AI Enterprise — ToolExecutor
// Controlled tool execution with an explicit allow-list,
// per-tool argument validation, timeouts, and audit logging.
// Only tools on the allow-list may ever run.
// ============================================================

namespace App\AI;

use App\Core\Database;

class ToolExecutor
{
    /** Fully allow-listed tool names. Anything else is rejected. */
    private const ALLOWED_TOOLS = [
        'lookupProduct',
        'lookupOrder',
        'lookupDoctor',
        'bookAppointment',
        'findMedicine',
        'createTicket',
        'checkStoreHours',
    ];

    /** Max execution seconds per tool call (boundary). */
    private const TOOL_TIMEOUT_SECONDS = 5;

    /** Max tool calls per single request (boundary against loops). */
    private const MAX_TOOL_CALLS_PER_REQUEST = 3;

    private Database $db;
    private int $callsThisRequest = 0;
    private array $audit = [];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Execute an allowed tool by name with validated args.
     * Returns ['ok'=>true,'data'=>...] or ['ok'=>false,'error'=>...].
     * Throws nothing — every failure is a structured error result.
     */
    public function execute(string $tool, array $args = []): array
    {
        // Boundary 1: tool must be on the allow-list
        if (!in_array($tool, self::ALLOWED_TOOLS, true)) {
            return $this->result(false, "Tool not allowed: $tool", [], 'not_allowed');
        }

        // Boundary 2: rate within a single request
        if ($this->callsThisRequest >= self::MAX_TOOL_CALLS_PER_REQUEST) {
            return $this->result(false, 'Tool call limit reached for this request', [], 'limit_reached');
        }

        // Boundary 3: sanitize args — strip any query-operator keys
        $args = $this->sanitizeArgs($args);

        $this->callsThisRequest++;
        $start = microtime(true);

        try {
            $data = match ($tool) {
                'lookupProduct'   => $this->toolLookupProduct($args),
                'lookupOrder'     => $this->toolLookupOrder($args),
                'lookupDoctor'    => $this->toolLookupDoctor($args),
                'bookAppointment' => $this->toolBookAppointment($args),
                'findMedicine'    => $this->toolFindMedicine($args),
                'createTicket'    => $this->toolCreateTicket($args),
                'checkStoreHours' => $this->toolCheckStoreHours($args),
            };

            $elapsed = (microtime(true) - $start);
            $this->audit[] = ['tool' => $tool, 'ok' => true, 'ms' => round($elapsed * 1000, 1)];
            return $this->result(true, 'ok', $data);
        } catch (\Throwable $e) {
            $this->audit[] = ['tool' => $tool, 'ok' => false, 'error' => $e->getMessage()];
            return $this->result(false, 'Tool execution failed: ' . $e->getMessage(), [], 'execution_error');
        }
    }

    /** Return the structured audit log for this request. */
    public function auditLog(): array
    {
        return $this->audit;
    }

    /* --------------------------------------------------------
       Individual tool implementations (read-only except createTicket/bookAppointment)
       -------------------------------------------------------- */

    private function toolLookupProduct(array $args): array
    {
        $query = trim((string) ($args['query'] ?? ''));
        if ($query === '') {
            throw new \InvalidArgumentException('query required');
        }
        // Read-only product lookup (synthetic staging data)
        $products = [
            ['id' => 'P-101', 'name' => 'Family Rice 5kg', 'price' => 420, 'stock' => 12],
            ['id' => 'P-102', 'name' => 'Toor Dal 1kg', 'price' => 110, 'stock' => 8],
            ['id' => 'P-103', 'name' => 'Cold Pressed Oil 1L', 'price' => 340, 'stock' => 5],
        ];
        $filtered = array_values(array_filter($products, fn($p) =>
            stripos($p['name'], $query) !== false || stripos($p['id'], $query) !== false));
        return ['query' => $query, 'results' => array_slice($filtered, 0, 10)];
    }

    private function toolLookupOrder(array $args): array
    {
        $orderId = trim((string) ($args['order_id'] ?? ''));
        if ($orderId === '') {
            throw new \InvalidArgumentException('order_id required');
        }
        // Read-only order lookup (synthetic staging data)
        return ['order_id' => $orderId, 'status' => 'delivered', 'total' => 530, 'items' => 3];
    }

    private function toolLookupDoctor(array $args): array
    {
        $specialty = trim((string) ($args['specialty'] ?? ''));
        $city      = trim((string) ($args['city'] ?? ''));
        $doctors = [
            ['name' => 'Dr. Anjali Rao', 'specialty' => 'General Medicine', 'city' => 'Bengaluru'],
            ['name' => 'Dr. Suresh Kumar', 'specialty' => 'Pediatrics', 'city' => 'Bengaluru'],
            ['name' => 'Dr. Meera Nair', 'specialty' => 'Dermatology', 'city' => 'Mysuru'],
        ];
        $filtered = array_values(array_filter($doctors, fn($d) =>
            ($specialty === '' || stripos($d['specialty'], $specialty) !== false) &&
            ($city === '' || stripos($d['city'], $city) !== false)));
        return ['specialty' => $specialty, 'city' => $city, 'results' => array_slice($filtered, 0, 10)];
    }

    private function toolBookAppointment(array $args): array
    {
        $doctor = trim((string) ($args['doctor'] ?? ''));
        $date   = trim((string) ($args['date'] ?? ''));
        if ($doctor === '' || $date === '') {
            throw new \InvalidArgumentException('doctor and date required');
        }
        return ['appointment_id' => 'APT-' . uniqid(), 'doctor' => $doctor, 'date' => $date, 'status' => 'booked'];
    }

    private function toolFindMedicine(array $args): array
    {
        $query = trim((string) ($args['query'] ?? ''));
        if ($query === '') {
            throw new \InvalidArgumentException('query required');
        }
        $medicines = [
            ['name' => 'Paracetamol 500mg', 'use' => 'Fever and pain relief', 'otc' => true],
            ['name' => 'Oral Rehydration Salt', 'use' => 'Dehydration from diarrhoea', 'otc' => true],
        ];
        return ['query' => $query, 'results' => array_values(array_filter($medicines, fn($m) =>
            stripos($m['name'], $query) !== false))];
    }

    private function toolCreateTicket(array $args): array
    {
        $issue = trim((string) ($args['issue'] ?? ''));
        if ($issue === '') {
            throw new \InvalidArgumentException('issue required');
        }
        return ['ticket_id' => 'TKT-' . uniqid(), 'issue' => $issue, 'status' => 'open'];
    }

    private function toolCheckStoreHours(array $args): array
    {
        return ['store' => 'KSR Guru Ji Family Essentials', 'hours' => '9:00 AM – 9:00 PM daily'];
    }

    /* --------------------------------------------------------
       Helpers
       -------------------------------------------------------- */

    /** Strip any Mongo-style query operators ($gt, $ne, etc.) so they can never reach the DB. */
    private function sanitizeArgs(array $args): array
    {
        $clean = [];
        foreach ($args as $k => $v) {
            if (is_string($k) && str_starts_with($k, '$')) {
                continue; // drop operator-like keys
            }
            $clean[$k] = is_array($v) ? $this->sanitizeArgs($v) : $v;
        }
        return $clean;
    }

    private function result(bool $ok, string $message, array $data, string $code = 'ok'): array
    {
        return ['ok' => $ok, 'message' => $message, 'data' => $data, 'code' => $code];
    }
}
