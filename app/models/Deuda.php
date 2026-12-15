<?php
declare(strict_types=1);

class Deuda extends Model
{
    // Días después de pagar en los que se sigue mostrando "Pago"
    private const DIAS_PARA_VIGENTE = 2;

    public function obtenerTodasConEstado(): array
    {
        $sql = "
            SELECT DISTINCT
                d.id_deudas,
                d.id_jugadores,
                d.matricula,
                d.mensualidad,
                d.mes,
                d.anio,
                d.totalidad,
                d.fecha_limite_pago,
                d.fecha_pago,
                d.pago,
                d.concepto,
                d.descuento_valor,
                d.valor_pagado,
                d.id_tipo_becas,
                mp.tipo_metodo_pago AS metodo_pago,
                j.nombres,
                j.apellidos,
                j.foto,
                j.estado AS estado_jugador,
                c.nombre   AS categoria,
                tb.nombre  AS tipo_beca
            FROM deudas d
            INNER JOIN jugadores j  ON j.id_jugadores  = d.id_jugadores
            LEFT  JOIN categorias c ON c.id_categorias = j.id_categorias
            LEFT  JOIN tipos_beca tb ON tb.id_tipo_beca = d.id_tipo_becas
            LEFT  JOIN metodo_pago mp ON mp.id_metodo_pago = d.id_metodo_pago
            ORDER BY d.fecha_limite_pago ASC
        ";

        $filas = $this->query($sql);

        // IMPORTANTE: el array completo (plural, $filas) y la variable
        // de cada elemento dentro del foreach (singular, $fila) deben
        // tener nombres DISTINTOS, y el foreach debe ser "as &$fila"
        // (con el "&") para que el array_merge de abajo sí quede
        // guardado en el array que se devuelve al final.
        $configuracionPagos = (new Configuracion($this->pdo))->obtenerConfiguracionPagos();

        foreach ($filas as &$fila) {
            $fila = array_merge($fila, $this->calcularEstadoVisual($fila, $configuracionPagos));
        }
        unset($fila);

        // Filas informativas: nunca se insertan en deudas ni se cobran.
        $sinDeuda = $this->query("SELECT j.id_jugadores FROM jugadores j WHERE j.estado = 'activo' AND NOT EXISTS (SELECT 1 FROM deudas d WHERE d.id_jugadores = j.id_jugadores)");
        foreach ($sinDeuda as $jugador) {
            $vigencia = $this->vigenciaSinDeuda((int) $jugador['id_jugadores']);
            if ($vigencia !== null) $filas[] = $vigencia;
        }
        // Mostrar el último periodo anticipado sin ocultar avisos de mora.
        $anticipos = $this->query("SELECT id_jugadores, fecha_limite_pago FROM historial_deuda WHERE (concepto LIKE '%anticipada%' OR fecha_pago < DATE_SUB(fecha_limite_pago, INTERVAL DAYOFMONTH(fecha_limite_pago)-1 DAY)) AND fecha_limite_pago >= CURDATE() ORDER BY fecha_limite_pago DESC");
        $cobertura = [];
        foreach ($anticipos as $a) {
            $cobertura[$a['id_jugadores']] ??= $a['fecha_limite_pago'];
        }
        foreach ($filas as &$fila) {
            $fila['anticipo_hasta'] = $cobertura[$fila['id_jugadores']] ?? null;
        }
        unset($fila);
        return $filas;
    }


    /**
     * Obtiene la próxima deuda vigente del jugador para mostrarla en la
     * cabecera de su historial. Si no hay deuda futura, devuelve la más
     * próxima pendiente disponible.
     */
    private function vigenciaSinDeuda(int $id): ?array
    {
        $fila = $this->queryOne("SELECT h.*, j.nombres, j.apellidos, j.foto, j.estado AS estado_jugador, c.nombre AS categoria, tb.nombre AS tipo_beca, mp.tipo_metodo_pago AS metodo_pago FROM historial_deuda h JOIN jugadores j ON j.id_jugadores = h.id_jugadores LEFT JOIN categorias c ON c.id_categorias = j.id_categorias LEFT JOIN tipos_beca tb ON tb.id_tipo_beca = h.id_tipo_becas LEFT JOIN metodo_pago mp ON mp.id_metodo_pago = h.id_metodo_pago WHERE h.id_jugadores = ? AND j.estado = 'activo' ORDER BY h.anio DESC, FIELD(h.mes,'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre') DESC, h.id_historial DESC LIMIT 1", [$id]);
        if (!$fila) return null;
        $mes = $this->numeroMes($fila['mes']);
        if ($mes === null) return null;
        $anio = (int) $fila['anio'] + ($mes === 12 ? 1 : 0);
        $mes = $mes === 12 ? 1 : $mes + 1;
        $fecha = (new Configuracion($this->pdo))->calcularFechaLimite($anio, $mes);
        $hoy = new DateTimeImmutable('today');
        $limite = new DateTimeImmutable($fecha);
        $fila['id_deudas'] = null;
        $fila['solo_vigencia'] = true;
        $fila['fecha_limite_pago'] = $fecha;
        $fila['anio'] = $anio;
        $fila['mes'] = [1=>'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'][$mes];
        $fila['matricula'] = 0;
        $fila['totalidad'] = $fila['mensualidad'];
        $fila['pago'] = 'informativo';
        $fila['estado_visual'] = 'vigente';
        $fila['vigencia_texto'] = $limite > $hoy ? 'vence en ' . $this->pluralDias($hoy->diff($limite)->days) : 'por generar';
        $fila['advertencia_texto'] = $limite <= $hoy ? 'Pendiente de generación de la obligación.' : '';
        return $fila;
    }

    public function obtenerSiguientePorJugador(int $idJugador): ?array
    {
        $sql = "
            SELECT id_deudas, mes, anio, fecha_limite_pago, matricula, mensualidad, totalidad
            FROM deudas
            WHERE id_jugadores = ?
            ORDER BY
                CASE WHEN fecha_limite_pago >= CURDATE() THEN 0 ELSE 1 END,
                fecha_limite_pago ASC,
                id_deudas ASC
            LIMIT 1
        ";

        return $this->queryOne($sql, [$idJugador]) ?? $this->vigenciaSinDeuda($idJugador);
    }

    public function obtenerPorId(int $id): ?array
    {
        $sql = "
            SELECT
                d.*,
                j.nombres,
                j.apellidos,
                tb.nombre AS tipo_beca
            FROM deudas d
            INNER JOIN jugadores j ON j.id_jugadores = d.id_jugadores
            LEFT JOIN tipos_beca tb ON tb.id_tipo_beca = d.id_tipo_becas
            WHERE d.id_deudas = ?
            LIMIT 1
        ";

        return $this->queryOne($sql, [$id]);
    }

    public function obtenerResumen(): array
    {
        $resumen = [
            'total_alumnos' => 0, 'total_general' => 0.0,
            'total_pendiente' => 0.0, 'total_mora' => 0.0,
            'total_recaudo' => (new HistorialDeuda($this->pdo))->totalRecaudadoDelAnio(),
        ];
        $alumnos = [];
        foreach ($this->obtenerTodasConEstado() as $fila) {
            $estado = $fila['estado_visual'];
            if (!in_array($estado, ['pendiente', 'mora'], true)) continue;
            $saldo = max(0, (float) $fila['totalidad'] - (float) ($fila['valor_pagado'] ?? 0));
            if ($saldo <= 0) continue;
            $alumnos[(int) $fila['id_jugadores']] = true;
            $resumen['total_' . $estado] += $saldo;
        }
        $resumen['total_alumnos'] = count($alumnos);
        $total = $resumen['total_general'] = $resumen['total_pendiente'] + $resumen['total_mora'];
        $resumen['porcentaje_pendiente'] = $total > 0 ? round(100 * $resumen['total_pendiente'] / $total) : 0;
        $resumen['porcentaje_mora'] = $total > 0 ? 100 - $resumen['porcentaje_pendiente'] : 0;
        $resumen['porcentaje_recaudo'] = 0; // Recaudo anual no es parte del saldo exigible.
        return $resumen;
    }

    public function crear(array $datos): int
    {
        $fechaLimite = $datos['fecha_limite_pago'] ?? null;

        if (empty($fechaLimite)) {
            $mes = $this->numeroMes($datos['mes'] ?? null);
            $anio = (int) ($datos['anio'] ?? 0);

            if ($mes === null || $anio < 2000) {
                throw new InvalidArgumentException('No se puede calcular la fecha límite de la deuda.');
            }

            $fechaLimite = (new Configuracion($this->pdo))->calcularFechaLimite($anio, $mes);
        }

        $matricula = max(0, (float) ($datos['matricula'] ?? 0));
        $mensualidad = max(0, (float) ($datos['mensualidad'] ?? ($datos['totalidad'] ?? 0)));
        $totalidad = round($matricula + $mensualidad, 2);

        $sql = "
            INSERT INTO deudas (
                id_jugadores, matricula, mensualidad, mes, anio, totalidad,
                fecha_limite_pago, id_tipo_becas, pago
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pendiente')
        ";

        $exito = $this->execute($sql, [
            $datos['id_jugadores'],
            $matricula,
            $mensualidad,
            $datos['mes'],
            $datos['anio'],
            $totalidad,
            $fechaLimite,
            $datos['id_tipo_becas'],
        ]);

        return $exito ? $this->lastInsertId() : 0;
    }

    /* Primer ciclo de pago de jugador */
    public function crearInicial(array $datos): int
    {
        $fechaPago = trim((string) ($datos['fecha_pago'] ?? ''));
        if ($fechaPago === '') {
            throw new InvalidArgumentException('La fecha de pago es obligatoria.');
        }

        $fechaPagoObj = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaPago);
        $erroresFecha = DateTimeImmutable::getLastErrors();

        if (
            !$fechaPagoObj
            || ($erroresFecha !== false && ($erroresFecha['warning_count'] > 0 || $erroresFecha['error_count'] > 0))
            || $fechaPagoObj->format('Y-m-d') !== $fechaPago
        ) {
            throw new InvalidArgumentException('La fecha de pago no es válida.');
        }

        $matricula = max(0, (float) ($datos['matricula'] ?? 0));
        // La mensualidad se recibe y se guarda por separado.
        $mensualidad = max(0, (float) ($datos['mensualidad'] ?? 0));
        $totalInicial = round($matricula + $mensualidad, 2);

        if ($totalInicial <= 0) {
            throw new InvalidArgumentException('El valor inicial debe ser mayor que cero.');
        }

        // La fecha de pago y la fecha límite representan cosas diferentes:
        // - fecha_pago: día real en que se recibió el dinero.
        // - fecha_limite_pago: día configurado por el administrador para ese ciclo.
        $fechaLimite = (new Configuracion($this->pdo))->calcularFechaLimite(
            (int) $fechaPagoObj->format('Y'),
            (int) $fechaPagoObj->format('n')
        );

        $sql = "
            INSERT INTO deudas (
                id_jugadores,
                matricula,
                mensualidad,
                mes,
                anio,
                totalidad,
                fecha_limite_pago,
                fecha_pago,
                id_metodo_pago,
                id_tipo_becas,
                concepto,
                valor_pagado,
                pago
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pagado')
        ";

        $exito = $this->execute($sql, [
            $datos['id_jugadores'],
            $matricula,
            $mensualidad,
            $datos['mes'],
            $datos['anio'],
            $totalInicial,
            $fechaLimite,
            $fechaPago,
            $datos['id_metodo_pago'],
            $datos['id_tipo_becas'],
            $datos['concepto'] ?? 'Matrícula y mensualidad de inscripción',
            $datos['valor_pagado'] ?? $totalInicial,
        ]);

        if (!$exito) {
            return 0;
        }

        $idDeuda = $this->lastInsertId();

        // La inscripción ya está pagada, así que no debe quedar en la tabla
        // de deudas activas. Se conserva en historial y se genera el siguiente
        // ciclo mensual como deuda pendiente.
        $deudaInicial = $this->queryOne(
            'SELECT * FROM deudas WHERE id_deudas = ? LIMIT 1',
            [$idDeuda]
        );

        if ($deudaInicial === null) {
            throw new RuntimeException('No se pudo recuperar la deuda inicial creada.');
        }

        $historialModel = new HistorialDeuda($this->pdo);

        if (!$historialModel->archivar($deudaInicial)) {
            throw new RuntimeException('No se pudo archivar el pago inicial en el historial.');
        }

        if (!$this->execute('DELETE FROM deudas WHERE id_deudas = ?', [$idDeuda])) {
            throw new RuntimeException('No se pudo retirar el pago inicial de las deudas activas.');
        }

        $this->crearSiguienteDeuda($deudaInicial);

        return $idDeuda;
    }

    /**
     * Registra el pago y completa el ciclo:
     * 1) mueve la deuda pagada a historial_deuda;
     * 2) elimina la deuda de la tabla activa;
     * 3) crea automáticamente la deuda del siguiente mes.
     *
     * La operación es transaccional: si cualquiera de los pasos falla,
     * todo se revierte.
     */
    public function registrarPago(int $idDeuda, array $datos): bool
    {
        if ($idDeuda <= 0) {
            throw new InvalidArgumentException('ID de deuda inválido');
        }

        $this->pdo->beginTransaction();

        try {
            // Mismo orden de bloqueo que el generador: jugador antes de deuda.
            $referencia = $this->queryOne('SELECT id_jugadores FROM deudas WHERE id_deudas = ?', [$idDeuda]);
            if (!$referencia) throw new RuntimeException('La deuda no existe o ya fue procesada');
            $this->queryOne('SELECT estado FROM jugadores WHERE id_jugadores = ? FOR UPDATE', [(int) $referencia['id_jugadores']]);
            $deuda = $this->queryOne(
                'SELECT * FROM deudas WHERE id_deudas = ? FOR UPDATE',
                [$idDeuda]
            );

            if ($deuda === null) {
                throw new RuntimeException('La deuda no existe o ya fue procesada');
            }

            if (($deuda['pago'] ?? '') === 'pagado') {
                throw new RuntimeException('La deuda ya está marcada como pagada');
            }

            // Preparar los datos finales que quedarán en historial.
            $deuda['fecha_pago'] = $datos['fecha_pago'];
            $deuda['id_metodo_pago'] = $datos['id_metodo_pago'];
            $deuda['concepto'] = $datos['concepto'] ?? ($deuda['concepto'] ?? null);
            $total = (float) $deuda['totalidad'];
            $descuento = (float) $datos['descuento_valor'];
            if (!is_finite($descuento) || $total <= 0 || $descuento < 0 || $descuento > $total) {
                throw new InvalidArgumentException('Descuento fuera del valor de la deuda');
            }
            $deuda['descuento_valor'] = $descuento;
            $deuda['valor_pagado'] = round($total - $descuento, 2);

            $historialModel = new HistorialDeuda($this->pdo);

            if (!$historialModel->archivar($deuda)) {
                throw new RuntimeException('No se pudo archivar la deuda en el historial');
            }

            // La deuda pagada deja de pertenecer a la tabla de deudas activas.
            if (!$this->execute(
                'DELETE FROM deudas WHERE id_deudas = ?',
                [$idDeuda]
            )) {
                throw new RuntimeException('No se pudo retirar la deuda pagada de la lista activa');
            }

            // Crear el siguiente ciclo mensual.
            $this->crearSiguienteDeuda($deuda);

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            error_log('Deuda::registrarPago: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Crea la deuda mensual inmediatamente posterior al ciclo pagado.
     * No crea duplicados y no genera mensualidad para jugadores inactivos.
     */
    public function crearSiguienteDeuda(array $deuda): int
    {
        $idJugador = (int) $deuda['id_jugadores'];

        $jugador = $this->queryOne(
            'SELECT estado FROM jugadores WHERE id_jugadores = ? FOR UPDATE',
            [$idJugador]
        );

        if ($jugador === null) {
            throw new RuntimeException('El jugador asociado a la deuda no existe');
        }

        if (($jugador['estado'] ?? 'activo') !== 'activo') {
            // Jugador retirado/inactivo: no se genera el siguiente ciclo.
            return 0;
        }

        $meses = [
            1 => 'Enero',
            2 => 'Febrero',
            3 => 'Marzo',
            4 => 'Abril',
            5 => 'Mayo',
            6 => 'Junio',
            7 => 'Julio',
            8 => 'Agosto',
            9 => 'Septiembre',
            10 => 'Octubre',
            11 => 'Noviembre',
            12 => 'Diciembre',
        ];

        $mesAnterior = array_search($deuda['mes'], $meses, true);

        if ($mesAnterior === false) {
            throw new RuntimeException('Mes inválido en la deuda pagada');
        }

        $mesSiguiente = $mesAnterior + 1;
        $anioSiguiente = (int) $deuda['anio'];

        if ($mesSiguiente > 12) {
            $mesSiguiente = 1;
            $anioSiguiente++;
        }

        // No generar cargos obligatorios de un año que aún no comienza.
        // Los anticipos se registrarán por una operación explícita separada.
        $anioCalendario = (int) date('Y');
        $ciclo = $this->queryOne("SELECT anio FROM ciclos_anio WHERE estado = 'activo' ORDER BY anio LIMIT 1");
        $anioPermitido = min($anioCalendario, (int) ($ciclo['anio'] ?? $anioCalendario));

        while ($anioSiguiente <= $anioPermitido) {
            $nombreMesSiguiente = $meses[$mesSiguiente];
            $yaPagado = $this->queryOne(
                'SELECT id_historial FROM historial_deuda WHERE id_jugadores = ? AND mes = ? AND anio = ? LIMIT 1',
                [$idJugador, $nombreMesSiguiente, $anioSiguiente]
            );
            if (!$yaPagado) break;
            if (++$mesSiguiente > 12) { $mesSiguiente = 1; $anioSiguiente++; }
        }
        if ($anioSiguiente > $anioPermitido) return 0;

        $yaExiste = $this->queryOne(
            'SELECT id_deudas FROM deudas WHERE id_jugadores = ? AND mes = ? AND anio = ? LIMIT 1',
            [$idJugador, $nombreMesSiguiente, $anioSiguiente]
        );
        if ($yaExiste !== null) return 0;

        $mensualidad = max(0, (float) ($deuda['mensualidad'] ?? 0));
        $matricula = 0.0;
        if ($anioSiguiente > (int) $deuda['anio']) {
            $registrada = $this->queryOne(
                "SELECT matricula FROM historial_deuda WHERE id_jugadores = ? AND anio = ? AND (matricula > 0 OR concepto LIKE 'Matrícula y mensualidad%')
                 UNION ALL SELECT matricula FROM deudas WHERE id_jugadores = ? AND anio = ? AND (matricula > 0 OR concepto LIKE 'Matrícula y mensualidad%') LIMIT 1",
                [$idJugador, $anioSiguiente, $idJugador, $anioSiguiente]
            );
            if (!$registrada) {
                $tarifa = $this->queryOne(
                    "SELECT matricula FROM historial_deuda WHERE id_jugadores = ? AND anio < ? AND (matricula > 0 OR concepto LIKE 'Matrícula y mensualidad%') ORDER BY anio DESC, id_historial DESC LIMIT 1",
                    [$idJugador, $anioSiguiente]
                );
                if (!$tarifa) {
                    error_log("Deuda: falta tarifa de matrícula para jugador {$idJugador}, año {$anioSiguiente}");
                    return 0;
                }
                $matricula = max(0, (float) $tarifa['matricula']);
            }
        }

        // Día de cobro configurable desde la tabla configuracion.
        $configuracion = new Configuracion($this->pdo);
        $diaCobro = $configuracion->obtenerDiaCobro();
        $diaCobro = max(1, min(31, $diaCobro));

        $diasMes = cal_days_in_month(
            CAL_GREGORIAN,
            $mesSiguiente,
            $anioSiguiente
        );

        $diaReal = min($diaCobro, $diasMes);
        $fechaLimite = sprintf(
            '%04d-%02d-%02d',
            $anioSiguiente,
            $mesSiguiente,
            $diaReal
        );

        $sql = "
            INSERT INTO deudas (
                id_jugadores,
                matricula,
                mensualidad,
                mes,
                anio,
                totalidad,
                fecha_limite_pago,
                id_tipo_becas,
                pago,
                concepto
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pendiente', ?)
        ";

        $exito = $this->execute($sql, [
            $idJugador,
            $matricula,
            $mensualidad,
            $nombreMesSiguiente,
            $anioSiguiente,
            $matricula + $mensualidad,
            $fechaLimite,
            (int) $deuda['id_tipo_becas'],
            ($matricula > 0 ? 'Matrícula y mensualidad ' : 'Mensualidad ') . $nombreMesSiguiente . ' ' . $anioSiguiente,
        ]);

        if (!$exito) {
            throw new RuntimeException('No se pudo crear la deuda del siguiente mes');
        }

        return $this->lastInsertId();
    }

    /** Genera enero aunque existan saldos anteriores. Requiere transacción. */
    public function asegurarEnero(int $idJugador): int
    {
        if (!$this->pdo->inTransaction()) {
            throw new LogicException('La generación anual requiere una transacción.');
        }
        $jugador = $this->queryOne('SELECT estado FROM jugadores WHERE id_jugadores = ? FOR UPDATE', [$idJugador]);
        if (($jugador['estado'] ?? '') !== 'activo') return 0;
        $anio = (int) date('Y');
        $ciclo = $this->queryOne("SELECT anio FROM ciclos_anio WHERE estado = 'activo' ORDER BY anio LIMIT 1");
        if ((int) ($ciclo['anio'] ?? 0) !== $anio) return 0;
        // Solo jugadores con trayectoria anterior: no cobrar enero a inscritos después.
        $anterior = $this->queryOne(
            'SELECT mensualidad, id_tipo_becas, anio, mes FROM (SELECT mensualidad, id_tipo_becas, anio, mes FROM deudas WHERE id_jugadores = ? AND anio < ? UNION ALL SELECT mensualidad, id_tipo_becas, anio, mes FROM historial_deuda WHERE id_jugadores = ? AND anio < ?) AS periodos ORDER BY anio DESC, FIELD(mes, \'Enero\',\'Febrero\',\'Marzo\',\'Abril\',\'Mayo\',\'Junio\',\'Julio\',\'Agosto\',\'Septiembre\',\'Octubre\',\'Noviembre\',\'Diciembre\') DESC LIMIT 1',
            [$idJugador, $anio, $idJugador, $anio]
        );
        if (!$anterior) return 0;
        $enero = $this->queryOne("SELECT matricula FROM historial_deuda WHERE id_jugadores = ? AND anio = ? AND mes = 'Enero' UNION ALL SELECT matricula FROM deudas WHERE id_jugadores = ? AND anio = ? AND mes = 'Enero' LIMIT 1", [$idJugador, $anio, $idJugador, $anio]);
        if ($enero) return 0;
        $matricula = $this->queryOne("SELECT matricula FROM historial_deuda WHERE id_jugadores = ? AND anio = ? AND (matricula > 0 OR concepto LIKE 'Matrícula y mensualidad%') UNION ALL SELECT matricula FROM deudas WHERE id_jugadores = ? AND anio = ? AND (matricula > 0 OR concepto LIKE 'Matrícula y mensualidad%') LIMIT 1", [$idJugador, $anio, $idJugador, $anio]);
        $valor = 0.0;
        if (!$matricula) {
            $tarifa = $this->queryOne("SELECT matricula FROM historial_deuda WHERE id_jugadores = ? AND anio < ? AND (matricula > 0 OR concepto LIKE 'Matrícula y mensualidad%') ORDER BY anio DESC, id_historial DESC LIMIT 1", [$idJugador, $anio]);
            if (!$tarifa) throw new RuntimeException('Falta tarifa histórica de matrícula.');
            $valor = (float) $tarifa['matricula'];
        }
        $mensualidad = (float) $anterior['mensualidad'];
        $fecha = (new Configuracion($this->pdo))->calcularFechaLimite($anio, 1);
        if (!$this->execute("INSERT INTO deudas (id_jugadores, matricula, mensualidad, mes, anio, totalidad, fecha_limite_pago, id_tipo_becas, pago, concepto) VALUES (?, ?, ?, 'Enero', ?, ?, ?, ?, 'pendiente', ?)", [$idJugador, $valor, $mensualidad, $anio, $valor + $mensualidad, $fecha, $anterior['id_tipo_becas'], ($matricula ? 'Mensualidad ' : 'Matrícula y mensualidad ') . 'Enero ' . $anio])) {
            throw new RuntimeException('No se pudo generar enero.');
        }
        return $this->lastInsertId();
    }

    public function jugadoresElegiblesAnticipo(): array
    {
        $jugadores = [];
        foreach ($this->obtenerTodasConEstado() as $fila) {
            if ($fila['estado_jugador'] === 'activo' && in_array($fila['pago'], ['pendiente', 'mora'], true)
                && in_array($fila['estado_visual'], ['pendiente', 'mora'], true)) {
                $jugadores[(int)$fila['id_jugadores']] = $fila;
            }
        }
        return $jugadores;
    }

    /** Cotiza desde la primera obligación pendiente, omitiendo periodos pagados. */
    public function cotizarAnticipo(int $id, int $cantidad): array
    {
        if ($cantidad < 1 || $cantidad > 12) throw new InvalidArgumentException('Selecciona entre 1 y 12 meses.');
        $j = $this->queryOne("SELECT estado FROM jugadores WHERE id_jugadores = ?", [$id]);
        if (($j['estado'] ?? '') !== 'activo') throw new RuntimeException('Jugador no activo.');
        $configPagos = (new Configuracion($this->pdo))->obtenerConfiguracionPagos();
        $elegible = false;
        foreach ($this->query("SELECT * FROM deudas WHERE id_jugadores = ? AND pago IN ('pendiente','mora')", [$id]) as $deuda) {
            if (in_array($this->calcularEstadoVisual($deuda, $configPagos)['estado_visual'], ['pendiente','mora'], true)) {
                $elegible = true;
                break;
            }
        }
        if (!$elegible) throw new DomainException('Solo se permiten anticipos a jugadores en pendiente o mora.');
        $meses = ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
        $periodos = $this->query("SELECT * FROM (SELECT id_deudas, mes, anio, matricula, mensualidad, totalidad, id_tipo_becas, fecha_limite_pago, pago FROM deudas WHERE id_jugadores = ? UNION ALL SELECT NULL, mes, anio, matricula, mensualidad, totalidad, id_tipo_becas, fecha_limite_pago, 'pagado' FROM historial_deuda WHERE id_jugadores = ?) AS periodos ORDER BY anio DESC, FIELD(mes,'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre') DESC", [$id,$id]);
        $hoy = new DateTimeImmutable('today', new DateTimeZone('America/Bogota'));
        $fecha = $hoy->modify('first day of this month');
        $inicio = null;
        $mapa = []; $matriculas = []; $tarifa = null; $base = null;
        foreach ($periodos as $p) {
            $n = array_search($p['mes'], $meses, true) + 1;
            $clave = sprintf('%04d-%02d', $p['anio'], $n);
            if (isset($mapa[$clave])) throw new RuntimeException('Existen periodos duplicados; revisa el historial.');
            $mapa[$clave] = $p;
            if (in_array($p['pago'], ['pendiente','mora'], true) && ($inicio === null || $clave < $inicio)) $inicio = $clave;
            if ((float)$p['matricula'] > 0) { $matriculas[(int)$p['anio']] = true; if ($tarifa === null && $clave <= $hoy->format('Y-m')) $tarifa = (float)$p['matricula']; }
            if ($base === null && $clave <= $hoy->format('Y-m')) $base = $p;
        }
        if (!$base) throw new RuntimeException('No existe una tarifa individual de referencia.');
        if ($inicio !== null) $fecha = new DateTimeImmutable($inicio . '-01', $hoy->getTimezone());
        $filas = []; $config = new Configuracion($this->pdo);
        for ($i=0; $i<24 && count($filas)<$cantidad; $i++, $fecha=$fecha->modify('+1 month')) {
            $clave=$fecha->format('Y-m'); $anio=(int)$fecha->format('Y'); $mes=(int)$fecha->format('n');
            $p=$mapa[$clave] ?? null;
            if (($p['pago'] ?? '') === 'pagado') {
                if ($mes===1 && !isset($matriculas[$anio])) throw new RuntimeException('Enero ya pagado sin matrícula identificable; requiere revisión.');
                continue;
            }
            $m=(float)($p['matricula'] ?? 0); $mens=(float)($p['mensualidad'] ?? $base['mensualidad']);
            if ($mes===1 && !isset($matriculas[$anio])) {
                if ($tarifa===null) throw new RuntimeException('No existe tarifa histórica de matrícula.');
                $m=$tarifa; $matriculas[$anio]=true;
            }
            if ($p && abs((float)$p['totalidad']-((float)$p['matricula']+$mens))>0.01) throw new RuntimeException('La obligación existente tiene valores inconsistentes.');
            $total=round($m+$mens,2);
            if ($total<0 || $total>99999999.99) throw new RuntimeException('Tarifa fuera de rango.');
            $filas[]=['id_deudas'=>$p['id_deudas'] ?? null,'id_jugadores'=>$id,'mes'=>$meses[$mes-1],'anio'=>$anio,'matricula'=>$m,'mensualidad'=>$mens,'totalidad'=>$total,'id_tipo_becas'=>(int)($p['id_tipo_becas'] ?? $base['id_tipo_becas']),'fecha_limite_pago'=>$p['fecha_limite_pago'] ?? $config->calcularFechaLimite($anio,$mes)];
        }
        if (count($filas)!==$cantidad) throw new RuntimeException('No hay suficientes periodos disponibles.');
        return $filas;
    }

    public function registrarAnticipo(int $id, int $cantidad, string $firma, int $metodo, float $descuento): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->queryOne('SELECT estado FROM jugadores WHERE id_jugadores = ? FOR UPDATE', [$id]);
            $filas=$this->cotizarAnticipo($id,$cantidad);
            if (!hash_equals(hash('sha256',serialize($filas)), $firma)) throw new RuntimeException('La cotización cambió. Vuelve a consultar.');
            if (!$this->queryOne('SELECT id_metodo_pago FROM metodo_pago WHERE id_metodo_pago = ?',[$metodo])) throw new RuntimeException('Método inválido.');
            $total=array_sum(array_column($filas,'totalidad'));
            if (!is_finite($descuento) || $descuento<0 || $descuento>$total) throw new InvalidArgumentException('Descuento inválido.');
            $historial=new HistorialDeuda($this->pdo);
            foreach ($filas as $fila) {
                $aplicado=min($descuento,$fila['totalidad']); $descuento=round($descuento-$aplicado,2);
                $fila['fecha_pago']=(new DateTimeImmutable('today',new DateTimeZone('America/Bogota')))->format('Y-m-d');
                $fila['id_metodo_pago']=$metodo; $fila['descuento_valor']=$aplicado; $fila['valor_pagado']=round($fila['totalidad']-$aplicado,2);
                $periodo = sprintf('%04d-%02d', $fila['anio'], $this->numeroMes($fila['mes']));
                $anticipado = $periodo > substr($fila['fecha_pago'], 0, 7);
                $fila['concepto']=($fila['matricula']>0?'Matrícula y mensualidad':'Mensualidad').($anticipado?' anticipada ':' ').$fila['mes'].' '.$fila['anio'];
                if (!$historial->archivar($fila)) throw new RuntimeException('No se pudo archivar el anticipo.');
                if ($fila['id_deudas'] !== null && !$this->execute('DELETE FROM deudas WHERE id_deudas = ?',[$fila['id_deudas']])) throw new RuntimeException('No se pudo retirar la obligación.');
            }
            $this->pdo->commit();
        } catch (Throwable $e) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $e; }
    }

    public function marcarVencidaComoMora(): int
    {
        $diasGracia = (new Configuracion($this->pdo))->obtenerDiasGracia();

        // Se conserva la regla del sistema: la mora inicia después de que
        // hayan transcurrido todos los días de gracia.
        $sql = "
            UPDATE deudas
            SET pago = 'mora'
            WHERE pago = 'pendiente'
              AND DATEDIFF(CURDATE(), fecha_limite_pago) > :dias_gracia
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':dias_gracia' => $diasGracia]);
        return $stmt->rowCount();
    }

    /**
     * Calcula el estado VISUAL sin depender de valores quemados en código.
     *
     * La función acepta la configuración como segundo argumento para que el
     * controlador/modelo pueda reutilizar la misma lectura de BD para muchas
     * filas. También soporta que en el futuro una fila tenga una columna
     * dias_gracia propia y, si falta fecha_limite_pago, puede reconstruirla
     * usando mes/año + el día configurado.
     */
    public function calcularEstadoVisual(array $fila, ?array $configuracionPagos = null): array
    {
        $config = $configuracionPagos ?? (new Configuracion($this->pdo))->obtenerConfiguracionPagos();
        $diasGracia = $this->resolverDiasGracia($fila, $config);
        $fechaLimite = $this->resolverFechaLimite($fila, $config);
        $hoy = new DateTimeImmutable('today');

        $resultado = [
            'estado_visual' => 'pendiente',
            'vigencia_texto' => '',
            'advertencia_texto' => '',
            'dias_gracia' => $diasGracia,
        ];

        if ($fechaLimite === null) {
            $resultado['estado_visual'] = 'pendiente';
            $resultado['vigencia_texto'] = 'fecha límite no disponible';
            $resultado['advertencia_texto'] = 'Revisa la fecha de esta deuda.';
            return $resultado;
        }

        $estadoBD = $this->normalizarEstado($fila['pago'] ?? 'pendiente');

        // Pago reciente. Se mantiene la representación existente para
        // compatibilidad con la vista, aunque el ciclo normal archiva el pago.
        if ($estadoBD === 'pagado') {
            $diasDesdePago = null;

            if (!empty($fila['fecha_pago'])) {
                try {
                    $fechaPago = new DateTimeImmutable((string) $fila['fecha_pago']);
                    $diasDesdePago = $fechaPago <= $hoy
                        ? $fechaPago->diff($hoy)->days
                        : -$hoy->diff($fechaPago)->days;
                } catch (Throwable) {
                    $diasDesdePago = null;
                }
            }

            if ($diasDesdePago !== null && $diasDesdePago >= 0 && $diasDesdePago < self::DIAS_PARA_VIGENTE) {
                $resultado['estado_visual'] = 'pago';
                $resultado['vigencia_texto'] = $diasDesdePago === 0
                    ? 'hoy'
                    : 'hace ' . $diasDesdePago . ' día' . ($diasDesdePago === 1 ? '' : 's');
                return $resultado;
            }

            $resultado['estado_visual'] = 'vigente';
            $resultado['vigencia_texto'] = $fechaLimite >= $hoy
                ? 'vence en ' . $this->pluralDias($hoy->diff($fechaLimite)->days)
                : 'al día';
            return $resultado;
        }

        $fechaInicioMora = $fechaLimite->modify('+' . ($diasGracia + 1) . ' days');

        // Si BD ya marca mora, se respeta; también se calcula mora por fecha
        // para evitar depender de un cron para la presentación visual.
        if ($estadoBD === 'mora' || $hoy >= $fechaInicioMora) {
            $diasMora = $fechaLimite < $hoy ? $fechaLimite->diff($hoy)->days : 0;
            $resultado['estado_visual'] = 'mora';
            $resultado['vigencia_texto'] = 'vencido hace ' . $this->pluralDias($diasMora);
            $resultado['advertencia_texto'] = '¡' . $this->pluralDias($diasMora) . ' de mora! Más de 30 días se considera inactivo.';
            return $resultado;
        }

        // Día límite: todavía no es mora.
        if ($hoy == $fechaLimite) {
            $resultado['estado_visual'] = 'pendiente';
            $resultado['vigencia_texto'] = 'vence hoy';
            $resultado['advertencia_texto'] = $diasGracia > 0
                ? 'Tiene ' . $this->pluralDias($diasGracia) . ' de gracia después de la fecha límite.'
                : 'El periodo de gracia es de 0 días.';
            return $resultado;
        }

        // Periodo posterior a la fecha límite pero todavía dentro de gracia.
        if ($hoy > $fechaLimite) {
            $diasTranscurridos = $fechaLimite->diff($hoy)->days;
            $diasRestantes = max(0, $diasGracia - $diasTranscurridos + 1);

            $resultado['estado_visual'] = 'pendiente';
            $resultado['vigencia_texto'] = 'en periodo de gracia';
            $resultado['advertencia_texto'] = $diasRestantes > 0
                ? 'Quedan ' . $this->pluralDias($diasRestantes) . ' de gracia antes de la mora.'
                : 'La mora será aplicada en la próxima actualización.';
            return $resultado;
        }

        // Antes de la fecha límite.
        $diasParaVencer = $hoy->diff($fechaLimite)->days;
        $resultado['estado_visual'] = 'vigente';
        $resultado['vigencia_texto'] = 'vence en ' . $this->pluralDias($diasParaVencer);
        return $resultado;
    }

    private function resolverDiasGracia(array $fila, array $config): int
    {
        if (isset($fila['dias_gracia']) && is_numeric($fila['dias_gracia'])) {
            return max(0, min(30, (int) $fila['dias_gracia']));
        }

        return max(0, min(30, (int) ($config['dias_gracia'] ?? 5)));
    }

    private function resolverFechaLimite(array $fila, array $config): ?DateTimeImmutable
    {
        if (!empty($fila['fecha_limite_pago'])) {
            try {
                return new DateTimeImmutable((string) $fila['fecha_limite_pago']);
            } catch (Throwable) {
                // Continúa con la reconstrucción por mes/año.
            }
        }

        $anio = isset($fila['anio']) ? (int) $fila['anio'] : 0;
        $mes = $this->numeroMes($fila['mes'] ?? null);

        if ($anio < 2000 || $mes === null) {
            return null;
        }

        $dia = max(1, min(31, (int) ($config['dia_cobro'] ?? 5)));
        $diasDelMes = cal_days_in_month(CAL_GREGORIAN, $mes, $anio);
        $diaReal = min($dia, $diasDelMes);

        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $anio, $mes, $diaReal));
    }

    private function numeroMes(mixed $mes): ?int
    {
        if (is_numeric($mes)) {
            $valor = (int) $mes;
            return $valor >= 1 && $valor <= 12 ? $valor : null;
        }

        $meses = [
            'enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4,
            'mayo' => 5, 'junio' => 6, 'julio' => 7, 'agosto' => 8,
            'septiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12,
        ];

        $clave = strtolower(trim((string) $mes));
        return $meses[$clave] ?? null;
    }

    private function normalizarEstado(mixed $estado): string
    {
        $estado = strtolower(trim((string) $estado));

        return match ($estado) {
            'pagado', 'paid', 'payed', 'cancelado', 'cancelled' => 'pagado',
            'mora', 'moroso', 'vencido', 'overdue', 'atrasado' => 'mora',
            default => 'pendiente',
        };
    }

    private function pluralDias(int $dias): string
    {
        return $dias . ' día' . ($dias === 1 ? '' : 's');
    }
}