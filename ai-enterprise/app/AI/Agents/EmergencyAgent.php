<?php
// ============================================================
// AI Enterprise — EmergencyAgent
// Emergency contact queries for India.
// Allowed tool: get_official_emergency_contacts.
// Always puts 112 first. KSR GURU JI is not an emergency dispatcher.
// ============================================================

namespace App\AI\Agents;

use App\AI\Agent;

class EmergencyAgent extends Agent
{
    public function __construct()
    {
        parent::__construct(
            'Emergency',
            ['get_official_emergency_contacts'],
            ['en', 'kn']
        );
    }

    public function handle(string $message, string $language, array $history): array
    {
        $lower = mb_strtolower($message, 'UTF-8');

        $dangerWords = ['danger', 'hurt', 'bleeding', 'chest pain', 'unconscious', 'attack', 'fire', 'assault'];

        if ($this->any($lower, $dangerWords)) {
            return [
                'text'       => $this->reply(
                    'For any immediate danger in India, call 112 right now first. KSR GURU JI is not an emergency dispatcher.',
                    'ಭಾರತದಲ್ಲಿ ತಕ್ಷಣದ ಅಪಾಯವಿದ್ದರೆ, ಮೊದಲು 112 ಗೆ ಕರೆ ಮಾಡಿ. KSR GURU JI ತುರ್ತು ದೈವವಲ್ಲ.',
                    $language
                ),
                'language'   => $language,
                'tool'       => 'get_official_emergency_contacts',
                'toolArgs'   => [],
                'escalated'  => false,
                'meta'       => ['category' => 'emergency', 'always_112_first' => true],
            ];
        }

        return [
            'text'       => $this->reply(
                'Here are official emergency contacts for India.',
                'ಭಾರತದ ಅಧಿಕೃತ ತುರ್ತು ಸಂಪರ್ಕಗಳೆಂದರೆ.',
                $language
            ),
            'language'   => $language,
            'tool'       => 'get_official_emergency_contacts',
            'toolArgs'   => [],
            'escalated'  => false,
            'meta'       => ['category' => 'emergency'],
        ];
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

    protected function reply(string $en, string $kn, string $language): string
    {
        return ($language === 'kn') ? $kn : $en;
    }
}
