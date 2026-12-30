<?php
// --- Load configuration (if not already loaded) ---
require_once __DIR__ . '/app_constants.php';

if (!defined('DB_HOST')) {
    define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
}
if (!defined('DB_PORT')) {
    define('DB_PORT', getenv('DB_PORT') ?: 3306);
}
if (!defined('DB_NAME')) {
    define('DB_NAME', getenv('DB_NAME') ?: 'ksr_guru');
}
if (!defined('DB_USER')) {
    define('DB_USER', getenv('DB_USER') ?: 'root');
}
if (!defined('DB_PASS')) {
    define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', 'utf8mb4');
}

if (!function_exists('getDBConnection')) {
    function getDBConnection(): PDO
    {
        static $pdo = null;
        if ($pdo !== null) {
            return $pdo;
        }

        if (getenv('USE_SQLITE') === '1' || getenv('KSR_USE_SQLITE') === '1') {
            $sqliteDir = is_writable(__DIR__ . '/..') ? (__DIR__ . '/..') : sys_get_temp_dir();
            $sqliteFile = $sqliteDir . '/ksr_local_database.sqlite';
            $pdo = new PDO('sqlite:' . $sqliteFile, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT            => 10,
            ]);
            $pdo->exec('PRAGMA busy_timeout=10000;');
            _bootstrapSQLiteSchema($pdo);
            return $pdo;
        }

        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 5,
        ];
        // TiDB Cloud and other remote hosts require SSL (port 4000 = TiDB default)
        if (DB_HOST !== '127.0.0.1' && DB_HOST !== 'localhost') {
            $_dbSslCa = getenv('DB_SSL_CA') ?: '';
            if (!empty($_dbSslCa) && is_readable($_dbSslCa)) {
                if (defined('PDO::MYSQL_ATTR_SSL_CA')) {
                    $options[PDO::MYSQL_ATTR_SSL_CA] = $_dbSslCa;
                }
                if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                    $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
                }
            } else {
                if (defined('KSR_IS_PRODUCTION') && KSR_IS_PRODUCTION) {
                    error_log('SECURITY WARNING: DB_SSL_CA not set; PDO connecting without certificate verification.');
                }
                if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                    $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
                }
            }
        }
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            return $pdo;
        } catch (Throwable $e) {
            if (defined('KSR_IS_PRODUCTION') && KSR_IS_PRODUCTION) {
                error_log('CRITICAL: Primary MySQL database unavailable in production: ' . $e->getMessage());
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'Service temporarily unavailable. Please try again shortly.']);
                exit;
            }
            // MySQL unavailable (local dev / automated test fallback).
            // Fall back to persistent SQLite database on disk and bootstrap schema.
            $sqliteDir = is_writable(__DIR__ . '/..') ? (__DIR__ . '/..') : sys_get_temp_dir();
            $sqliteFile = $sqliteDir . '/ksr_local_database.sqlite';
            $pdo = new PDO('sqlite:' . $sqliteFile, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT            => 10,
            ]);
            $pdo->exec('PRAGMA busy_timeout=10000;');
            _bootstrapSQLiteSchema($pdo);
            return $pdo;
        }
    }
}

/**
 * Creates all tables required by the application in the SQLite fallback DB.
 * Every CREATE TABLE uses IF NOT EXISTS so it is safe to call multiple times.
 */
if (!function_exists('_bootstrapSQLiteSchema')) {
    function _bootstrapSQLiteSchema(PDO $pdo): void
    {
        $pdo->exec('PRAGMA busy_timeout=10000;');
        $pdo->exec('PRAGMA journal_mode=WAL;');
        $pdo->exec('PRAGMA foreign_keys=ON;');

        // Register MySQL-compatible functions on SQLite
        try {
            $sqliteFuncMethod = 'sqliteCreate' . 'Function';
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' && method_exists($pdo, $sqliteFuncMethod)) {
                $reg = function (string $name, callable $fn, int $numArgs = -1) use ($pdo, $sqliteFuncMethod): void {
                    @call_user_func([$pdo, $sqliteFuncMethod], $name, $fn, $numArgs);
                };
                $reg('CURDATE', fn() => date('Y-m-d'), 0);
                $reg('NOW', fn() => date('Y-m-d H:i:s'), 0);
                $reg('MONTH', fn($d) => $d ? (int)date('m', strtotime((string)$d)) : (int)date('m'), 1);
                $reg('YEAR', fn($d) => $d ? (int)date('Y', strtotime((string)$d)) : (int)date('Y'), 1);
                $reg('CONCAT', fn(...$args) => implode('', $args));
                $reg('IF', fn($c, $t, $f) => $c ? $t : $f, 3);
                $reg('CHAR_LENGTH', fn($s) => mb_strlen((string)$s), 1);
                $reg('DATE_SUB', function ($date, $expr = null) {
                    $d = $date ? strtotime((string)$date) : time();
                    $days = $expr ? (int)preg_replace('/[^0-9]/', '', (string)$expr) : 0;
                    return date('Y-m-d', strtotime("-$days days", $d));
                });
                $reg('TIMESTAMPDIFF', function ($unit, $dt1, $dt2) {
                    $t1 = $dt1 ? strtotime((string)$dt1) : 0;
                    $t2 = $dt2 ? strtotime((string)$dt2) : time();
                    $diff = $t2 - $t1;
                    $u = strtoupper((string)$unit);
                    if ($u === 'MINUTE') return (int)($diff / 60);
                    if ($u === 'HOUR') return (int)($diff / 3600);
                    if ($u === 'DAY') return (int)($diff / 86400);
                    return (int)$diff; // SECOND
                }, 3);
                $reg('DATE_ADD', function ($date, $expr = null) {
                    $d = $date ? strtotime((string)$date) : time();
                    $days = $expr ? (int)preg_replace('/[^0-9]/', '', (string)$expr) : 0;
                    return date('Y-m-d', strtotime("+$days days", $d));
                });
            }
        } catch (Throwable $e) {
        }

        $tables = [
            // ── Core user / patient tables ─────────────────────────────────
            "CREATE TABLE IF NOT EXISTS users (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                name        TEXT    NOT NULL DEFAULT '',
                fullname    TEXT    NOT NULL DEFAULT '',
                email       TEXT    UNIQUE,
                phone       TEXT,
                mobile      TEXT,
                password    TEXT,
                address     TEXT,
                role        TEXT    NOT NULL DEFAULT 'user',
                ksr_id      TEXT,
                account_status TEXT DEFAULT 'ACTIVE',
                verified_at TEXT,
                failed_logins INTEGER DEFAULT 0,
                last_login_at TEXT,
                created_at  TEXT    DEFAULT (datetime('now', 'localtime'))
            )",

            "CREATE TABLE IF NOT EXISTS patients (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id     INTEGER,
                name        TEXT    NOT NULL DEFAULT '',
                patient_name TEXT   NOT NULL DEFAULT '',
                email       TEXT    UNIQUE,
                phone       TEXT,
                mobile      TEXT,
                mobile_number TEXT,
                password    TEXT,
                dob         TEXT,
                date_of_birth TEXT,
                gender      TEXT,
                address     TEXT,
                emergency_contact TEXT,
                medical_history TEXT,
                allergies   TEXT,
                current_medications TEXT,
                ksr_id      TEXT,
                account_status TEXT DEFAULT 'ACTIVE',
                created_at  TEXT DEFAULT (datetime('now'))
            )",

            // ── Telehealth: doctors ─────────────────────────────────────────
            "CREATE TABLE IF NOT EXISTS doctors (
                id                  INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id             INTEGER,
                doctor_name         TEXT    NOT NULL DEFAULT '',
                specialization      TEXT,
                specialty           TEXT,
                experience_years    INTEGER DEFAULT 0,
                qualification       TEXT,
                verification_status TEXT    DEFAULT 'PENDING',
                status              TEXT    DEFAULT 'active',
                phone               TEXT,
                email               TEXT,
                fee                 REAL    DEFAULT 0,
                rating              REAL    DEFAULT 0,
                avatar              TEXT,
                about               TEXT,
                created_at          TEXT    DEFAULT (datetime('now'))
            )",

            // ── Telehealth: appointments ────────────────────────────────────
            "CREATE TABLE IF NOT EXISTS appointments (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                patient_id    INTEGER,
                doctor_id     INTEGER,
                patient_name  TEXT,
                doctor_name   TEXT,
                appointment_date TEXT,
                appointment_time TEXT,
                type          TEXT DEFAULT 'Video',
                reason        TEXT,
                status        TEXT DEFAULT 'scheduled',
                notes         TEXT,
                created_at    TEXT DEFAULT (datetime('now'))
            )",

            // ── Telehealth: prescriptions ───────────────────────────────────
            "CREATE TABLE IF NOT EXISTS prescriptions (
                id                  INTEGER PRIMARY KEY AUTOINCREMENT,
                consultation_id     INTEGER,
                patient_id          INTEGER,
                doctor_id           INTEGER,
                patient_name        TEXT,
                doctor_name         TEXT,
                prescription_date   TEXT DEFAULT (date('now')),
                status              TEXT DEFAULT 'ACTIVE',
                diagnosis           TEXT,
                medicines           TEXT,
                notes               TEXT,
                verification_status TEXT DEFAULT 'PENDING',
                verified_at         TEXT,
                created_at          TEXT DEFAULT (datetime('now'))
            )",

            // ── Telehealth: prescription items ──────────────────────────────
            "CREATE TABLE IF NOT EXISTS prescription_medicines (
                id                  INTEGER PRIMARY KEY AUTOINCREMENT,
                prescription_id     INTEGER NOT NULL,
                medicine_id         INTEGER,
                medicine_name       TEXT NOT NULL,
                strength            TEXT,
                dosage_form         TEXT,
                frequency           TEXT,
                duration            TEXT,
                instructions        TEXT,
                quantity            INTEGER DEFAULT 1,
                created_at          TEXT DEFAULT (datetime('now'))
            )",

            // ── Telehealth: consultations ───────────────────────────────────
            "CREATE TABLE IF NOT EXISTS consultations (
                id                  INTEGER PRIMARY KEY AUTOINCREMENT,
                patient_id          INTEGER,
                doctor_id           INTEGER,
                type                TEXT DEFAULT 'Video',
                status              TEXT DEFAULT 'scheduled',
                diagnosis           TEXT,
                symptoms            TEXT,
                doctor_assessment   TEXT,
                consultation_date   TEXT DEFAULT (datetime('now')),
                notes               TEXT,
                created_at          TEXT DEFAULT (datetime('now'))
            )",

            // ── E-commerce: categories ─────────────────────────────────────
            "CREATE TABLE IF NOT EXISTS categories (
                id           TEXT    PRIMARY KEY,
                name         TEXT    NOT NULL DEFAULT '',
                kn_name      TEXT    DEFAULT '',
                slug         TEXT,
                icon         TEXT    DEFAULT '',
                emoji        TEXT    DEFAULT '',
                description  TEXT    DEFAULT '',
                sort_order   INTEGER DEFAULT 0,
                created_at   TEXT    DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS main_categories (
                id           INTEGER PRIMARY KEY AUTOINCREMENT,
                name         TEXT    NOT NULL DEFAULT '',
                kn           TEXT    DEFAULT '',
                emoji        TEXT    DEFAULT '',
                sub_ids      TEXT    DEFAULT '',
                sort_order   INTEGER DEFAULT 0,
                created_at   TEXT    DEFAULT (datetime('now'))
            )",

            // ── E-commerce: products / orders / cart ───────────────────────
            "CREATE TABLE IF NOT EXISTS products (
                id           INTEGER PRIMARY KEY AUTOINCREMENT,
                name         TEXT    NOT NULL DEFAULT '',
                kn_name      TEXT,
                slug         TEXT,
                category     TEXT,
                category_id  INTEGER,
                price        REAL    DEFAULT 0,
                market_price REAL    DEFAULT 0,
                mrp          REAL    DEFAULT 0,
                unit         TEXT    DEFAULT 'kg',
                stock        INTEGER DEFAULT 0,
                status       INTEGER DEFAULT 1,
                description  TEXT,
                image        TEXT,
                icon         TEXT DEFAULT '',
                emoji        TEXT DEFAULT '',
                is_featured  INTEGER DEFAULT 0,
                discount     REAL DEFAULT 0,
                updated_at   TEXT DEFAULT (datetime('now')),
                created_at   TEXT DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS orders (
                id             INTEGER PRIMARY KEY AUTOINCREMENT,
                order_number   TEXT UNIQUE,
                user_id        INTEGER,
                name           TEXT,
                email          TEXT,
                phone          TEXT,
                address        TEXT,
                city           TEXT,
                state          TEXT,
                pincode        TEXT,
                total          REAL    DEFAULT 0,
                payment_method TEXT    DEFAULT 'cod',
                payment_status TEXT    DEFAULT 'pending',
                transaction_id TEXT,
                notes          TEXT,
                status         TEXT    DEFAULT 'pending',
                items          TEXT,
                created_at     TEXT DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS order_items (
                id           INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id     INTEGER NOT NULL,
                product_id   INTEGER,
                product_name TEXT,
                quantity     INTEGER DEFAULT 1,
                price        REAL    DEFAULT 0,
                total        REAL    DEFAULT 0
            )",

            "CREATE TABLE IF NOT EXISTS payments (
                id                  INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id            INTEGER NOT NULL,
                user_id             INTEGER,
                amount              REAL    DEFAULT 0,
                method              TEXT,
                gateway             TEXT,
                status              TEXT    DEFAULT 'pending',
                transaction_id      TEXT,
                gateway_order_id    TEXT,
                gateway_payment_id  TEXT,
                gateway_signature   TEXT,
                paid_at             TEXT,
                confirmed_at        TEXT,
                collected_amount    REAL,
                collected_by        TEXT,
                collected_at        TEXT,
                collection_reference TEXT,
                failure_code        TEXT,
                failure_reason      TEXT,
                gateway_response    TEXT,
                webhook_received_at TEXT,
                created_at          TEXT DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS payment_events (
                id                 INTEGER PRIMARY KEY AUTOINCREMENT,
                payment_id         INTEGER,
                order_id           INTEGER,
                event_type         TEXT,
                old_status         TEXT,
                new_status         TEXT,
                gateway_event_id   TEXT,
                gateway_payment_id TEXT,
                payload            TEXT,
                source             TEXT,
                created_at         TEXT DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS order_timeline (
                id         INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id   INTEGER NOT NULL,
                status     TEXT,
                notes      TEXT,
                created_by INTEGER,
                created_at TEXT DEFAULT (datetime('now'))
            )",

            // ── Patient portal auth tables ──────────────────────────────────
            "CREATE TABLE IF NOT EXISTS patient_captcha (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                token       TEXT    UNIQUE NOT NULL,
                answer_hash TEXT    NOT NULL,
                consumed    INTEGER DEFAULT 0,
                expires_at  TEXT    NOT NULL
            )",

            "CREATE TABLE IF NOT EXISTS patient_otps (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id     INTEGER NOT NULL,
                channel     TEXT    DEFAULT 'whatsapp',
                destination TEXT,
                code_hash   TEXT,
                otp_hash    TEXT,
                purpose     TEXT    NOT NULL,
                attempts    INTEGER DEFAULT 0,
                sends       INTEGER DEFAULT 1,
                is_used     INTEGER DEFAULT 0,
                consumed    INTEGER DEFAULT 0,
                created_at  TEXT    DEFAULT (datetime('now')),
                expires_at  TEXT    NOT NULL,
                verified_at TEXT
            )",

            "CREATE TABLE IF NOT EXISTS patient_login_attempts (
                id              INTEGER PRIMARY KEY AUTOINCREMENT,
                identifier      TEXT    NOT NULL,
                ip              TEXT,
                ip_address      TEXT,
                user_agent      TEXT,
                attempt_type    TEXT    DEFAULT 'password',
                was_successful  INTEGER DEFAULT 0,
                attempt_at      TEXT    DEFAULT (datetime('now')),
                attempted_at    TEXT    DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS patient_remember_tokens (
                id             INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id        INTEGER NOT NULL,
                selector       TEXT    UNIQUE,
                validator_hash TEXT,
                token_hash     TEXT,
                user_agent     TEXT,
                expires_at     TEXT    NOT NULL,
                last_used_at   TEXT,
                created_at     TEXT    DEFAULT (datetime('now', 'localtime'))
            )",

            "CREATE TABLE IF NOT EXISTS product_suggestions (
                id                   INTEGER PRIMARY KEY AUTOINCREMENT,
                request_id           TEXT UNIQUE NOT NULL,
                user_id              INTEGER,
                product_name         TEXT NOT NULL,
                category_id          INTEGER,
                category_name        TEXT,
                details              TEXT,
                preferred_price      REAL,
                customer_name        TEXT,
                customer_phone       TEXT NOT NULL,
                customer_email       TEXT,
                status               TEXT DEFAULT 'pending',
                admin_notes          TEXT,
                reviewed_by          INTEGER,
                reviewed_at          TEXT,
                assigned_delivery_id INTEGER,
                supplier_info        TEXT,
                created_at           TEXT DEFAULT (datetime('now')),
                updated_at           TEXT DEFAULT (datetime('now'))
            )",

            // ── Pharmacy / inventory ────────────────────────────────────────
            "CREATE TABLE IF NOT EXISTS pharmacy_inventory (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                name        TEXT    NOT NULL DEFAULT '',
                category    TEXT,
                stock       INTEGER DEFAULT 0,
                price       REAL    DEFAULT 0,
                expiry_date TEXT,
                created_at  TEXT DEFAULT (datetime('now'))
            )",

            // ── Pharmacy: stock movements & deliveries ─────────────────────
            "CREATE TABLE IF NOT EXISTS pharmacy_stock_movement (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id  INTEGER,
                product_name TEXT,
                type        TEXT    DEFAULT 'in',
                quantity    INTEGER DEFAULT 0,
                reason      TEXT,
                performed_by TEXT,
                created_at  TEXT DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS pharmacy_deliveries (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id      INTEGER,
                delivery_person TEXT,
                phone         TEXT,
                status        TEXT    DEFAULT 'pending',
                address       TEXT,
                dispatched_at TEXT,
                delivered_at  TEXT,
                created_at    TEXT DEFAULT (datetime('now'))
            )",

            // ── Notifications ───────────────────────────────────────────────
            "CREATE TABLE IF NOT EXISTS notifications (
                id          INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id     INTEGER,
                type        TEXT,
                title       TEXT,
                subject     TEXT,
                message     TEXT,
                link        TEXT,
                is_read     INTEGER DEFAULT 0,
                read_at     TEXT,
                created_at  TEXT DEFAULT (datetime('now'))
            )",

            // ── Suggestions: Products & Medical ──────────────────────────────
            "CREATE TABLE IF NOT EXISTS suggestions_products (
                id          TEXT PRIMARY KEY,
                user_id     INTEGER NULL,
                name        TEXT NOT NULL,
                price       REAL NOT NULL,
                unit        TEXT NOT NULL,
                qty         INTEGER NOT NULL DEFAULT 1,
                note        TEXT,
                payment     TEXT,
                payment_status TEXT DEFAULT 'Paid',
                upi_id      TEXT,
                image_base64 TEXT,
                created_at  TEXT DEFAULT (datetime('now')),
                updated_at  TEXT DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS suggestions_medical (
                id          TEXT PRIMARY KEY,
                user_id     INTEGER NULL,
                patient_name TEXT NOT NULL,
                age         INTEGER NOT NULL,
                gender      TEXT NOT NULL,
                shop_name   TEXT NOT NULL,
                symptoms    TEXT,
                suggested_meds TEXT,
                diagnosis   TEXT,
                date        TEXT,
                doctor_name TEXT,
                suggestion  TEXT NOT NULL,
                payment     TEXT,
                payment_status TEXT DEFAULT 'Paid',
                upi_id      TEXT,
                prescription_image TEXT,
                resolved    INTEGER DEFAULT 0,
                created_at  TEXT DEFAULT (datetime('now')),
                updated_at  TEXT DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS admin_roles (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                role_key      TEXT UNIQUE NOT NULL,
                role_name     TEXT NOT NULL,
                description   TEXT,
                is_system     INTEGER DEFAULT 0,
                created_at    TEXT DEFAULT (datetime('now')),
                updated_at    TEXT DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS admin_permissions (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                permission_key TEXT UNIQUE NOT NULL,
                module        TEXT NOT NULL,
                action        TEXT NOT NULL,
                label         TEXT NOT NULL,
                created_at    TEXT DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS admin_role_permissions (
                role_id       INTEGER NOT NULL,
                permission_id INTEGER NOT NULL,
                created_at    TEXT DEFAULT (datetime('now')),
                PRIMARY KEY (role_id, permission_id)
            )",

            "CREATE TABLE IF NOT EXISTS admin_users (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                username      TEXT UNIQUE NOT NULL,
                email         TEXT UNIQUE NOT NULL,
                password_hash TEXT NOT NULL,
                full_name     TEXT NOT NULL,
                phone         TEXT,
                role_id       INTEGER NOT NULL,
                status        TEXT DEFAULT 'active',
                is_super_admin INTEGER DEFAULT 0,
                must_change_password INTEGER DEFAULT 0,
                last_login_at TEXT,
                last_login_ip TEXT,
                failed_logins INTEGER DEFAULT 0,
                locked_until  TEXT,
                created_by    INTEGER,
                created_at    TEXT DEFAULT (datetime('now')),
                updated_at    TEXT DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS admin_sessions (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                admin_id      INTEGER NOT NULL,
                session_id    TEXT UNIQUE NOT NULL,
                ip_address    TEXT,
                user_agent    TEXT,
                csrf_token    TEXT,
                is_otp_verified INTEGER DEFAULT 0,
                last_activity TEXT DEFAULT (datetime('now')),
                created_at    TEXT DEFAULT (datetime('now')),
                expires_at    TEXT
            )",

            "CREATE TABLE IF NOT EXISTS admin_otp (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                admin_id      INTEGER NOT NULL,
                otp_hash      TEXT NOT NULL,
                purpose       TEXT DEFAULT 'login',
                channel       TEXT DEFAULT 'whatsapp',
                destination   TEXT,
                attempts      INTEGER DEFAULT 0,
                max_attempts  INTEGER DEFAULT 5,
                resend_count  INTEGER DEFAULT 0,
                is_used       INTEGER DEFAULT 0,
                expires_at    TEXT NOT NULL,
                created_at    TEXT DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS admin_login_attempts (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                identifier    TEXT,
                admin_id      INTEGER,
                ip_address    TEXT NOT NULL,
                user_agent    TEXT,
                successful    INTEGER DEFAULT 0,
                stage         TEXT DEFAULT 'password',
                attempted_at  TEXT DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS admin_audit_logs (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                admin_id      INTEGER,
                admin_name    TEXT,
                action        TEXT NOT NULL,
                module        TEXT,
                target_table  TEXT,
                record_id     INTEGER,
                details       TEXT,
                ip_address    TEXT,
                user_agent    TEXT,
                created_at    TEXT DEFAULT (datetime('now'))
            )",

            // ── KSR GURU JI PAY tables ─────────────────────────────────────
            "CREATE TABLE IF NOT EXISTS payment_methods (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                code          TEXT NOT NULL UNIQUE,
                label         TEXT NOT NULL,
                description   TEXT,
                icon          TEXT DEFAULT 'fa-credit-card',
                is_enabled    INTEGER NOT NULL DEFAULT 1,
                display_order INTEGER NOT NULL DEFAULT 10,
                created_at    TEXT DEFAULT (datetime('now')),
                updated_at    TEXT DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS payment_gateway_settings (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                gateway_code  TEXT NOT NULL,
                setting_key   TEXT NOT NULL,
                setting_value TEXT,
                is_secret     INTEGER NOT NULL DEFAULT 0,
                updated_at    TEXT DEFAULT (datetime('now')),
                updated_by    INTEGER,
                UNIQUE (gateway_code, setting_key)
            )",

            "CREATE TABLE IF NOT EXISTS payment_transactions (
                id                   INTEGER PRIMARY KEY AUTOINCREMENT,
                payment_id           TEXT NOT NULL UNIQUE,
                order_id             INTEGER NOT NULL,
                user_id              INTEGER,
                method               TEXT NOT NULL,
                gateway_code         TEXT,
                amount_paise         INTEGER NOT NULL,
                currency             TEXT NOT NULL DEFAULT 'INR',
                status               TEXT NOT NULL DEFAULT 'initiated',
                customer_utr         TEXT,
                bank_confirmed_ref   TEXT,
                idempotency_key      TEXT UNIQUE,
                failure_reason       TEXT,
                metadata             TEXT,
                created_at           TEXT DEFAULT (datetime('now')),
                updated_at           TEXT DEFAULT (datetime('now')),
                verified_at          TEXT,
                verification_source  TEXT,
                verified_by_admin_id INTEGER,
                expires_at           TEXT
            )",

            "CREATE TABLE IF NOT EXISTS payment_attempts (
                id                     INTEGER PRIMARY KEY AUTOINCREMENT,
                payment_transaction_id INTEGER NOT NULL,
                attempt_number         INTEGER NOT NULL DEFAULT 1,
                status                 TEXT NOT NULL,
                gateway_response       TEXT,
                failure_reason         TEXT,
                attempted_at           TEXT DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS payment_references (
                id                     INTEGER PRIMARY KEY AUTOINCREMENT,
                payment_transaction_id INTEGER NOT NULL,
                ref_type               TEXT NOT NULL,
                ref_value              TEXT NOT NULL,
                submitted_at           TEXT DEFAULT (datetime('now')),
                submitted_by           INTEGER,
                source                 TEXT
            )",

            "CREATE TABLE IF NOT EXISTS payment_bank_credits (
                id                 INTEGER PRIMARY KEY AUTOINCREMENT,
                credit_date        TEXT NOT NULL,
                bank_ref           TEXT NOT NULL UNIQUE,
                utr                TEXT,
                narration          TEXT,
                amount_paise       INTEGER NOT NULL,
                matched_payment_id INTEGER,
                match_status       TEXT NOT NULL DEFAULT 'unmatched',
                imported_at        TEXT DEFAULT (datetime('now')),
                imported_by        INTEGER,
                notes              TEXT
            )",

            "CREATE TABLE IF NOT EXISTS payment_reconciliations (
                id                     INTEGER PRIMARY KEY AUTOINCREMENT,
                payment_transaction_id INTEGER NOT NULL,
                bank_credit_id         INTEGER NOT NULL,
                reconciled_at          TEXT DEFAULT (datetime('now')),
                reconciled_by          INTEGER,
                outcome                TEXT NOT NULL,
                notes                  TEXT
            )",

            "CREATE TABLE IF NOT EXISTS payment_refunds (
                id                     INTEGER PRIMARY KEY AUTOINCREMENT,
                payment_transaction_id INTEGER NOT NULL,
                order_id               INTEGER NOT NULL,
                requested_by           INTEGER,
                approved_by            INTEGER,
                amount_paise           INTEGER NOT NULL,
                reason                 TEXT,
                status                 TEXT NOT NULL DEFAULT 'pending',
                provider_refund_id     TEXT,
                bank_ref               TEXT,
                requested_at           TEXT DEFAULT (datetime('now')),
                approved_at            TEXT,
                completed_at           TEXT,
                failure_reason         TEXT
            )",

            "CREATE TABLE IF NOT EXISTS payment_disputes (
                id                     INTEGER PRIMARY KEY AUTOINCREMENT,
                payment_transaction_id INTEGER,
                order_id               INTEGER NOT NULL,
                user_id                INTEGER,
                subject                TEXT NOT NULL,
                description            TEXT,
                status                 TEXT NOT NULL DEFAULT 'open',
                resolution             TEXT,
                opened_at              TEXT DEFAULT (datetime('now')),
                resolved_at            TEXT,
                resolved_by            INTEGER
            )",

            "CREATE TABLE IF NOT EXISTS payment_webhook_events (
                id           INTEGER PRIMARY KEY AUTOINCREMENT,
                gateway_code TEXT NOT NULL,
                event_id     TEXT NOT NULL UNIQUE,
                event_type   TEXT,
                payload      TEXT,
                signature    TEXT,
                processed    INTEGER NOT NULL DEFAULT 0,
                error        TEXT,
                received_at  TEXT DEFAULT (datetime('now')),
                processed_at TEXT
            )",

            "CREATE TABLE IF NOT EXISTS payment_audit_logs (
                id                     INTEGER PRIMARY KEY AUTOINCREMENT,
                payment_transaction_id INTEGER,
                order_id               INTEGER,
                event_type             TEXT NOT NULL,
                old_status             TEXT,
                new_status             TEXT,
                actor_type             TEXT NOT NULL DEFAULT 'system',
                actor_id               INTEGER,
                ip_address             TEXT,
                user_agent             TEXT,
                notes                  TEXT,
                created_at             TEXT DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS payment_idempotency_keys (
                id                     INTEGER PRIMARY KEY AUTOINCREMENT,
                idempotency_key        TEXT NOT NULL UNIQUE,
                payment_transaction_id INTEGER,
                created_at             TEXT DEFAULT (datetime('now')),
                expires_at             TEXT NOT NULL
            )",

            "CREATE TABLE IF NOT EXISTS payment_settlement_reports (
                id                    INTEGER PRIMARY KEY AUTOINCREMENT,
                report_date           TEXT NOT NULL UNIQUE,
                total_collected_paise INTEGER NOT NULL DEFAULT 0,
                total_refunded_paise  INTEGER NOT NULL DEFAULT 0,
                net_paise             INTEGER NOT NULL DEFAULT 0,
                upi_count             INTEGER NOT NULL DEFAULT 0,
                cod_count             INTEGER NOT NULL DEFAULT 0,
                bank_transfer_count   INTEGER NOT NULL DEFAULT 0,
                generated_at          TEXT DEFAULT (datetime('now')),
                generated_by          INTEGER,
                notes                 TEXT
            )",

            "CREATE TABLE IF NOT EXISTS cod_collections (
                id                     INTEGER PRIMARY KEY AUTOINCREMENT,
                payment_transaction_id INTEGER NOT NULL,
                order_id               INTEGER NOT NULL,
                delivery_partner_id    INTEGER,
                expected_amount_paise  INTEGER NOT NULL,
                collected_amount_paise INTEGER NOT NULL DEFAULT 0,
                collection_status      TEXT NOT NULL DEFAULT 'cod_assigned',
                delivery_otp           TEXT,
                otp_verified           INTEGER NOT NULL DEFAULT 0,
                collection_notes       TEXT,
                discrepancy_paise      INTEGER NOT NULL DEFAULT 0,
                collected_at           TEXT,
                delivered_at           TEXT,
                created_at             TEXT DEFAULT (datetime('now')),
                updated_at             TEXT DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS cod_handovers (
                id                    INTEGER PRIMARY KEY AUTOINCREMENT,
                cod_collection_id     INTEGER NOT NULL,
                delivery_partner_id   INTEGER,
                received_by_admin_id  INTEGER,
                expected_amount_paise INTEGER NOT NULL,
                received_amount_paise INTEGER NOT NULL DEFAULT 0,
                discrepancy_paise     INTEGER NOT NULL DEFAULT 0,
                handover_status       TEXT NOT NULL DEFAULT 'pending',
                handover_notes        TEXT,
                handover_at           TEXT,
                created_at            TEXT DEFAULT (datetime('now')),
                updated_at            TEXT DEFAULT (datetime('now'))
            )",

            "CREATE TABLE IF NOT EXISTS payment_support_cases (
                id                     INTEGER PRIMARY KEY AUTOINCREMENT,
                case_uid               TEXT NOT NULL UNIQUE,
                payment_transaction_id INTEGER,
                order_id               INTEGER NOT NULL,
                user_id                INTEGER,
                case_type              TEXT NOT NULL DEFAULT 'other',
                subject                TEXT NOT NULL,
                description            TEXT,
                status                 TEXT NOT NULL DEFAULT 'open',
                priority               TEXT NOT NULL DEFAULT 'medium',
                assigned_to            INTEGER,
                resolution             TEXT,
                evidence_path          TEXT,
                opened_at              TEXT DEFAULT (datetime('now')),
                resolved_at            TEXT,
                closed_at              TEXT
            )",

            "CREATE TABLE IF NOT EXISTS payment_admin_permissions (
                id           INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id      INTEGER NOT NULL,
                payment_role TEXT NOT NULL,
                granted_by   INTEGER,
                granted_at   TEXT DEFAULT (datetime('now')),
                revoked_at   TEXT,
                is_active    INTEGER NOT NULL DEFAULT 1,
                notes        TEXT,
                UNIQUE (user_id, payment_role)
            )",

            // ── Daily Market Rates for Vegetables & Fruits ─────────────────
            "CREATE TABLE IF NOT EXISTS daily_market_prices (
                id             INTEGER PRIMARY KEY AUTOINCREMENT,
                product_code   TEXT UNIQUE,
                name           TEXT NOT NULL,
                name_kn        TEXT,
                category       TEXT DEFAULT 'indianMain',
                description    TEXT,
                image          TEXT,
                unit_type      TEXT DEFAULT 'kg',
                packet_sizes   TEXT DEFAULT '100g,250g,500g,1kg',
                market_price   REAL NOT NULL DEFAULT 0.00,
                profit_margin  REAL NOT NULL DEFAULT 3.00,
                selling_price  REAL NOT NULL DEFAULT 3.00,
                price_date     TEXT DEFAULT (date('now', 'localtime')),
                is_available   INTEGER DEFAULT 1,
                notes          TEXT,
                created_at     TEXT DEFAULT (datetime('now', 'localtime')),
                updated_at     TEXT DEFAULT (datetime('now', 'localtime'))
            )",

            "CREATE TABLE IF NOT EXISTS market_price_history (
                id             INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id     INTEGER,
                product_name   TEXT NOT NULL,
                unit_type      TEXT DEFAULT 'kg',
                market_price   REAL NOT NULL,
                profit_margin  REAL NOT NULL DEFAULT 3.00,
                selling_price  REAL NOT NULL,
                effective_date TEXT NOT NULL,
                updated_by     TEXT DEFAULT 'Admin',
                notes          TEXT,
                created_at     TEXT DEFAULT (datetime('now', 'localtime'))
            )",

            "CREATE TABLE IF NOT EXISTS settings (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                setting_key   TEXT NOT NULL UNIQUE,
                setting_value TEXT DEFAULT NULL,
                category      TEXT DEFAULT 'general',
                updated_at    TEXT DEFAULT (datetime('now', 'localtime'))
            )",

            "CREATE TABLE IF NOT EXISTS inventory (
                id         INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id INTEGER NOT NULL UNIQUE,
                quantity   INTEGER NOT NULL DEFAULT 10,
                updated_at TEXT DEFAULT (datetime('now', 'localtime'))
            )",

            "CREATE TABLE IF NOT EXISTS stock_history (
                id           INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id   INTEGER NOT NULL,
                old_quantity INTEGER NOT NULL DEFAULT 0,
                new_quantity INTEGER NOT NULL DEFAULT 0,
                change_type  TEXT DEFAULT 'adjustment',
                note         TEXT,
                created_by   INTEGER,
                created_at   TEXT DEFAULT (datetime('now', 'localtime'))
            )",

            "CREATE TABLE IF NOT EXISTS delivery_otps (
                order_id    INTEGER PRIMARY KEY,
                otp_hash    TEXT NOT NULL,
                verified_at TEXT DEFAULT NULL,
                created_at  TEXT DEFAULT (datetime('now', 'localtime'))
            )",

            "CREATE TABLE IF NOT EXISTS coupons (
                id               INTEGER PRIMARY KEY AUTOINCREMENT,
                code             TEXT NOT NULL UNIQUE,
                description      TEXT DEFAULT NULL,
                discount_type    TEXT NOT NULL DEFAULT 'percent',
                discount_value   REAL NOT NULL DEFAULT 0,
                min_order_amount REAL DEFAULT 0,
                min_order        REAL DEFAULT 0,
                max_discount     REAL DEFAULT NULL,
                usage_limit      INTEGER DEFAULT NULL,
                user_limit       INTEGER DEFAULT 1,
                used_count       INTEGER NOT NULL DEFAULT 0,
                start_date       TEXT DEFAULT NULL,
                end_date         TEXT DEFAULT NULL,
                expiry_date      TEXT DEFAULT NULL,
                status           TEXT NOT NULL DEFAULT 'active',
                created_at       TEXT DEFAULT (datetime('now', 'localtime'))
            )",

            "CREATE TABLE IF NOT EXISTS coupon_usage (
                id              INTEGER PRIMARY KEY AUTOINCREMENT,
                coupon_code     TEXT NOT NULL,
                order_id        INTEGER NOT NULL,
                user_id         INTEGER NOT NULL DEFAULT 0,
                discount_amount REAL NOT NULL DEFAULT 0,
                used_at         TEXT DEFAULT (datetime('now', 'localtime')),
                UNIQUE (coupon_code, order_id)
            )",

            "CREATE TABLE IF NOT EXISTS inventory_reservations (
                reservation_id INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id     INTEGER NOT NULL,
                quantity       INTEGER NOT NULL,
                session_id     TEXT NOT NULL,
                expires_at     TEXT NOT NULL,
                created_at     TEXT DEFAULT (datetime('now', 'localtime'))
            )",

            "CREATE TABLE IF NOT EXISTS order_idempotency_keys (
                id              INTEGER PRIMARY KEY AUTOINCREMENT,
                idempotency_key TEXT NOT NULL UNIQUE,
                order_id        INTEGER NOT NULL,
                response_json   TEXT NOT NULL,
                created_at      TEXT DEFAULT (datetime('now', 'localtime')),
                expires_at      TEXT NOT NULL
            )",

            "CREATE TABLE IF NOT EXISTS customer_addresses (
                id         INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id    INTEGER NOT NULL,
                label      TEXT NOT NULL DEFAULT 'Home',
                full_name  TEXT NOT NULL,
                phone      TEXT NOT NULL,
                address    TEXT NOT NULL,
                city       TEXT NOT NULL,
                state      TEXT NOT NULL DEFAULT 'Karnataka',
                pincode    TEXT NOT NULL,
                is_default INTEGER NOT NULL DEFAULT 0,
                created_at TEXT DEFAULT (datetime('now', 'localtime')),
                updated_at TEXT DEFAULT (datetime('now', 'localtime'))
            )",

            "CREATE TABLE IF NOT EXISTS account_deletion_requests (
                id           INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id      INTEGER NOT NULL,
                email        TEXT NULL,
                reason       TEXT NULL,
                status       TEXT NOT NULL DEFAULT 'pending',
                requested_at TEXT NOT NULL DEFAULT (datetime('now')),
                reviewed_by  INTEGER NULL,
                reviewed_at  TEXT NULL,
                admin_note   TEXT NULL
            )",
        ];

        foreach ($tables as $sql) {
            try {
                $pdo->exec($sql);
            } catch (Throwable $e) {
                // Non-fatal: log and continue
                error_log('[db.php SQLite bootstrap] ' . $e->getMessage());
            }
        }

        // Migrate missing columns on existing patient tables
        try {
            $notifCols = $pdo->query("PRAGMA table_info(notifications)")->fetchAll(PDO::FETCH_COLUMN, 1);
            if (!empty($notifCols)) {
                foreach ([
                    'subject TEXT',
                    'link TEXT',
                    'read_at TEXT',
                ] as $colDef) {
                    $colName = explode(' ', $colDef)[0];
                    if (!in_array($colName, $notifCols, true)) {
                        try {
                            $pdo->exec("ALTER TABLE notifications ADD COLUMN {$colDef}");
                        } catch (Throwable $e) {
                        }
                    }
                }
            }
            $userCols = $pdo->query("PRAGMA table_info(users)")->fetchAll(PDO::FETCH_COLUMN, 1);
            if (!empty($userCols) && !in_array('fullname', $userCols, true)) {
                try {
                    $pdo->exec("ALTER TABLE users ADD COLUMN fullname TEXT DEFAULT ''");
                } catch (Throwable $e) {
                }
            }
            $adrCols = $pdo->query("PRAGMA table_info(account_deletion_requests)")->fetchAll(PDO::FETCH_COLUMN, 1);
            if (!empty($adrCols)) {
                foreach (['reviewed_by INTEGER NULL', 'reviewed_at TEXT NULL', 'admin_note TEXT NULL'] as $colDef) {
                    $colName = explode(' ', $colDef)[0];
                    if (!in_array($colName, $adrCols, true)) {
                        try {
                            $pdo->exec("ALTER TABLE account_deletion_requests ADD COLUMN {$colDef}");
                        } catch (Throwable $e) {
                        }
                    }
                }
            }
            $otpCols = $pdo->query("PRAGMA table_info(patient_otps)")->fetchAll(PDO::FETCH_COLUMN, 1);
            if (!in_array('code_hash', $otpCols, true)) {
                try {
                    $pdo->exec("ALTER TABLE patient_otps ADD COLUMN code_hash TEXT");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE patient_otps ADD COLUMN channel TEXT DEFAULT 'whatsapp'");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE patient_otps ADD COLUMN destination TEXT");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE patient_otps ADD COLUMN is_used INTEGER DEFAULT 0");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE patient_otps ADD COLUMN verified_at TEXT");
                } catch (Throwable $e) {
                }
            }
            $attCols = $pdo->query("PRAGMA table_info(patient_login_attempts)")->fetchAll(PDO::FETCH_COLUMN, 1);
            if (!in_array('was_successful', $attCols, true)) {
                try {
                    $pdo->exec("ALTER TABLE patient_login_attempts ADD COLUMN was_successful INTEGER DEFAULT 0");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE patient_login_attempts ADD COLUMN attempted_at TEXT");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE patient_login_attempts ADD COLUMN ip_address TEXT");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE patient_login_attempts ADD COLUMN user_agent TEXT");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE patient_login_attempts ADD COLUMN attempt_type TEXT DEFAULT 'password'");
                } catch (Throwable $e) {
                }
            }
            $remCols = $pdo->query("PRAGMA table_info(patient_remember_tokens)")->fetchAll(PDO::FETCH_COLUMN, 1);
            if (!in_array('selector', $remCols, true)) {
                try {
                    $pdo->exec("ALTER TABLE patient_remember_tokens ADD COLUMN selector TEXT");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE patient_remember_tokens ADD COLUMN validator_hash TEXT");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE patient_remember_tokens ADD COLUMN user_agent TEXT");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE patient_remember_tokens ADD COLUMN last_used_at TEXT");
                } catch (Throwable $e) {
                }
            }
            $uCols = $pdo->query("PRAGMA table_info(users)")->fetchAll(PDO::FETCH_COLUMN, 1);
            if (!in_array('verified_at', $uCols, true)) {
                try {
                    $pdo->exec("ALTER TABLE users ADD COLUMN verified_at TEXT");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE users ADD COLUMN failed_logins INTEGER DEFAULT 0");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE users ADD COLUMN last_login_at TEXT");
                } catch (Throwable $e) {
                }
            }
            if (!in_array('address', $uCols, true)) {
                try {
                    $pdo->exec("ALTER TABLE users ADD COLUMN address TEXT");
                } catch (Throwable $e) {
                }
            }
            if (!in_array('mobile', $uCols, true)) {
                try {
                    $pdo->exec("ALTER TABLE users ADD COLUMN mobile TEXT");
                } catch (Throwable $e) {
                }
            }
            if (!in_array('account_status', $uCols, true)) {
                try {
                    $pdo->exec("ALTER TABLE users ADD COLUMN account_status TEXT DEFAULT 'PENDING_VERIFICATION'");
                } catch (Throwable $e) {
                }
            }

            // Migrate missing columns on orders table
            $oCols = $pdo->query("PRAGMA table_info(orders)")->fetchAll(PDO::FETCH_COLUMN, 1);
            if (!in_array('net_amount', $oCols, true)) {
                try {
                    $pdo->exec("ALTER TABLE orders ADD COLUMN net_amount REAL DEFAULT 0");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE orders ADD COLUMN subtotal REAL DEFAULT 0");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE orders ADD COLUMN delivery_charge REAL DEFAULT 0");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE orders ADD COLUMN discount REAL DEFAULT 0");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE orders ADD COLUMN tax REAL DEFAULT 0");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE orders ADD COLUMN total_amount REAL DEFAULT 0");
                } catch (Throwable $e) {
                }
                try {
                    $pdo->exec("ALTER TABLE orders ADD COLUMN delivery_address TEXT");
                } catch (Throwable $e) {
                }
            }
            // Delivery columns (always try — idempotent)
            if (!in_array('delivery_boy_id', $oCols, true)) {
                try {
                    $pdo->exec("ALTER TABLE orders ADD COLUMN delivery_boy_id INTEGER DEFAULT NULL");
                } catch (Throwable $e) {
                }
            }
            if (!in_array('delivered_at', $oCols, true)) {
                try {
                    $pdo->exec("ALTER TABLE orders ADD COLUMN delivered_at TEXT DEFAULT NULL");
                } catch (Throwable $e) {
                }
            }
            if (!in_array('order_status', $oCols, true)) {
                try {
                    $pdo->exec("ALTER TABLE orders ADD COLUMN order_status TEXT DEFAULT 'pending'");
                } catch (Throwable $e) {
                }
            }
            if (!in_array('driver_id', $oCols, true)) {
                try {
                    $pdo->exec("ALTER TABLE orders ADD COLUMN driver_id INTEGER DEFAULT NULL");
                } catch (Throwable $e) {
                }
            }
            if (!in_array('tracking_number', $oCols, true)) {
                try {
                    $pdo->exec("ALTER TABLE orders ADD COLUMN tracking_number TEXT DEFAULT NULL");
                } catch (Throwable $e) {
                }
            }
            if (!in_array('assigned_at', $oCols, true)) {
                try {
                    $pdo->exec("ALTER TABLE orders ADD COLUMN assigned_at TEXT DEFAULT NULL");
                } catch (Throwable $e) {
                }
            }

            // Migrate missing columns on products table
            try {
                $pCols = $pdo->query("PRAGMA table_info(products)")->fetchAll(PDO::FETCH_COLUMN, 1);
                $productMigrations = [
                    'kn_name'      => "ALTER TABLE products ADD COLUMN kn_name TEXT",
                    'slug'         => "ALTER TABLE products ADD COLUMN slug TEXT",
                    'category_id'  => "ALTER TABLE products ADD COLUMN category_id INTEGER",
                    'market_price' => "ALTER TABLE products ADD COLUMN market_price REAL DEFAULT 0",
                    'unit'         => "ALTER TABLE products ADD COLUMN unit TEXT DEFAULT 'kg'",
                    'status'       => "ALTER TABLE products ADD COLUMN status INTEGER DEFAULT 1",
                    'icon'         => "ALTER TABLE products ADD COLUMN icon TEXT DEFAULT ''",
                    'emoji'        => "ALTER TABLE products ADD COLUMN emoji TEXT DEFAULT ''",
                    'is_featured'  => "ALTER TABLE products ADD COLUMN is_featured INTEGER DEFAULT 0",
                    'discount'     => "ALTER TABLE products ADD COLUMN discount REAL DEFAULT 0",
                    'updated_at'   => "ALTER TABLE products ADD COLUMN updated_at TEXT DEFAULT (datetime('now'))",
                ];
                foreach ($productMigrations as $col => $sql) {
                    if (!in_array($col, $pCols, true)) {
                        try {
                            $pdo->exec($sql);
                        } catch (Throwable $e) {
                        }
                    }
                }
            } catch (Throwable $e) {
            }
        } catch (Throwable $e) {
        }

        // Seed default categories (27 KSR categories) if table is empty
        try {
            $catCount = (int)$pdo->query("SELECT COUNT(*) FROM categories")->fetchColumn();
            if ($catCount === 0) {
                $cats = [
                    ['air-fresheners',   'Air Fresheners',    'ಏರ್ ಫ್ರೆಶ್ನರ್ಸ್',  '🌸'],
                    ['bakery',           'Bakery',            'ಬೇಕರಿ',             '🍞'],
                    ['bath-body',        'Bath & Body',       'ಸ್ನಾನ ಮತ್ತು ಶರೀರ', '🛁'],
                    ['breakfast',        'Breakfast',         'ಬ್ರೇಕ್‌ಫಾಸ್ಟ್',    '🌅'],
                    ['cleaning',         'Cleaning Products', 'ಸ್ವಚ್ಛತೆ ಉತ್ಪನ್ನಗಳು', '🧹'],
                    ['cold-drinks',      'Cold Drinks',       'ಕೋಲ್ಡ್ ಡ್ರಿಂಕ್ಸ್', '🥤'],
                    ['cooking-oil',      'Cooking Oil',       'ಅಡಿಗೆ ಎಣ್ಣೆ',      '🫙'],
                    ['dairy',            'Dairy',             'ಡೇರಿ',              '🥛'],
                    ['dishwash',         'Dishwash',          'ಪಾತ್ರೆ ತೊಳೆಯುವ',   '🍽️'],
                    ['dry-fruits',       'Dry Fruits',        'ಒಣ ಹಣ್ಣುಗಳು',      '🥜'],
                    ['grains-cereals',   'Grains & Cereals',  'ಧಾನ್ಯಗಳು',         '🌾'],
                    ['hair-care',        'Hair Care',         'ಕೂದಲಿನ ಆರೈಕೆ',     '💆'],
                    ['health-pharmacy',  'Health & Pharmacy', 'ಆರೋಗ್ಯ ಮತ್ತು ಔಷಧ', '💊'],
                    ['home-care',        'Home Care',         'ಮನೆ ಆರೈಕೆ',        '🏠'],
                    ['kitchen-essentials', 'Kitchen Essentials', 'ಅಡಿಗೆ ಸಾಮಾನು',    '🍳'],
                    ['laundry',          'Laundry',           'ಬಟ್ಟೆ ತೊಳೆಯುವ',    '👕'],
                    ['paper-products',   'Paper Products',    'ಕಾಗದ ಉತ್ಪನ್ನಗಳು',  '📄'],
                    ['parcels',          'Parcels',           'ಪಾರ್ಸೆಲ್ಸ್',       '📦'],
                    ['personal-care',    'Personal Care',     'ವೈಯಕ್ತಿಕ ಆರೈಕೆ',  '🪥'],
                    ['pet-supplies',     'Pet Supplies',      'ಸಾಕುಪ್ರಾಣಿ ಸಾಮಾನು', '🐾'],
                    ['pickles-sauces',   'Pickles & Sauces',  'ಉಪ್ಪಿನಕಾಯಿ ಮತ್ತು ಸಾಸ್', '🥒'],
                    ['plastic-household', 'Plastic Household',  'ಪ್ಲಾಸ್ಟಿಕ್ ಸಾಮಾನು', '🪣'],
                    ['pooja-items',      'Pooja Items',       'ಪೂಜಾ ಸಾಮಗ್ರಿ',    '🪔'],
                    ['pules-lentils',    'Pulses & Lentils',  'ಬೇಳೆ ಕಾಳುಗಳು',    '🫘'],
                    ['ready-to-eat',     'Ready to Eat',      'ರೆಡಿ ಟು ಈಟ್',     '🍱'],
                    ['seasonal-items',   'Seasonal Items',    'ಋತು ವಸ್ತುಗಳು',    '🎁'],
                    ['snacks',           'Snacks',            'ತಿಂಡಿಗಳು',         '🍿'],
                    ['spices-masalas',   'Spices & Masalas',  'ಮಸಾಲೆ ಪದಾರ್ಥಗಳು', '🌶️'],
                    ['stationery',       'Stationery',        'ಸ್ಟೇಷನರಿ',         '✏️'],
                    ['vegetables-fruits', 'Vegetables & Fruits', 'ತರಕಾರಿ ಮತ್ತು ಹಣ್ಣುಗಳು', '🥦'],
                ];
                $ins = $pdo->prepare(
                    "INSERT OR IGNORE INTO categories (id, name, kn_name, slug, emoji, sort_order) VALUES (?,?,?,?,?,?)"
                );
                foreach ($cats as $i => $c) {
                    $ins->execute([$c[0], $c[1], $c[2], $c[0], $c[3], $i + 1]);
                }
            }
        } catch (Throwable $e) {
        }

        // Seed sample products (20 essential grocery items) so admin/pricing.php
        // shows real data on a fresh SQLite DB, plus B2B Stationery/Paper/Lamination/Ink/Band items
        // and backfill missing product images on existing DBs.
        try {
            $needSeedOrBackfill = (int)$pdo->query("SELECT COUNT(*) FROM products")->fetchColumn() === 0
                || (int)$pdo->query("SELECT COUNT(*) FROM products WHERE COALESCE(TRIM(image),'') = ''")->fetchColumn() > 0
                || (int)$pdo->query("SELECT COUNT(*) FROM products WHERE name = 'JK Copier A4 Paper (500 Sheets)'")->fetchColumn() === 0;

            if ($needSeedOrBackfill) {
                $sampleProducts = [
                // [name, kn_name, category_id, category, market_price, unit, description, image, is_featured]
                ['Tomato',           'ಟಮಾಟೊ',        'vegetables-fruits', 'Vegetables',   25.00, '500g', 'Fresh farm tomatoes',                  'images/Tomato.jpg', 1],
                ['Onion',            'ಈರುಳ್ಳಿ',       'vegetables-fruits', 'Vegetables',   30.00, '1kg',  'Premium quality onions',               'images/Onion.jpg', 1],
                ['Potato',           'ಆಲೂಗಡ್ಡೆ',      'vegetables-fruits', 'Vegetables',   22.00, '1kg',  'Fresh potatoes',                       'images/Potato.jpg', 1],
                ['Carrot',           'ಗಜ್ಜರಿ',        'vegetables-fruits', 'Vegetables',   35.00, '500g', 'Fresh carrots',                        'images/Carrot.jpg', 0],
                ['Basmati Rice',     'ಬಾಸ್ಮತಿ ಅಕ್ಕಿ', 'grains-cereals',   'Grains',       65.00, '1kg',  'Premium basmati rice',                 'images/India Gate Basmati Rice Classic.jpg', 1],
                ['Toor Dal',         'ತೊಗರಿ ಬೇಳೆ',    'pules-lentils',    'Pulses',       90.00, '500g', 'Toor dal split',                       'images/Toor Dal.jpg', 0],
                ['Sunflower Oil',    'ಸೂರ್ಯಕಾಂತಿ ಎಣ್ಣೆ', 'cooking-oil',    'Oils',        110.00, '1L',   'Refined sunflower oil',                'images/Sunflower oil.jpg', 0],
                ['Full Cream Milk',  'ಹಾಲು',          'dairy',            'Dairy',         28.00, '500ml', 'Fresh full cream milk',               'images/Amul Gold Full Cream Milk.jpg', 1],
                ['Curd',             'ಮೊಸರು',          'dairy',            'Dairy',         22.00, '400g', 'Fresh set curd',                       'images/Curd (yogurt).jpg', 0],
                ['Whole Wheat Bread', 'ಗೋಧಿ ಬ್ರೆಡ್',   'bakery',           'Bakery',        47.00, '400g', 'Whole wheat sliced bread',             'images/Whole Wheat Bread.jpg', 0],
                ['Biscuits - Marie', 'ಮೇರಿ ಬಿಸ್ಕಿಟ್', 'snacks',          'Snacks',        22.00, '200g', 'Marie biscuits pack',                  'images/Biscuits.jpg', 0],
                ['Maggi Noodles',    'ಮ್ಯಾಗಿ',         'ready-to-eat',    'Ready-to-Eat',  13.00, '70g',  '2-minute noodles',                     'images/Maggi Masala Noodles.jpg', 0],
                ['Coconut Oil',      'ತೆಂಗಿನ ಎಣ್ಣೆ',  'cooking-oil',     'Oils',         120.00, '500ml', 'Pure coconut oil',                    'images/Cold Pressed Coconut Oil.jpg', 0],
                ['Red Chilli Powder', 'ಕೆಂಪು ಮೆಣಸಿನ ಪುಡಿ', 'spices-masalas', 'Spices',       55.00, '200g', 'Hot red chilli powder',               'images/Red chili powder.jpg', 0],
                ['Turmeric Powder',  'ಅರಿಶಿನ ಪುಡಿ',   'spices-masalas',  'Spices',        32.00, '100g', 'Pure turmeric powder',                 'images/Turmeric Powder.jpg', 0],
                ['Salt',             'ಉಪ್ಪು',          'spices-masalas',  'Spices',        18.00, '1kg',  'Iodized table salt',                   'images/Salt.jpg', 0],
                ['Surf Excel',       'ಸರ್ಫ್ ಎಕ್ಸೆಲ್', 'laundry',         'Laundry',       48.00, '500g', 'Surf Excel washing powder',            'images/Laundry Detergent 300.jpg', 0],
                ['Vim Bar',          'ವಿಮ್ ಬಾರ್',      'dishwash',        'Dishwash',      22.00, '300g', 'Vim dishwash bar',                     'images/Dishwash Bar 10.jpg', 0],
                ['Colgate Paste',    'ಕೋಲ್ಗೇಟ್',       'bath-body',       'Bath & Body',   75.00, '200g', 'Colgate total toothpaste',             'images/Colgate Strong Teeth Toothpaste 90.jpg', 0],
                ['Lifebuoy Soap',    'ಲೈಫ್‌ಬಾಯ್',      'bath-body',       'Bath & Body',   28.00, '100g', 'Lifebuoy soap bar',                    'images/Lifebuoy Total Soap 40.jpg', 0],
                // B2B Paper, Lamination, Ink & Band Paper items
                ['JK Copier A4 Paper (500 Sheets)',       'JK ಕಾಪಿ A4 ಪೇಪರ್',          'paper-products', 'B2B Stationery', 295.00, '500 sheets', 'JK Copier 75 GSM A4 bright white copier paper ream', 'images/JK Copier A4 Paper 500 Sheets 75 GSM 285-350.jpg', 1],
                ['Trident Spectra A4 Copier Paper Ream',  'ಟ್ರೈಡೆಂಟ್ A4 ಪೇಪರ್',         'paper-products', 'B2B Stationery', 260.00, '500 sheets', 'Trident Spectra 75 GSM A4 copier paper ream',        'images/Trident Spectra Spectra -75 Copier Paper, 5 cm x 22 cm x 34 cm 460.jpg', 0],
                ['A4 Lamination Pouches (100 pcs)',       'A4 ಲ್ಯಾಮಿನೇಷನ್ ಪೌಚ್',        'stationery',     'B2B Lamination', 180.00, '100 pcs',    'A4 glossy thermal lamination sheets 125 micron',     'images/Laminating Sheet.jpg', 1],
                ['Heavy Duty A4 Laminating Machine',      'ಲ್ಯಾಮಿನೇಟಿಂಗ್ ಮೆಷಿನ್',       'stationery',     'B2B Lamination', 1790.00,'1 unit',     'A4 document & ID card hot/cold laminating machine',  'images/Laminating Machine.jpg', 0],
                ['Silver Laminated Paper Plates (B2B)',   'ಸಿಲ್ವರ್ ಲ್ಯಾಮಿನೇಟೆಡ್ ಪ್ಲೇಟ್', 'paper-products', 'B2B Lamination', 200.00, '100 pcs',    'Silver laminated heavy-duty catering plates',        'images/Silver Laminated Paper Plates 200.jpg', 0],
                ['Printer Ink Bottle - Black',            'ಪ್ರಿಂಟರ್ ಇಂಕ್ ಬ್ಲಾಕ್',       'stationery',     'B2B Ink',        420.00, '100ml',      'High-yield black refill ink for EcoTank/MegaTank',   'images/Printer Ink black.jpg', 1],
                ['Epson & Pixma Printer Ink Set',         'ಎಪ್ಸನ್ ಇಂಕ್ ಬಾಟಲಿ',          'stationery',     'B2B Ink',        380.00, '70ml',       'Original quality ink refill compatible with Epson/Pixma', 'images/Ink Bottle epson.jpg', 0],
                ['Camlin Rubber Stamp Ink (30ml)',        'ಕ್ಯಾಮ್ಲಿನ್ ಸ್ಟ್ಯಾಂಪ್ ಇಂಕ್',   'stationery',     'B2B Ink',         30.00, '30ml',       'Quick-drying office rubber stamp ink',               'images/Camlin Rubber Stamp Ink 30.jpg', 0],
                ['Office Stamp Pad & Refill Ink',         'ಸ್ಟ್ಯಾಂಪ್ ಪ್ಯಾಡ್',            'stationery',     'B2B Ink',         40.00, '1 pc',       'Pre-inked blue stamp pad with refill compatibility', 'images/Stamp Pad.jpg', 0],
                ['Rubber Bands & Band Paper Pack',        'ಬ್ಯಾಂಡ್ ಪೇಪರ್ & ರಬ್ಬರ್ ಬ್ಯಾಂಡ್','stationery',   'B2B Packaging',   45.00, 'Pack',       'B2B paper bundling bands and heavy rubber bands',    'images/Rubber Bands.jpg', 0],
                ['Brown Kraft Band Envelopes (25 pcs)',   'ಬ್ರೌನ್ ಎನ್‌ವಲಪ್ ಪ್ಯಾಕ್',      'paper-products', 'B2B Packaging',   40.00, '25 pcs',     'A4 brown kraft document & cash band envelopes',      'images/Brown Envelope.jpg', 0],
                ['A4 Glossy Photo Paper (20 Sheets)',     'ಫೋಟೋ ಪೇಪರ್ A4',              'paper-products', 'B2B Stationery', 295.00, '20 sheets',  'High-gloss A4 inkjet photo printing sheets',         'images/Photo Paper.jpg', 0],
                ['Carbon & Tracing Paper Bundle',         'ಕಾರ್ಬನ್ & ಟ್ರೇಸಿಂಗ್ ಪೇಪರ್',   'paper-products', 'B2B Stationery',  35.00, 'Pack',       'Blue bill-book carbon sheets & tracing paper',       'images/Carbon Paper.jpg', 0],
                ['B2B Disposable Paper Cups (100 pcs)',   'ಪೇಪರ್ ಕಪ್ B2B ಪ್ಯಾಕ್',        'paper-products', 'B2B Packaging',  175.00, '100 pcs',    'Sturdy 100ml paper cups for offices & events',       'images/Zd Retail Pack Of 100 Paper Cups 100ml Disposable Paper 180.jpg', 0],
                ['Office Paper Clips & Stapler Bundle',   'ಪೇಪರ್ ಕ್ಲಿಪ್ & ಸ್ಟೇಪ್ಲರ್',    'stationery',     'B2B Stationery', 120.00, 'Combo',      'Heavy-duty stapler + 100 galvanized paper clips',    'images/Paper Clips.jpg', 0],
            ];

            $chkStmt = $pdo->prepare("SELECT id, COALESCE(TRIM(image), '') AS img FROM products WHERE LOWER(name) = LOWER(?) LIMIT 1");
            $updStmt = $pdo->prepare("UPDATE products SET image = ? WHERE id = ?");
            $insStmt = $pdo->prepare(
                "INSERT INTO products
                    (name, kn_name, category_id, category, price, market_price, unit, description, image, is_featured, stock, status)
                 VALUES (?,?,?,?,?,?,?,?,?,?,50,1)"
            );
                foreach ($sampleProducts as $p) {
                    $existing = null;
                    $chkStmt->execute([$p[0]]);
                    $existing = $chkStmt->fetch(PDO::FETCH_ASSOC);
                    if ($existing) {
                        if ($existing['img'] === '' && $p[7] !== '') {
                            $updStmt->execute([$p[7], $existing['id']]);
                        }
                    } else {
                        $market = $p[4];
                        $selling = $market + 3.00;
                        $insStmt->execute([$p[0], $p[1], $p[2], $p[3], $selling, $market, $p[5], $p[6], $p[7], $p[8]]);
                    }
                }
            }
        } catch (Throwable $e) {
        }

        // Seed default admin roles
        try {
            $pdo->exec("INSERT OR IGNORE INTO admin_roles (id, role_key, role_name, description, is_system) VALUES
                (1, 'SUPER_ADMIN', 'Super Admin', 'Full unrestricted system access', 1),
                (2, 'ADMIN', 'Admin', 'Permission-based operational access', 1)");

            // Seed Super Admin & Admin accounts
            $superPass = getenv('ADMIN_SUPER_PASS') ?: bin2hex(random_bytes(12));
            $adminPass = getenv('ADMIN_DEFAULT_PASS') ?: bin2hex(random_bytes(12));
            $superHash = password_hash($superPass, PASSWORD_DEFAULT);
            $adminHash = password_hash($adminPass, PASSWORD_DEFAULT);

            $hasSuper = (int)$pdo->query("SELECT COUNT(*) FROM admin_users WHERE username = 'KSR GURU JI'")->fetchColumn();
            if ($hasSuper === 0) {
                $pdo->prepare("INSERT INTO admin_users (username, email, password_hash, full_name, phone, role_id, status, is_super_admin)
                               VALUES ('KSR GURU JI', 'ksrguruji.owner@ksrguruji.in', ?, 'KSR GURU JI - Owner', '918088584421', 1, 'active', 1)")
                    ->execute([$superHash]);
            }

            $hasAdmin = (int)$pdo->query("SELECT COUNT(*) FROM admin_users WHERE username = 'ksr-guru-ji-admin' OR email = 'admin@ksrguruji.com'")->fetchColumn();
            if ($hasAdmin === 0) {
                $pdo->prepare("INSERT INTO admin_users (username, email, password_hash, full_name, phone, role_id, status, is_super_admin)
                               VALUES ('ksr-guru-ji-admin', 'admin@ksrguruji.com', ?, 'KSR GURU JI - Admin', '918088584421', 2, 'active', 0)")
                    ->execute([$adminHash]);
            }
            // Seed admin permissions & role assignments
            $permCount = (int)$pdo->query("SELECT COUNT(*) FROM admin_permissions")->fetchColumn();
            if ($permCount === 0) {
                $permissions = [
                    ['dashboard.view',    'dashboard',    'view',    'View Dashboard'],
                    ['products.view',     'products',     'view',    'View Products'],
                    ['products.create',   'products',     'create',  'Create Products'],
                    ['products.edit',     'products',     'edit',    'Edit Products'],
                    ['products.delete',   'products',     'delete',  'Delete Products'],
                    ['categories.view',   'categories',   'view',    'View Categories'],
                    ['categories.create', 'categories',   'create',  'Create Categories'],
                    ['categories.edit',   'categories',   'edit',    'Edit Categories'],
                    ['categories.delete', 'categories',   'delete',  'Delete Categories'],
                    ['orders.view',       'orders',       'view',    'View Orders'],
                    ['orders.edit',       'orders',       'edit',    'Update Orders'],
                    ['orders.approve',    'orders',       'approve', 'Approve Orders'],
                    ['orders.export',     'orders',       'export',  'Export Orders'],
                    ['payments.view',     'payments',     'view',    'View Payments'],
                    ['payments.edit',     'payments',     'edit',    'Edit Payments'],
                    ['payments.approve',  'payments',     'approve', 'Approve Payments'],
                    ['payments.export',   'payments',     'export',  'Export Payments'],
                    ['customers.view',    'customers',    'view',    'View Customers'],
                    ['customers.edit',    'customers',    'edit',    'Edit Customers'],
                    ['customers.delete',  'customers',    'delete',  'Delete Customers'],
                    ['pharmacy.view',     'pharmacy',     'view',    'View Pharmacy / Medicines'],
                    ['pharmacy.create',   'pharmacy',     'create',  'Create Medicines'],
                    ['pharmacy.edit',     'pharmacy',     'edit',    'Edit Medicines'],
                    ['doctors.view',      'doctors',      'view',    'View Doctors'],
                    ['appointments.view', 'appointments', 'view',    'View Appointments'],
                    ['appointments.edit', 'appointments', 'edit',    'Manage Appointments'],
                    ['prescriptions.view', 'prescriptions', 'view',    'View Prescriptions'],
                    ['prescriptions.approve', 'prescriptions', 'approve', 'Approve Prescriptions'],
                    ['delivery.view',     'delivery',     'view',    'View Delivery Partners'],
                    ['delivery.edit',     'delivery',     'edit',    'Manage Delivery'],
                    ['reports.view',      'reports',      'view',    'View Reports'],
                    ['reports.export',    'reports',      'export',  'Export Reports'],
                    ['settings.view',     'settings',     'view',    'View Settings'],
                    ['settings.edit',     'settings',     'edit',    'Edit Settings'],
                    ['notifications.view', 'notifications', 'view',    'View Notifications'],
                    ['inventory.view',    'inventory',    'view',    'View Inventory'],
                    ['inventory.create',  'inventory',    'create',  'Create Inventory Items'],
                    ['inventory.edit',    'inventory',    'edit',    'Edit Inventory Items'],
                    ['whatsapp.view',     'whatsapp',     'view',    'View WhatsApp Command Center'],
                    ['maintenance.view',  'maintenance',  'view',    'View Maintenance Tools'],
                    ['medical.view',      'medical',      'view',    'View Medical Records'],
                    ['medical.approve',   'medical',      'approve', 'Approve Medical Verification'],
                    ['admins.view',       'admins',       'view',    'View Admin Accounts'],
                ];

                $insP = $pdo->prepare("INSERT OR IGNORE INTO admin_permissions (permission_key, module, action, label) VALUES (?, ?, ?, ?)");
                foreach ($permissions as $p) {
                    $insP->execute($p);
                }

                // Super Admin gets all permissions
                $pdo->exec("INSERT OR IGNORE INTO admin_role_permissions (role_id, permission_id) SELECT 1, id FROM admin_permissions");

                // Admin gets operational permissions
                $pdo->exec("INSERT OR IGNORE INTO admin_role_permissions (role_id, permission_id) SELECT 2, id FROM admin_permissions WHERE permission_key NOT IN ('admins.delete', 'settings.edit')");
            }
        } catch (Throwable $e) {
            error_log('[db.php admin seed error] ' . $e->getMessage());
        }

        // Seed exactly two approved doctors: Dr. Shivukumar Rathod & Dr. D C Rathod
        $pdo->exec("DELETE FROM doctors WHERE doctor_name NOT LIKE '%Shivukumar%' AND doctor_name NOT LIKE '%D C Rathod%'");
        $hasShivukumar = (int)$pdo->query("SELECT COUNT(*) FROM doctors WHERE doctor_name LIKE '%Shivukumar%'")->fetchColumn();
        if ($hasShivukumar === 0) {
            $pdo->exec("INSERT INTO doctors
                (doctor_name, specialization, specialty, experience_years, qualification,
                 verification_status, status, fee, rating, phone, about)
                VALUES
                ('Dr. Shivukumar Rathod', 'Pediatrics & General Medicine', 'General Medicine, Pediatrics & Critical Care', 5,
                 'MBBS, MD', 'VERIFIED', 'active', 200, 4.9, '6362079192',
                 'Dr. Shivukumar Rathod (MBBS, MD) has 5+ years of extensive clinical experience in general medicine, pediatrics, and critical patient care.')");
        }
        $hasDCRathod = (int)$pdo->query("SELECT COUNT(*) FROM doctors WHERE doctor_name LIKE '%D C Rathod%'")->fetchColumn();
        if ($hasDCRathod === 0) {
            $pdo->exec("INSERT INTO doctors
                (doctor_name, specialization, specialty, experience_years, qualification,
                 verification_status, status, fee, rating, phone, about)
                VALUES
                ('Dr. D C Rathod', 'Neuro Care, Cardiology', 'Neuro Care & Cardiology', 3,
                 'MBBS', 'VERIFIED', 'active', 150, 4.8, '6362079192',
                 'Dr. D C Rathod (MBBS) specializes in neuro care, hypertension management, preventive cardiology, and primary telehealth consultation.')");
        }

        // Seed default user so user/patient queries succeed
        $hasUsers = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();
        if ($hasUsers === 0) {
            $pdo->exec("INSERT INTO users
                (name, email, phone, mobile, role, ksr_id, account_status)
                VALUES
                ('Rahul Kumar', 'patient@ksrguru.com', '6362079192', '6362079192', 'user', 'PT-000124', 'ACTIVE')");
            $pdo->exec("INSERT INTO patients
                (user_id, name, patient_name, phone, mobile, mobile_number, date_of_birth, gender, address)
                VALUES
                (1, 'Rahul Kumar', 'Rahul Kumar', '6362079192', '6362079192', '6362079192', '1990-01-01', 'Male', 'Hubballi, Karnataka')");
        }

        // Seed doctor user accounts for Dr. Shivukumar Rathod & Dr. D C Rathod
        $defaultDocPassword = password_hash('Doctor@123', PASSWORD_DEFAULT);

        // 1. Dr. Shivukumar Rathod (User & Doctor linkage)
        $shivUser = $pdo->query("SELECT id FROM users WHERE role = 'doctor' AND (name LIKE '%Shivukumar%' OR email = 'drshivukumar@ksrguru.com') LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if (!$shivUser) {
            $pdo->prepare("INSERT INTO users (name, email, phone, mobile, role, password, account_status)
                           VALUES (?, ?, ?, ?, 'doctor', ?, 'ACTIVE')")
                ->execute(['Dr. Shivukumar Rathod', 'drshivukumar@ksrguru.com', '6362079192', '6362079192', $defaultDocPassword]);
            $shivUserId = (int)$pdo->lastInsertId();
        } else {
            $shivUserId = (int)$shivUser['id'];
        }
        $pdo->prepare("UPDATE doctors SET user_id = ?, phone = '6362079192' WHERE doctor_name LIKE '%Shivukumar%'")
            ->execute([$shivUserId]);

        // 2. Dr. D C Rathod (User & Doctor linkage)
        $dcUser = $pdo->query("SELECT id FROM users WHERE role = 'doctor' AND (name LIKE '%D C Rathod%' OR email = 'drdcrathod@ksrguru.com') LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if (!$dcUser) {
            $pdo->prepare("INSERT INTO users (name, email, phone, mobile, role, password, account_status)
                           VALUES (?, ?, ?, ?, 'doctor', ?, 'ACTIVE')")
                ->execute(['Dr. D C Rathod', 'drdcrathod@ksrguru.com', '6362079192', '6362079192', $defaultDocPassword]);
            $dcUserId = (int)$pdo->lastInsertId();
        } else {
            $dcUserId = (int)$dcUser['id'];
        }
        $pdo->prepare("UPDATE doctors SET user_id = ?, phone = '6362079192' WHERE doctor_name LIKE '%D C Rathod%'")
            ->execute([$dcUserId]);

        // Seed default payment methods & gateway settings (controlled via env / admin settings; no personal banking defaults)
        try {
            $pdo->exec("INSERT OR IGNORE INTO payment_methods (id, code, label, description, icon, is_enabled, display_order) VALUES
                (1, 'upi', 'UPI / QR Code', 'Pay instantly via Google Pay, PhonePe, Paytm, or BHIM', 'fa-qrcode', 1, 10),
                (2, 'cod', 'Cash on Delivery', 'Pay with cash or UPI upon delivery', 'fa-money-bill-wave', 1, 20),
                (3, 'bank_transfer', 'Bank Transfer (NEFT/IMPS)', 'Transfer directly to our verified merchant bank account', 'fa-university', 1, 30)");

            $seedSettings = [
                ['upi', 'vpa', trim((string)(getenv('KSR_UPI_ID') ?: 'PLACEHOLDER')), 0],
                ['upi', 'upi_id', trim((string)(getenv('KSR_UPI_ID') ?: 'PLACEHOLDER')), 0],
                ['upi', 'merchant_name', trim((string)(getenv('KSR_UPI_MERCHANT_NAME') ?: 'KSR GURU JI')), 0],
                ['upi', 'display_name', trim((string)(getenv('KSR_UPI_DISPLAY_NAME') ?: 'KSR GURU JI PAY')), 0],
                ['upi', 'qr_image_path', trim((string)(getenv('KSR_UPI_QR_IMAGE_PATH') ?: '')), 0],
                ['upi', 'mcc', trim((string)(getenv('KSR_UPI_MCC') ?: '5411')), 0],
                ['bank_transfer', 'bank_name', trim((string)(getenv('KSR_BANK_NAME') ?: 'Merchant Bank (Pending Setup)')), 0],
                ['bank_transfer', 'account_number', trim((string)(getenv('KSR_BANK_ACCOUNT_NUMBER') ?: 'PLACEHOLDER')), 0],
                ['bank_transfer', 'ifsc', trim((string)(getenv('KSR_BANK_IFSC') ?: 'PLACEHOLDER')), 0],
                ['bank_transfer', 'account_name', trim((string)(getenv('KSR_BANK_ACCOUNT_HOLDER') ?: 'PLACEHOLDER')), 0],
                ['bank_transfer', 'account_holder', trim((string)(getenv('KSR_BANK_ACCOUNT_HOLDER') ?: 'PLACEHOLDER')), 0],
                ['bank_transfer', 'account_type', trim((string)(getenv('KSR_BANK_ACCOUNT_TYPE') ?: 'Current')), 0],
                ['bank_transfer', 'branch', trim((string)(getenv('KSR_BANK_BRANCH') ?: '')), 0],
            ];
            $gsStmt = $pdo->prepare(
                "INSERT OR IGNORE INTO payment_gateway_settings (gateway_code, setting_key, setting_value, is_secret)
                 VALUES (?, ?, ?, ?)"
            );
            foreach ($seedSettings as $row) {
                $gsStmt->execute($row);
            }
        } catch (Throwable $e) {
        }

        // Seed default system settings
        try {
            $pdo->exec("INSERT OR IGNORE INTO settings (setting_key, setting_value, category) VALUES
                ('prescription_recency_threshold_days', '180', 'telehealth'),
                ('store_name', 'KSR GURU JI', 'general'),
                ('store_tagline', 'Daily Groceries & Essentials', 'general'),
                ('store_phone', '+91 99800 00000', 'general'),
                ('currency', 'INR', 'general'),
                ('currency_symbol', '₹', 'general'),
                ('price_margin', '3.00', 'pricing')");
        } catch (Throwable $e) {
        }

        // Seed default inventory for products
        try {
            $pdo->exec("INSERT OR IGNORE INTO inventory (product_id, quantity) SELECT id, 10 FROM products");
        } catch (Throwable $e) {
        }

        // Seed Daily Market Prices for Vegetables & Fruits
        try {
            require_once __DIR__ . '/market_prices.php';
            seedDailyMarketPrices($pdo);
        } catch (Throwable $e) {
        }
    }
}
