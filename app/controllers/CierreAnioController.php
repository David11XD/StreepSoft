<?php
declare(strict_types=1);

require_once __DIR__ . '/../models/CicloAnio.php';

/**
 * CierreAnioController - Cierre y apertura de año.
 * Alcance: solo se migran jugadores; no se crean ni mueven deudas ni pagos.
 */
class CierreAnioController extends Controller
{
    private CicloAnio $ciclos;

    public function __construct(PDO $pdo)
    {
        parent::__construct($pdo);
        $this->ciclos = new CicloAnio($pdo);
    }

    /** GET /cierre-anio */
    public function index(): void
    {
        // Cierre automático (si está activado y ya empezó un año nuevo).
        try {
            foreach ($this->ciclos->cierreAutomatico() as $anio) {
                $this->registrarActividad('Cierre automático del año ' . $anio . ' y apertura del ciclo ' . ($anio + 1));
            }
        } catch (Throwable $e) {
            error_log('Cierre automático: ' . $e->getMessage());
        }

        $anioActivo = $this->ciclos->anioActivo();
        $anterior = $this->ciclos->obtener($anioActivo - 1);
        $cerrados = $this->ciclos->aniosCerrados();
        if ($anterior && $anterior['estado'] === 'cerrado') {
            $anterior['total_recaudado'] = $this->ciclos->recaudado($anioActivo - 1);
        }

        // Mensaje de éxito del último cierre (se muestra una sola vez).
        $mensajeCierre = $_SESSION['mensaje_cierre_anio'] ?? null;
        unset($_SESSION['mensaje_cierre_anio']);

        $this->view('cierreAnio/cierreAnio', [
            'anioActivo' => $anioActivo,
            'puedeCerrar' => $this->ciclos->puedeCerrar($anioActivo),
            'mensajeCierre' => is_string($mensajeCierre) ? $mensajeCierre : null,
            'cicloAnterior' => ($anterior && $anterior['estado'] === 'cerrado') ? $anterior : null,
            'activos' => $this->ciclos->totalActivos(),
            'recaudadoActivo' => $this->ciclos->recaudado($anioActivo),
            'aniosConsulta' => array_merge([$anioActivo], $cerrados),
            'generacionAutomatica' => $this->ciclos->generacionAutomatica(),
        ]);
    }

    /** GET /cierre-anio/historial?anio=AAAA (JSON, solo lectura) */
    public function historial(): void
    {
        $anio = $this->anioValido($_GET['anio'] ?? null);
        if ($anio === null) {
            $this->json(['ok' => false, 'mensaje' => 'Año no válido.'], 400);
        }
        $datos = $this->ciclos->historial($anio);
        $this->json(['ok' => true] + $datos);
    }

    /** POST /cierre-anio/cerrar (JSON) */
    public function cerrar(): void
    {
        if (!$this->validateCSRFToken((string) ($_POST['_token'] ?? ''))) {
            $this->json(['ok' => false, 'mensaje' => 'Token de seguridad inválido. Recarga la página e intenta de nuevo.'], 403);
        }
        $anio = $this->anioValido($_POST['anio'] ?? null);
        if ($anio === null || $anio !== $this->ciclos->anioActivo()) {
            $this->json(['ok' => false, 'mensaje' => 'El año indicado no es el ciclo activo. Recarga la página.'], 409);
        }
        if (!$this->ciclos->puedeCerrar($anio)) {
            $this->json(['ok' => false, 'mensaje' => 'Podrás cerrar ' . $anio . ' a partir del 1 de diciembre de ' . $anio . '.'], 409);
        }
        try {
            $resultado = $this->ciclos->cerrar($anio);
        } catch (Throwable $e) {
            error_log('Cierre de año: ' . $e->getMessage());
            $this->json(['ok' => false, 'mensaje' => 'No se pudo cerrar el año. Intenta de nuevo.'], 500);
        }
        $this->registrarActividad('Cierre del año ' . $anio . ' y apertura del ciclo ' . ($anio + 1));
        $_SESSION['mensaje_cierre_anio'] = 'Año ' . $anio . ' cerrado. Ciclo ' . ($anio + 1) . ' abierto con '
            . $resultado['migrados'] . ' jugador' . ($resultado['migrados'] === 1 ? '' : 'es') . ' activo' . ($resultado['migrados'] === 1 ? '' : 's') . '.';
        $this->json(['ok' => true] + $resultado);
    }

    /** POST /cierre-anio/generacion-automatica (JSON) */
    public function generacionAutomatica(): void
    {
        if (!$this->validateCSRFToken((string) ($_POST['_token'] ?? ''))) {
            $this->json(['ok' => false, 'mensaje' => 'Token de seguridad inválido. Recarga la página e intenta de nuevo.'], 403);
        }
        $activa = ($_POST['activa'] ?? '') === '1';
        try {
            $this->ciclos->guardarGeneracionAutomatica($activa, Auth::id());
        } catch (Throwable $e) {
            error_log('Generación automática: ' . $e->getMessage());
            $this->json(['ok' => false, 'mensaje' => 'No se pudo guardar el cambio.'], 500);
        }
        $this->registrarActividad(($activa ? 'Activó' : 'Desactivó') . ' el cierre automático de año');
        $this->json(['ok' => true, 'activa' => $activa]);
    }

    /** GET /cierre-anio/reporte?anio=AAAA (descarga Excel) */
    public function reporte(): void
    {
        $anio = $this->anioValido($_GET['anio'] ?? null);
        $datos = $anio !== null ? $this->ciclos->historial($anio) : null;
        if (!$datos || $datos['estado'] === 'sin_datos') {
            http_response_code(400);
            echo 'No hay información para ese año.';
            return;
        }
        require_once __DIR__ . '/../../vendor/autoload.php';
        require_once __DIR__ . '/../reportes/ReporteDatos.php';
        require_once __DIR__ . '/../reportes/FormatoExportador.php';
        require_once __DIR__ . '/../reportes/ExcelExportador.php';
        require_once __DIR__ . '/../reportes/ReporteCicloAnio.php';

        $reporte = new ReporteCicloAnio($datos);
        (new ExcelExportador())->exportarAgrupado($reporte->getTitulo(), $reporte->getColumnas(), $reporte->getGrupos());
    }

    private function anioValido(mixed $valor): ?int
    {
        if (!is_string($valor) || !preg_match('/\A\d{4}\z/', $valor)) {
            return null;
        }
        $anio = (int) $valor;
        return ($anio >= 2000 && $anio <= 2100) ? $anio : null;
    }
}
