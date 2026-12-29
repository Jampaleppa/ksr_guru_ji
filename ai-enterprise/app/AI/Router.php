<?php
// ============================================================
// AI Enterprise — Router
// Central message router: language detection -> agent selection
// -> approved tool execution -> response or human escalation.
// ============================================================

namespace App\AI;

use App\Core\Database;

class Router
{
    private LanguageDetector $language;
    private AgentRegistry  $registry;
    private ToolExecutor   $tools;
    private Database       $db;

    public function __construct()
    {
        $this->language = new LanguageDetector();
        $this->registry = new AgentRegistry();
        $this->tools    = new ToolExecutor();
        $this->db       = Database::getInstance();
    }

    /**
     * Route a customer message end-to-end.
     * Returns a structured response array ready for JSON output.
     */
    public function route(string $message, ?string $preferredLanguage = null): array
    {
        $message = trim($message);
        if ($message === '') {
            return $this->errorResponse('Empty message', 'empty_message');
        }

        // Step 1: language detection (Kannada/English policy)
        $detected = $this->language->detect($message);
        $language = $preferredLanguage !== null && in_array($preferredLanguage, ['en', 'kn'], true)
            ? $preferredLanguage
            : $detected['language'];

        // Step 2: detect intent category to pick an agent
        $categoryHint = $this->detectCategoryHint($message);

        // Step 3: select agent from registry
        $agentCategory = $this->registry->selectCategory($categoryHint);
        $agent = $this->registry->get($agentCategory);

        if ($agent === null) {
            return $this->errorResponse('No agent available for category: ' . $agentCategory, 'no_agent');
        }

        // Step 4: let the agent handle the message (may use allowed tools internally)
        $agentResult = $agent->handle($message, $language, []);

        // Step 5: if agent wants to use a tool, execute it through the bounded executor
        $toolResults = [];
        if (!empty($agentResult['tool_calls'])) {
            foreach ($agentResult['tool_calls'] as $call) {
                $toolName = $call['tool'] ?? '';
                $toolArgs = $call['args'] ?? [];
                // Boundary: tool must be allowed for this agent
                if (!in_array($toolName, $this->registry->toolsFor($agentCategory), true)) {
                    $toolResults[] = ['tool' => $toolName, 'ok' => false, 'error' => 'Tool not allowed for this agent'];
                    continue;
                }
                $toolResults[] = $this->tools->execute($toolName, $toolArgs);
            }
        }

        // Step 6: escalate if the agent or any tool requested human escalation
        $escalated = !empty($agentResult['escalated']) || $this->needsEscalation($message, $agentResult);

        // Step 7: audit log entry
        $this->audit($message, $language, $agentCategory, $escalated, $toolResults);

        return [
            'ok'           => true,
            'language'     => $language,
            'detected'     => $detected,
            'agent'        => $agentCategory,
            'escalated'    => $escalated,
            'text'         => $agentResult['text'] ?? 'I could not process that.',
            'tool_results' => $toolResults,
            'meta'         => $agentResult['meta'] ?? [],
            'audit'        => $this->tools->auditLog(),
        ];
    }

    /** List registered agents and their allowed tools (for the API demo UI). */
    public function agents(): array
    {
        $list = [];
        foreach ($this->registry->categories() as $cat) {
            $list[] = [
                'category' => $cat,
                'tools'    => $this->registry->toolsFor($cat),
                'languages'=> $this->registry->languageChain($cat),
            ];
        }
        return $list;
    }

    /* --------------------------------------------------------
       Intent detection (keyword-based, kept lightweight for demo)
       -------------------------------------------------------- */

    private function detectCategoryHint(string $message): string
    {
        $lower = mb_strtolower($message, 'UTF-8');

        $support = ['ticket', 'issue', 'complaint', 'refund', 'ಬೆಂಬಲ', 'ಪರಿಶೋಧನೆ'];
        $commerce= ['product', 'price', 'buy', 'order', 'stock', 'ಉತ್ಪನ್ನ', 'ಬೆಲೆ', 'ಆರ್ಡರ್'];
        $health  = ['doctor', 'appointment', 'medicine', 'health', 'ವೈದ್ಯ', 'ಅಪಾಯ್ಮೆಂಟ್', 'ಔಷಧಿ', 'ಆರೋಗ್ಯ'];
        $student = ['school', 'college', 'scholarship', 'exam', 'result', 'admission', 'fee', 'ಕಾಲೇಜು', 'ಶಾಲೆ', 'ಶಿಷ್ಯವೃತ್ತಿ', 'ಪರೀಕ್ಷೆ', 'ಪ್ರವೇಶ'];
        $office  = ['office', 'tehsil', 'tahsildar', 'district', 'collector', 'panchayat', 'municipality', 'seva sindhu', 'ಕಚೇರಿ', 'ತಹಶೀಲ್ದಾರ', 'ಜಿಲ್ಲೆ'];
        $emergency = ['emergency', 'police', 'fire', 'ambulance', '112', '1098', '181', '14567', '1930'];

        if (self::any($lower, $emergency)) return 'Emergency';
        if (self::any($lower, $support)) return 'Support';
        if (self::any($lower, $commerce)) return 'Commerce';
        if (self::any($lower, $health))   return 'Health';
        if (self::any($lower, $student))  return 'Student';
        if (self::any($lower, $office))   return 'Office';
        return 'General';
    }

    private static function any(string $text, array $words): bool
    {
        foreach ($words as $w) {
            if (mb_stripos($text, $w, 0, 'UTF-8') !== false) {
                return true;
            }
        }
        return false;
    }

    private function needsEscalation(string $message, array $agentResult): bool
    {
        $lower = mb_strtolower($message, 'UTF-8');
        $escalateWords = ['human', 'agent', 'manager', 'ဘာဝင်း', 'ಮನುಷ್ಯ', 'talk to a person'];
        if (self::any($lower, $escalateWords)) return true;
        return !empty($agentResult['escalated']);
    }

    private function audit(string $message, string $language, string $agent, bool $escalated, array $toolResults): void
    {
        try {
            $this->db->execute(
                "INSERT INTO ai_agent_logs (message, language, agent, escalated, tool_calls, created_at)
                 VALUES (?, ?, ?, ?, ?, datetime('now'))",
                [$message, $language, $agent, $escalated ? 1 : 0, json_encode($toolResults)]
            );
        } catch (\Throwable $e) {
            // audit must never break the response
        }
    }

    private function errorResponse(string $message, string $code): array
    {
        return ['ok' => false, 'error' => $message, 'code' => $code];
    }
}
