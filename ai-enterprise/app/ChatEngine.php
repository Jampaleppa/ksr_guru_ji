<?php
// ============================================================
// AI Chat Engine — Intelligent Problem-Solving AI
// Handles: Student, Office, Programming, Business, General
// ============================================================

namespace App\AI;

use App\Core\Database;

class ChatEngine
{
    private Database $db;
    private array $config;
    private string $sessionToken;

    // Built-in AI knowledge categories
    private array $categories = [
        'student'  => ['exam', 'study', 'homework', 'college', 'school', 'career', 'scholarship', 'marks', 'grade', 'university', 'course', 'teacher', 'class', 'project', 'assignment', 'research', 'thesis', 'internship', 'campus', 'education', 'learn', 'book', 'test', 'quiz', 'lecture', 'degree', 'diploma', 'certificate', 'skill', 'training', 'competitive', 'JEE', 'NEET', 'UPSC', 'CAT', 'GATE', 'GRE', 'IELTS', 'TOEFL'],
        'office'   => ['work', 'office', 'job', 'salary', 'HR', 'meeting', 'email', 'tax', 'legal', 'contract', 'company', 'employee', 'resume', 'interview', 'promotion', 'transfer', 'leave', 'policy', 'deadline', 'report', 'presentation', 'client', 'customer', 'complaint', 'invoice', 'payment', 'vendor', 'official', 'government'],
        'programming'=> ['code', 'bug', 'error', 'programming', 'database', 'developer', 'python', 'javascript', 'php', 'html', 'css', 'java', 'c++', 'git', 'api', 'syntax', 'framework', 'frontend', 'backend', 'fullstack', 'react', 'node', 'django', 'laravel', 'sql', 'nosql', 'exception', 'stacktrace'],
        'business' => ['startup', 'marketing', 'sales', 'business', 'funding', 'product', 'company', 'strategy', 'finance', 'revenue', 'profit', 'customer', 'enterprise', 'equity', 'pitch', 'investor', 'growth', 'competitor', 'niche', 'monetize', 'pricing'],
        'customer_support' => ['ksr', 'guru', 'app', 'problem', 'support', 'help', 'login', 'password', 'payment', 'upi', 'qr', 'utr', 'cod', 'cash', 'bank', 'razorpay', 'delivery', 'shipping', 'charge', 'fee', 'free', 'refund', 'return', 'cancel', 'account', 'issue', 'order', 'track', 'status', 'price', 'rate', 'available', 'product', 'tomato', 'onion', 'milk', 'rice', 'parcel', 'doctor', 'medicine', 'whatsapp', 'invoice', 'bill', 'receipt', 'contact', 'phone', 'ಕನ್ನಡ', 'ಬೆಲೆ', 'ಆರ್ಡರ್'],
    ];

    // Intelligent response templates for common topics
    private array $smartResponses = [
        // Greetings
        'greeting' => [
            'patterns' => ['hello', 'hi', 'hey', 'namaste', 'good morning', 'good afternoon', 'good evening', 'howdy', 'greetings', 'ಯಾವುದಾದರೂ', 'ಹಲೋ', 'ನಮಸ್ಕಾರ'],
            'responses' => [
                "Hello! 👋 Welcome to KSR GURU JI AI Assistant. I'm here to help you with:\n\n🎓 **Student Problems** — Exam prep, career guidance, study tips\n💼 **Office/Work Problems** — Workplace issues, productivity, goals\n💻 **Programming Problems** — Debugging error, code logic, syntax\n📈 **Business Problems** — Growth strategy, sales, startup advice\n🌐 **General Q&A** — Life hacks, translation, queries\n\nHow can I help you today?",
                "Namaste! 🙏 I'm your AI assistant. Tell me what's on your mind — whether it's about studies, work, programming, business, or general life, I'm here to help!",
            ],
        ],
        // Thanks
        'thanks' => [
            'patterns' => ['thank', 'thanks', 'thank you', 'thx', 'appreciate', 'grateful', 'helpful', 'ಧನ್ಯವಾದ', 'ಧನ್ಯವಾದಗಳು'],
            'responses' => [
                "You're welcome! 😊 Happy I could help. Feel free to ask me anything else anytime!",
                "Glad I could assist! 🌟 Don't hesitate to reach out if you need more help.",
            ],
        ],
        // Goodbye
        'goodbye' => [
            'patterns' => ['bye', 'goodbye', 'see you', 'later', 'exit', 'quit', 'close', 'ಹೋಗಿ ಬರುತ್ತೇನೆ', 'ಹೋಗ್ತೀನಿ'],
            'responses' => [
                "Goodbye! 👋 Take care and remember — you've got this! Feel free to come back anytime.",
                "See you later! 🌟 Wishing you all the best. The AI is always here when you need it!",
            ],
        ],
    ];

    public function __construct(?string $sessionToken = null)
    {
        $this->db = Database::getInstance();
        $configPath = file_exists(__DIR__ . '/../app.php') ? __DIR__ . '/../app.php' : __DIR__ . '/../../config/app.php';
        $allConfig = require $configPath;
        $this->config = $allConfig['ai'];
        if (empty($this->config['gemini_api_key'])) {
            $envKey = getenv('GEMINI_API_KEY') ?: '';
            if ($envKey !== '') {
                $this->config['gemini_api_key'] = $envKey;
            } else {
                $this->config['gemini_api_key'] = $this->loadGeminiKeyFromStoreSettings();
            }
        }
        $this->sessionToken = $sessionToken ?? bin2hex(random_bytes(32));
    }

    private function loadGeminiKeyFromStoreSettings(): string
    {
        try {
            $mainDbFile = __DIR__ . '/../../includes/db.php';
            if (is_file($mainDbFile)) {
                require_once $mainDbFile;
                if (function_exists('getDBConnection')) {
                    $mainPdo = getDBConnection();
                    $stmt = $mainPdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'gemini_api_key' LIMIT 1");
                    $stmt->execute();
                    $val = trim((string)$stmt->fetchColumn());
                    if ($val !== '') {
                        return $val;
                    }
                }
            }
        } catch (\Throwable $e) {
        }
        return '';
    }

    /**
     * Process a user message and generate an AI response
     */
    public function chat(
        string $message, 
        ?string $category = null, 
        ?int $userId = null, 
        ?string $sessionUuid = null, 
        string $language = 'en', 
        ?string $model = null, 
        ?array $imageData = null
    ): array {
        $startTime = microtime(true);
        $message = trim($message);

        if (empty($message) && empty($imageData)) {
            return $this->formatResponse("Please type a message or upload an image to get help! 😊", 'general', 0);
        }

        // Detect category if not provided or set to general
        if ($category === null || $category === 'general') {
            $category = $this->detectCategory($message);
        }

        // Get or create chat session
        $sessionId = $this->getOrCreateSession($userId, $category, $sessionUuid);
        $session = $this->db->fetchOne("SELECT uuid, title FROM ai_chat_sessions WHERE id = ?", [$sessionId]);
        $activeUuid = $session ? $session['uuid'] : $sessionUuid;

        // Process and save local image if uploaded
        $imageUrl = null;
        if (!empty($imageData) && !empty($imageData['data']) && !empty($imageData['mime'])) {
            $imageUrl = $this->saveBase64Image($imageData['data'], $imageData['mime']);
        }

        // Save user message (with image url in metadata if present)
        $this->saveMessage($sessionId, 'user', $message, 'user', 1.0, $imageUrl);

        // Update session title on first message
        $this->updateSessionTitleIfNeeded($sessionId, $message);

        // Build conversation context from prior turns (multi-turn memory)
        $history = $this->getRecentTurns($sessionId);

        // Generate response
        $response = $this->generateResponse($message, $category, $language, $model, $imageData, $history);

        // Save AI response
        $this->saveMessage($sessionId, 'assistant', $response['content'], $response['model'] ?? 'builtin', $response['confidence'] ?? 0.85);

        // Update session message count
        $this->db->execute(
            "UPDATE ai_chat_sessions SET message_count = message_count + 2, updated_at = NOW() WHERE id = ?",
            [$sessionId]
        );

        $elapsed = round((microtime(true) - $startTime) * 1000);

        return [
            'success'       => true,
            'message'       => $response['content'],
            'category'      => $category,
            'confidence'    => $response['confidence'] ?? 0.85,
            'model'         => $response['model'] ?? 'builtin',
            'provider'      => $response['provider'] ?? 'builtin',
            'session_id'    => $sessionId,
            'session_uuid'  => $activeUuid,
            'session_token' => $this->sessionToken,
            'response_ms'   => $elapsed,
            'suggestions'   => $response['suggestions'] ?? [],
        ];
    }

    /**
     * Fetch the last N conversation turns for context (multi-turn memory).
     * Returns Gemini-style [{role, parts:[{text}]}] entries, oldest first.
     */
    private function getRecentTurns(int $sessionId, ?int $limit = null): array
    {
        $limit = $limit ?? (int) ($this->config['context_turns'] ?? 10);
        if ($sessionId <= 0 || $limit <= 0) {
            return [];
        }

        try {
            $rows = $this->db->fetchAll(
                "SELECT role, content FROM ai_chat_messages
                 WHERE session_id = ? AND role IN ('user','assistant') AND content <> ''
                 ORDER BY id DESC LIMIT " . ($limit * 2),
                [$sessionId]
            );
            $rows = array_reverse($rows);

            $turns = [];
            foreach ($rows as $row) {
                // The current user message was already saved, so drop the very last one
                // to avoid duplicating it (it is sent explicitly as the live turn).
                $turns[] = [
                    'role'  => $row['role'] === 'assistant' ? 'model' : 'user',
                    'parts' => [['text' => (string) $row['content']]],
                ];
            }

            // Remove trailing (current) user turn — replaced by the live message
            if (!empty($turns) && end($turns)['role'] === 'user') {
                array_pop($turns);
            }

            return $turns;
        } catch (\Exception $e) {
            error_log("Context build error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Decode and save base64 image data to local uploads folder
     */
    private function saveBase64Image(string $base64Data, string $mimeType): ?string
    {
        try {
            $extension = 'png';
            if (strpos($mimeType, 'jpeg') !== false || strpos($mimeType, 'jpg') !== false) {
                $extension = 'jpg';
            } elseif (strpos($mimeType, 'webp') !== false) {
                $extension = 'webp';
            } elseif (strpos($mimeType, 'gif') !== false) {
                $extension = 'gif';
            }

            // Target directory: root/ai-enterprise/storage/uploads/
            $uploadDir = __DIR__ . '/../../storage/uploads/';
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0755, true);
            }

            $filename = 'img_' . uniqid() . '_' . time() . '.' . $extension;
            $filepath = $uploadDir . $filename;

            // Strip prefix if the frontend sent the whole data URI
            $cleanBase64Data = $base64Data;
            if (preg_match('/^data:([^;]+);base64,(.*)$/', $base64Data, $matches)) {
                $cleanBase64Data = $matches[2];
            }

            $decoded = base64_decode($cleanBase64Data);
            if ($decoded === false) {
                return null;
            }

            file_put_contents($filepath, $decoded);
            return 'storage/uploads/' . $filename;
        } catch (\Exception $e) {
            error_log("Failed to save base64 image: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Update title of chat session based on first user message
     */
    private function updateSessionTitleIfNeeded(int $sessionId, string $message): void
    {
        try {
            $chatCount = (int) $this->db->fetchColumn("SELECT COUNT(*) FROM ai_chat_messages WHERE session_id = ?", [$sessionId]);
            // Counts 1 since user's message has already been written
            if ($chatCount == 1 && !empty($message)) {
                $title = trim(preg_replace('/\s+/', ' ', $message));
                if (mb_strlen($title) > 30) {
                    $title = mb_substr($title, 0, 27) . '...';
                }
                $this->db->execute(
                    "UPDATE ai_chat_sessions SET title = ? WHERE id = ?",
                    [$title ?: "New Chat", $sessionId]
                );
            }
        } catch (\Exception $e) {
            error_log("Failed to update session title: " . $e->getMessage());
        }
    }

    /**
     * Detect problem category from message content
     */
    private function detectCategory(string $message): string
    {
        $messageLower = strtolower($message);
        $scores = ['student' => 0, 'office' => 0, 'programming' => 0, 'business' => 0, 'customer_support' => 0];

        foreach ($this->categories as $cat => $keywords) {
            foreach ($keywords as $keyword) {
                if (stripos($messageLower, strtolower($keyword)) !== false) {
                    $scores[$cat] += 2; // Keyword match weight
                }
            }
        }

        $maxScore = max($scores);
        if ($maxScore === 0) {
            return 'general';
        }

        return array_search($maxScore, $scores);
    }

    /**
     * Generate an intelligent response
     */
    private function generateResponse(string $message, string $category, string $language = 'en', ?string $model = null, ?array $imageData = null, array $history = []): array
    {
        // 1. If Gemini key is available, run Gemini API first for intelligent completion (supports images + context)
        if (!empty($this->config['gemini_api_key'])) {
            $apiResponse = $this->callGeminiAPI($message, $category, $language, $model, $imageData, $history);
            if ($apiResponse !== null) {
                return $apiResponse;
            }
        }

        // 2. Fallback to OpenAI API if configured
        if (!empty($this->config['openai_api_key'])) {
            $apiResponse = $this->callOpenAIAPI($message, $category, $language, $model, $history);
            if ($apiResponse !== null) {
                return $apiResponse;
            }
        }

        // 3. Fallback to Open Source AI Tools (Ollama) if running
        if (!empty($this->config['ollama_endpoint'])) {
            $apiResponse = $this->callOllamaAPI($message, $category, $language, $model, $history);
            if ($apiResponse !== null) {
                return $apiResponse;
            }
        }

        // 4. Check live store context (products, prices, order status) before pattern matching
        $storeMatches = $this->lookupStoreData($message);

        // 5. Fallback to Greetings patterns and local KB if offline / key expired
        $messageLower = strtolower($message);
        foreach ($this->smartResponses as $type => $data) {
            foreach ($data['patterns'] as $pattern) {
                if (preg_match('/\b' . preg_quote($pattern, '/') . '\b/iu', $messageLower) || mb_stripos($messageLower, $pattern) !== false && mb_strlen($messageLower) <= 25) {
                    $content = $data['responses'][array_rand($data['responses'])];
                    if ($language === 'kn') {
                        $content = "ನಮಸ್ಕಾರ! 🙏 KSR GURU JI ಗ್ರಾಹಕ ಸೇವೆಗೆ ಸುಸ್ವಾಗತ.\n\nನಾನು ನಿಮಗೆ ಇವುಗಳಲ್ಲಿ ಸಹಾಯ ಮಾಡಬಲ್ಲೆ:\n🛒 **ಉತ್ಪನ್ನಗಳು ಮತ್ತು ದೈನಂದಿನ ಬೆಲೆಗಳು**\n📦 **ಆರ್ಡರ್ ಟ್ರ್ಯಾಕಿಂಗ್ ಮತ್ತು ಡೆಲಿವರಿ**\n💳 **UPI, QR, ಬ್ಯಾಂಕ್ ಅಥವಾ COD ಪಾವತಿ ಸಹಾಯ**\n🔄 **ರಿಟರ್ನ್, ರೀಫಂಡ್ ಮತ್ತು ಇನ್‌ವಾಯ್ಸ್**\n\nನಿಮಗೆ ಯಾವ ಸಹಾಯ ಬೇಕು?";
                    } else {
                        $content = "Namaste! 🙏 Welcome to **KSR GURU JI Support & AI Assistant**.\n\nI can help you instantly with:\n🛒 **Products & Live Daily Prices**\n📦 **Order Tracking & 45-Min Delivery**\n💳 **UPI / QR Code / Bank Transfer / COD Payment Help**\n🔄 **Returns, Refunds & Invoice Copies**\n🎓💻 **General, Study, Work & Tech Questions**\n\nHow can I assist you today?";
                    }
                    return [
                        'content'    => $content,
                        'model'      => 'builtin-pattern',
                        'provider'   => 'builtin',
                        'confidence' => 0.95,
                        'suggestions'=> $this->getSuggestions($category),
                    ];
                }
            }
        }

        // 6. Search knowledge base
        $kbResponse = $this->searchKnowledgeBase($message, $category);
        if ($kbResponse !== null) {
            return [
                'content'    => $kbResponse['answer'],
                'model'      => 'builtin-kb',
                'provider'   => 'knowledge-base',
                'confidence' => 0.90,
                'suggestions'=> $this->getSuggestions($category),
            ];
        }

        // 7. Intelligent local customer support & store fallback
        return $this->generateSmartFallback($message, $category, $language, $storeMatches);
    }

    /**
     * Search the knowledge base for relevant answers (MySQL + SQLite safe)
     */
    private function searchKnowledgeBase(string $query, string $category): ?array
    {
        try {
            $driver = $this->db->pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $words = array_filter(preg_split('/\s+/', strtolower($query)), fn($w) => mb_strlen($w) >= 3);
                if (empty($words)) return null;
                $like = '%' . reset($words) . '%';
                $result = $this->db->fetchOne(
                    "SELECT * FROM ai_knowledge_base WHERE is_active = 1 AND (category = ? OR category = 'general') AND (LOWER(question) LIKE ? OR LOWER(keywords) LIKE ?) ORDER BY priority DESC LIMIT 1",
                    [$category, $like, $like]
                );
                return $result ?: null;
            }
            $sql = "SELECT *, MATCH(question, keywords) AGAINST(? IN NATURAL LANGUAGE MODE) AS relevance
                    FROM ai_knowledge_base
                    WHERE is_active = 1
                    AND (category = ? OR category = 'general')
                    AND MATCH(question, keywords) AGAINST(? IN NATURAL LANGUAGE MODE)
                    ORDER BY relevance DESC, priority DESC
                    LIMIT 1";
            $result = $this->db->fetchOne($sql, [$query, $category, $query]);

            if ($result && ($result['relevance'] ?? 0) > 0.5) {
                $this->db->execute(
                    "UPDATE ai_knowledge_base SET usage_count = usage_count + 1 WHERE id = ?",
                    [$result['id']]
                );
                return $result;
            }
        } catch (\Exception $e) {
            error_log("KB search error: " . $e->getMessage());
        }

        return null;
    }

    /**
     * Lookup live KSR store data (products, daily market rates, and user-owned order status)
     */
    private function lookupStoreData(string $message): array
    {
        $ctx = ['products' => [], 'order' => null];
        try {
            $mainDbFile = __DIR__ . '/../../includes/db.php';
            if (!is_file($mainDbFile)) return $ctx;
            require_once $mainDbFile;
            if (!function_exists('getDBConnection')) return $ctx;
            $mainPdo = getDBConnection();

            // 1. Order number lookup (scoped strictly to logged-in user or session guest orders)
            if (preg_match('/\b(KSR-\d{4}-[A-Z0-9-]+)\b/i', $message, $m)) {
                $ordNo = strtoupper($m[1]);
                $stmt = $mainPdo->prepare("SELECT id, user_id, order_number, total, status, payment_method, payment_status, created_at FROM orders WHERE UPPER(order_number) = ? LIMIT 1");
                $stmt->execute([$ordNo]);
                $ord = $stmt->fetch(\PDO::FETCH_ASSOC);
                if ($ord) {
                    $uid = $_SESSION['user_id'] ?? null;
                    $guestOrders = array_map('intval', (array)($_SESSION['ksr_guest_orders'] ?? []));
                    if (($uid !== null && (int)$ord['user_id'] === (int)$uid) || in_array((int)$ord['id'], $guestOrders, true)) {
                        $ctx['order'] = $ord;
                    }
                }
            }

            // 2. Product / Daily Market Price lookup from keywords
            $words = array_values(array_filter(
                preg_split('/[^a-z0-9]+/i', strtolower($message)),
                fn($w) => strlen($w) >= 3 && !in_array($w, ['the','and','for','with','what','price','cost','rate','have','you','order','track','help','how','can','get','from','ksr','guru'], true)
            ));
            if (!empty($words)) {
                $kw = '%' . $words[0] . '%';
                try {
                    $pStmt = $mainPdo->prepare("SELECT name, kn_name, price FROM products WHERE status = 1 AND (LOWER(name) LIKE ? OR LOWER(kn_name) LIKE ?) LIMIT 5");
                    $pStmt->execute([$kw, $kw]);
                    foreach ($pStmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                        $ctx['products'][] = ['name' => $r['name'], 'kn' => $r['kn_name'] ?? '', 'price' => (float)$r['price'], 'source' => 'catalog'];
                    }
                } catch (\Throwable $ignore) {}
                try {
                    $vStmt = $mainPdo->prepare("SELECT name, name_kn, selling_price, display_unit FROM daily_market_prices WHERE (is_available = 1 OR is_active = 1) AND (LOWER(name) LIKE ? OR LOWER(name_kn) LIKE ?) LIMIT 4");
                    $vStmt->execute([$kw, $kw]);
                    foreach ($vStmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                        $ctx['products'][] = ['name' => $r['name'] . (!empty($r['display_unit']) ? ' (' . $r['display_unit'] . ')' : ''), 'kn' => $r['name_kn'] ?? '', 'price' => (float)$r['selling_price'], 'source' => 'market'];
                    }
                } catch (\Throwable $ignore) {}
            }
        } catch (\Throwable $e) {
            error_log('ChatEngine lookupStoreData: ' . $e->getMessage());
        }
        return $ctx;
    }

    /**
     * Call Google Gemini API (multimodal, multi-turn, with model fallback)
     */
    private function callGeminiAPI(string $message, string $category, string $language = 'en', ?string $model = null, ?array $imageData = null, array $history = []): ?array
    {
        $systemPrompt = $this->getSystemPrompt($category, $language);
        $storeCtx = $this->lookupStoreData($message);
        if (!empty($storeCtx['order'])) {
            $o = $storeCtx['order'];
            $systemPrompt .= "\n\n[LIVE ORDER DATA FOR THIS USER]\nOrder #{$o['order_number']}: Status={$o['status']}, PaymentMethod={$o['payment_method']}, PaymentStatus={$o['payment_status']}, Total=₹" . number_format((float)$o['total'], 2) . ", Placed={$o['created_at']}.";
        }
        if (!empty($storeCtx['products'])) {
            $lines = array_map(fn($p) => "{$p['name']}: ₹" . number_format($p['price'], 2), array_slice($storeCtx['products'], 0, 6));
            $systemPrompt .= "\n\n[LIVE STORE PRODUCT MATCHES]\n" . implode('; ', $lines);
        }

        // Build the user turn (text + optional inline image)
        $parts = [];
        if (!empty($message)) {
            $parts[] = ['text' => $message];
        } else {
            $parts[] = ['text' => 'Analyze this image and provide helpful insights for this category: ' . $category];
        }

        if (is_array($imageData) && !empty($imageData['data']) && !empty($imageData['mime'])) {
            $base64 = $imageData['data'];
            if (preg_match('/^data:([^;]+);base64,(.*)$/', $base64, $m)) {
                $base64 = $m[2];
            }
            $parts[] = [
                'inlineData' => [
                    'mimeType' => $imageData['mime'],
                    'data'     => $base64,
                ],
            ];
        }

        // Assemble the conversation: history first, then the live user turn
        $contents = [];
        foreach ($history as $turn) {
            if (!empty($turn['parts'])) {
                $contents[] = $turn;
            }
        }
        $contents[] = ['role' => 'user', 'parts' => $parts];

        $payload = json_encode([
            'contents'          => $contents,
            'generationConfig'  => [
                'temperature'     => 0.7,
                'maxOutputTokens' => 2048,
                'topP'            => 0.95,
                'topK'            => 40,
            ],
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'safetySettings' => [
                ['category' => 'HARM_CATEGORY_HARASSMENT',        'threshold' => 'BLOCK_ONLY_HIGH'],
                ['category' => 'HARM_CATEGORY_HATE_SPEECH',       'threshold' => 'BLOCK_ONLY_HIGH'],
                ['category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'threshold' => 'BLOCK_ONLY_HIGH'],
                ['category' => 'HARM_CATEGORY_DANGEROUS_CONTENT', 'threshold' => 'BLOCK_ONLY_HIGH'],
            ],
        ], JSON_UNESCAPED_UNICODE);

        // Build the ordered list of models to attempt
        $models = array_values(array_unique(array_filter(array_merge(
            [$model],
            [$this->config['gemini_model'] ?? null],
            $this->config['gemini_fallback_chain'] ?? [],
            array_keys($this->config['gemini_models'] ?? [])
        ))));

        $lastError = null;
        foreach ($models as $m) {
            [$code, $body] = $this->rawGeminiRequest($m, $payload);

            if ($code === 200 && $body) {
                $data = json_decode($body, true);
                $text = $this->extractGeminiText($data);
                if (!empty($text)) {
                    return [
                        'content'    => $text,
                        'model'      => $m,
                        'provider'   => 'gemini',
                        'confidence' => 0.95,
                        'usage'      => $data['usageMetadata'] ?? null,
                        'suggestions'=> $this->getSuggestions($category),
                    ];
                }
                $lastError = 'empty response';
            }

            // If a specific model was explicitly requested by the client, do not
            // silently swap it — let the caller see the error instead.
            if ($model !== null && $m === $model && $code !== 200) {
                error_log("Gemini explicit model '{$m}' failed HTTP {$code}: " . substr((string) $body, 0, 300));
            }

            // Stop the chain on hard auth failures (bad/expired key) — no point retrying
            if (in_array($code, [400, 401, 403], true)) {
                error_log("Gemini auth/payload error HTTP {$code}: " . substr((string) $body, 0, 300));
                break;
            }

            $lastError = "HTTP {$code}";
            // Small backoff before trying the next model on transient errors
            usleep(120000);
        }

        if ($lastError !== null) {
            error_log("Gemini API exhausted all models. Last error: {$lastError}");
        }
        return null;
    }

    /**
     * Perform the raw HTTPS request to Gemini and return [httpCode, body].
     * Retries once on 429/500/503 (rate limit / transient overload).
     */
    private function rawGeminiRequest(string $model, string $payload, int $attempts = 2): array
    {
        $url = $this->config['gemini_endpoint'] . $model . ':generateContent?key=' . $this->config['gemini_api_key'];
        $timeout = (int) ($this->config['gemini_timeout'] ?? 45);

        for ($try = 1; $try <= $attempts; $try++) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => false,
            ]);
            $response = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);
            unset($ch); // curl_close() deprecated in PHP 8.5; handle is freed automatically

            if ($curlErr) {
                error_log("Gemini curl error for {$model}: {$curlErr}");
            }

            if ($code !== 200 && in_array($code, [429, 500, 502, 503, 504], true) && $try < $attempts) {
                usleep(400000); // 0.4s backoff then retry same model
                continue;
            }

            return [$code, $response];
        }

        return [0, null];
    }

    /**
     * Extract text from a Gemini response, tolerating multi-part answers.
     */
    private function extractGeminiText(?array $data): string
    {
        if (empty($data)) {
            return '';
        }

        $candidate = $data['candidates'][0] ?? null;
        if (!$candidate) {
            return '';
        }

        $text = '';
        foreach (($candidate['content']['parts'] ?? []) as $part) {
            if (isset($part['text'])) {
                $text .= $part['text'];
            }
        }

        // Blocked by safety filters — surface a helpful message instead of silence
        if (trim($text) === '' && !empty($candidate['finishReason']) && $candidate['finishReason'] === 'SAFETY') {
            return "I'm unable to answer that request due to safety guidelines. Please rephrase your question and I'll gladly help.";
        }

        return trim($text);
    }

    /**
     * Call OpenAI API
     */
    private function callOpenAIAPI(string $message, string $category, string $language = 'en', ?string $model = null, array $history = []): ?array
    {
        $systemPrompt = $this->getSystemPrompt($category, $language);
        $model = $model ?? $this->config['openai_model'] ?? 'gpt-4o-mini';

        $messages = [['role' => 'system', 'content' => $systemPrompt]];
        foreach ($history as $turn) {
            $role = ($turn['role'] ?? 'user') === 'model' ? 'assistant' : 'user';
            $text = $turn['parts'][0]['text'] ?? '';
            if ($text !== '') {
                $messages[] = ['role' => $role, 'content' => $text];
            }
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        $payload = json_encode([
            'model'    => $model,
            'messages' => $messages,
            'max_tokens'  => 2048,
            'temperature' => 0.7,
        ]);

        $ch = curl_init($this->config['openai_endpoint']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $this->config['openai_api_key'],
            ],
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch); // curl_close() deprecated in PHP 8.5; handle is freed automatically

        if ($httpCode === 200 && $response) {
            $data = json_decode($response, true);
            $text = $data['choices'][0]['message']['content'] ?? null;
            if ($text) {
                return [
                    'content'    => $text,
                    'model'      => $model,
                    'provider'   => 'openai',
                    'confidence' => 0.93,
                    'suggestions'=> $this->getSuggestions($category),
                ];
            }
        }

        return null;
    }

    /**
     * Call Ollama (Open Source Local AI API)
     */
    private function callOllamaAPI(string $message, string $category, string $language = 'en', ?string $model = null, array $history = []): ?array
    {
        $systemPrompt = $this->getSystemPrompt($category, $language);
        $model = $model ?? $this->config['ollama_model'] ?? 'llama3';

        $messages = [['role' => 'system', 'content' => $systemPrompt]];
        foreach ($history as $turn) {
            $role = ($turn['role'] ?? 'user') === 'model' ? 'assistant' : 'user';
            $text = $turn['parts'][0]['text'] ?? '';
            if ($text !== '') {
                $messages[] = ['role' => $role, 'content' => $text];
            }
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        $payload = json_encode([
            'model'    => $model,
            'messages' => $messages,
            'stream'   => false,
        ]);

        $ch = curl_init($this->config['ollama_endpoint']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_TIMEOUT        => 30, // Local AI inference could take a bit longer
            CURLOPT_SSL_VERIFYPEER => false,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch); // curl_close() deprecated in PHP 8.5; handle is freed automatically

        if ($httpCode === 200 && $response) {
            $data = json_decode($response, true);
            $text = $data['message']['content'] ?? null;
            if ($text) {
                return [
                    'content'    => $text,
                    'model'      => $model . ' (Open Source/Ollama)',
                    'provider'   => 'ollama',
                    'confidence' => 0.92,
                    'suggestions'=> $this->getSuggestions($category),
                ];
            }
        }

        return null;
    }

    /**
     * Generate smart fallback when Gemini API is offline / rate-limited / unconfigured
     */
    private function generateSmartFallback(string $message, string $category, string $language = 'en', array $storeCtx = []): array
    {
        $msgLower = strtolower($message);

        // 1. Live Order Lookup Match
        if (!empty($storeCtx['order'])) {
            $o = $storeCtx['order'];
            $content = $language === 'kn'
                ? "📦 **ಆರ್ಡರ್ ವಿವರಗಳು: #{$o['order_number']}**\n- ಸ್ಥಿತಿ: **" . strtoupper($o['status']) . "**\n- ಒಟ್ಟು ಮೊತ್ತ: **₹" . number_format((float)$o['total'], 2) . "**\n- ಪಾವತಿ: **" . strtoupper($o['payment_method']) . "** ({$o['payment_status']})\n\nನೇರ ಟ್ರ್ಯಾಕಿಂಗ್‌ಗಾಗಿ `/track-order.php` ಬಳಸಿ ಅಥವಾ WhatsApp (+91-8088584421) ಸಂಪರ್ಕಿಸಿ."
                : "📦 **Live Order Status: #{$o['order_number']}**\n- **Order Status:** " . ucfirst(str_replace('_', ' ', (string)$o['status'])) . "\n- **Total Amount:** ₹" . number_format((float)$o['total'], 2) . "\n- **Payment:** " . strtoupper((string)$o['payment_method']) . " (`{$o['payment_status']}`)\n\nYou can view live delivery tracking anytime on **Track Order** (`/track-order.php`) or message us on WhatsApp at **+91-8088584421**.";
            return [
                'content'    => $content,
                'model'      => 'ksr-live-support',
                'provider'   => 'ksr-store',
                'confidence' => 0.96,
                'suggestions'=> ['Track another order', 'Payment / UPI help', 'Contact WhatsApp Support'],
            ];
        }

        // 2. Live Product & Daily Price Lookup
        if (!empty($storeCtx['products'])) {
            $lines = [];
            foreach (array_slice($storeCtx['products'], 0, 5) as $p) {
                $knPart = !empty($p['kn']) ? " ({$p['kn']})" : '';
                $lines[] = "• **{$p['name']}**{$knPart} — **₹" . number_format($p['price'], 2) . "**";
            }
            $listStr = implode("\n", $lines);
            $content = $language === 'kn'
                ? "🛒 **ಲಭ್ಯವಿರುವ ಉತ್ಪನ್ನಗಳು ಮತ್ತು ಬೆಲೆಗಳು:**\n{$listStr}\n\n₹500 ಕ್ಕಿಂತ ಹೆಚ್ಚಿನ ಆರ್ಡರ್‌ಗಳಿಗೆ **ಉಚಿತ ಡೆಲಿವರಿ** ಲಭ್ಯವಿದೆ (ಇಲ್ಲದಿದ್ದರೆ ₹15). ಇವುಗಳನ್ನು ಬಂಡಿಗೆ ಸೇರಿಸಲು ಹೋಮ್ ಪೇಜ್ ಅಥವಾ ವರ್ಗಗಳ ಪುಟವನ್ನು ಬಳಸಿ!"
                : "🛒 **Here is what I found in KSR GURU JI Store:**\n{$listStr}\n\nOrders above **₹500** qualify for **Free Delivery** (otherwise ₹15 flat). Search any item from the top bar or browse our 27+ category pages to add directly to your cart!";
            return [
                'content'    => $content,
                'model'      => 'ksr-catalog-search',
                'provider'   => 'ksr-store',
                'confidence' => 0.92,
                'suggestions'=> ['Delivery charges & timing', 'Payment methods available', 'Suggest a missing product'],
            ];
        }

        // 3. Intent-based KSR GURU JI Customer Support
        if (preg_match('/(track|where.*order|my order|status|delivery boy|dispatch)/i', $msgLower)) {
            $content = $language === 'kn'
                ? "📦 **ಆರ್ಡರ್ ಟ್ರ್ಯಾಕಿಂಗ್ ಸಹಾಯ:**\n1. ನಿಮ್ಮ ಆರ್ಡರ್ ಸಂಖ್ಯೆ (`KSR-2026-XXXX`) ಯೊಂದಿಗೆ `/track-order.php` ಗೆ ಭೇಟಿ ನೀಡಿ.\n2. ನಿಮ್ಮ **My Orders** (`/orders.php`) ಪುಟದಲ್ಲಿ ಲೈವ್ ಸ್ಥಿತಿಯನ್ನು ನೋಡಬಹುದು.\n3. ಡೆಲಿವರಿ ಬಾಯ್ ಆರ್ಡರ್ ಸ್ವೀಕರಿಸಿದ ತಕ್ಷಣ WhatsApp ದೃಢೀಕರಣ ಮತ್ತು ಇನ್‌ವಾಯ್ಸ್ ಲಭ್ಯವಾಗುತ್ತದೆ.\n\nತುರ್ತು ಸಹಾಯಕ್ಕೆ: **+91-8088584421** (JK) / **+91-8762474406**"
                : "📦 **How to Track Your KSR GURU JI Order:**\n1. Visit **Track Order** (`/track-order.php`) and enter your Order Number (e.g., `KSR-2026-0001`).\n2. Or open **My Orders** (`/orders.php`) if you're signed in.\n3. As soon as our delivery partner accepts your order, you'll receive a **WhatsApp confirmation & invoice copy**.\n\nNeed urgent help? Call/WhatsApp **+91-8088584421** or **+91-8762474406**.";
            return ['content' => $content, 'model' => 'ksr-support-kb', 'provider' => 'ksr-support', 'confidence' => 0.94, 'suggestions' => ['Payment / UPI help', 'Delivery charges & time', 'Return / Refund policy']];
        }

        $merchantUpiPhrase = 'the merchant UPI ID shown at checkout';
        $merchantUpiInline = 'Merchant UPI';
        try {
            $upiCfgFile = dirname(__DIR__, 2) . '/payment-methods/upi/config.php';
            if (is_file($upiCfgFile)) {
                require_once $upiCfgFile;
                if (function_exists('getUpiConfig') && function_exists('getDBConnection')) {
                    $upiCfg = getUpiConfig(getDBConnection());
                    if (!empty($upiCfg['is_configured']) && !empty($upiCfg['upi_id'])) {
                        $merchantUpiPhrase = '`' . $upiCfg['upi_id'] . '`';
                        $merchantUpiInline = $upiCfg['upi_id'];
                    }
                }
            }
        } catch (\Throwable $ignore) {
        }

        if (preg_match('/(upi|qr|pay|payment|utr|cod|cash|bank|razorpay|gpay|phonepe|paytm)/i', $msgLower)) {
            $content = $language === 'kn'
                ? "💳 **KSR GURU JI ಪಾವತಿ ವಿಧಾನಗಳು:**\n- **UPI & QR ಕೋಡ್ (0% ಶುಲ್ಕ):** GPay, PhonePe, Paytm, BHIM ಮೂಲಕ {$merchantUpiPhrase} ಗೆ ಪಾವತಿಸಿ ಮತ್ತು 12-ಅಂಕಿಯ UTR ನಮೂದಿಸಿ.\n- **Cash on Delivery (COD):** ₹10,000 ವರೆಗಿನ ಆರ್ಡರ್‌ಗಳಿಗೆ ಲಭ್ಯ. ಡೆಲಿವರಿ ಸಮಯದಲ್ಲಿ ನಗದು ಅಥವಾ QR ಮೂಲಕ ಪಾವತಿಸಬಹುದು.\n- **ಬ್ಯಾಂಕ್ ವರ್ಗಾವಣೆ (NEFT/IMPS):** ಚೆಕ್‌ಔಟ್ ಪುಟದಲ್ಲಿ ಪರಿಶೀಲಿಸಿದ ಮರ್ಚೆಂಟ್ ಬ್ಯಾಂಕ್ ವಿವರಗಳು ಲಭ್ಯ.\n\nಪಾವತಿ ಸಿಲುಕಿಕೊಂಡಿದ್ದರೆ **Payment Support** (`/payment/support.php`) ಅಥವಾ WhatsApp **+91-8088584421** ಸಂಪರ್ಕಿಸಿ."
                : "💳 **Payment Methods & Help at KSR GURU JI:**\n- **UPI / QR Code (0% fee):** Pay via Google Pay, PhonePe, Paytm, or BHIM using {$merchantUpiPhrase} or scan our Merchant QR at checkout, then enter your 12-digit UTR.\n- **Cash on Delivery (COD):** Available for orders up to ₹10,000 (you can also pay via Cash or Delivery Boy's QR/UPI at doorstep!).\n- **Bank Transfer (NEFT/IMPS):** Verified merchant bank details displayed during checkout with instant reference submission.\n- **Stuck Payment?** Visit `/payment/support.php` or message us on WhatsApp **+91-8088584421** with your Order ID & UTR.";
            return ['content' => $content, 'model' => 'ksr-support-kb', 'provider' => 'ksr-support', 'confidence' => 0.94, 'suggestions' => ['How to submit UTR?', 'Request a refund', 'Track my order']];
        }

        if (preg_match('/(delivery|shipping|fee|charge|time|fast|45|parcel|free)/i', $msgLower)) {
            $content = $language === 'kn'
                ? "🚚 **ಡೆಲಿವರಿ ಮಾಹಿತಿ:**\n- **ವೇಗದ ಡೆಲಿವರಿ:** ಸ್ಥಳೀಯ ಆರ್ಡರ್‌ಗಳು **45 ನಿಮಿಷಗಳಲ್ಲಿ** ತಲುಪುತ್ತವೆ (2 PM ಒಳಗಿನ ಆರ್ಡರ್‌ಗಳಿಗೆ ಅದೇ ದಿನ).\n- **ಡೆಲಿವರಿ ಶುಲ್ಕ:** ₹500 ಕ್ಕಿಂತ ಮೇಲ್ಪಟ್ಟ ಆರ್ಡರ್‌ಗಳಿಗೆ **ಉಚಿತ**, ₹500 ಒಳಗೆ ಕೇವಲ **₹15**.\n- **ಪಾರ್ಸೆಲ್ ಸೇವೆ:** Door-to-Door ಸ್ಥಳೀಯ ಪಾರ್ಸೆಲ್ ಸೇವೆ ಕೇವಲ **₹50** (`/categories/parcels.php`)."
                : "🚚 **KSR GURU JI Delivery & Charges:**\n- **Express Local Delivery:** Delivered within **45 minutes** (same-day delivery for orders before 2 PM).\n- **Delivery Fee:** **FREE** on orders above ₹500; flat **₹15** below ₹500.\n- **Parcel-to-Door Service:** Need to send a local parcel? Fixed **₹50** COD via `/categories/parcels.php`.";
            return ['content' => $content, 'model' => 'ksr-support-kb', 'provider' => 'ksr-support', 'confidence' => 0.94, 'suggestions' => ['Track my order', 'Payment methods available', 'Return / Refund policy']];
        }

        if (preg_match('/(refund|return|replace|damaged|wrong|cancel)/i', $msgLower)) {
            $content = $language === 'kn'
                ? "🔄 **ರಿಟರ್ನ್ ಮತ್ತು ರೀಫಂಡ್ ನೀತಿ:**\n- ಹಾನಿಗೊಳಗಾದ ಅಥವಾ ತಪ್ಪಾದ ವಸ್ತುಗಳಿಗೆ **ಸುಲಭ ರಿಟರ್ನ್** ಲಭ್ಯವಿದೆ.\n- ಪಾವತಿಸಿದ ಆರ್ಡರ್‌ಗಳಿಗೆ 3–5 ಕೆಲಸದ ದಿನಗಳಲ್ಲಿ ರೀಫಂಡ್ ಆಗುತ್ತದೆ.\n- ರೀಫಂಡ್ ವಿನಂತಿಸಲು `/payment/history.php` ಅಥವಾ `/payment/support.php` ಬಳಸಿ, ಅಥವಾ WhatsApp **+91-8088584421** ಗೆ ಸಂಪರ್ಕಿಸಿ."
                : "🔄 **Returns, Cancellations & Refunds:**\n- **Easy Returns:** Damaged, expired, or wrong items are eligible for immediate replacement or refund.\n- **Refund Timeline:** Verified refunds are processed within **3–5 business days**.\n- **How to Request:** Go to **Payment History** (`/payment/history.php`) → Request Refund, or submit a ticket at `/payment/support.php`, or WhatsApp **+91-8088584421** with your Order ID.";
            return ['content' => $content, 'model' => 'ksr-support-kb', 'provider' => 'ksr-support', 'confidence' => 0.94, 'suggestions' => ['Track my order', 'Contact WhatsApp Support', 'Payment / UPI help']];
        }

        if (preg_match('/(doctor|medicine|tablet|pharmacy|health|prescription)/i', $msgLower)) {
            $content = "🩺 **KSR GURU JI Health & Doctor Assist:**\n- Browse medicines & healthcare essentials at `/categories/health-pharmacy.php` or `/WhatsApp/telehealth/medicine/tablet.php`.\n- Book online doctor consultations & upload prescriptions via **Doctor Assist** (`/WhatsApp/telehealth/index.php`).";
            return ['content' => $content, 'model' => 'ksr-support-kb', 'provider' => 'ksr-support', 'confidence' => 0.93, 'suggestions' => ['Open Doctor Assist', 'Delivery charges & time', 'Payment methods available']];
        }

        $categoryLabels = [
            'student'          => 'Student & Education',
            'office'           => 'Office & Work',
            'programming'      => 'Programming & Development',
            'business'         => 'Business & Startups',
            'customer_support' => 'KSR GURU JI Customer Support',
            'general'          => 'KSR GURU JI Assistant',
        ];
        $catLabel = $categoryLabels[$category] ?? 'KSR GURU JI Assistant';

        if ($language === 'kn') {
            $content = "🙏 **{$catLabel} ಸಹಾಯ ಕೇಂದ್ರ**\n\nನಾನು ನಿಮಗೆ ಇವುಗಳಲ್ಲಿ ಸಹಾಯ ಮಾಡಬಲ್ಲೆ:\n- 📦 **ಆರ್ಡರ್ ಟ್ರ್ಯಾಕ್ ಮಾಡಿ:** ನಿಮ್ಮ ಆರ್ಡರ್ ಸಂಖ್ಯೆ (ಉದಾ: `KSR-2026-0001`) ಟೈಪ್ ಮಾಡಿ\n- 🛒 **ಉತ್ಪನ್ನ ಬೆಲೆ ತಿಳಿಯಿರಿ:** ಯಾವುದೇ ವಸ್ತುವಿನ ಹೆಸರು (ಉದಾ: `Tomato`, `Milk`, `Rice`) ಕೇಳಿ\n- 💳 **ಪಾವತಿ ಸಹಾಯ:** UPI, QR, ಬ್ಯಾಂಕ್ ಅಥವಾ COD ವಿವರಗಳು\n- 🔄 **ರಿಟರ್ನ್ / ರೀಫಂಡ್:** `/payment/support.php` ಅಥವಾ WhatsApp **+91-8088584421**\n\nದಯವಿಟ್ಟು ನಿಮ್ಮ ಪ್ರಶ್ನೆಯನ್ನು ಇನ್ನಷ್ಟು ವಿವರವಾಗಿ ತಿಳಿಸಿ!";
        } else {
            $content = "🙏 **KSR GURU JI Customer Support & AI**\n\nI can help you right away with:\n- 📦 **Order Status:** Paste your Order ID (e.g., `KSR-2026-0001`) to check status\n- 🛒 **Product & Price Check:** Ask for any product (e.g., *\"price of tomato\"*, *\"milk\"*, *\"rice\"*)\n- 💳 **Payments & UTR Help:** UPI ({$merchantUpiInline}), QR Code, Bank Transfer, or COD\n- 🚚 **Delivery & Returns:** 45-min delivery, free above ₹500 (₹15 below), easy refunds\n- 📞 **Direct Human Support:** WhatsApp **+91-8088584421** / **+91-8762474406**\n\nTell me what you need help with!";
        }

        return [
            'content'    => $content,
            'model'      => 'ksr-support-smart',
            'provider'   => 'ksr-support',
            'confidence' => 0.85,
            'suggestions'=> $this->getSuggestions('customer_support'),
        ];
    }

    /**
     * Get system prompt for AI API calls
     */
    private function getSystemPrompt(string $category, string $language = 'en'): string
    {
        $base = "You are **KSR GURU JI AI Customer Support & Smart Assistant**, the official AI assistant for the KSR GURU JI store (Gajendragad, Karnataka, India). ";
        $base .= "Store facts you know accurately:\n";
        $base .= "- Store Name: KSR GURU JI (ನಮ್ಮ ಅಂಗಡಿ) | Support Phone/WhatsApp: +91-8088584421 (JK) & +91-8762474406.\n";
        $base .= "- Delivery: 45-minute express local delivery; ₹15 delivery fee (FREE on orders above ₹500). Parcel-to-Door local service is ₹50 fixed COD (/categories/parcels.php).\n";
        $base .= "- Payments: Cash on Delivery (up to ₹10,000), Verified Merchant UPI & Merchant QR Code (0% fee, submit 12-digit UTR), Merchant Bank Transfer (NEFT/IMPS), and Razorpay.\n";
        $base .= "- Tracking & Invoices: Customers can track orders at /track-order.php or /orders.php, and receive WhatsApp confirmation + invoice copy from the delivery partner upon acceptance.\n";
        $base .= "- Other Services: 27+ grocery & household categories, Suggestion Box (/suggestion-box.php) for requesting missing products, and Doctor Assist Telehealth (/WhatsApp/telehealth/index.php).\n";
        $base .= "- Returns & Refunds: Easy replacement/refund for damaged or wrong items via /payment/history.php or /payment/support.php within 3–5 business days.\n";
        $base .= "Always give warm, concise, practical, step-by-step answers using clean markdown. ";
        if ($language == 'kn') {
            $base .= "IMPORTANT: Respond strictly in KANNADA (ಕನ್ನಡ), keeping URLs, order IDs, and code identifiers in English. ";
        } else {
            $base .= "Respond in clear, polite, helpful English (and include Kannada greetings/labels naturally when helpful). ";
        }

        return match ($category) {
            'student'  => $base . "The user has a STUDENT/EDUCATION question. Provide clear study strategies and examples.",
            'office'   => $base . "The user has an OFFICE/WORK question. Provide professional templates and actionable tips.",
            'programming' => $base . "The user has a PROGRAMMING/CODING query. Provide clean working code in fenced blocks and clear debugging steps.",
            'business' => $base . "The user has a BUSINESS/E-COMMERCE query. Provide practical strategy and financial clarity.",
            'customer_support' => $base . "The user has a CUSTOMER SUPPORT query about KSR GURU JI. Resolve their issue clearly using the exact store links, payment options, delivery policy, and live order/product context provided.",
            default    => $base . "Help the customer with anything they ask—whether shopping, order/payment support, product availability, or general questions.",
        };
    }

    /**
     * Get suggested follow-up questions
     */
    private function getSuggestions(string $category): array
    {
        $suggestions = match ($category) {
            'student' => [
                "How to prepare for competitive exams?",
                "Best time management tips for students",
                "How to improve concentration?",
            ],
            'office' => [
                "How to write a professional email?",
                "Workplace conflict resolution tips",
                "Tips for speaking confidently in meetings",
            ],
            'programming' => [
                "What is the difference between SQL and NoSQL?",
                "How to structure a clean REST API?",
                "Best practices for web application security",
            ],
            'business' => [
                "How to validate a startup idea?",
                "Growth marketing strategies for e-commerce",
                "What is a cash flow statement?",
            ],
            default => [
                "Track my order status",
                "Payment / UPI / QR help",
                "Delivery charges & timing",
                "Return & refund policy",
            ],
        };

        return array_slice($suggestions, 0, 3);
    }

    /**
     * Get or create a chat session
     */
    private function getOrCreateSession(?int $userId, string $category, ?string $sessionUuid = null): int
    {
        try {
            if (!empty($sessionUuid)) {
                // Seek active session by UUID
                $session = $this->db->fetchOne(
                    "SELECT id FROM ai_chat_sessions WHERE uuid = ? AND status = 'active' LIMIT 1",
                    [$sessionUuid]
                );
                if ($session) {
                    return (int) $session['id'];
                }
            }

            // Create new session UUID
            $uuid = $sessionUuid ?? sprintf(
                '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                mt_rand(0, 0xffff), mt_rand(0, 0xffff),
                mt_rand(0, 0xffff),
                mt_rand(0, 0x0fff) | 0x4000,
                mt_rand(0, 0x3fff) | 0x8000,
                mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
            );

            // Default safe starting title
            $title = "New Chat (" . ucfirst($category) . ")";

            $id = $this->db->insert(
                "INSERT INTO ai_chat_sessions (uuid, user_id, session_token, category, title) VALUES (?, ?, ?, ?, ?)",
                [$uuid, $userId, $this->sessionToken, $category, $title]
            );

            return (int) $id;
        } catch (\Exception $e) {
            error_log("Session creation error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Save a message to the database
     */
    private function saveMessage(int $sessionId, string $role, string $content, string $model = 'builtin', float $confidence = 0.85, ?string $imageUrl = null): void
    {
        if ($sessionId <= 0) return;

        try {
            $metadata = null;
            if ($imageUrl) {
                $metadata = json_encode(['image_url' => $imageUrl]);
            }

            $this->db->insert(
                "INSERT INTO ai_chat_messages (session_id, role, content, model_used, confidence, metadata) VALUES (?, ?, ?, ?, ?, ?)",
                [$sessionId, $role, $content, $model, $confidence, $metadata]
            );
        } catch (\Exception $e) {
            error_log("Save message error: " . $e->getMessage());
        }
    }

    /**
     * Whether a real AI provider is configured (Gemini / OpenAI).
     */
    public function isAIConfigured(): bool
    {
        return !empty($this->config['gemini_api_key']) || !empty($this->config['openai_api_key']);
    }

    /**
     * List the active chat sessions for a browser token.
     */
    public function listSessions(string $token, int $limit = 30): array
    {
        try {
            return $this->db->fetchAll(
                "SELECT uuid, category, title, message_count, updated_at, created_at
                 FROM ai_chat_sessions
                 WHERE session_token = ? AND status = 'active'
                 ORDER BY updated_at DESC LIMIT " . max(1, min($limit, 100)),
                [$token]
            );
        } catch (\Exception $e) {
            error_log("listSessions error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Rename a chat session (owner-scoped by session token).
     */
    public function renameSession(string $token, string $uuid, string $title): bool
    {
        $title = trim(preg_replace('/\s+/', ' ', $title));
        if ($uuid === '' || $title === '') {
            return false;
        }
        if (mb_strlen($title) > 60) {
            $title = mb_substr($title, 0, 57) . '...';
        }

        try {
            $affected = $this->db->execute(
                "UPDATE ai_chat_sessions SET title = ? WHERE uuid = ? AND session_token = ? AND status = 'active'",
                [$title, $uuid, $token]
            );
            return $affected > 0;
        } catch (\Exception $e) {
            error_log("renameSession error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get chat history for a session (returns latest session by default if uuid is omitted)
     */
    public function getHistory(?string $token = null, ?string $sessionUuid = null): array
    {
        $token = $token ?? $this->sessionToken;
        try {
            if (!empty($sessionUuid)) {
                return $this->db->fetchAll(
                    "SELECT m.* FROM ai_chat_messages m
                     JOIN ai_chat_sessions s ON m.session_id = s.id
                     WHERE s.uuid = ? AND s.status = 'active'
                     ORDER BY m.created_at ASC
                     LIMIT 100",
                    [$sessionUuid]
                );
            } else {
                return $this->db->fetchAll(
                    "SELECT m.* FROM ai_chat_messages m
                     JOIN ai_chat_sessions s ON m.session_id = s.id
                     WHERE s.session_token = ? AND s.status = 'active'
                     AND s.id = (SELECT id FROM ai_chat_sessions WHERE session_token = ? AND status = 'active' ORDER BY updated_at DESC LIMIT 1)
                     ORDER BY m.created_at ASC
                     LIMIT 100",
                    [$token, $token]
                );
            }
        } catch (\Exception $e) {
            error_log("Failed to fetch history: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Format response
     */
    private function formatResponse(string $content, string $category, float $confidence): array
    {
        return [
            'success'    => true,
            'message'    => $content,
            'category'   => $category,
            'confidence' => $confidence,
            'model'      => 'builtin',
            'provider'   => 'builtin',
            'session_token' => $this->sessionToken,
            'suggestions'=> $this->getSuggestions($category),
        ];
    }
}
