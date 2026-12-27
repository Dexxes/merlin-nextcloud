<?php

declare(strict_types=1);

namespace Merlin\Standalone\Db;

use PDO;

final class UserRepository {
    public function __construct(private readonly PDO $db) {
    }

    public function findById(int $id): ?array {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function findByUsername(string $username): ?array {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE username = :username');
        $stmt->execute(['username' => $username]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Ist der Name vergeben? Groß-/Kleinschreibung egal, auch bei Umlauten
     * (SQLite NOCASE kennt nur ASCII). Die Anmeldung bleibt beim genauen
     * Namen: ältere Konten dürfen sich nur darin unterscheiden.
     */
    public function isUsernameTaken(string $username): bool {
        $wanted = mb_strtolower($username);
        foreach ($this->db->query('SELECT username FROM users')->fetchAll(PDO::FETCH_COLUMN) as $existing) {
            if (mb_strtolower((string) $existing) === $wanted) {
                return true;
            }
        }
        return false;
    }

    /** Groß-/Kleinschreibung egal: ADMIN@example.org ist dieselbe Adresse. */
    public function findByEmail(string $email): ?array {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE email = :email COLLATE NOCASE ORDER BY id LIMIT 1');
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function findAll(): array {
        return $this->db->query('SELECT * FROM users ORDER BY username')->fetchAll();
    }

    public function create(string $username, string $email, string $passwordHash, string $role, bool $isActive = true): array {
        $now = gmdate('c');
        // ID aus der Zähltabelle (Migration 012): nie die eines gelöschten Kontos.
        $this->db->exec(
            'INSERT INTO user_ids (id) SELECT 1 + MAX('
            . "IFNULL((SELECT seq FROM sqlite_sequence WHERE name = 'user_ids'), 0), "
            . 'IFNULL((SELECT MAX(id) FROM users), 0))'
        );
        $id = (int) $this->db->lastInsertId();
        $stmt = $this->db->prepare(
            'INSERT INTO users (id, username, email, password_hash, role, is_active, created_at, updated_at)
             VALUES (:id, :username, :email, :password_hash, :role, :is_active, :created_at, :updated_at)'
        );
        $stmt->execute([
            'id' => $id,
            'is_active' => $isActive ? 1 : 0,
            'username' => $username,
            'email' => $email,
            'password_hash' => $passwordHash,
            'role' => $role,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->findById($id);
    }

    public function updatePassword(int $userId, string $passwordHash): void {
        $stmt = $this->db->prepare(
            // session_version + 1: bestehende Browser-Sitzungen enden (SessionService).
            'UPDATE users SET password_hash = :hash, session_version = session_version + 1, updated_at = :updated_at WHERE id = :id'
        );
        $stmt->execute([
            'hash' => $passwordHash,
            'updated_at' => gmdate('c'),
            'id' => $userId,
        ]);
    }

    public function updateRoleAndStatus(int $userId, string $role, bool $isActive): void {
        $stmt = $this->db->prepare(
            'UPDATE users SET role = :role, is_active = :is_active, updated_at = :updated_at WHERE id = :id'
        );
        $stmt->execute([
            'role' => $role,
            'is_active' => $isActive ? 1 : 0,
            'updated_at' => gmdate('c'),
            'id' => $userId,
        ]);
    }

    public function delete(int $userId): void {
        $stmt = $this->db->prepare('DELETE FROM users WHERE id = :id');
        $stmt->execute(['id' => $userId]);
    }

    /** Ist das Konto der einzige Admin, der sich noch anmelden kann? */
    public function isLastActiveAdmin(array $user): bool {
        return $user['role'] === 'admin' && (bool) $user['is_active']
            && (int) $this->db->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn() <= 1;
    }

    public static function toPublicArray(array $user): array {
        return [
            'id' => (int) $user['id'],
            'username' => $user['username'],
            'email' => $user['email'],
            'role' => $user['role'],
            'isActive' => (bool) $user['is_active'],
            'createdAt' => $user['created_at'],
            'updatedAt' => $user['updated_at'],
        ];
    }
}
