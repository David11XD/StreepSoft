<?php
declare(strict_types=1);

final class QuickLogin
{
    public const COOKIE = 'streepsoft_quick_token';
    public const WINDOW = 3600;

    public static function digest(string $value): string { return hash('sha256', $value); }
    public static function validToken($value): bool { return is_string($value) && preg_match('/\A[a-f0-9]{64}\z/', $value) === 1; }
    private static function token(): ?string {
        $token = $_COOKIE[self::COOKIE] ?? null;
        return self::validToken($token) ? $token : null;
    }
    private static function binding(): ?string {
        $value = $_SESSION['quick_binding'] ?? null;
        return self::validToken($value) ? self::digest($value) : null;
    }
    public static function revoke(PDO $pdo): void {
        $token = self::token(); $binding = self::binding();
        try {
            if ($token && $binding) {
                $q = $pdo->prepare('DELETE FROM quick_login_tokens WHERE token_hash = ? AND binding_hash = ?');
                $q->execute([self::digest($token), $binding]);
            }
        } catch (PDOException $e) { error_log('Quick login: revocation unavailable'); }
        unset($_SESSION['quick_binding']);
        Auth::expireCookie(self::COOKIE);
    }
    public static function issue(PDO $pdo, int $id, int $expires, string $expectedPassword): void {
        if ($expires <= time() || $expires > time() + self::WINDOW) return;
        $token = bin2hex(random_bytes(32));
        $binding = bin2hex(random_bytes(32));
        try {
            $q = $pdo->prepare('SELECT contrasena FROM usuarios WHERE id = ? AND quick_login_enabled = 1');
            $q->execute([$id]); $password = $q->fetchColumn();
            if (!is_string($password) || !hash_equals($expectedPassword, self::digest($password))) return;
            $pdo->exec('DELETE FROM quick_login_tokens WHERE expires_at <= UNIX_TIMESTAMP()');
            $q = $pdo->prepare('INSERT INTO quick_login_tokens (token_hash, binding_hash, user_id, password_hash, expires_at) VALUES (?, ?, ?, ?, ?)');
            $q->execute([self::digest($token), self::digest($binding), $id, self::digest($password), $expires]);
            $p = session_get_cookie_params();
            if (setcookie(self::COOKIE, $token, ['expires'=>$expires,'path'=>$p['path'],'domain'=>$p['domain'],'secure'=>$p['secure'],'httponly'=>true,'samesite'=>'Strict'])) {
                $_SESSION['quick_binding'] = $binding;
            }
        } catch (PDOException $e) { error_log('Quick login: issuance unavailable'); }
    }
    private static function lookup(PDO $pdo, bool $lock): ?array {
        $token = self::token(); $binding = self::binding();
        if (!$token || !$binding || Auth::check()) return null;
        $q = $pdo->prepare('SELECT u.*, t.expires_at AS quick_expires, t.password_hash AS quick_password FROM quick_login_tokens t JOIN usuarios u ON u.id = t.user_id WHERE t.token_hash = ? AND t.binding_hash = ? AND u.quick_login_enabled = 1 AND t.expires_at > UNIX_TIMESTAMP()' . ($lock ? ' FOR UPDATE' : ''));
        $q->execute([self::digest($token), $binding]); $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row || !hash_equals($row['quick_password'], self::digest($row['contrasena']))) return null;
        return $row;
    }
    public static function remaining(PDO $pdo): int {
        try { $row = self::lookup($pdo, false); return $row ? max(0, (int)$row['quick_expires'] - time()) : 0; }
        catch (PDOException $e) { return 0; }
    }
    public static function consume(PDO $pdo): ?array {
        try {
            $pdo->beginTransaction();
            $row = self::lookup($pdo, true);
            if (!$row) { $pdo->rollBack(); return null; }
            $q = $pdo->prepare('DELETE FROM quick_login_tokens WHERE token_hash = ? AND binding_hash = ? AND expires_at > UNIX_TIMESTAMP()');
            $q->execute([self::digest(self::token()), self::binding()]);
            if ($q->rowCount() !== 1) { $pdo->rollBack(); return null; }
            $pdo->commit();
            return $row;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Quick login: validation unavailable'); return null;
        }
    }
}
