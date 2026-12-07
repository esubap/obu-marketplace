<?php
/**
 * OBU Student Marketplace - Database Connection
 * PDO Connection handler with error resilience and multi-cloud compatibility
 */

class Database {
    private static ?PDO $instance = null;
    private static ?string $connectionError = null;

    // Database Credentials (Default for local XAMPP, overridden by Cloud Environment Variables)
    private static string $host = '127.0.0.1';
    private static string $port = '3306';
    private static string $dbname = 'obu_marketplace';
    private static string $username = 'root';
    private static string $password = '';
    private static string $charset = 'utf8mb4';
    private static bool $configInitialized = false;

    /**
     * Retrieve environment variable checking $_ENV, $_SERVER, and getenv()
     */
    private static function getEnvVal(array $keys): ?string {
        foreach ($keys as $k) {
            $val = $_ENV[$k] ?? ($_SERVER[$k] ?? null);
            if ($val === null || $val === false || $val === '') {
                $val = getenv($k);
            }
            if ($val !== null && $val !== false && $val !== '') {
                return trim((string)$val);
            }
        }
        return null;
    }

    /**
     * Load environment variables if running in cloud (Vercel / TiDB / Railway / Render)
     */
    private static function initConfig(): void {
        if (self::$configInitialized) return;

        // Check full connection string (DATABASE_URL / MYSQL_URL)
        $dbUrl = self::getEnvVal(['DATABASE_URL', 'MYSQL_URL', 'database_url', 'mysql_url']);
        if (!empty($dbUrl)) {
            $parts = parse_url($dbUrl);
            if ($parts) {
                if (!empty($parts['host'])) self::$host = $parts['host'];
                if (!empty($parts['port'])) self::$port = (string)$parts['port'];
                if (!empty($parts['user'])) self::$username = $parts['user'];
                if (isset($parts['pass'])) self::$password = $parts['pass'];
                if (!empty($parts['path'])) self::$dbname = ltrim($parts['path'], '/');
                self::$configInitialized = true;
                return;
            }
        }

        // Host: matches DB_HOST, host, HOST, TIDB_HOST, MYSQLHOST
        $envHost = self::getEnvVal(['DB_HOST', 'host', 'HOST', 'TIDB_HOST', 'MYSQLHOST', 'MYSQL_HOST']);
        if (!empty($envHost)) self::$host = $envHost;

        // Port: matches DB_PORT, port, PORT, TIDB_PORT, MYSQLPORT
        $envPort = self::getEnvVal(['DB_PORT', 'port', 'PORT', 'TIDB_PORT', 'MYSQLPORT', 'MYSQL_PORT']);
        if (!empty($envPort)) self::$port = (string)$envPort;

        // Database name: matches DB_NAME, database, DATABASE, TIDB_DATABASE, MYSQLDATABASE
        $envDb = self::getEnvVal(['DB_NAME', 'database', 'DATABASE', 'DB_DATABASE', 'TIDB_DATABASE', 'MYSQLDATABASE', 'MYSQL_DATABASE']);
        if (!empty($envDb)) {
            // Never default to internal MySQL system schema
            if (!in_array(strtolower($envDb), ['sys', 'information_schema', 'performance_schema', 'mysql'])) {
                self::$dbname = $envDb;
            }
        }

        // Username: matches DB_USER, username, USERNAME, user, USER, TIDB_USER, MYSQLUSER
        $envUser = self::getEnvVal(['DB_USER', 'username', 'USERNAME', 'user', 'USER', 'DB_USERNAME', 'TIDB_USER', 'MYSQLUSER', 'MYSQL_USER']);
        if (!empty($envUser)) self::$username = $envUser;

        // Password: matches DB_PASS, password, PASSWORD, pass, PASS, TIDB_PASSWORD, MYSQLPASSWORD
        $envPass = self::getEnvVal(['DB_PASS', 'password', 'PASSWORD', 'pass', 'PASS', 'DB_PASSWORD', 'TIDB_PASSWORD', 'MYSQLPASSWORD', 'MYSQL_PASSWORD']);
        if ($envPass !== null) self::$password = (string)$envPass;

        self::$configInitialized = true;
    }

    /**
     * Build PDO options based on environment and SSL requirements
     */
    private static function getPdoOptions(bool $includeCa = true): array {
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 5,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
        ];

        // Remote cloud host (TiDB Cloud, Aiven, etc.) - require/negotiate SSL
        if (self::$host !== '127.0.0.1' && self::$host !== 'localhost') {
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;

            if ($includeCa) {
                $caCandidates = [
                    __DIR__ . '/cacert.pem',
                    '/etc/ssl/certs/ca-certificates.crt',
                    '/etc/pki/tls/certs/ca-bundle.crt',
                    '/etc/ssl/ca-bundle.pem'
                ];
                foreach ($caCandidates as $caFile) {
                    if (is_file($caFile)) {
                        $options[PDO::MYSQL_ATTR_SSL_CA] = $caFile;
                        break;
                    }
                }
            }
        }

        return $options;
    }

    /**
     * Get or create PDO singleton connection with auto-detection of tables
     */
    public static function getConnection(): ?PDO {
        if (self::$instance === null) {
            self::initConfig();

            // Candidate databases to verify
            $candidateDbs = array_unique([
                self::$dbname,
                'obu_marketplace',
                'obu-marketplace',
                'university_marketplace',
                'test'
            ]);

            // Filter out system schemas
            $candidateDbs = array_filter($candidateDbs, function($db) {
                return !in_array(strtolower($db), ['sys', 'information_schema', 'performance_schema', 'mysql']);
            });

            $fallbackConn = null;
            $fallbackDb = null;

            foreach ($candidateDbs as $dbName) {
                $dsn = "mysql:host=" . self::$host . ";port=" . self::$port . ";dbname=" . $dbName . ";charset=" . self::$charset;

                // Try connecting
                $pdo = null;
                try {
                    $options = self::getPdoOptions(true);
                    $pdo = new PDO($dsn, self::$username, self::$password, $options);
                } catch (PDOException $e1) {
                    if (self::$host !== '127.0.0.1' && self::$host !== 'localhost') {
                        try {
                            $optionsNoCa = self::getPdoOptions(false);
                            $pdo = new PDO($dsn, self::$username, self::$password, $optionsNoCa);
                        } catch (PDOException $e2) {
                            self::$connectionError = $e2->getMessage();
                        }
                    } else {
                        self::$connectionError = $e1->getMessage();
                    }
                }

                if ($pdo) {
                    // Check if the target database actually contains the users table
                    try {
                        $check = $pdo->query("SHOW TABLES LIKE 'users'")->fetch();
                        if ($check) {
                            self::$instance = $pdo;
                            self::$dbname = $dbName;
                            self::$connectionError = null;
                            self::ensureSchemaCompatibility();
                            return self::$instance;
                        }
                    } catch (Exception $e) {}

                    // Save as fallback if no database with users table is found
                    if (!$fallbackConn) {
                        $fallbackConn = $pdo;
                        $fallbackDb = $dbName;
                    }
                }
            }

            if ($fallbackConn) {
                self::$instance = $fallbackConn;
                self::$dbname = $fallbackDb;
                self::$connectionError = null;
                self::ensureSchemaCompatibility();
                return self::$instance;
            }
        }

        if (self::$instance !== null) {
            self::ensureSchemaCompatibility();
        }
        return self::$instance;
    }

    /**
     * Auto-migrate column types, session/reset tables, and one-time platform updates safely.
     * Cached in container /tmp and DB settings so subsequent requests execute with 0 extra DB overhead.
     */
    public static function ensureSchemaCompatibility(): void {
        static $checked = false;
        if ($checked || !self::$instance) return;
        $checked = true;

        $migMarker = '/tmp/.obu_mig_' . md5(self::$host . '|' . self::$dbname) . '_v5';
        if (@is_file($migMarker)) {
            return;
        }

        try {
            // Check persisted migration marker in settings table (1 fast indexed lookup)
            $settingsTbl = self::$instance->query("SHOW TABLES LIKE 'settings'")->fetch();
            if ($settingsTbl) {
                $stmtVer = self::$instance->prepare("SELECT setting_value FROM settings WHERE setting_key = 'app_migration_version' LIMIT 1");
                $stmtVer->execute();
                if ($stmtVer->fetchColumn() === '5') {
                    @file_put_contents($migMarker, '1');
                    return;
                }
            }

            // 0. Ensure persistent php_sessions table exists (fixes Vercel stateless serverless logouts)
            self::$instance->exec("
                CREATE TABLE IF NOT EXISTS `php_sessions` (
                    `id` VARCHAR(128) NOT NULL PRIMARY KEY,
                    `data` MEDIUMTEXT NOT NULL,
                    `last_accessed` INT UNSIGNED NOT NULL,
                    INDEX `idx_php_sessions_last` (`last_accessed`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");

            // 0b. Ensure password_resets matches application schema (user_id, token_hash, expires_at, used_at)
            $prTbl = self::$instance->query("SHOW TABLES LIKE 'password_resets'")->fetch();
            $needsPrRecreate = !$prTbl;
            if ($prTbl) {
                $cols = self::$instance->query("SHOW COLUMNS FROM `password_resets`")->fetchAll(PDO::FETCH_COLUMN);
                if (!in_array('user_id', $cols) || !in_array('token_hash', $cols) || !in_array('used_at', $cols)) {
                    $needsPrRecreate = true;
                }
            }
            if ($needsPrRecreate) {
                self::$instance->exec("DROP TABLE IF EXISTS `password_resets`");
                self::$instance->exec("
                    CREATE TABLE `password_resets` (
                        `id` INT AUTO_INCREMENT PRIMARY KEY,
                        `user_id` INT NOT NULL,
                        `token_hash` VARCHAR(64) NOT NULL,
                        `expires_at` DATETIME NOT NULL,
                        `used_at` DATETIME DEFAULT NULL,
                        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        INDEX `idx_reset_token` (`token_hash`),
                        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            }

            // 0c. Ensure login_attempts matches application schema (email, ip_address, attempted_at)
            $laTbl = self::$instance->query("SHOW TABLES LIKE 'login_attempts'")->fetch();
            $needsLaRecreate = !$laTbl;
            if ($laTbl) {
                $laCols = self::$instance->query("SHOW COLUMNS FROM `login_attempts`")->fetchAll(PDO::FETCH_COLUMN);
                if (!in_array('email', $laCols) || !in_array('attempted_at', $laCols)) {
                    $needsLaRecreate = true;
                }
            }
            if ($needsLaRecreate) {
                self::$instance->exec("DROP TABLE IF EXISTS `login_attempts`");
                self::$instance->exec("
                    CREATE TABLE `login_attempts` (
                        `id` INT AUTO_INCREMENT PRIMARY KEY,
                        `email` VARCHAR(150) NOT NULL,
                        `ip_address` VARCHAR(45) NOT NULL,
                        `attempted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        INDEX `idx_login_ip` (`ip_address`),
                        INDEX `idx_login_email` (`email`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
            }

            // 0d. Align conversations, purchase_requests, notifications, reports, and announcements schemas
            $convTbl = self::$instance->query("SHOW TABLES LIKE 'conversations'")->fetch();
            if ($convTbl) {
                $convCols = self::$instance->query("SHOW COLUMNS FROM `conversations`")->fetchAll(PDO::FETCH_COLUMN);
                if (!in_array('updated_at', $convCols)) {
                    self::$instance->exec("ALTER TABLE `conversations` ADD COLUMN `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
                    if (in_array('last_message_at', $convCols)) {
                        self::$instance->exec("UPDATE `conversations` SET `updated_at` = COALESCE(`last_message_at`, `created_at`)");
                    }
                }
            }

            $prReqTbl = self::$instance->query("SHOW TABLES LIKE 'purchase_requests'")->fetch();
            if ($prReqTbl) {
                $prReqCols = self::$instance->query("SHOW COLUMNS FROM `purchase_requests`")->fetchAll(PDO::FETCH_COLUMN);
                if (in_array('offered_price', $prReqCols)) {
                    self::$instance->exec("ALTER TABLE `purchase_requests` MODIFY `offered_price` DECIMAL(10,2) DEFAULT 0.00");
                }
                self::$instance->exec("ALTER TABLE `purchase_requests` MODIFY `status` ENUM('pending', 'accepted', 'rejected', 'declined', 'cancelled', 'completed') NOT NULL DEFAULT 'pending'");
            }

            $notifTbl = self::$instance->query("SHOW TABLES LIKE 'notifications'")->fetch();
            if ($notifTbl) {
                $notifCols = self::$instance->query("SHOW COLUMNS FROM `notifications`")->fetchAll(PDO::FETCH_COLUMN);
                if (!in_array('related_id', $notifCols)) {
                    self::$instance->exec("ALTER TABLE `notifications` ADD COLUMN `related_id` INT DEFAULT NULL");
                    if (in_array('reference_id', $notifCols)) {
                        self::$instance->exec("UPDATE `notifications` SET `related_id` = `reference_id` WHERE `related_id` IS NULL");
                    }
                }
                if (!in_array('link_url', $notifCols)) {
                    self::$instance->exec("ALTER TABLE `notifications` ADD COLUMN `link_url` VARCHAR(255) DEFAULT NULL");
                    if (in_array('link', $notifCols)) {
                        self::$instance->exec("UPDATE `notifications` SET `link_url` = `link` WHERE `link_url` IS NULL");
                    }
                }
            }

            $repTbl = self::$instance->query("SHOW TABLES LIKE 'reports'")->fetch();
            if ($repTbl) {
                $repCols = self::$instance->query("SHOW COLUMNS FROM `reports`")->fetchAll(PDO::FETCH_COLUMN);
                if (!in_array('product_id', $repCols)) {
                    self::$instance->exec("ALTER TABLE `reports` ADD COLUMN `product_id` INT DEFAULT NULL");
                    if (in_array('reported_product_id', $repCols)) {
                        self::$instance->exec("UPDATE `reports` SET `product_id` = `reported_product_id` WHERE `product_id` IS NULL");
                    }
                }
                if (!in_array('description', $repCols)) {
                    self::$instance->exec("ALTER TABLE `reports` ADD COLUMN `description` TEXT DEFAULT NULL");
                    if (in_array('details', $repCols)) {
                        self::$instance->exec("UPDATE `reports` SET `description` = `details` WHERE `description` IS NULL");
                    }
                }
                if (!in_array('admin_notes', $repCols)) {
                    self::$instance->exec("ALTER TABLE `reports` ADD COLUMN `admin_notes` TEXT DEFAULT NULL");
                }
                if (!in_array('updated_at', $repCols)) {
                    self::$instance->exec("ALTER TABLE `reports` ADD COLUMN `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
                }
                self::$instance->exec("ALTER TABLE `reports` MODIFY `reason` VARCHAR(100) NOT NULL");
                self::$instance->exec("ALTER TABLE `reports` MODIFY `status` ENUM('pending', 'resolved', 'rejected', 'reviewed', 'dismissed', 'action_taken') NOT NULL DEFAULT 'pending'");
            }

            $annTbl = self::$instance->query("SHOW TABLES LIKE 'announcements'")->fetch();
            if ($annTbl) {
                $annCols = self::$instance->query("SHOW COLUMNS FROM `announcements`")->fetchAll(PDO::FETCH_COLUMN);
                if (!in_array('status', $annCols)) {
                    self::$instance->exec("ALTER TABLE `announcements` ADD COLUMN `status` ENUM('draft', 'published', 'archived') NOT NULL DEFAULT 'published'");
                }
            }

            // 1. Ensure product_images.image_path supports serverless Base64 Data URIs
            $tblCheck = self::$instance->query("SHOW TABLES LIKE 'product_images'")->fetch();
            if ($tblCheck) {
                $stmt = self::$instance->query("
                    SELECT DATA_TYPE 
                    FROM INFORMATION_SCHEMA.COLUMNS 
                    WHERE TABLE_SCHEMA = DATABASE() 
                      AND TABLE_NAME = 'product_images' 
                      AND COLUMN_NAME = 'image_path'
                    LIMIT 1
                ");
                $colType = $stmt ? $stmt->fetchColumn() : null;
                if ($colType && !in_array(strtolower($colType), ['mediumtext', 'longtext', 'blob', 'mediumblob', 'longblob'])) {
                    self::$instance->exec("ALTER TABLE `product_images` MODIFY `image_path` MEDIUMTEXT NOT NULL");
                }
            }

            // 2. Ensure users.profile_image supports serverless Base64 Data URIs
            $userCheck = self::$instance->query("SHOW TABLES LIKE 'users'")->fetch();
            if ($userCheck) {
                $stmtUser = self::$instance->query("
                    SELECT DATA_TYPE 
                    FROM INFORMATION_SCHEMA.COLUMNS 
                    WHERE TABLE_SCHEMA = DATABASE() 
                      AND TABLE_NAME = 'users' 
                      AND COLUMN_NAME = 'profile_image'
                    LIMIT 1
                ");
                $userColType = $stmtUser ? $stmtUser->fetchColumn() : null;
                if ($userColType && !in_array(strtolower($userColType), ['mediumtext', 'longtext', 'blob', 'mediumblob', 'longblob'])) {
                    self::$instance->exec("ALTER TABLE `users` MODIFY `profile_image` MEDIUMTEXT NULL DEFAULT NULL");
                }

                // 3. Update System Admin email to sesuba21@gmail.com and phone to +251903974728
                $stmtDup = self::$instance->prepare("SELECT id FROM users WHERE email = 'sesuba21@gmail.com' AND role != 'admin' LIMIT 1");
                $stmtDup->execute();
                $dupId = $stmtDup->fetchColumn();
                if ($dupId) {
                    $stmtReassign = self::$instance->prepare("UPDATE users SET email = ? WHERE id = ?");
                    $stmtReassign->execute(['sesuba21+student' . $dupId . '@gmail.com', $dupId]);
                }

                self::$instance->exec("
                    UPDATE users 
                    SET email = 'sesuba21@gmail.com', phone = '+251903974728'
                    WHERE role = 'admin'
                ");

                // 3b. Remove seeded demo non-admin accounts (only real registered users should appear)
                $demoUsers = [
                    ['student1@obu.edu.et', 'OBU/1042/13'],
                    ['student2@obu.edu.et', 'OBU/2085/14'],
                    ['yonas@obu.edu.et',    'OBU/1123/13'],
                    ['moderator@obu.edu.et','MOD-001'],
                    ['chala@obu.edu.et',    'OBU/0101/14'],
                    ['student@obu.edu.et',  'OBU/0452/14'],
                    ['student2@obu.edu.et', 'OBU/0889/15'],
                    ['student3@obu.edu.et', 'OBU/1123/13']
                ];
                $stmtDelDemoUser = self::$instance->prepare("DELETE FROM users WHERE email = ? AND student_id = ? AND role != 'admin'");
                foreach ($demoUsers as $du) {
                    $stmtDelDemoUser->execute([$du[0], $du[1]]);
                }
            }

            // 4. Remove seeded demo products (by exact seed titles, keeping all user-uploaded products)
            $prodCheck = self::$instance->query("SHOW TABLES LIKE 'products'")->fetch();
            if ($prodCheck) {
                $demoTitles = [
                    'HP Pavilion 15 (Core i5, 8GB RAM, 256GB SSD)',
                    'Engineering Mathematics by K.A. Stroud (7th Edition)',
                    'Casio fx-991EX Scientific Calculator',
                    'Advanced Engineering Mathematics by Erwin Kreyszig 10th Ed',
                    'HP ProBook 450 G6 Core i5 8th Gen 8GB RAM 256GB SSD',
                    'Casio fx-991EX ClassWiz Scientific Calculator',
                    'Samsung Galaxy A14 64GB / 4GB RAM Black',
                    'Solid Wood Dorm Study Desk & Ergonomic Chair',
                    'Anker PowerCore 20,000mAh Dual USB Fast Charger',
                    'Original Nike Mercurial Turf Soccer Shoes (Size 42)',
                    'White Medical/Lab Coat & Protective Safety Goggles'
                ];
                $placeholders = implode(',', array_fill(0, count($demoTitles), '?'));
                $stmtDelDemo = self::$instance->prepare("DELETE FROM products WHERE title IN ($placeholders)");
                $stmtDelDemo->execute($demoTitles);
            }

            // 5. Update platform contact settings and record migration completion
            if ($settingsTbl) {
                $stmtSettings = self::$instance->prepare("
                    INSERT INTO settings (setting_key, setting_value)
                    VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
                ");
                $stmtSettings->execute(['contact_email', 'sesuba21@gmail.com']);
                $stmtSettings->execute(['contact_phone', '+251903974728']);
                $stmtSettings->execute(['app_migration_version', '5']);
            }

            @file_put_contents($migMarker, '1');
        } catch (Throwable $e) {
            // Silently continue if permissions restrict schema introspection
        }
    }

    /**
     * Get raw server connection without dbname (used for installer)
     */
    public static function getServerConnection(): ?PDO {
        self::initConfig();
        $dsn = "mysql:host=" . self::$host . ";port=" . self::$port . ";charset=" . self::$charset;
        $options = self::getPdoOptions(true);
        try {
            return new PDO($dsn, self::$username, self::$password, $options);
        } catch (PDOException $e) {
            self::$connectionError = $e->getMessage();
            return null;
        }
    }

    /**
     * Check if database is currently reachable
     */
    public static function isConnected(): bool {
        return self::getConnection() !== null;
    }

    /**
     * Get last connection error message if any
     */
    public static function getError(): ?string {
        if (self::$instance === null && self::$connectionError === null) {
            self::getConnection();
        }
        return self::$connectionError;
    }

    /**
     * Get active database name
     */
    public static function getDbName(): string {
        return self::$dbname;
    }

    /**
     * Update configuration parameters dynamically if needed
     */
    public static function configure(string $host, string $dbname, string $username, string $password, string $port = '3306'): void {
        self::$host = $host;
        self::$dbname = $dbname;
        self::$username = $username;
        self::$password = $password;
        self::$port = $port;
        self::$instance = null;
    }
}

/**
 * Global helper function to get database instance
 */
function db(): ?PDO {
    return Database::getConnection();
}
