<?php
// ============================================================
// AI Enterprise — ToolExecutor
// Controlled tool execution with an explicit allow-list,
// per-tool argument validation, timeouts, and audit logging.
// Every state-changing tool is routed through CommerceGateway,
// so the AI layer never modifies the marketplace directly.
// ============================================================

namespace App\AI;

use App\Core\Database;
use App\Services\PublicDirectoryService;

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
        'search_public_directory',
        'get_official_emergency_contacts',
    ];

    /** Map tool -> (action, target) used when calling the CommerceGateway. */
    private const TOOL_ROUTE = [
        'lookupProduct'   => ['lookup',   'demo_marketplace'],
        'lookupOrder'     => ['lookup',   'demo_marketplace'],
        'lookupDoctor'    => ['lookup',   'demo_marketplace'],
        'findMedicine'    => ['lookup',   'demo_marketplace'],
        'checkStoreHours' => ['lookup',   'demo_marketplace'],
        'bookAppointment' => ['reserve',  'demo_marketplace'],
        'createTicket'    => ['reserve',  'demo_marketplace'],
        'search_public_directory' => ['lookup', 'public_directory'],
        'get_official_emergency_contacts' => ['lookup', 'public_directory'],
    ];

    /** Max execution seconds per tool call (boundary). */
    private const TOOL_TIMEOUT_SECONDS = 5;

    /** Max tool calls per single request (boundary against loops). */
    private const MAX_TOOL_CALLS_PER_REQUEST = 3;

    private Database $db;
    private CommerceGateway $gateway;
    private int $callsThisRequest = 0;
    private array $audit = [];

    public function __construct()
    {
        $this->db     = Database::getInstance();
        $this->gateway = new CommerceGateway();
    }

    /**
     * Execute an allowed tool by name with validated args.
     * Every call passes through CommerceGateway.route().
     * Returns ['ok'=>true,'data'=>...] or ['ok'=>false,'error'=>...].
     * Throws nothing — every failure is a structured error result.
     */
    public function execute(string $tool, array $args = [], string $agentName = 'GeneralAgent'): array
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

        [$action, $target] = self::TOOL_ROUTE[$tool];

        // Boundary 4: route through the commerce gateway (staging boundary).
        $gatewayResult = $this->gateway->route(
            $agentName,
            $tool,
            $action,
            $target,
            $args,
            fn() => $this->runTool($tool, $args),
            []
        );

        $this->callsThisRequest++;

        if (!$gatewayResult['ok']) {
            $this->audit[] = ['tool' => $tool, 'ok' => false, 'error' => $gatewayResult['error'], 'auditId' => $gatewayResult['auditId']];
            return $this->result(false, $gatewayResult['error'], [], 'gateway_rejected');
        }

        $this->audit[] = [
            'tool'     => $tool,
            'ok'       => true,
            'result'   => $gatewayResult['result'],
            'auditId'  => $gatewayResult['auditId'],
            'data'     => $gatewayResult['data'],
        ];
        return $this->result(true, $gatewayResult['result'], $gatewayResult['data'], 'ok');
    }

    /** Return the structured audit log for this request. */
    public function auditLog(): array
    {
        return $this->audit;
    }

    /* --------------------------------------------------------
       Individual tool implementations (pure business logic,
       never touches production directly — gateway guards it).
       -------------------------------------------------------- */

    private function runTool(string $tool, array $args): array
    {
        return match ($tool) {
            'lookupProduct'   => $this->toolLookupProduct($args),
            'lookupOrder'     => $this->toolLookupOrder($args),
            'lookupDoctor'    => $this->toolLookupDoctor($args),
            'bookAppointment' => $this->toolBookAppointment($args),
            'findMedicine'    => $this->toolFindMedicine($args),
            'createTicket'    => $this->toolCreateTicket($args),
            'checkStoreHours' => $this->toolCheckStoreHours($args),
            'search_public_directory' => $this->toolSearchPublicDirectory($args),
            'get_official_emergency_contacts' => $this->toolGetOfficialEmergencyContacts($args),
        };
    }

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

    private function toolSearchPublicDirectory(array $args): array
    {
        $q = trim((string) ($args['q'] ?? ''));
        $category = $args['category'] ?? null;
        $location = $args['location'] ?? null;

        try {
            $service = new PublicDirectoryService($this->db);
            return $service->search($q, $category, $location);
        } catch (\Throwable $e) {
            return $this->result(false, $e->getMessage(), [], 'search_error');
        }
    }

    private function toolGetOfficialEmergencyContacts(array $args): array
    {
        try {
            $service = new PublicDirectoryService($this->db);
            return $service->emergencyContacts();
        } catch (\Throwable $e) {
            return $this->result(false, $e->getMessage(), [], 'emergency_error');
        }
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
