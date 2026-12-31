<?php
// ============================================================
// Database Singleton — PDO connection manager
// ============================================================

namespace App\Core;

class Database
{
    private static ?Database $instance = null;
    private \PDO $pdo;
    private array $config;

    private function __construct(array $config)
    {
        $this->config = $config;
        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $config['host'],
                $config['port'],
                $config['name'],
                $config['charset']
            );
            $this->pdo = new \PDO($dsn, $config['user'], $config['pass'], $config['options']);
        } catch (\Throwable $e) {
            // Fallback to SQLite if MySQL is unavailable
            $sqliteFile = is_writable(dirname(__DIR__)) ? dirname(__DIR__) . '/ksr_ai.sqlite' : sys_get_temp_dir() . '/ksr_ai.sqlite';
            $this->pdo = new \PDO('sqlite:' . $sqliteFile, null, null, [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC
            ]);
            $this->bootstrapSqlite();
        }
    }

    private function bootstrapSqlite(): void
    {
        try {
            $this->pdo->exec('PRAGMA busy_timeout=5000;');
            if (method_exists($this->pdo, 'sqliteCreateFunction')) {
                $this->pdo->sqliteCreateFunction('NOW', fn() => date('Y-m-d H:i:s'), 0);
                $this->pdo->sqliteCreateFunction('CURDATE', fn() => date('Y-m-d'), 0);
            }
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS ai_chat_sessions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                uuid TEXT NOT NULL UNIQUE,
                user_id INTEGER DEFAULT NULL,
                session_token TEXT NOT NULL,
                category TEXT DEFAULT 'general',
                title TEXT DEFAULT 'New Conversation',
                status TEXT DEFAULT 'active',
                message_count INTEGER NOT NULL DEFAULT 0,
                metadata TEXT DEFAULT NULL,
                created_at TEXT DEFAULT (datetime('now')),
                updated_at TEXT DEFAULT (datetime('now'))
            )");
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS ai_chat_messages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                session_id INTEGER NOT NULL,
                role TEXT NOT NULL,
                content TEXT NOT NULL,
                tokens_used INTEGER DEFAULT 0,
                model_used TEXT DEFAULT 'builtin',
                confidence REAL DEFAULT NULL,
                feedback TEXT DEFAULT NULL,
                metadata TEXT DEFAULT NULL,
                created_at TEXT DEFAULT (datetime('now'))
            )");
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS ai_knowledge_base (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                category TEXT DEFAULT 'general',
                question TEXT NOT NULL,
                keywords TEXT DEFAULT '',
                answer TEXT NOT NULL,
                priority INTEGER DEFAULT 1,
                usage_count INTEGER DEFAULT 0,
                is_active INTEGER DEFAULT 1,
                created_at TEXT DEFAULT (datetime('now'))
            )");
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS ai_api_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                method TEXT,
                endpoint TEXT,
                response_code INTEGER,
                response_ms INTEGER,
                ip_address TEXT,
                user_agent TEXT,
                created_at TEXT DEFAULT (datetime('now'))
            )");
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS ai_search_history (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER DEFAULT NULL,
                query TEXT NOT NULL,
                search_type TEXT DEFAULT 'text',
                category TEXT DEFAULT NULL,
                results_count INTEGER DEFAULT 0,
                ip_address TEXT DEFAULT NULL,
                user_agent TEXT DEFAULT NULL,
                created_at TEXT DEFAULT (datetime('now'))
            )");
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS ai_search_keywords (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                keyword TEXT NOT NULL UNIQUE,
                search_count INTEGER DEFAULT 1,
                updated_at TEXT DEFAULT (datetime('now'))
            )");
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS ai_agent_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                message TEXT NOT NULL,
                language TEXT DEFAULT 'en',
                agent TEXT DEFAULT 'General',
                escalated INTEGER DEFAULT 0,
                tool_calls TEXT DEFAULT '[]',
                created_at TEXT DEFAULT (datetime('now'))
            )");

// Stage 3: Commerce Gateway & Tool Executor tables
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS feature_flags (
                name TEXT PRIMARY KEY,
                is_enabled INTEGER DEFAULT 0,
                description TEXT DEFAULT '',
                scope TEXT DEFAULT 'staging_only',
                created_at TEXT DEFAULT (datetime('now'))
            )");
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS commerce_gateway_audit (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                gateway_call_id TEXT NOT NULL UNIQUE,
                agent_name TEXT NOT NULL,
                tool_name TEXT NOT NULL,
                action TEXT NOT NULL,
                target TEXT NOT NULL,
                environment TEXT NOT NULL DEFAULT 'staging',
                request_payload TEXT NOT NULL,
                response_payload TEXT DEFAULT NULL,
                http_status INTEGER DEFAULT NULL,
                result TEXT NOT NULL DEFAULT 'pending',
                risk_level TEXT NOT NULL DEFAULT 'medium',
                requires_approval INTEGER DEFAULT 1,
                error_message TEXT DEFAULT NULL,
                created_at TEXT DEFAULT (datetime('now')),
                updated_at TEXT DEFAULT (datetime('now'))
            )");

            $this->pdo->exec("CREATE TABLE IF NOT EXISTS tool_executor_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                agent_name TEXT NOT NULL,
                tool_name TEXT NOT NULL,
                params TEXT NOT NULL,
                result TEXT NOT NULL,
                execution_ms INTEGER NOT NULL,
                created_at TEXT DEFAULT (datetime('now'))
            )");

            $this->pdo->exec("CREATE TABLE IF NOT EXISTS marketplace_allowlist (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                target TEXT NOT NULL UNIQUE,
                actions TEXT NOT NULL,
                is_active INTEGER DEFAULT 1,
                created_at TEXT DEFAULT (datetime('now'))
            )");
        } catch (\Throwable $e) {
            error_log('AI SQLite bootstrap error: ' . $e->getMessage());
        }
    }

    public static function getInstance(?array $config = null): self
    {
        if (self::$instance === null) {
            if ($config === null) {
                $configFile = file_exists(__DIR__ . '/../app.php') ? __DIR__ . '/../app.php' : __DIR__ . '/../../config/app.php';
                $allConfig = file_exists($configFile) ? require $configFile : [];
                $config = $allConfig['database'] ?? [
                    'host' => '127.0.0.1', 'port' => 3306, 'name' => 'ksr_guru',
                    'user' => getenv('DB_USER') ?: 'root',
                    'pass' => getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
                    'charset' => 'utf8mb4',
                    'options' => [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
                ];
            }
            self::$instance = new self($config);
        }
        return self::$instance;
    }

    public function pdo(): \PDO
    {
        return $this->pdo;
    }

    /** Run a SELECT query, return all rows */
    public function fetchAll(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Run a SELECT query, return one row */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** Run a SELECT query, return single column value */
    public function fetchColumn(string $sql, array $params = []): mixed
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    /** Run INSERT/UPDATE/DELETE, return affected rows */
    public function execute(string $sql, array $params = []): int
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /** Insert and return last insert ID */
    public function insert(string $sql, array $params = []): string
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $this->pdo->lastInsertId();
    }

    /** Begin transaction */
    public function beginTransaction(): bool
    {
        return $this->pdo->beginTransaction();
    }

    /** Commit transaction */
    public function commit(): bool
    {
        return $this->pdo->commit();
    }

    /** Rollback transaction */
    public function rollback(): bool
    {
        return $this->pdo->rollBack();
    }

    /** Check if a table exists */
    public function tableExists(string $table): bool
    {
        if ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $result = $this->fetchOne(
                "SELECT COUNT(*) as cnt FROM sqlite_master WHERE type = 'table' AND name = ?",
                [$table]
            );
            return ($result['cnt'] ?? 0) > 0;
        }
        $result = $this->fetchOne(
            "SELECT COUNT(*) as cnt FROM information_schema.tables WHERE table_schema = ? AND table_name = ?",
            [$this->config['name'], $table]
        );
        return ($result['cnt'] ?? 0) > 0;
    }

    /** Full-text search helper */
    public function fullTextSearch(string $table, string $column, string $query, int $limit = 20): array
    {
        $sql = "SELECT *, MATCH({$column}) AGAINST(? IN NATURAL LANGUAGE MODE) AS relevance 
                FROM {$table} 
                WHERE MATCH({$column}) AGAINST(? IN NATURAL LANGUAGE MODE) 
                ORDER BY relevance DESC 
                LIMIT ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$query, $query, $limit]);
        return $stmt->fetchAll();
    }
}