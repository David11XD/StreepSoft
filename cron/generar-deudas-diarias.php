<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
date_default_timezone_set('America/Bogota');
define('APP_PATH', __DIR__ . '/../app');
define('PROJECT_ROOT', __DIR__ . '/..');

require_once PROJECT_ROOT . '/config/database.php';
require_once APP_PATH . '/core/Model.php';
require_once APP_PATH . '/models/Configuracion.php';
require_once APP_PATH . '/models/Deuda.php';
require_once APP_PATH . '/models/HistorialDeuda.php';
require_once APP_PATH . '/models/CicloAnio.php';
require_once APP_PATH . '/utils/GeneradorDeudas.php';
require_once APP_PATH . '/models/Notificacion.php';

if (!isset($pdo) || !$pdo instanceof PDO) {
    error_log('CRON - Conexión BD no disponible');
    exit(1);
}
try {
    $ciclos = new CicloAnio($pdo);
    $ciclos->anioActivo();
    foreach ($ciclos->cierreAutomatico() as $anio) {
        echo "Ciclo cerrado automáticamente: $anio\n";
    }
} catch (Throwable $e) {
    error_log('CRON - Cierre: ' . $e->getMessage());
    exit(1);
}

$generador = new GeneradorDeudas($pdo);

echo "=== CRON: Respaldo de ciclos de deudas ===\n";
echo "Hora: " . date('Y-m-d H:i:s') . "\n\n";

echo "1. Comprobando ciclos faltantes...\n";
$resultado1 = $generador->generarDeudasProximoMes();
echo "   Generadas: " . $resultado1['generadas'] . "\n";
echo "   " . $resultado1['mensaje'] . "\n";

if (!empty($resultado1['errores'])) {
    echo "   Errores:\n";
    foreach ($resultado1['errores'] as $error) {
        echo "   - " . $error . "\n";
    }
}

echo "\n2. Actualizando moras...\n";
$resultado2 = $generador->actualizarMoras();
echo "   Actualizadas: " . $resultado2['actualizadas'] . "\n";

if (!empty($resultado2['errores'])) {
    echo "   Errores:\n";
    foreach ($resultado2['errores'] as $error) {
        echo "   - " . $error . "\n";
    }
}

echo "\n3. Generando notificaciones...\n";
try {
    $resultado3 = (new Notificacion($pdo))->generarAutomaticas();
    echo "   Vigentes: " . $resultado3['procesadas']
        . ", nuevas: " . $resultado3['nuevas']
        . ", cerradas: " . $resultado3['resueltas'] . "\n";
} catch (Throwable $e) {
    // Un fallo en notificaciones no debe cortar el cron de deudas.
    error_log('CRON - Notificaciones: ' . $e->getMessage());
    echo "   Error: " . $e->getMessage() . "\n";
}

$log = sprintf(
    "\n[%s] Generadas: %d, Moras: %d",
    date('Y-m-d H:i:s'),
    $resultado1['generadas'],
    $resultado2['actualizadas']
);

@file_put_contents(
    PROJECT_ROOT . '/logs/cron-deudas.log',
    $log,
    FILE_APPEND
);

echo "\n=== CRON Completado ===\n";
exit(empty($resultado1['errores']) && empty($resultado2['errores']) ? 0 : 1);
?>
