<?php
// ============================================================
// AI Enterprise — CommerceAgent
// Handles product search, price, availability and cart help.
// Allowed tools: lookupProduct, addToCart, checkout.
// ============================================================

namespace App\AI\Agents;

use App\AI\Agent;

class CommerceAgent extends Agent
{
    public function __construct()
    {
        parent::__construct(
            'Commerce',
            ['lookupProduct', 'addToCart', 'checkout'],
            ['en', 'kn']
        );
    }

    public function handle(string $message, string $language, array $history): array
    {
        $lower = mb_strtolower($message, 'UTF-8');

        $priceWords   = ['price', 'cost', 'rate', 'ಬೆಲೆ', 'ದರ'];
        $stockWords   = ['stock', 'available', 'in stock', 'ಸಿಗುತ್ತದೆ', 'ಲಭ್ಯ'];
        $productWords = ['product', 'buy', 'ಉತ್ಪನ್ನ', 'ಒದ'];
        $cartWords    = ['cart', 'add to cart', 'ಕಾರ್ಟ್', 'checkout', 'ಪಾವತಿ'];

        $isPrice   = self::any($lower, $priceWords);
        $isStock   = self::any($lower, $stockWords);
        $isProduct = self::any($lower, $productWords);
        $isCart    = self::any($lower, $cartWords);

        $meta = ['category' => 'commerce', 'detected' => []];
        if ($isPrice)   $meta['detected'][] = 'price';
        if ($isStock)   $meta['detected'][] = 'stock';
        if ($isProduct) $meta['detected'][] = 'product';
        if ($isCart)    $meta['detected'][] = 'cart';

        // Product lookup → tool
        if ($isPrice || $isStock || $isProduct) {
            $term = self::extractProductTerm($message);
            if ($term) {
                return [
                    'text'       => '',
                    'language'   => $language,
                    'tool'       => 'lookupProduct',
                    'toolArgs'   => ['query' => $term],
                    'escalated'  => false,
                    'meta'       => $meta,
                ];
            }
            return [
                'text'       => $this->reply(
                    'Please tell me the product name you are looking for.',
                    'ನೀವು ಹುಡುಕುತ್ತಿರುವ ಉತ್ಪನ್ನದ ಹೆಸರನ್ನು ಹೇಳಿ.',
                    $language
                ),
                'language'   => $language,
                'escalated'  => false,
                'meta'       => $meta,
            ];
        }

        // Cart/checkout → checkout tool
        if ($isCart) {
            return [
                'text'       => $this->reply(
                    'I can help you place an order. Please share the items and delivery address.',
                    'ನಾನು ನಿಮಗೆ Order ಇರಿಸಲು ಸಹಾಯ ಮಾಡಬಹುದು. ವಸ್ತುಗಳು ಮತ್ತು ವಿತರಣಾ ವಿಳಾಸ ಹಂಚಿಕೊಳ್ಳಿ.',
                    $language
                ),
                'language'   => $language,
                'tool'       => 'checkout',
                'toolArgs'   => ['items' => [], 'address' => null],
                'escalated'  => false,
                'meta'       => $meta,
            ];
        }

        // Default commerce greeting
        return [
            'text'       => $this->reply(
                'Looking for a product? Ask about price, availability or how to buy.',
                'ಉತ್ಪನ್ನ ಹುಡುಕುತ್ತಿದ್ದೀರಾ? ಬೆಲೆ, ಲಭ್ಯತೆ ಅಥವಾ ಆರ್ಡರ್ ಹೇಗೆ ಮಾಡುವುದು ಬಗ್ಗೆ ಕೇಳಬಹುದು.',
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

    private static function extractProductTerm(string $message): ?string
    {
        $triggers = ['product', 'buy', 'ಬೆಲೆ', 'ಉತ್ಪನ್ನ', 'cost', 'price'];
        $tokens   = preg_split('/\s+/', trim($message), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($tokens as $i => $token) {
            $tl = mb_strtolower($token, 'UTF-8');
            if (in_array($tl, $triggers, true) && isset($tokens[$i + 1])) {
                return $tokens[$i + 1];
            }
        }
        return null;
    }
}
