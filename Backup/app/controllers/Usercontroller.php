<?php

class UserController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    // Finds the logged-in user's role, wherever the login code stored it
    private function currentRole(): string
    {
        $role = $_SESSION['role']
            ?? $_SESSION['user']['role']
            ?? $_SESSION['user_role']
            ?? '';
        return strtolower((string) $role);
    }

    // Finds the logged-in user's id, wherever the login code stored it
    private function isLoggedIn(): bool
    {
        return !empty($_SESSION['user_id'])
            || !empty($_SESSION['user']['user_id'])
            || !empty($_SESSION['user']['id'])
            || !empty($_SESSION['user']);
    }

    // Returns all users (admins only)
    public function index(): array
    {
        if (!$this->isLoggedIn()) {
            header('Location: index.php?page=login');
            exit;
        }
        if ($this->currentRole() !== 'admin') {
            http_response_code(403);
            exit('Access denied. Your role is: ' . htmlspecialchars($this->currentRole(), ENT_QUOTES, 'UTF-8'));
        }

        $stmt = $this->pdo->query("SELECT * FROM users ORDER BY 1 ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}