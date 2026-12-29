<?php
// ============================================================
// AI Enterprise — SupportAgent
// Handles order, return, refund, delivery and account issues.
// Allowed tools: lookupOrder, createTicket, escalateToHuman.
// ============================================================

namespace App\AI\Agents;

use App\AI\Agent;

class SupportAgent extends Agent
{
    public function __construct()
    {
        parent::__construct(
            'Support',
            ['lookupOrder', 'createTicket', 'escalateToHuman'],
            ['en', 'kn']
        );
    }

    public function handle(string $message, string $language, array $history): array
    {
        $lower = mb_strtolower($message, 'UTF-8');

        $orderWords   = ['order', 'ಆರ್ಡರ್', 'delivery', 'ಡೆಲಿವರಿ', 'track', 'ಶಿಪ್'];
        $returnWords  = ['return', 'ರಿಟರ್ನ್', 'refund', 'ರೀಫಂಡ್', 'cancel'];
        $ticketWords  = ['ticket', 'complaint', 'ಸಮಸ್ಯೆ', 'issue', 'problem'];

        $isOrder   = self::any($lower, $orderWords);
        $isReturn  = self::any($lower, $returnWords);
        $isTicket  = self::any($lower, $ticketWords);

        $meta = ['category' => 'support', 'detected' => []];
        if ($isOrder)   $meta['detected'][] = 'order';
        if ($isReturn)  $meta['detected'][] = 'return';
        if ($isTicket)  $meta['detected'][] = 'ticket';

        // Order lookup → tool request
        if ($isOrder && preg_match('/(order|ಆರ್ಡರ್)[\s#:]*([A-Za-z0-9_-]+)/u', $message, $m)) {
            return [
                'text'       => '',
                'language'   => $language,
                'tool'       => 'lookupOrder',
                'toolArgs'   => ['orderId' => $m[2]],
                'escalated'  => false,
                'meta'       => $meta,
            ];
        }

        // Return/refund → create ticket
        if ($isReturn) {
            return [
                'text'       => $this->reply(
                    'I can help with a return or refund. Please share your order ID and reason.',
                    'ಮರುಕೊಳ್ಳುವಿಕೆ ಅಥವಾ ರೀಫಂಡ್‌ಗೆ ಸಹಾಯ ಬೇಕೇ? ದಯವಿಟ್ಟು ನಿಮ್ಮ Order ID ಮತ್ತು ಕಾರಣ ಹಂಚಿಕೊಳ್ಳಿ.',
                    $language
                ),
                'language'   => $language,
                'tool'       => 'createTicket',
                'toolArgs'   => ['type' => 'return_refund', 'message' => $message],
                'escalated'  => false,
                'meta'       => $meta,
            ];
        }

        // General support → ticket
        if ($isTicket) {
            return [
                'text'       => $this->reply(
                    "I've noted your issue and created a support ticket. Our team will get back to you.",
                    'ನಿಮ್ಮ ಸಮಸ್ಯೆを記録し ಬೆಂಬಲ ticket ರಚಿಸಲಾಗಿದೆ. ನಮ್ಮ ತಂಡ ಶೀಘ್ರಕ್ಕೆ ಉತ್ತರಿಸುತ್ತದೆ.',
                    $language
                ),
                'language'   => $language,
                'tool'       => 'createTicket',
                'toolArgs'   => ['type' => 'support', 'message' => $message],
                'escalated'  => false,
                'meta'       => $meta,
            ];
        }

        // Default support greeting
        return [
            'text'       => $this->reply(
                'How can I help you today? You can ask about orders, returns, refunds or delivery.',
                'ಇಂದು ನನಗೆ ನಿಮಗೆ ಏನು ಸಹಾಯ ಮಾಡಬಲ್ಲೆ? Order, Return, Refund, Delivery ಬಗ್ಗೆ ಕೇಳಬಹುದು.',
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
