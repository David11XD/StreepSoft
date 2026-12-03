<?php
declare(strict_types=1);
class SessionTimeout
{
    const TIMEOUT = 600;
    public static function check(?PDO $pdo = null, bool $background = false, bool $statusRequest = false): void
    {
        foreach (['quick_login_data', 'logout_manual'] as $name) {
            if (isset($_COOKIE[$name])) Auth::expireCookie($name);
        }
        if (!Auth::check()) return;
        $now = time();
        $last = (int)($_SESSION['last_activity'] ?? $now);
        if ($now - $last >= self::TIMEOUT) {
            $id = Auth::id();
            $enabled = false; $minutes = 0;
            if ($pdo && $id) {
                try {
                    $q = $pdo->prepare('SELECT quick_login_enabled, quick_login_minutes FROM usuarios WHERE id = ?');
                    $q->execute([$id]); $prefs = $q->fetch(PDO::FETCH_ASSOC);
                    $minutes = (int)($prefs['quick_login_minutes'] ?? 0);
                    $enabled = (int)($prefs['quick_login_enabled'] ?? 0) === 1 && $minutes >= 1 && $minutes <= 60;
                } catch (PDOException $e) { error_log('Quick login preferences unavailable'); }
            }
            $password = (string)($_SESSION['quick_password'] ?? '');
            $route = trim((string)(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? ''), '/');
            if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && (str_ends_with($route, '/logout') || ($_GET['url'] ?? '') === 'logout')) $enabled = false;
            if ($pdo) QuickLogin::revoke($pdo);
            $_SESSION = [];
            if (session_regenerate_id(true) && $pdo && $enabled && $id) {
                QuickLogin::issue($pdo, $id, $last + self::TIMEOUT + $minutes * 60, $password);
            }
            if ($statusRequest) {
                http_response_code(401);
                header('Content-Type: application/json; charset=UTF-8');
                echo '{"authenticated":false}';
                exit;
            }
            header('Location: /streepsoft/?timeout=1', true, 303); exit;
        }
        if (!$background) $_SESSION['last_activity'] = $now;
    }
}
