<?php
// ============================================================
// AI Enterprise — LanguageDetector
// Kannada / English language policy for Stage 02.
// Detects the language of a customer message so the router can
// select an agent that replies in the same language.
// ============================================================

namespace App\AI;

class LanguageDetector
{
    // Kannada Unicode block: U+0C80–U+0CFF
    private const KANNADA_BLOCK_START = 0x0C80;
    private const KANNADA_BLOCK_END   = 0x0CFF;

    // Strong Kannada function/content words that confirm Kannada intent
    // even when mixed with English script (Kanglish).
    private const KANNADA_WORDS = [
        'ನಾನು', 'ನಿನ್ನ', 'ನಿಮ್ಮ', 'ಇದು', 'ಅದು', 'ಇಲ್ಲಿ', 'ಅಲ್ಲಿ', 'ಏನು',
        'ಹೇಗೆ', 'ಯಾವಾಗ', 'ಯಾಕೆ', 'ಹಾಗೆ', 'ನೀವು', 'ಇಷ್ಟ',
        'ಮಾಡು', 'ಕೇಳು', 'ಸಲಹೆ', 'ಮಾಹಿತಿ', 'ಸಹಾಯ', 'ಸೇವೆ',
        'ಆರ್ಡರ್', 'ಪಾವತಿ', 'ರಿಟರ್ನ್', 'ಆಸ್ಪತ್ರೆ', 'ವೈದ್ಯ',
        'ಔಷಧಿ', 'ಮನೆ', 'ಶಾಲೆ', 'ಕಾಲೇಜು', 'ಬೆಲೆ',
        'ಉತ್ಪನ್ನ', 'ಸಹಾಯ',
    ];

    // Common English function words. If these dominate, prefer English.
    private const ENGLISH_WORDS = [
        'the', 'and', 'is', 'are', 'was', 'were', 'be', 'been', 'being',
        'have', 'has', 'had', 'do', 'does', 'did', 'will', 'would', 'could',
        'should', 'may', 'might', 'can', 'cannot', 'can\'t', 'don\'t',
        'you', 'your', 'i', 'me', 'my', 'we', 'us', 'our', 'it', 'its',
        'this', 'that', 'these', 'those', 'a', 'an', 'to', 'of', 'in',
        'for', 'on', 'at', 'by', 'with', 'from', 'as', 'or', 'not',
    ];

    /**
     * Detect the language of a message.
     *
     * @return 'kn'|'en'  'kn' = Kannada (Kannada script or Kannada-dominant Kanglish),
     *                     'en' = English (default fallback)
     */
    public static function detect(string $message): string
    {
        if ($message === '' || $message === null) {
            return 'en';
        }

        $kannadaScriptCount = self::countKannadaScriptChars($message);
        $totalLetters       = self::countLetters($message);

        // Pure or mixed Kannada script present → Kannada.
        if ($kannadaScriptCount > 0) {
            $share = $totalLetters > 0 ? $kannadaScriptCount / $totalLetters : 0;
            // Even a small amount of Kannada script signals Kannada intent.
            if ($share >= 0.05) {
                return 'kn';
            }
        }

        // Kanglish: Latin script but Kannada words present.
        $knWordHits = self::countWordHits($message, self::KANNADA_WORDS);
        $enWordHits = self::countWordHits($message, self::ENGLISH_WORDS);

        if ($knWordHits > 0 && $knWordHits >= $enWordHits) {
            return 'kn';
        }

        return 'en';
    }

    /**
     * Return a human-readable language label for UI/debug.
     */
    public static function label(string $lang): string
    {
        return $lang === 'kn' ? 'Kannada' : 'English';
    }

    // ── internals ──────────────────────────────────────────────

    private static function countKannadaScriptChars(string $text): int
    {
        $count = 0;
        $len   = mb_strlen($text, 'UTF-8');
        for ($i = 0; $i < $len; $i++) {
            $cp = self::codePointAt($text, $i);
            if ($cp !== false && $cp >= self::KANNADA_BLOCK_START && $cp <= self::KANNADA_BLOCK_END) {
                $count++;
            }
        }
        return $count;
    }

    private static function countLetters(string $text): int
    {
        return (int) preg_match_all('/\p{L}/u', $text);
    }

    private static function codePointAt(string $text, int $index): int|false
    {
        $chars = preg_split('/(?<!^)(?!$)/u', $text);
        if (!isset($chars[$index])) {
            return false;
        }
        $ord = mb_ord($chars[$index], 'UTF-8');
        return is_int($ord) ? $ord : false;
    }

    private static function countWordHits(string $text, array $words): int
    {
        $lower   = mb_strtolower($text, 'UTF-8');
        $tokens  = preg_split('/[\s.,;:!?"\'\(\)\[\]{}\/\\\\]+/u', $lower);
        $tokens  = array_filter($tokens, fn($t) => $t !== '');
        $hits    = 0;
        foreach ($tokens as $token) {
            if (in_array($token, $words, true)) {
                $hits++;
            }
        }
        return $hits;
    }
}
