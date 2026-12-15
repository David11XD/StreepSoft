<?php
declare(strict_types=1);

class DeudaController extends Controller
{
    private Deuda $deudaModel;
    private MetodoPago $metodoPagoModel;
    private Jugador $jugadorModel;
    private HistorialDeuda $historialModel;

    public function __construct(PDO $pdo)
    {
        parent::__construct($pdo);
        $this->deudaModel = new Deuda($pdo);
        $this->metodoPagoModel = new MetodoPago($pdo);
        $this->jugadorModel = new Jugador($pdo);
        $this->historialModel = new HistorialDeuda($pdo);
    }

    public function listar(): void
    {
        try {
            require_once __DIR__ . '/../models/CicloAnio.php';
            require_once __DIR__ . '/../utils/GeneradorDeudas.php';
            $ciclos = new CicloAnio($this->pdo);
            $ciclos->cierreAutomatico();
            $resultado = (new GeneradorDeudas($this->pdo))->generarDeudasProximoMes();
            if ($resultado['errores']) error_log('Generación de deudas: ' . implode('; ', $resultado['errores']));
            $this->deudaModel->marcarVencidaComoMora();

            $deudas = $this->deudaModel->obtenerTodasConEstado();
            $resumen = $this->deudaModel->obtenerResumen();
            // El recaudo anual sale del historial, donde se conservan los pagos realizados.
            $anioRecaudo = $ciclos->anioActivo();
            $recaudoAnual = $ciclos->recaudado($anioRecaudo);
        } catch (Exception $e) {
            error_log('Deudas (listar): ' . $e->getMessage());
            $deudas = [];
            $recaudoAnual = 0.0;
            $anioRecaudo = (int) date('Y');
            $resumen = [
                'total_alumnos' => 0, 'total_general' => 0,
                'total_pendiente' => 0, 'total_mora' => 0, 'total_recaudo' => 0,
                'porcentaje_pendiente' => 0, 'porcentaje_mora' => 0, 'porcentaje_recaudo' => 0,
            ];
        }

        $this->view('jugadores/deudasJugadores/index', [
            'titulo' => 'Deudas de Jugadores',
            'deudas' => $deudas,
            'resumen' => $resumen,
            'recaudoAnual' => $recaudoAnual,
            'anioRecaudo' => $anioRecaudo,
        ]);
    }


    /** Muestra el historial de pagos de un jugador concreto. */
    public function historialJugador(int $id): void
    {
        if ($id <= 0) {
            http_response_code(400);
            echo 'Identificador de jugador inválido.';
            return;
        }

        try {
            $jugador = $this->jugadorModel->obtenerParaHistorial($id);

            if (!$jugador) {
                http_response_code(404);
                echo 'No se encontró el jugador solicitado.';
                return;
            }

            $historial = $this->historialModel->obtenerPorJugador($id);
            $proximaDeuda = $this->deudaModel->obtenerSiguientePorJugador($id);

            $this->view('jugadores/deudasJugadores/historial', [
                'titulo' => 'Historial de pagos',
                'jugador' => $jugador,
                'historial' => $historial,
                'proximaDeuda' => $proximaDeuda,
            ]);
        } catch (Throwable $e) {
            error_log('DeudaController::historialJugador - ID jugador ' . $id . ' - ' . $e->getMessage());
            http_response_code(500);
            echo 'No se pudo cargar el historial de pagos del jugador.';
        }
    }



    /**
     * Descarga en PDF el historial COMPLETO de pagos de un jugador
     * (todos los pagos registrados, sin el filtro de fechas de la pantalla).
     */
    public function descargarHistorialPdf(int $id): void
    {
        if ($id <= 0) {
            http_response_code(400);
            echo 'Identificador de jugador inválido.';
            return;
        }

        try {
            $jugador = $this->jugadorModel->obtenerParaHistorial($id);

            if (!$jugador) {
                http_response_code(404);
                echo 'No se encontró el jugador solicitado.';
                return;
            }

            $historial = $this->historialModel->obtenerPorJugador($id);

            // Dompdf se carga solo cuando se pide un PDF (igual que ReporteController).
            require_once __DIR__ . '/../../vendor/autoload.php';
            require_once __DIR__ . '/../reportes/HistorialJugadorPdf.php';

            $generador = new HistorialJugadorPdf();
            $pdf = $generador->generar($jugador, $historial);
            $nombreArchivo = $generador->nombreArchivo($jugador);

            // Se descartan salidas previas para que nada corrompa el archivo.
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
            header('Content-Length: ' . strlen($pdf));
            header('Cache-Control: private, no-store, max-age=0');
            echo $pdf;
            exit;
        } catch (Throwable $e) {
            error_log('DeudaController::descargarHistorialPdf - ID jugador ' . $id . ' - ' . $e->getMessage());
            http_response_code(500);
            echo 'No se pudo generar el PDF del historial de pagos.';
        }
    }


    /** Abre el formulario con los datos existentes de un pago histórico. */
    public function editarPagoHistorial(int $id): void
    {
        if ($id <= 0) {
            http_response_code(400);
            echo 'Identificador de pago inválido.';
            return;
        }

        try {
            $pago = $this->historialModel->obtenerPorId($id);
            if (!$pago) {
                http_response_code(404);
                echo 'No se encontró el pago histórico solicitado.';
                return;
            }

            $this->view('jugadores/deudasJugadores/Editar', [
                'titulo' => 'Editar pago histórico',
                'pago' => $pago,
                'metodos' => $this->metodoPagoModel->obtenerTodos(),
                'csrfToken' => $_SESSION['csrf_token'] ?? '',
            ]);
        } catch (Throwable $e) {
            error_log('DeudaController::editarPagoHistorial - ID ' . $id . ' - ' . $e->getMessage());
            http_response_code(500);
            echo 'No se pudo cargar el formulario de edición del pago.';
        }
    }

    /** Guarda la corrección del mismo registro en historial_deuda. */
    public function actualizarPagoHistorial(int $id): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/streepsoft/jugadores/deudas');
        }

        $pagoActual = $this->historialModel->obtenerPorId($id);
        if (!$pagoActual) {
            http_response_code(404);
            echo 'No se encontró el pago que se quiere editar.';
            return;
        }

        $rutaEdicion = '/streepsoft/jugadores/deudas/historial/editar/' . $id;

        if (!$this->validateCSRFToken((string) ($_POST['_token'] ?? ''))) {
            $this->redirect($rutaEdicion . '?error=csrf');
        }

        $fechaLimite = trim((string) ($_POST['fecha_limite_pago'] ?? ''));
        $fechaPago = trim((string) ($_POST['fecha_pago'] ?? ''));
        $matriculaRaw = trim((string) ($_POST['matricula'] ?? ''));
        $mensualidadRaw = trim((string) ($_POST['mensualidad'] ?? ''));
        $metodoRaw = trim((string) ($_POST['id_metodo_pago'] ?? ''));
        $concepto = trim((string) ($_POST['concepto'] ?? ''));
        $descuento = $this->leerDescuento($_POST['descuento_valor'] ?? null);

        $fechaValida = static function (string $fecha): bool {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
                return false;
            }
            $obj = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
            $errores = DateTimeImmutable::getLastErrors();
            return $obj !== false
                && ($errores === false || ($errores['warning_count'] === 0 && $errores['error_count'] === 0))
                && $obj->format('Y-m-d') === $fecha;
        };

        if (
            !$fechaValida($fechaLimite)
            || !$fechaValida($fechaPago)
            || !is_numeric($matriculaRaw)
            || !is_numeric($mensualidadRaw)
            || (float) $matriculaRaw < 0
            || (float) $mensualidadRaw < 0
            || $descuento === null
            || mb_strlen($concepto) > 255
        ) {
            $this->redirect('/streepsoft/jugadores/deudas/historial/editar/' . $id . '?error=datos');
        }

        $idMetodoPago = null;
        if ($metodoRaw !== '') {
            $idMetodoPago = filter_var($metodoRaw, FILTER_VALIDATE_INT);
            $idsValidos = array_map(
                static fn(array $metodo): int => (int) $metodo['id_metodo_pago'],
                $this->metodoPagoModel->obtenerTodos()
            );
            if ($idMetodoPago === false || !in_array((int) $idMetodoPago, $idsValidos, true)) {
                $this->redirect('/streepsoft/jugadores/deudas/historial/editar/' . $id . '?error=metodo');
            }
        }

        try {
            $matricula = round((float) $matriculaRaw, 2);
            $mensualidad = round((float) $mensualidadRaw, 2);
            $totalidad = round($matricula + $mensualidad, 2);
            // El importe efectivamente guardado se calcula en servidor: suma menos descuento.
            if ($totalidad > 99999999.99 || $descuento > $totalidad) {
                $this->redirect($rutaEdicion . '?error=datos');
            }
            $sinCambioFinanciero = $matricula === (float) $pagoActual['matricula']
                && $mensualidad === (float) $pagoActual['mensualidad']
                && $descuento === (float) $pagoActual['descuento_valor'];
            if ($sinCambioFinanciero) {
                $totalidad = (float) $pagoActual['totalidad'];
            }
            $valorPagado = $sinCambioFinanciero ? $pagoActual['valor_pagado'] : round($totalidad - $descuento, 2);

            $actualizado = $this->historialModel->actualizar($id, [
                'matricula' => $matricula,
                'mensualidad' => $mensualidad,
                'totalidad' => $totalidad,
                'fecha_limite_pago' => $fechaLimite,
                'fecha_pago' => $fechaPago,
                'id_metodo_pago' => $idMetodoPago,
                'concepto' => $concepto !== '' ? $concepto : null,
                'descuento_valor' => $descuento,
                'valor_pagado' => $valorPagado,
            ]);

            if (!$actualizado) {
                $this->redirect('/streepsoft/jugadores/deudas/historial/editar/' . $id . '?error=guardar');
            }

            $this->registrarActividad('Corrigió el pago de ' . $pagoActual['mes'] . ' ' . $pagoActual['anio'] . ' de ' . trim(($pagoActual['nombres'] ?? '') . ' ' . ($pagoActual['apellidos'] ?? '')));

            // Vuelve a cargar la vista editada dentro del mismo iframe.
            // Editar.php avisará al historial padre para cerrar el modal y refrescar la tabla.
            $this->redirect($rutaEdicion . '?actualizado=1');
        } catch (Throwable $e) {
            error_log('DeudaController::actualizarPagoHistorial - ID ' . $id . ' - ' . $e->getMessage());
            $this->redirect('/streepsoft/jugadores/deudas/historial/editar/' . $id . '?error=guardar');
        }
    }


    public function mostrarPago(int $id): void
    {
        $idDeuda = $id;

        try {
            $deuda = $this->deudaModel->obtenerPorId($idDeuda);

            if (!$deuda) {
                http_response_code(404);
                echo 'Deuda no encontrada';
                return;
            }

            $metodos = $this->metodoPagoModel->obtenerTodos();

            $this->view('jugadores/deudasJugadores/create', [
                'deuda' => $deuda,
                'metodos' => $metodos,
                'csrfToken' => $_SESSION['csrf_token'] ?? '',
            ]);
        } catch (Throwable $e) {
            error_log('DeudaController::mostrarPago - ID deuda ' . $idDeuda . ' - ' . $e->getMessage());
            http_response_code(500);
            echo 'No se pudo cargar el formulario de registro de pago.';
        }
    }

    public function registrarPago(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('/streepsoft/jugadores/deudas');
        }

        if (!$this->validateCSRFToken($_POST['_token'] ?? '')) {
            $this->redirect('/streepsoft/jugadores/deudas?error=csrf');
        }

        $idDeuda = (int) ($_POST['id_deudas'] ?? 0);

        if ($idDeuda <= 0) {
            $this->redirect('/streepsoft/jugadores/deudas?error=deuda_invalida');
        }

        $fechaPago = trim($_POST['fecha_pago'] ?? '') ?: date('Y-m-d');
        $idMetodoPago = (int) ($_POST['id_metodo_pago'] ?? 0);
        $concepto = trim($_POST['concepto'] ?? '');
        $descuento = $this->leerDescuento($_POST['descuento_valor'] ?? null);

        if ($idMetodoPago <= 0) {
            $this->redirect('/streepsoft/deudas/' . $idDeuda . '/pago?error=campos_vacios');
        }

        if ($descuento === null) {
            $this->redirect('/streepsoft/deudas/' . $idDeuda . '/pago?error=descuento');
        }

        // RQNF014: datos de la deuda antes de pagarla, para el registro de actividad.
        $deudaPagada = $this->deudaModel->obtenerPorId($idDeuda);

        try {
            $ok = $this->deudaModel->registrarPago($idDeuda, [
                'fecha_pago' => $fechaPago,
                'id_metodo_pago' => $idMetodoPago,
                'concepto' => $concepto !== '' ? $concepto : null,
                'descuento_valor' => $descuento,
            ]);

            if (!$ok) {
                $this->redirect('/streepsoft/deudas/' . $idDeuda . '/pago?error=no_guardado');
            }
        } catch (InvalidArgumentException $e) {
            $this->redirect('/streepsoft/deudas/' . $idDeuda . '/pago?error=descuento');
        } catch (Throwable $e) {
            error_log('Deudas (registrarPago): ' . $e->getMessage());
            $this->redirect('/streepsoft/deudas/' . $idDeuda . '/pago?error=no_guardado');
        }

        $this->registrarActividad('Registró el pago de ' . ($deudaPagada['mes'] ?? '') . ' ' . ($deudaPagada['anio'] ?? '') . ' de ' . trim(($deudaPagada['nombres'] ?? '') . ' ' . ($deudaPagada['apellidos'] ?? '')));
        $this->redirect('/streepsoft/jugadores/deudas?ok=pago_registrado');
    }
    public function mostrarAnticipo(): void
    {
        $jugadores=[]; $filas=[]; $error='';
        $id=(int)($_GET['jugador'] ?? 0); $cantidad=(int)($_GET['meses'] ?? 1);
        try {
            $jugadores=$this->deudaModel->jugadoresElegiblesAnticipo();
            if ($id) $filas=$this->deudaModel->cotizarAnticipo($id,$cantidad);
        } catch (DomainException $e) {
            $error=$e->getMessage();
        } catch (Throwable $e) {
            error_log('Anticipo cotización: '.$e->getMessage());
            $error='No se pudo cotizar. Revisa las tarifas, los periodos duplicados y el log.';
        }
        $this->view('jugadores/deudasJugadores/anticipo', ['jugadores'=>$jugadores,'id'=>$id,'cantidad'=>$cantidad,'filas'=>$filas,'error'=>$error,'metodos'=>$this->metodoPagoModel->obtenerTodos()]);
    }

    public function guardarAnticipo(): void
    {
        $id=(int)($_POST['jugador'] ?? 0); $cantidad=(int)($_POST['meses'] ?? 0);
        $ruta='/streepsoft/deudas/anticipos?jugador='.$id.'&meses='.$cantidad;
        if (!$this->validateCSRFToken((string)($_POST['_token'] ?? ''))) $this->redirect($ruta.'&error=csrf');
        $descuento=$this->leerDescuento($_POST['descuento_valor'] ?? null);
        try {
            if ($descuento===null) throw new InvalidArgumentException('Descuento inválido.');
            $this->deudaModel->registrarAnticipo($id,$cantidad,(string)($_POST['firma'] ?? ''),(int)($_POST['id_metodo_pago'] ?? 0),$descuento);
        } catch (Throwable $e) { error_log('Anticipo registro: '.$e->getMessage()); $this->redirect($ruta.'&error=guardar'); }
        $this->registrarActividad('Registró '.$cantidad.' mensualidades anticipadas del jugador '.$id);
        $this->redirect('/streepsoft/deudas/anticipos?ok=1');
    }

    private function leerDescuento($valor): ?float
    {
        if (!is_string($valor) || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $valor)) {
            return null;
        }
        return round((float) $valor, 2);
    }
}
