<?php
// ============================================================
// AI Enterprise — StudentAgent
// Education, scholarship, schools and colleges directory queries.
// Allowed tools: search_public_directory.
// Always Kannada/English friendly; never fabricates official sources.
// ============================================================

namespace App\AI\Agents;

use App\AI\Agent;

class StudentAgent extends Agent
{
    public function __construct()
    {
        parent::__construct(
            'Student',
            ['search_public_directory'],
            ['en', 'kn']
        );
    }

    public function handle(string $message, string $language, array $history): array
    {
        $lower = mb_strtolower($message, 'UTF-8');

        $educationWords = [
            'school', 'college', 'university', 'admission', 'scholarship',
            'education', 'marksheet', 'result', 'exam', 'board', 'ಕಾಲೇಜು', 'ಶಾಲೆ',
            'ಆದ್ಮಿಷನ್', 'ಶಿಷ್ಟವೃತ್ಸೆ', 'ಶಿಕ್ಷಣ', 'ಪರೀಕ್ಷೆ', 'ಬೋರ್ಡ್',
        ];
        $officeWords   = ['office', 'tehsil', 'tahsildar', 'kacheri', 'ಪಟ್ಟೇದಾರ', 'ಕಚೇರಿ'];
        $emergencyWords = ['emergency', 'police', 'fire', 'ambulance', '112', '1098', '181', '14567', '1930'];

        $isEducation = $this->any($lower, $educationWords);
        $isOffice    = $this->any($lower, $officeWords);
        $isEmergency = $this->any($lower, $emergencyWords);

        // Emergency always wins — never delay help.
        if ($isEmergency) {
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

        if (!$isEducation || $isOffice) {
            return [
                'text'       => $this->reply(
                    'I can help with schools, colleges, scholarships and official public services.',
                    'ಶಾಲೆ, ಕಾಲೇಜು, ಶಿಷ್ಟವೃತ್ಸೆ ಮತ್ತು ಸಾರ್ವಜನಿಕ ಸೇವೆಗಳ ಬಗ್ಗೆ ನಿಮಗೆ ಸಹಾಯ ಮಾಡಬಲ್ಲೆ.',
                    $language
                ),
                'language'   => $language,
                'tool'       => 'search_public_directory',
                'toolArgs'   => ['q' => $message],
                'escalated'  => false,
                'meta'       => ['category' => 'directory'],
            ];
        }

        $q = $message;
        $category = null;
        if (self::any($lower, ['scholarship', 'ಶಿಷ್ಟವೃತ್ಸೆ'])) { $category = 'scholarships'; }
        elseif (self::any($lower, ['job', 'career', 'skill', 'internship', 'ಹೂಡಿ'])) { $category = 'jobs_skills'; }

        return [
            'text'       => $this->reply(
                'Searching the public directory for education records.',
                'ಸಾರ್ವಜನಿಕ ದಿಕ್ಸ��ದಲ್ಲಿ ಶಿಕ್ಷಣ ದಾಖಲೆಗಳನ್ನು ಹುಡುಕುತ್ತಿದ್ದೇವೆ.',
                $language
            ),
            'language'   => $language,
            'tool'       => 'search_public_directory',
            'toolArgs'   => ['q' => $q, 'category' => $category],
            'escalated'  => false,
            'meta'       => ['category' => 'education', 'search_category' => $category],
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
