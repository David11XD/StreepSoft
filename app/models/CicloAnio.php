<?php
declare(strict_types=1);

/**
 * CicloAnio - Cierre y apertura de año.
 *
 * Usa las tablas que ya existen en la BD:
 *  - ciclos_anio: un registro por año (cerrado / activo / proximo).
 *  - historial_ciclo_jugadores: "foto" de cada jugador al cerrar un año.
 *  - configuracion_ciclos: interruptor de cierre automático.
 *
 * Alcance: al cerrar un año SOLO se migran jugadores. No se crean,
 * mueven ni modifican deudas ni pagos.
 */
class CicloAnio extends Model
{
    /** Devuelve el año del ciclo activo. Si no hay ninguno, lo crea. */
    public function anioActivo(): int
    {
        $fila = $this->queryOne("SELECT anio FROM ciclos_anio WHERE estado = 'activo' ORDER BY anio LIMIT 1");
        if ($fila) {
            return (int) $fila['anio'];
        }

        // Sin ciclo activo: se usa el año actual (o el siguiente al último cerrado).
        $anio = (int) date('Y');
        $ultimoCerrado = $this->queryOne("SELECT MAX(anio) AS anio FROM ciclos_anio WHERE estado = 'cerrado'");
        if ($ultimoCerrado && $ultimoCerrado['anio'] !== null && (int) $ultimoCerrado['anio'] >= $anio) {
            $anio = (int) $ultimoCerrado['anio'] + 1;
        }
        $this->execute(
            "INSERT INTO ciclos_anio (anio, estado) VALUES (?, 'activo')
             ON DUPLICATE KEY UPDATE estado = 'activo'",
            [$anio]
        );
        return $anio;
    }

    /** Registro de ciclos_anio de un año (null si no existe). */
    public function obtener(int $anio): ?array
    {
        return $this->queryOne('SELECT * FROM ciclos_anio WHERE anio = ?', [$anio]);
    }

    /** Años cerrados, del más reciente al más antiguo. */
    public function aniosCerrados(): array
    {
        $filas = $this->query("SELECT anio FROM ciclos_anio WHERE estado = 'cerrado' ORDER BY anio DESC");
        return array_map(fn($f) => (int) $f['anio'], $filas);
    }

    public function totalActivos(): int
    {
        $fila = $this->queryOne("SELECT COUNT(*) AS total FROM jugadores WHERE estado = 'activo'");
        return (int) ($fila['total'] ?? 0);
    }

    /** Identificador del ultimo pago incluido en un cierre. */
    private function corte(int $anio): ?int
    {
        $ciclo = $this->obtener($anio);
        if (!$ciclo || $ciclo['estado'] !== 'cerrado') return null;
        $clave = 'recaudo_corte_' . $anio;
        $fila = $this->queryOne('SELECT valor FROM configuracion WHERE clave = ?', [$clave]);
        if ($fila !== null) return (int) $fila['valor'];

        // Compatibilidad con cierres anteriores: reconstruir el corte solo
        // cuando el total congelado coincide con un prefijo del historial.
        $previo = $this->corte($anio - 1);
        $base = $previo ?? 0;
        $objetivo = (int) round((float) $ciclo['total_recaudado'] * 100);
        $suma = 0;
        $candidatos = $objetivo === 0 ? [$base] : [];
        $sql = 'SELECT id_historial, valor_pagado FROM historial_deuda WHERE id_historial > ? AND fecha_pago <= ?';
        $params = [$base, $ciclo['fecha_cierre']];
        if ($previo === null) { $sql .= ' AND fecha_pago >= ?'; $params[] = sprintf('%04d-01-01', $anio); }
        foreach ($this->query($sql . ' ORDER BY id_historial', $params) as $pago) {
            $suma += (int) round((float) $pago['valor_pagado'] * 100);
            if ($suma === $objetivo) $candidatos[] = (int) $pago['id_historial'];
        }
        if (count($candidatos) !== 1) {
            throw new RuntimeException('No se puede reconstruir con certeza el corte de recaudo de ' . $anio . '.');
        }
        return $candidatos[0];
    }

    /** Filtro compartido por recaudo y estadisticas del ciclo. */
    public function filtroRecaudo(int $anio, string $alias = ''): array
    {
        $ciclo = $this->obtener($anio);
        if (!$ciclo || $ciclo['estado'] === 'proximo') {
            return ["{$alias}fecha_pago >= ? AND {$alias}fecha_pago < ?", [sprintf('%04d-01-01', $anio), sprintf('%04d-01-01', $anio + 1)]];
        }
        $previo = $this->corte($anio - 1);
        $fin = $this->corte($anio);
        $sql = $previo === null ? "{$alias}fecha_pago >= ?" : "{$alias}id_historial > ?";
        $params = [$previo ?? sprintf('%04d-01-01', $anio)];
        if ($fin !== null) { $sql .= " AND {$alias}id_historial <= ?"; $params[] = $fin; }
        return [$sql, $params];
    }

    public function recaudado(int $anio): float
    {
        $ciclo = $this->obtener($anio);
        if ($ciclo && $ciclo['estado'] === 'cerrado') return (float) $ciclo['total_recaudado'];
        [$filtro, $params] = $this->filtroRecaudo($anio);
        $fila = $this->queryOne('SELECT COALESCE(SUM(valor_pagado), 0) AS total FROM historial_deuda WHERE ' . $filtro, $params);
        return (float) ($fila['total'] ?? 0);
    }

    /**
     * Datos del historial de un año para el modal y el reporte.
     * - Año cerrado: se lee la copia congelada (storage/ciclos/AAAA.json);
     *   si no existe, la foto de historial_ciclo_jugadores con datos actuales.
     * - Año activo: se leen los datos actuales de jugadores.
     * - Año sin registro: se devuelve vacío.
     * "Al día" = jugador activo sin deudas pendientes o en mora de ese año.
     */
    public function historial(int $anio, bool $usarCongelado = true): array
    {
        $ciclo = $this->obtener($anio);
        $estado = $ciclo['estado'] ?? 'sin_datos';

        // Año cerrado con copia congelada: se lee el archivo (no cambia nunca).
        if ($estado === 'cerrado' && $usarCongelado) {
            $congelado = $this->leerCongelado($anio);
            if ($congelado !== null) {
                $congelado['resumen']['recaudado'] = $this->recaudado($anio);
                return $congelado;
            }
        }

        if ($estado === 'cerrado') {
            $jugadores = $this->query(
                "SELECT j.id_jugadores, j.nombres, j.apellidos, c.nombre AS categoria,
                        i.nombres AS instructor_nombres, i.apellidos AS instructor_apellidos,
                        h.estado_cierre AS estado, h.deuda_pendiente AS saldo, (h.deuda_pendiente = 0) AS al_dia
                 FROM historial_ciclo_jugadores h
                 INNER JOIN jugadores j ON j.id_jugadores = h.id_jugadores
                 INNER JOIN categorias c ON c.id_categorias = h.id_categorias
                 LEFT JOIN instructor i ON i.id_instructor = j.id_instructor
                 WHERE h.id_ciclo = ?
                 ORDER BY h.id_historial",
                [(int) $ciclo['id_ciclo']]
            );
            $recaudado = $this->recaudado($anio);
        } elseif ($estado === 'activo') {
            $jugadores = $this->query(
                "SELECT j.id_jugadores, j.nombres, j.apellidos, c.nombre AS categoria,
                        i.nombres AS instructor_nombres, i.apellidos AS instructor_apellidos,
                        j.estado,
                        NOT EXISTS (SELECT 1 FROM deudas d
                                    WHERE d.id_jugadores = j.id_jugadores AND d.anio = ? AND d.pago IN ('pendiente', 'mora')) AS al_dia
                 FROM jugadores j
                 INNER JOIN categorias c ON c.id_categorias = j.id_categorias
                 LEFT JOIN instructor i ON i.id_instructor = j.id_instructor
                 ORDER BY j.id_jugadores",
                [$anio]
            );
            $recaudado = $this->recaudado($anio);
        } else {
            $jugadores = [];
            $recaudado = 0.0;
        }

        // Para una consulta activa o una nueva foto, calcular saldo exigible
        // con la misma regla que el módulo de deudas, incluyendo años anteriores.
        $capturar = $estado === 'activo' || ($estado === 'cerrado' && !$usarCongelado);
        $saldos = [];
        $anticipos = [];
        if ($capturar) {
            require_once __DIR__ . '/Deuda.php';
            require_once __DIR__ . '/Configuracion.php';
            $modelo = new Deuda($this->pdo);
            $config = (new Configuracion($this->pdo))->obtenerConfiguracionPagos();
            foreach ($this->query("SELECT * FROM deudas WHERE anio <= ? AND pago IN ('pendiente','mora')", [$anio]) as $d) {
                $visual = $modelo->calcularEstadoVisual($d, $config);
                if (in_array($visual['estado_visual'], ['pendiente','mora'], true)) {
                    $id = (int) $d['id_jugadores'];
                    $saldos[$id] = ($saldos[$id] ?? 0) + max(0, (float)$d['totalidad'] - (float)($d['valor_pagado'] ?? 0));
                }
            }
            foreach ($this->query("SELECT id_jugadores, mes, anio, matricula, valor_pagado FROM historial_deuda WHERE anio = ? AND fecha_pago < ? ORDER BY FIELD(mes,'Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre')", [$anio + 1, sprintf('%04d-01-01', $anio + 1)]) as $a) {
                $anticipos[(int)$a['id_jugadores']][] = $a['mes'] . ' ' . $a['anio'] . ((float)$a['matricula'] > 0 ? ' + matrícula' : '') . ' (' . number_format((float)$a['valor_pagado'], 0, ',', '.') . ' COP)';
            }
        }
        $lista = [];
        $activos = 0;
        $alDia = 0;
        foreach ($jugadores as $j) {
            $esActivo = $j['estado'] === 'activo';
            $id = (int)$j['id_jugadores'];
            if ($capturar) { $j['saldo'] = $saldos[$id] ?? 0; $j['al_dia'] = $j['saldo'] <= 0; }
            if ($esActivo) {
                $activos++;
                if ((int) $j['al_dia'] === 1) {
                    $alDia++;
                }
            }
            $lista[] = [
                'id_jugadores' => $id,
                'nombres' => $j['nombres'],
                'apellidos' => $j['apellidos'],
                'categoria' => $j['categoria'],
                'instructor' => trim(($j['instructor_nombres'] ?? '') . ' ' . ($j['instructor_apellidos'] ?? '')),
                'estado' => $j['estado'],
                'al_dia' => $esActivo && (int) $j['al_dia'] === 1,
                'saldo' => isset($j['saldo']) ? (float) $j['saldo'] : null,
                'anticipos' => $capturar ? ($anticipos[$id] ?? []) : null,
            ];
        }

        return [
            'anio' => $anio,
            'estado' => $estado,
            'fecha_cierre' => $ciclo['fecha_cierre'] ?? null,
            'fuente' => $capturar ? 'captura' : 'respaldo_bd',
            'resumen' => ['recaudado' => $recaudado, 'activos' => $activos, 'al_dia' => $alDia],
            'jugadores' => $lista,
        ];
    }

    /**
     * Cierra el año activo y abre el siguiente.
     * Guarda la foto de cada jugador (categoría, estado, total pagado y saldo pendiente del año).
     * No toca deudas ni pagos.
     */
    public function cerrar(int $anio): array
    {
        if (!$this->puedeCerrar($anio)) {
            throw new RuntimeException('El cierre solo esta disponible desde el 1 de diciembre.');
        }
        $this->pdo->beginTransaction();
        try {
            $q = $this->pdo->prepare('SELECT * FROM ciclos_anio WHERE anio = ? FOR UPDATE');
            $q->execute([$anio]);
            $ciclo = $q->fetch(PDO::FETCH_ASSOC);
            if (!$ciclo || $ciclo['estado'] !== 'activo') {
                throw new RuntimeException('El año ' . $anio . ' no es el ciclo activo.');
            }
            $idCiclo = (int) $ciclo['id_ciclo'];

            [$filtro, $params] = $this->filtroRecaudo($anio, 'h.');
            $this->execute(
                "INSERT INTO historial_ciclo_jugadores
                    (id_ciclo, id_jugadores, id_categorias, estado_cierre, migro_siguiente_ciclo, total_pagado, deuda_pendiente)
                 SELECT ?, j.id_jugadores, j.id_categorias, j.estado,
                        (j.estado = 'activo'),
                        COALESCE((SELECT SUM(h.valor_pagado) FROM historial_deuda h
                                  WHERE h.id_jugadores = j.id_jugadores AND $filtro), 0),
                        COALESCE((SELECT SUM(d.totalidad) FROM deudas d
                                  WHERE d.id_jugadores = j.id_jugadores AND d.anio = ? AND d.pago IN ('pendiente', 'mora')), 0)
                 FROM jugadores j",
                array_merge([$idCiclo], $params, [$anio])
            );

            $migrados = $this->totalActivos();
            $recaudado = $this->recaudado($anio);
            $ultimo = $this->queryOne('SELECT COALESCE(MAX(id_historial), 0) AS id FROM historial_deuda');
            $this->execute('INSERT INTO configuracion (clave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)', ['recaudo_corte_' . $anio, (string) $ultimo['id']]);
            $this->execute(
                "UPDATE ciclos_anio SET estado = 'cerrado', fecha_cierre = CURDATE(),
                        alumnos_migrados = ?, total_recaudado = ?
                 WHERE id_ciclo = ?",
                [$migrados, $recaudado, $idCiclo]
            );
            $this->execute(
                "INSERT INTO ciclos_anio (anio, estado, total_recaudado) VALUES (?, 'activo', 0)
                 ON DUPLICATE KEY UPDATE estado = 'activo', total_recaudado = 0",
                [$anio + 1]
            );

            // Copia congelada (solo lectura) de cómo quedó el año al cerrarlo.
            // Si no se puede guardar, el cierre se cancela completo.
            $foto = $this->historial($anio, false);
            foreach ($foto['jugadores'] as $jugador) {
                $this->execute('UPDATE historial_ciclo_jugadores SET deuda_pendiente = ? WHERE id_ciclo = ? AND id_jugadores = ?', [$jugador['saldo'], $idCiclo, $jugador['id_jugadores']]);
            }
            $archivoCreado = $this->guardarCongelado($foto);

            $this->pdo->commit();
            return ['anio_cerrado' => $anio, 'anio_abierto' => $anio + 1, 'migrados' => $migrados];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if (!empty($archivoCreado) && is_file($archivoCreado)) {
                @unlink($archivoCreado);
            }
            throw $e;
        }
    }

    /** Ruta del archivo congelado de un año: storage/ciclos/AAAA.json */
    private function rutaCongelado(int $anio): string
    {
        return dirname(__DIR__, 2) . '/storage/ciclos/' . $anio . '.json';
    }

    /** Guarda la copia congelada y devuelve la ruta del archivo. */
    private function guardarCongelado(array $historial): string
    {
        $ruta = $this->rutaCongelado((int) $historial['anio']);
        $carpeta = dirname($ruta);
        if (!is_dir($carpeta) && !mkdir($carpeta, 0755, true) && !is_dir($carpeta)) {
            throw new RuntimeException('No se pudo crear la carpeta de ciclos congelados.');
        }
        $historial['congelado_en'] = date('Y-m-d H:i:s');
        $json = json_encode($historial, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        // Se escribe primero en un archivo temporal y luego se renombra,
        // para que nunca quede un archivo a medio escribir.
        $temporal = $ruta . '.tmp';
        if ($json === false || file_put_contents($temporal, $json, LOCK_EX) === false || !rename($temporal, $ruta)) {
            @unlink($temporal);
            throw new RuntimeException('No se pudo guardar la copia congelada del año.');
        }
        return $ruta;
    }

    /** Lee la copia congelada; devuelve null si no existe o está dañada. */
    private function leerCongelado(int $anio): ?array
    {
        $ruta = $this->rutaCongelado($anio);
        if (!is_file($ruta)) {
            return null;
        }
        $datos = json_decode((string) file_get_contents($ruta), true);
        if (!is_array($datos) || !isset($datos['anio'], $datos['resumen'], $datos['jugadores']) || (int) $datos['anio'] !== $anio) {
            error_log('Ciclo congelado dañado: ' . $anio);
            return null;
        }
        $datos['estado'] = 'cerrado';
        return $datos;
    }

    /** Un año solo se puede cerrar desde el 1 de diciembre de ese año. */
    public function puedeCerrar(int $anio): bool
    {
        return date('Y-m-d') >= sprintf('%04d-12-01', $anio);
    }

    public function generacionAutomatica(): bool
    {
        $fila = $this->queryOne('SELECT generacion_automatica FROM configuracion_ciclos ORDER BY id_configuracion LIMIT 1');
        return (int) ($fila['generacion_automatica'] ?? 0) === 1;
    }

    public function guardarGeneracionAutomatica(bool $activa, ?int $idUsuario): void
    {
        $fila = $this->queryOne('SELECT id_configuracion FROM configuracion_ciclos ORDER BY id_configuracion LIMIT 1');
        if ($fila) {
            $this->execute(
                'UPDATE configuracion_ciclos SET generacion_automatica = ?, id_usuario_actualizacion = ? WHERE id_configuracion = ?',
                [$activa ? 1 : 0, $idUsuario, (int) $fila['id_configuracion']]
            );
        } else {
            $this->execute(
                'INSERT INTO configuracion_ciclos (generacion_automatica, id_usuario_actualizacion) VALUES (?, ?)',
                [$activa ? 1 : 0, $idUsuario]
            );
        }
    }

    /**
     * Cierre automático: si está activado y el ciclo activo es de un año
     * que ya terminó (pasó el 1 de enero), se cierra solo.
     * Devuelve los años que se cerraron.
     */
    public function cierreAutomatico(): array
    {
        $cerrados = [];
        $anioActual = (int) date('Y');
        // Límite de seguridad para no entrar en un ciclo largo.
        for ($i = 0; $i < 5; $i++) {
            $activo = $this->anioActivo();
            if ($activo >= $anioActual) {
                break;
            }
            $this->cerrar($activo);
            $cerrados[] = $activo;
        }
        return $cerrados;
    }
}
