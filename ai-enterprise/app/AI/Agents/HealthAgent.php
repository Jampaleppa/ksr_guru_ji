<?php
// ============================================================
// AI Enterprise — HealthAgent
// Handles symptoms, medicine info, appointments and doctor lookup.
// Safety: never diagnose; always escalate serious symptoms to human.
// ============================================================

namespace App\AI\Agents;

use App\AI\Agent;

class HealthAgent extends Agent
{
    private const URGENT_WORDS = [
        'chest pain', 'breathing', 'ಸ್ವಾಸ', 'unconscious', 'stroke',
        'severe bleeding', 'emergency', 'ಆಸ್ಪತ್ರೆಗೆ', 'ತುರ್ತು',
    ];

    public function __construct()
    {
        parent::__construct(
            'Health',
            ['lookupDoctor', 'bookAppointment', 'findMedicine'],
            ['en', 'kn']
        );
    }

    public function handle(string $message, string $language, array $history): array
    {
        $lower = mb_strtolower($message, 'UTF-8');

        $symptomWords = ['symptom', 'fever', 'cough', 'pain', 'headache', 'ಜ್ವರ', 'ಉರಿ', 'ನೋவு'];
        $doctorWords  = ['doctor', 'ವೈದ್ಯ', 'appointment', 'ಅಪಾಯ್ಮೆಂಟ್'];
        $medWords     = ['medicine', 'ಔಷಧಿ', 'drug', 'tablet', 'golii'];

        $isSymptom = self::any($lower, $symptomWords);
        $isDoctor  = self::any($lower, $doctorWords);
        $isMed     = self::any($lower, $medWords);

        $meta = ['category' => 'health', 'detected' => [], 'urgent' => false];
        if ($isSymptom) $meta['detected'][] = 'symptom';
        if ($isDoctor)  $meta['detected'][] = 'doctor';
        if ($isMed)     $meta['detected'][] = 'medicine';

        // Safety: urgent symptoms → human escalation, never tool/diagnose
        if (self::isUrgent($lower)) {
            $meta['urgent'] = true;
            return [
                'text'       => $this->reply(
                    'This sounds urgent. Please call emergency services or go to the nearest hospital immediately.',
                    'ಇದು ತುರ್ತು ರೀತಿಯಂತೆ ಕಾಣುತ್ತದೆ. ದಯವಿಟ್ಟು ತಕ್ಷಣ ಹತ್ತಿರದ ಆಸ್ಪತ್ರೆಗೆ ಹೋಗಿ ಅಥವಾ ತುರ್ತು ಸೇವೆಗೆ ಕರೆ ಮಾಡಿ.',
                    $language
                ),
                'language'   => $language,
                'escalated'  => true,
                'meta'       => $meta,
            ];
        }

        // Medicine info → tool
        if ($isMed) {
            $term = self::extractAfter($message, ['medicine', 'ಔಷಧಿ', 'tablet', 'golii', 'drug']);
            return [
                'text'       => $term ? '' : $this->reply(
                    'Which medicine would you like information about?',
                    'ನೀವು ಯಾವ ಔಷಧಿಯ ಬಗ್ಗೆ ಮಾಹಿತಿ ಬೇಕು?',
                    $language
                ),
                'language'   => $language,
                'tool'       => 'findMedicine',
                'toolArgs'   => $term ? ['query' => $term] : [],
                'escalated'  => false,
                'meta'       => $meta,
            ];
        }

        // Doctor/appointment → tool
        if ($isDoctor) {
            return [
                'text'       => $this->reply(
                    'I can help you find a doctor or book an appointment. Please share the specialty and your city.',
                    'ನಾನು ನಿಮಗೆ ವೈದ್ಯ ಹುಡುಕಲು ಅಥವಾ ಅಪಾಯ್ಮೆಂಟ್ ಬುಕ್ ಮಾಡಲು ಸಹಾಯ ಮಾಡಬಹುದು. ವಿಭಾಗ ಮತ್ತು ನಗರ ಹಂಚಿಕೊಳ್ಳಿ.',
                    $language
                ),
                'language'   => $language,
                'tool'       => 'bookAppointment',
                'toolArgs'   => [],
                'escalated'  => false,
                'meta'       => $meta,
            ];
        }

        // General health → greeting + disclaimer
        return [
            'text'       => $this->reply(
                'I can help with symptom information, finding doctors, booking appointments and medicine details. I am not a doctor — for serious concerns please consult a professional.',
                'ಜ್ವರ, ಉರಿ, ನೋವು போன்ற ಲಕ್ಷಣಗಳು, ವೈದ್ಯ ಹುಡುಕುವುದು, ಅಪಾಯ್ಮೆಂಟ್ ಬುಕ್ಕಿಂಗ್ ಮತ್ತು ಔಷಧಿ ವಿವರಗಳ ಬಗ್ಗೆ ನಾನು ಸಹಾಯ ಮಾಡಬಲ್ಲೆ. ನಾನು ವೈದ್ಯಲ್ಲ — ಗಂಭೀರವಾದರೆ ವೃತ್ತಿಪರರನ್ನು ಸಂಪರ್ಕಿಸಿ.',
                $language
            ),
            'language'   => $language,
            'escalated'  => false,
            'meta'       => $meta,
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

    private static function isUrgent(string $text): bool
    {
        return self::any($text, self::URGENT_WORDS);
    }

    private static function extractAfter(string $message, array $triggers): ?string
    {
        $tokens = preg_split('/\s+/', trim($message), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($tokens as $i => $token) {
            $tl = mb_strtolower($token, 'UTF-8');
            if (in_array($tl, $triggers, true) && isset($tokens[$i + 1])) {
                return $tokens[$i + 1];
            }
        }
        return null;
    }
}
