<?php
// ============================================================
// AI Enterprise — AgentRegistry
// Registers agents by category, provides lookup by category,
// language-based fallback, and available tools per agent.
// ============================================================

namespace App\AI;

use App\AI\Agents\CommerceAgent;
use App\AI\Agents\EmergencyAgent;
use App\AI\Agents\GeneralAgent;
use App\AI\Agents\HealthAgent;
use App\AI\Agents\OfficeAgent;
use App\AI\Agents\StudentAgent;
use App\AI\Agents\SupportAgent;

class AgentRegistry
{
    /** @var array<string, Agent> */
    private array $agents = [];

    /** @var array<string, array<string>> tools by agent category */
    private array $agentTools = [];

    /** @var array<string, string> language fallback chain per category */
    private array $languageFallback = [
        'Support'  => ['kn', 'en'],
        'Commerce' => ['kn', 'en'],
        'Health'   => ['kn', 'en'],
        'General'  => ['kn', 'en'],
        'Student'  => ['kn', 'en'],
        'Office'   => ['kn', 'en'],
        'Emergency'=> ['kn', 'en'],
    ];

    public function __construct()
    {
        $this->register(new SupportAgent());
        $this->register(new CommerceAgent());
        $this->register(new HealthAgent());
        $this->register(new GeneralAgent());
        $this->register(new StudentAgent());
        $this->register(new OfficeAgent());
        $this->register(new EmergencyAgent());
    }

    public function register(Agent $agent): void
    {
        $name = $agent->name();
        $this->agents[$name] = $agent;
        $this->agentTools[$name] = $agent->capabilities();
    }

    /** Return agent by exact category name, null if missing */
    public function get(string $category): ?Agent
    {
        return $this->agents[$category] ?? null;
    }

    /** Return all registered agent categories */
    public function categories(): array
    {
        return array_keys($this->agents);
    }

    /** Return tools allowed for a given category */
    public function toolsFor(string $category): array
    {
        return $this->agentTools[$category] ?? [];
    }

    /**
     * Choose the agent category for a message based on detected category hint.
     * Falls back to General when no hint matches.
     */
    public function selectCategory(string $categoryHint): string
    {
        $normalized = ucfirst(strtolower(trim($categoryHint)));
        return isset($this->agents[$normalized]) ? $normalized : 'General';
    }

    /** Preferred language order for a category (Kannada first, then English) */
    public function languageChain(string $category): array
    {
        return $this->languageFallback[$category] ?? ['en', 'kn'];
    }

    public function count(): int
    {
        return count($this->agents);
    }
}
