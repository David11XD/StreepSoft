<?php
declare(strict_types=1);

// Auth - Clase para manejar autenticacion
class Auth {

    // Verificar si el usuario esta autenticado 

    public static function check(): bool
    {
        return isset($_SESSION['usuario']) && is_array($_SESSION['usuario']);
    }

    // Registar un usuario
    public static function login(array $datos): void
    {
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('No se pudo renovar la sesion');
        }
        unset($_SESSION['csrf_token'], $_SESSION['recovery_user'], $_SESSION['recovery_grant'], $_SESSION['recovery_challenge'], $_SESSION['recovery_until']);
        $_SESSION['quick_password'] = isset($datos['contrasena']) ? hash('sha256', $datos['contrasena']) : '';
        $_SESSION['usuario'] = [
            'id' => $datos['id'] ?? null,
            'nombre_completo' => $datos['nombre_completo'] ?? null,
            'usuario' => $datos['usuario'] ?? null,
            'email' => $datos['email'] ?? null,
            'rol' => $datos['rol'] ?? 'usuario'
        ];

        error_log("Login exitoso: {$datos['usuario']}"); 
    }

    // obtener los datos dek usuario actual

    public static function user(): ?array
    {
        return $_SESSION['usuario'] ?? null;
    }

    // obtener por id
    public static function id(): ?int
    {
        return isset($_SESSION['usuario']['id']) 
            ? (int)$_SESSION['usuario']['id'] 
            : null;
    }

    // Obtener el ID del usuario actual
    public static function nombre(): ?string
    {
        return $_SESSION['usuario']['usuario'] ?? null;
    }

    // Obtener el email del usuario
    public static function email(): ?string
    {
        return $_SESSION['usuario']['email'] ?? null;
    }


    public static function expireCookie(string $name): void
    {
        $params = session_get_cookie_params();
        setcookie($name, '', [
            'expires' => time() - 3600, 'path' => $params['path'],
            'domain' => $params['domain'], 'secure' => $params['secure'],
            'httponly' => true, 'samesite' => 'Strict'
        ]);
        unset($_COOKIE[$name]);
    }

    // cerrar la session completamente
    public static function logout(): void
    {
        $nombre = self::nombre();

        // Limpiar quick_login de sesión si existe
        if (isset($_SESSION['quick_login'])) {
            unset($_SESSION['quick_login']);
        }

        // Establecer cookie de logout manual (5 minutos)
        self::expireCookie('logout_manual');

        // Limpiar cookie de quick_login_data (si existe)
        self::expireCookie('quick_login_data');
        self::expireCookie('streepsoft_quick_token');

        // Destruir sesión
        $_SESSION = [];
        session_destroy();

        // Limpiar PHPSESSID
        if (ini_get("session.use_cookies")) {
            self::expireCookie(session_name());
        }

        error_log("Logout manual: $nombre - Cookies limpiadas");
        
        // Headers anti-caché
        header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
        header("Pragma: no-cache");
    }

    // Verificar si es administrardor
    public static function isAdmin(): bool
    {
       return ($_SESSION['usuario']['rol'] ?? null) === 'admin';
    }

    // Obtener nombre para montar
    public static function displayName(): string
    {
        return self::check() ? (self::nombre() ?? 'Usuario') : 'Invitado';
    }

    // Requerir que esté logueado
    public static function requireLogin(string $redirectTo = '/login'): void
    {
       if (!self::check()) {
            // Guardar la página actual para redirigir después del login
            $_SESSION['redirect_to'] = $_SERVER['REQUEST_URI'] ?? '/';
            
            header('Location: ' . $redirectTo);
            exit;
        }
    }

    public static function getRedirectTo(string $default = '/'): string
    {
        $redirect = $_SESSION['redirect_to'] ?? $default;
        unset($_SESSION['redirect_to']);  // Limpiar después de usar
        return $redirect;
    }
}