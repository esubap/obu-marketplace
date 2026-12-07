<?php
/**
 * OBU Student Marketplace - Database-Backed PHP Session Handler
 * Ensures login sessions and CSRF tokens persist across stateless serverless containers (Vercel)
 * as well as local XAMPP environments.
 */
class DbSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface {
    private PDO $pdo;
    private int $lifetime;
    private static bool $tableEnsured = false;

    public function __construct(PDO $pdo, int $lifetime = 86400) {
        $this->pdo = $pdo;
        $this->lifetime = $lifetime;
    }

    private function ensureTable(): void {
        if (self::$tableEnsured) return;
        self::$tableEnsured = true;
        try {
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS `php_sessions` (
                    `id` VARCHAR(128) NOT NULL PRIMARY KEY,
                    `data` MEDIUMTEXT NOT NULL,
                    `last_accessed` INT UNSIGNED NOT NULL,
                    INDEX `idx_php_sessions_last` (`last_accessed`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        } catch (Throwable $e) {
            // Silently ignore if table exists or restricted
        }
    }

    public function open(string $path, string $name): bool {
        return true;
    }

    public function close(): bool {
        return true;
    }

    public function validateId(string $id): bool {
        if ($id === '' || !preg_match('/^[a-zA-Z0-9,-]{16,128}$/', $id)) {
            return false;
        }
        try {
            $cutoff = time() - $this->lifetime;
            $stmt = $this->pdo->prepare("SELECT 1 FROM `php_sessions` WHERE `id` = ? AND `last_accessed` >= ? LIMIT 1");
            $stmt->execute([$id, $cutoff]);
            return (bool)$stmt->fetchColumn();
        } catch (Throwable $e) {
            $this->ensureTable();
            return false;
        }
    }

    public function updateTimestamp(string $id, string $data): bool {
        $now = time();
        try {
            $stmt = $this->pdo->prepare("UPDATE `php_sessions` SET `last_accessed` = ? WHERE `id` = ?");
            return $stmt->execute([$now, $id]);
        } catch (Throwable $e) {
            return true;
        }
    }

    public function read(string $id): string|false {
        try {
            $cutoff = time() - $this->lifetime;
            $stmt = $this->pdo->prepare("SELECT `data` FROM `php_sessions` WHERE `id` = ? AND `last_accessed` >= ? LIMIT 1");
            $stmt->execute([$id, $cutoff]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ? (string)$row['data'] : '';
        } catch (Throwable $e) {
            $this->ensureTable();
            try {
                $cutoff = time() - $this->lifetime;
                $stmt = $this->pdo->prepare("SELECT `data` FROM `php_sessions` WHERE `id` = ? AND `last_accessed` >= ? LIMIT 1");
                $stmt->execute([$id, $cutoff]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                return $row ? (string)$row['data'] : '';
            } catch (Throwable $e2) {
                return '';
            }
        }
    }

    public function write(string $id, string $data): bool {
        $now = time();
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO `php_sessions` (`id`, `data`, `last_accessed`)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE `data` = VALUES(`data`), `last_accessed` = VALUES(`last_accessed`)
            ");
            return $stmt->execute([$id, $data, $now]);
        } catch (Throwable $e) {
            $this->ensureTable();
            try {
                $stmt = $this->pdo->prepare("
                    INSERT INTO `php_sessions` (`id`, `data`, `last_accessed`)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE `data` = VALUES(`data`), `last_accessed` = VALUES(`last_accessed`)
                ");
                return $stmt->execute([$id, $data, $now]);
            } catch (Throwable $e2) {
                return false;
            }
        }
    }

    public function destroy(string $id): bool {
        try {
            $stmt = $this->pdo->prepare("DELETE FROM `php_sessions` WHERE `id` = ?");
            return $stmt->execute([$id]);
        } catch (Throwable $e) {
            return true;
        }
    }

    public function gc(int $max_lifetime): int|false {
        try {
            $cutoff = time() - max($max_lifetime, $this->lifetime);
            $stmt = $this->pdo->prepare("DELETE FROM `php_sessions` WHERE `last_accessed` < ?");
            $stmt->execute([$cutoff]);
            return $stmt->rowCount();
        } catch (Throwable $e) {
            return 0;
        }
    }
}
