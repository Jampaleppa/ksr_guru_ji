<?php
// ============================================================
// AI Enterprise — Agent (base class)
// Stage 02: every agent extends this. An agent declares which
// tools it is allowed to call (capabilities) and handles a
// customer message in a given language, returning a response
// plus an optional tool request or human-escalation flag.
// ============================================================

namespace App\AI;

abstract class Agent
{
    /** @var string human-readable agent name */
    protected string $name;

    /** @var string[] tool names this agent is allowed to execute */
    protected array $capabilities = [];

    /** @var string[] languages this agent can reply in ('en', 'kn') */
    protected array $languages = ['en', 'kn'];

    /** @var string default reply language when none matches */
    protected string $fallbackLanguage = 'en';

    public function __construct(string $name, array $capabilities = [], array $languages = ['en', 'kn'])
    {
        $this->name           = $name;
        $this->capabilities   = $capabilities;
        $this->languages      = $languages;
    }

    public function name(): string { return $this->name; }

    /** @return string[] */
    public function capabilities(): array { return $this->capabilities; }

    /** @return string[] */
    public function languages(): array { return $this->languages; }

    public function supportsLanguage(string $lang): bool
    {
        return in_array($lang, $this->languages, true);
    }

    /**
     * Handle a customer message.
     *
     * @param string $message     raw customer text
     * @param string $language    detected language ('en'|'kn')
     * @param array  $history     prior turns [{role, content}]
     * @return array{text:string, language:string, tool?:string, toolArgs?:array, escalated:bool, meta:array}
     */
    abstract public function handle(string $message, string $language, array $history): array;

    /**
     * Default Kannada/English canned replies so the agent never
     * fabricates when external LLMs are unavailable.
     */
    protected function reply(string $en, string $kn, string $language): string
    {
        return $language === 'kn' ? $kn : $en;
    }
}
