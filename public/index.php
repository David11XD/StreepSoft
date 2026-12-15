<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
$isHttps = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
ini_set('session.cookie_lifetime', '0');
ini_set('session.gc_maxlifetime', '4500');

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/streepsoft/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Strict'
]);

session_start();

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: frame-ancestors 'self'");
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
error_reporting(E_ALL);

$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$base = dirname($_SERVER['SCRIPT_NAME']);
$base = str_replace('\\', '/', $base);

// IMPORTANTE: Si la ruta termina en /public, quitar /public
// Esto sucede cuando el archivo está en /public/index.php
if (basename($base) === 'public') {
    $base = dirname($base);
}

// ============================================================================
// 1. CONFIGURACIÓN INICIAL
// ============================================================================

// Definir la URL base de la aplicación
define('BASE_URL', rtrim($protocol . '://' . $host . $base, '/') . '/');
define('APP_PATH', __DIR__ . '/../app');
define('CONFIG_PATH', __DIR__ . '/../config');

// Zona horaria
date_default_timezone_set('America/Bogota');

// Configuración de errores
error_reporting(E_ALL);
ini_set('display_errors', '0');  // No mostrar errores en pantalla (seguridad)
ini_set('log_errors', '1');      // Loguear errores en archivo
ini_set('error_log', __DIR__ . '/../logs/error.log');

// ============================================================================
// 2. CARGAR ARCHIVOS NECESARIOS
// ============================================================================

require_once APP_PATH . '/core/Auth.php';
require_once APP_PATH . '/core/SessionTimeout.php';
require_once APP_PATH . '/core/QuickLogin.php';
require_once CONFIG_PATH . '/database.php';
    // Obtener el método HTTP (GET, POST, etc)
    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    $uri = $_GET['url'] ?? '/';
    if (!is_string($uri)) { http_response_code(400); exit; }

    // Si viene en REQUEST_URI (cuando .htaccess funciona o entras directo a /public/)
    if (empty($_GET['url'])) {
        $uri = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

        // Extraer la carpeta del proyecto de BASE_URL
        $projectFolder = parse_url(BASE_URL, PHP_URL_PATH);
        $projectFolder = rtrim($projectFolder, '/');

        if (
            !empty($projectFolder) &&
            $projectFolder !== '/'
            && ($uri === $projectFolder || strpos($uri, $projectFolder . '/') === 0)
        ) {
            $uri = substr($uri, strlen($projectFolder));
        }

        if ($uri === '/public' || strpos($uri, '/public/') === 0) {
            $uri = substr($uri, strlen('/public'));
        }

        $uri = trim($uri, '/');

        if ($uri === '') {
            $uri = '/';
        } else {
            $uri = '/' . $uri;
        }
    }

    $uri = '/' . trim($uri, '/');

// Las consultas automáticas no cuentan como actividad del administrador.
$statusRequest = $metodo === 'GET' && $uri === '/sesion/estado';
$background = $statusRequest || ($metodo === 'GET' && $uri === '/notificaciones/panel');
SessionTimeout::check($pdo, $background, $statusRequest);
if ($statusRequest) {
    header('Content-Type: application/json; charset=UTF-8');
    http_response_code(Auth::check() ? 200 : 401);
    echo json_encode(['authenticated' => Auth::check()]);
    exit;
}

// Fotografias privadas: conservar las URLs existentes, pero exigir sesion.
$photoRoute = $_GET['url'] ?? '';
if (is_string($photoRoute) && preg_match('~^/?foto-privada/(jugadores|instructores|admins)/([A-Za-z0-9_-]+\.(?:jpg|jpeg|png|webp))$~iD', $photoRoute, $m)) {
    if (!Auth::check()) { http_response_code(403); exit; }
    $dir = __DIR__ . '/Image/' . strtolower($m[1]);
    $file = $dir . '/' . $m[2];
    if (!is_file($file) || is_link($file)) { http_response_code(404); exit; }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
    if (!in_array($mime, ['image/jpeg','image/png','image/webp'], true)) { http_response_code(404); exit; }
    header('Content-Type: ' . $mime);
    readfile($file);
    exit;
}



// Cargar clases base (Core)
require_once APP_PATH . '/core/Model.php';
require_once APP_PATH . '/core/Controller.php';
require_once APP_PATH . '/helpers/url.php';

// ========================================================================
// CARGAR MODELOS
// =========================================================================

require_once APP_PATH . '/models/Usuario.php';
require_once APP_PATH . '/models/Jugador.php';
require_once APP_PATH . '/models/Estadistica.php';

require_once APP_PATH . '/models/Categoria.php';
require_once APP_PATH . '/models/Instructor.php';
require_once APP_PATH . '/models/Eps.php';
require_once APP_PATH . '/models/TipoDocumento.php';
require_once APP_PATH . '/models/Responsable.php';
require_once APP_PATH . '/models/Documento.php';
require_once APP_PATH . '/models/Deuda.php';
require_once APP_PATH . '/models/HistorialDeuda.php';
require_once APP_PATH . '/models/MetodoPago.php';
require_once APP_PATH . '/models/TipoBeca.php';
require_once APP_PATH . '/models/Actividad.php';
require_once APP_PATH . '/models/Configuracion.php';
require_once APP_PATH . '/models/CambioEstadoJugador.php';
require_once APP_PATH . '/models/Notificacion.php';


// Hacer disponible la conexión PDO globalmente
$GLOBALS['pdo'] = $pdo ??  null;

// ============================================================================
// 3. DEFINIR RUTAS
// ============================================================================


// RUTAS PÚBLICAS (sin autenticación requerida)
$rutas = [
    // Página de inicio
    'GET' => [
        '/' => ['controller' => 'PublicController', 'method' => 'home'],
        '/home' => ['controller' => 'PublicController', 'method' => 'home'],

        // Login
        '/login' => ['controller' => 'AuthController', 'method' => 'showLogin'],

        '/recuperacion' => ['controller'=>'RecuperacionController','method'=>'inicio'],
        '/recuperacion/codigo' => ['controller'=>'RecuperacionController','method'=>'codigo'],
        '/recuperacion/nueva' => ['controller'=>'RecuperacionController','method'=>'nueva'],

    ],

    'POST' => [
        // Login (procesar)
        '/login' => ['controller' => 'AuthController', 'method' => 'login'],
        '/quick-login' => ['controller' => 'QuickLoginController', 'method' => 'quickLogin'],

        // Logout
        '/logout' => ['controller' => 'AuthController', 'method' => 'logout'],


        '/recuperacion' => ['controller'=>'RecuperacionController','method'=>'procesar'],

    ]
];

// RUTAS PROTEGIDAS (requieren autenticación)
$rutasProtegidas = [
        'GET' => [
            '/dashboard' => ['controller' => 'DashboardController', 'method' => 'index'],
            '/notificaciones/panel' => ['controller' => 'NotificacionController', 'method' => 'panel'],
            '/nav-menu' => ['controller' => 'NavController', 'method' => 'render'],
            '/jugadores/gestion' => ['controller' => 'JugadorController', 'method' => 'gestion'],
            '/jugadores/deudas' => ['controller' => 'DeudaController', 'method' => 'listar'],
            '/jugadores/deudas/historial/:id' => ['controller' => 'DeudaController', 'method' => 'historialJugador'],
            '/jugadores/deudas/historial/:id/pdf' => ['controller' => 'DeudaController', 'method' => 'descargarHistorialPdf'],
            '/jugadores/deudas/historial/editar/:id' => ['controller' => 'DeudaController', 'method' => 'editarPagoHistorial'],
            '/deudas/anticipos' => ['controller' => 'DeudaController', 'method' => 'mostrarAnticipo'],
            '/deudas/:id/pago' => ['controller' => 'DeudaController', 'method' => 'mostrarPago'],
            '/jugadores/crear' => ['controller' => 'JugadorController', 'method' => 'crear'],
            '/jugadores/desactivacion' => ['controller' => 'JugadorController', 'method' => 'desactivacion'],
            '/jugadores/desactivacion/desactivar' => ['controller' => 'JugadorController', 'method' => 'vistaDesactivar'],
            '/jugadores/desactivacion/confirmacion' => ['controller' => 'JugadorController', 'method' => 'vistaConfirmacion'],
            '/jugadores/desactivacion/historial' => ['controller' => 'JugadorController', 'method' => 'detalleHistorial'],
            '/perfil-jugador' => ['controller' => 'JugadorController', 'method' => 'perfil'],
            '/perfil/administrador' => ['controller' => 'PerfilAdminController', 'method' => 'perfil'],
            '/reportes/generar' => ['controller' => 'ReporteController', 'method' => 'generar'],
            '/cierre-anio' => ['controller' => 'CierreAnioController', 'method' => 'index'],
            '/cierre-anio/historial' => ['controller' => 'CierreAnioController', 'method' => 'historial'],
            '/cierre-anio/reporte' => ['controller' => 'CierreAnioController', 'method' => 'reporte'],
            '/jugadores/editar/:id' => ['controller' => 'JugadorController', 'method' => 'editar'],
            '/perfil-jugador/:id' => ['controller' => 'JugadorController', 'method' => 'perfil'],
            '/instructores/listar' => ['controller' => 'InstructorController', 'method' => 'listar'],
            '/instructores/crear' => ['controller' => 'InstructorController', 'method' => 'crearForm'],
            '/instructores/editar/:id' => ['controller' => 'InstructorController', 'method' => 'editarForm'],
            '/documentos' => ['controller' => 'DocumentoController', 'method' => 'verificacion'],
            '/documentos/gestionar/:id' => ['controller' => 'DocumentoController', 'method' => 'gestionar'],
            '/documentos/archivo/:id' => ['controller' => 'DocumentoController', 'method' => 'archivo'],
            '/documentos/datos/:id' => ['controller' => 'DocumentoController', 'method' => 'datos'],
        ],

        'POST' => [
            '/jugadores/guardar' => ['controller' => 'JugadorController', 'method' => 'guardar'],
            '/jugadores/actualizar' => ['controller' => 'JugadorController', 'method' => 'actualizar'],
            '/jugadores/desactivacion/aplicar' => ['controller' => 'JugadorController', 'method' => 'aplicarCambioMasivo'],
            '/jugadores/desactivacion/reactivar' => ['controller' => 'JugadorController', 'method' => 'reactivarJugador'],
            '/deudas/anticipos/guardar' => ['controller' => 'DeudaController', 'method' => 'guardarAnticipo'],
            '/deudas/registrar-pago' => ['controller' => 'DeudaController', 'method' => 'registrarPago'],
            '/jugadores/deudas/historial/actualizar/:id' => ['controller' => 'DeudaController', 'method' => 'actualizarPagoHistorial'],
            '/deudas/generar-proximas' => ['controller' => 'GeneradorDeudasController', 'method' => 'generarProximas'],
            '/deudas/actualizar-moras' => ['controller' => 'GeneradorDeudasController', 'method' => 'actualizarMoras'],
            '/perfil/actualizar' => ['controller' => 'PerfilAdminController', 'method' => 'actualizarPerfil'],
            '/perfil/cambiar-foto' => ['controller' => 'PerfilAdminController', 'method' => 'cambiarFoto'],
            '/perfil/inicio-rapido' => ['controller'=>'PerfilAdminController','method'=>'guardarInicioRapido'],
            '/perfil/configuracion-pagos' => ['controller' => 'PerfilAdminController', 'method' => 'guardarConfiguracionPagos'],
            '/instructores/guardar' => ['controller' => 'InstructorController', 'method' => 'guardar'],
            '/instructores/actualizar/:id' => ['controller' => 'InstructorController', 'method' => 'actualizar'],
            '/instructores/retirar/:id' => ['controller' => 'InstructorController', 'method' => 'retirar'],
            '/instructores/subir-foto' => ['controller' => 'InstructorController', 'method' => 'subirFoto'],
            '/instructores/eliminar-foto' => ['controller' => 'InstructorController', 'method' => 'eliminarFoto'],
            '/documentos/accion' => ['controller' => 'DocumentoController', 'method' => 'accion'],
            '/notificaciones/estado' => ['controller' => 'NotificacionController', 'method' => 'estado'],
            '/notificaciones/configuracion' => ['controller' => 'NotificacionController', 'method' => 'guardarConfiguracion'],
            '/cierre-anio/cerrar' => ['controller' => 'CierreAnioController', 'method' => 'cerrar'],
            '/cierre-anio/generacion-automatica' => ['controller' => 'CierreAnioController', 'method' => 'generacionAutomatica'],
        ]
    ];

if (Auth::check()) {
    // Combinar rutas
    foreach ($rutasProtegidas as $metodoProtegido => $rutasMetodo) {
        if (!isset($rutas[$metodoProtegido])) {
            $rutas[$metodoProtegido] = [];
        }
        $rutas[$metodoProtegido] = array_merge($rutas[$metodoProtegido], $rutasMetodo);
    }
}


try {
    // Buscar la ruta en nuestras rutas definidas
    $rutaEncontrada = null;
    $parametros = [];

    if (isset($rutas[$metodo])) {
        foreach ($rutas[$metodo] as $ruta => $detalles) {
            // Convertir :id a un patrón numérico y construir la regex
            $patron = '#^' . str_replace(':id', '(\d+)', $ruta) . '$#';

            if (preg_match($patron, $uri, $matches)) {
                $rutaEncontrada = $detalles;
                array_shift($matches); // Remover el match completo
                $parametros = $matches;
                break;
            }
        }
    }

    // Si no encontramos la ruta, mostrar 404
    if (!$rutaEncontrada) {
        // Una ruta protegida conocida sin sesión no es una página inexistente.
        // Nunca se ejecuta su controlador ni se reenvía el POST.
        if (!Auth::check()) {
            foreach ($rutasProtegidas[$metodo] ?? [] as $ruta => $detalles) {
                $patron = '#^' . str_replace(':id', '(\d+)', $ruta) . '$#';
                if (preg_match($patron, $uri)) {
                    header('Location: /streepsoft/?timeout=1', true, 303);
                    exit;
                }
            }
        }
        http_response_code(404);
        require_once APP_PATH . '/views/errores/404.php';
        exit;
    }

// ========================================================================
// 5. EJECUTAR EL CONTROLADOR
// ========================================================================

// Obtener nombre del controlador y método
$controllerName = $rutaEncontrada['controller'];
$methodName = $rutaEncontrada['method'];

// Cargar el archivo del controlador
$controllerFile = APP_PATH . '/controllers/' . $controllerName . '.php';

if (!file_exists($controllerFile)) {
    throw new Exception("Controlador no encontrado: $controllerName");
}

require_once $controllerFile;

// Crear una instancia del controlador
if (!class_exists($controllerName)) {
    throw new Exception("Clase controlador no encontrada: $controllerName");
}

$controller = new $controllerName($GLOBALS['pdo']);

// Verificar que el método existe
if (!method_exists($controller, $methodName)) {
    throw new Exception("Método no encontrado: $controllerName@$methodName");
}

// Ejecutar el método
if (count($parametros) > 0) {
    $parametrosConvertidos = [];
    foreach ($parametros as $param) {
        $parametrosConvertidos[] = is_numeric($param) ? (int) $param : $param;
    }
    call_user_func_array([$controller, $methodName], $parametrosConvertidos);
} else {
    $controller->$methodName();
}

  // Error en el controlador o método, mostrar 500
   } catch (Throwable $e) {
    error_log("Error: " . $e->getMessage());
    http_response_code(500);
    require_once APP_PATH . '/views/errores/500.php';
    exit;
}
