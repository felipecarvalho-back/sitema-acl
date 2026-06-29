<?php

namespace FelipeEtec\SimpleAcl;

use PDO;
use PDOException;

class ACL {
    private PDO $pdo;
    private ?int $userId;
    private array $permissions = [];
    private array $roles = [];

    /**
     * Construtor da classe ACL.
     * Carrega as funções e permissões do usuário a partir do banco de dados.
     *
     * @param PDO $pdo Instância do PDO
     * @param int|null $userId ID do usuário logado
     */
    public function __construct(PDO $pdo, $userId = null) {
        $this->pdo = $pdo;
        $this->userId = $userId;
        
        if ($this->userId) {
            $this->loadUserACL();
        }
    }

    /**
     * Cria as tabelas do banco de dados necessárias caso não existam.
     *
     * @param PDO $pdo Instância do PDO
     * @return bool
     */
    public static function createTables(PDO $pdo): bool {
        $sql = "
            CREATE TABLE IF NOT EXISTS `users` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(100) NOT NULL,
                `email` VARCHAR(100) UNIQUE NOT NULL,
                `password` VARCHAR(255) NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB;

            CREATE TABLE IF NOT EXISTS `roles` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(50) UNIQUE NOT NULL,
                `description` VARCHAR(255) NULL
            ) ENGINE=InnoDB;

            CREATE TABLE IF NOT EXISTS `permissions` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(100) UNIQUE NOT NULL,
                `description` VARCHAR(255) NULL
            ) ENGINE=InnoDB;

            CREATE TABLE IF NOT EXISTS `role_permissions` (
                `role_id` INT,
                `permission_id` INT,
                PRIMARY KEY (`role_id`, `permission_id`),
                FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE,
                FOREIGN KEY (`permission_id`) REFERENCES `permissions`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB;

            CREATE TABLE IF NOT EXISTS `user_roles` (
                `user_id` INT,
                `role_id` INT,
                PRIMARY KEY (`user_id`, `role_id`),
                FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
                FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB;
        ";

        try {
            $pdo->exec($sql);
            return true;
        } catch (PDOException $e) {
            error_log("Erro ao criar tabelas ACL: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Carrega as funções e permissões do usuário do banco de dados.
     */
    private function loadUserACL() {
        try {
            // Buscar funções (roles) do usuário
            $stmt = $this->pdo->prepare("
                SELECT r.name 
                FROM roles r
                JOIN user_roles ur ON ur.role_id = r.id
                WHERE ur.user_id = ?
            ");
            $stmt->execute([$this->userId]);
            $this->roles = $stmt->fetchAll(PDO::FETCH_COLUMN);

            // Buscar permissões únicas associadas às funções do usuário
            $stmt = $this->pdo->prepare("
                SELECT DISTINCT p.name 
                FROM permissions p
                JOIN role_permissions rp ON rp.permission_id = p.id
                JOIN user_roles ur ON ur.role_id = rp.role_id
                WHERE ur.user_id = ?
            ");
            $stmt->execute([$this->userId]);
            $this->permissions = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException $e) {
            error_log("Erro ao carregar ACL: " . $e->getMessage());
        }
    }

    /**
     * Verifica se o usuário possui uma permissão específica.
     *
     * @param string $permission Nome da permissão (ex: 'criar_usuario')
     * @return bool
     */
    public function hasPermission($permission) {
        return in_array($permission, $this->permissions);
    }

    /**
     * Verifica se o usuário possui uma função (role) específica.
     *
     * @param string $role Nome da função (ex: 'Administrador')
     * @return bool
     */
    public function hasRole($role) {
        return in_array($role, $this->roles);
    }

    /**
     * Retorna a lista de permissões do usuário.
     *
     * @return array
     */
    public function getPermissions() {
        return $this->permissions;
    }

    /**
     * Retorna a lista de funções do usuário.
     *
     * @return array
     */
    public function getRoles() {
        return $this->roles;
    }

    // ==========================================
    // MÉTODOS DE GERENCIAMENTO (CONCEDER/REVOGAR)
    // ==========================================

    /**
     * Cria uma nova função (Role).
     */
    public function createRole(string $name, string $description = null): int {
        $stmt = $this->pdo->prepare("INSERT INTO roles (name, description) VALUES (?, ?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)");
        $stmt->execute([$name, $description]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Cria uma nova Permissão.
     */
    public function createPermission(string $name, string $description = null): int {
        $stmt = $this->pdo->prepare("INSERT INTO permissions (name, description) VALUES (?, ?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)");
        $stmt->execute([$name, $description]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Atribui uma função a um usuário.
     */
    public function assignRoleToUser(int $userId, int $roleId): bool {
        $stmt = $this->pdo->prepare("INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (?, ?)");
        return $stmt->execute([$userId, $roleId]);
    }

    /**
     * Remove uma função de um usuário.
     */
    public function removeRoleFromUser(int $userId, int $roleId): bool {
        $stmt = $this->pdo->prepare("DELETE FROM user_roles WHERE user_id = ? AND role_id = ?");
        return $stmt->execute([$userId, $roleId]);
    }

    /**
     * Associa uma permissão a uma função.
     */
    public function addPermissionToRole(int $roleId, int $permissionId): bool {
        $stmt = $this->pdo->prepare("INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)");
        return $stmt->execute([$roleId, $permissionId]);
    }

    /**
     * Remove uma permissão de uma função.
     */
    public function removePermissionFromRole(int $roleId, int $permissionId): bool {
        $stmt = $this->pdo->prepare("DELETE FROM role_permissions WHERE role_id = ? AND permission_id = ?");
        return $stmt->execute([$roleId, $permissionId]);
    }
}
