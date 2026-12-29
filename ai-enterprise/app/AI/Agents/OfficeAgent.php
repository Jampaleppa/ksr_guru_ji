<?php
// ============================================================
// AI Enterprise — OfficeAgent
// Public office / citizen-service directory queries.
// Allowed tool: search_public_directory.
// ============================================================

namespace App\AI\Agents;

use App\AI\Agent;

class OfficeAgent extends Agent
{
    public function __construct()
    {
        parent::__construct(
            'Office',
            ['search_public_directory'],
            ['en', 'kn']
        );
    }

    public function handle(string $message, string $language, array $history): array
    {
        $lower = mb_strtolower($message, 'UTF-8');

        $officeWords = [
            'office', 'tehsil', 'tahsildar', 'district', 'collector', 'sub registrar',
            'panchayat', 'municipality', 'citizen service', 'seva sindhu', 'kiosk',
            'ದ Canada', 'ಪಟ್ಟೇದಾರ', 'ತಹಶೀಲ್ದಾರ', 'ಜಿಲ್ಲೆ', 'ಕಚೇರಿ', 'ಸಾರ್ವಜನಿಕ',
        ];
        $emergencyWords = ['emergency', 'police', 'fire', 'ambulance', '112', '1098', '181', '14567', '1930'];

        if ($this->any($lower, $emergencyWords)) {
            return [
                'text'       => $this->reply(
                    'For any immediate danger in India, call 112 right now first.',
                    'ಭಾರತದಲ್ಲಿ ತಕ್ಷಣದ ಅಪಾಯವಿದ್ದರೆ, ಮೊದಲು 112 ಗೆ ಕರೆ ಮಾಡಿ.',
                    $language
                ),
                'language'   => $language,
                'tool'       => 'get_official_emergency_contacts',
                'toolArgs'   => [],
                'escalated'  => false,
                'meta'       => ['category' => 'emergency', 'always_112_first' => true],
            ];
        }

        if (!$this->any($lower, $officeWords)) {
            return [
                'text'       => $this->reply(
                    'I can help with Gadag district offices and public services.',
                    'ಗದಾಗ ಜಿಲ್ಲೆಯ ಕಚೇರಿ ಮತ್ತು ಸಾರ್ವಜನಿಕ ಸೇವೆಗಳ ಬಗ್ಗೆ ನಿಮಗೆ ಸಹಾಯ ಮಾಡಬಲ್ಲೆ.',
                    $language
                ),
                'language'   => $language,
                'tool'       => 'search_public_directory',
                'toolArgs'   => ['q' => $message],
                'escalated'  => false,
                'meta'       => ['category' => 'offices'],
            ];
        }

        return [
            'text'       => $this->reply(
                'Searching public office records.',
                'ಸಾರ್ವಜನಿಕ ಕಚೇರಿ ದಾಖಲೆಗಳನ್ನು ಹುಡುಕುತ್ತಿದ್ದೇವೆ.',
                $language
            ),
            'language'   => $language,
            'tool'       => 'search_public_directory',
            'toolArgs'   => ['q' => $message, 'category' => 'offices'],
            'escalated'  => false,
            'meta'       => ['category' => 'offices'],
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
