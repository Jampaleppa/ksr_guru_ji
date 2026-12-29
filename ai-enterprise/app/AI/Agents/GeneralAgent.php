<?php
// ============================================================
// AI Enterprise — GeneralAgent
// Handles greetings, small talk, company info and fallback queries.
// Allowed tools: none (pure conversation). Escalates when out of scope.
// ============================================================

namespace App\AI\Agents;

use App\AI\Agent;

class GeneralAgent extends Agent
{
    public function __construct()
    {
        parent::__construct('General', [], ['en', 'kn']);
    }

    public function handle(string $message, string $language, array $history): array
    {
        $lower = mb_strtolower($message, 'UTF-8');

        $greetingWords = ['hi', 'hello', 'hey', 'good morning', 'good evening', 'ನಮಸ್ಕಾರ', 'ಹಲೋ'];
        $companyWords  = ['who are you', 'what is this', 'company', 'nsara', 'company', 'ಸಂಸ್ಥೆ'];
        $helpWords     = ['help', 'what can you do', 'ಸಹಾಯ', 'ನೀನು ಏನು'];

        $isGreeting = self::any($lower, $greetingWords);
        $isCompany  = self::any($lower, $companyWords);
        $isHelp     = self::any($lower, $helpWords);

        $meta = ['category' => 'general', 'detected' => []];
        if ($isGreeting) $meta['detected'][] = 'greeting';
        if ($isCompany)  $meta['detected'][] = 'company';
        if ($isHelp)     $meta['detected'][] = 'help';

        if ($isGreeting) {
            return [
                'text'       => $this->reply(
                    'Hello! How can I help you today?',
                    'ನಮಸ್ಕಾರ! ಇಂದು ನಾನು ನಿಮಗೆ ಹೇಗೆ ಸಹಾಯ ಮಾಡಬಹುದು?',
                    $language
                ),
                'language'   => $language,
                'escalated'  => false,
                'meta'       => $meta,
            ];
        }

        if ($isCompany) {
            return [
                'text'       => $this->reply(
                    'I am the AI assistant for KSR Guru Ji Family Essentials. I can help with support, commerce, and health queries.',
                    'ನಾನು KSR Guru Ji Family Essentials ನ AI ಸಹಾಯಕ. ನಾನು ಬೆಂಬಲ, ವಾಣಿಜ್ಯ ಮತ್ತು ಆರೋಗ್ಯ ಪ್ರಶ್ನೆಗಳಲ್ಲಿ ಸಹಾಯ ಮಾಡಬಲ್ಲೆ.',
                    $language
                ),
                'language'   => $language,
                'escalated'  => false,
                'meta'       => $meta,
            ];
        }

        if ($isHelp) {
            return [
                'text'       => $this->reply(
                    'I can answer questions, look up products, book appointments and more. Try asking about a product, an order, or a doctor.',
                    'ನಾನು ಪ್ರಶ್ನೆಗಳಿಗೆ ಉತ್ತರಿಸಬಲ್ಲೆ, ಉತ್ಪನ್ನಗಳನ್ನು ಹುಡುಕಬಲ್ಲೆ, ಅಪಾಯಿಂಟ್‌ಮೆಂಟ್ ಬುಕ್ ಮಾಡಬಲ್ಲೆ ಮತ್ತು ಇನ್ನಷ್ಟು ಸಹಾಯ ಮಾಡಬಲ್ಲೆ.',
                    $language
                ),
                'language'   => $language,
                'escalated'  => false,
                'meta'       => $meta,
            ];
        }

        // Default general reply
        return [
            'text'       => $this->reply(
                'I am here to help. You can ask about support, products, orders, or health.',
                'ನಾನು ಸಹಾಯಕ್ಕಾಗಿ ಇಲ್ಲಿದ್ದೇನೆ. ಬೆಂಬಲ, ಉತ್ಪನ್ನಗಳು, ಆರ್ಡರ್‌ಗಳು ಅಥವಾ ಆರೋಗ್ಯದ ಬಗ್ಗೆ ಕೇಳಬಹುದು.',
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
}
