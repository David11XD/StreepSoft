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

    /** Lo recaudado en un año = pagos guardados en historial_deuda de ese año. */
    public function recaudado(int $anio): float
    {
        $fila = $this->queryOne('SELECT COALESCE(SUM(valor_pagado), 0) AS total FROM historial_deuda WHERE anio = ?', [$anio]);
        return (float) ($fila['total'] ?? 0);
    }

    /**
     * Datos del historial de un año para el modal y el reporte.
     * - Año cerrado: se lee la copia congelada (storage/ciclos/AAAA.json);
     *   si no existe, la foto de historial_ciclo_jugadores con datos actuales.
     * - Año activo: se leen los datos actuales de jugadores.
     * - Año sin registro: se devuelve vacío.
     * "Al día" = jugador activo sin deudas en estado "mora" de ese año.
     */
    public function historial(int $anio, bool $usarCongelado = true): array
    {
        $ciclo = $this->obtener($anio);
        $estado = $ciclo['estado'] ?? 'sin_datos';

        // Año cerrado con copia congelada: se lee el archivo (no cambia nunca).
        if ($estado === 'cerrado' && $usarCongelado) {
            $congelado = $this->leerCongelado($anio);
            if ($congelado !== null) {
                return $congelado;
            }
        }

        if ($estado === 'cerrado') {
            $jugadores = $this->query(
                "SELECT j.id_jugadores, j.nombres, j.apellidos, c.nombre AS categoria,
                        i.nombres AS instructor_nombres, i.apellidos AS instructor_apellidos,
                        h.estado_cierre AS estado, (h.deuda_pendiente = 0) AS al_dia
                 FROM historial_ciclo_jugadores h
                 INNER JOIN jugadores j ON j.id_jugadores = h.id_jugadores
                 INNER JOIN categorias c ON c.id_categorias = h.id_categorias
                 LEFT JOIN instructor i ON i.id_instructor = j.id_instructor
                 WHERE h.id_ciclo = ?
                 ORDER BY h.id_historial",
                [(int) $ciclo['id_ciclo']]
            );
            $recaudado = (float) $ciclo['total_recaudado'];
        } elseif ($estado === 'activo') {
            $jugadores = $this->query(
                "SELECT j.id_jugadores, j.nombres, j.apellidos, c.nombre AS categoria,
                        i.nombres AS instructor_nombres, i.apellidos AS instructor_apellidos,
                        j.estado,
                        NOT EXISTS (SELECT 1 FROM deudas d
                                    WHERE d.id_jugadores = j.id_jugadores AND d.anio = ? AND d.pago = 'mora') AS al_dia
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

        $lista = [];
        $activos = 0;
        $alDia = 0;
        foreach ($jugadores as $j) {
            $esActivo = $j['estado'] === 'activo';
            if ($esActivo) {
                $activos++;
                if ((int) $j['al_dia'] === 1) {
                    $alDia++;
                }
            }
            $lista[] = [
                'nombres' => $j['nombres'],
                'apellidos' => $j['apellidos'],
                'categoria' => $j['categoria'],
                'instructor' => trim(($j['instructor_nombres'] ?? '') . ' ' . ($j['instructor_apellidos'] ?? '')),
                'estado' => $j['estado'],
                'al_dia' => $esActivo && (int) $j['al_dia'] === 1,
            ];
        }

        return [
            'anio' => $anio,
            'estado' => $estado,
            'resumen' => ['recaudado' => $recaudado, 'activos' => $activos, 'al_dia' => $alDia],
            'jugadores' => $lista,
        ];
    }

    /**
     * Cierra el año activo y abre el siguiente.
     * Guarda la foto de cada jugador (categoría, estado, total pagado y mora del año).
     * No toca deudas ni pagos.
     */
    public function cerrar(int $anio): array
    {
        $this->pdo->beginTransaction();
        try {
            $q = $this->pdo->prepare('SELECT * FROM ciclos_anio WHERE anio = ? FOR UPDATE');
            $q->execute([$anio]);
            $ciclo = $q->fetch(PDO::FETCH_ASSOC);
            if (!$ciclo || $ciclo['estado'] !== 'activo') {
                throw new RuntimeException('El año ' . $anio . ' no es el ciclo activo.');
            }
            $idCiclo = (int) $ciclo['id_ciclo'];

            $this->execute(
                "INSERT INTO historial_ciclo_jugadores
                    (id_ciclo, id_jugadores, id_categorias, estado_cierre, migro_siguiente_ciclo, total_pagado, deuda_pendiente)
                 SELECT ?, j.id_jugadores, j.id_categorias, j.estado,
                        (j.estado = 'activo'),
                        COALESCE((SELECT SUM(h.valor_pagado) FROM historial_deuda h
                                  WHERE h.id_jugadores = j.id_jugadores AND h.anio = ?), 0),
                        COALESCE((SELECT SUM(d.totalidad) FROM deudas d
                                  WHERE d.id_jugadores = j.id_jugadores AND d.anio = ? AND d.pago = 'mora'), 0)
                 FROM jugadores j",
                [$idCiclo, $anio, $anio]
            );

            $migrados = $this->totalActivos();
            $recaudado = $this->recaudado($anio);
            $this->execute(
                "UPDATE ciclos_anio SET estado = 'cerrado', fecha_cierre = CURDATE(),
                        alumnos_migrados = ?, total_recaudado = ?
                 WHERE id_ciclo = ?",
                [$migrados, $recaudado, $idCiclo]
            );
            $this->execute(
                "INSERT INTO ciclos_anio (anio, estado) VALUES (?, 'activo')
                 ON DUPLICATE KEY UPDATE estado = 'activo'",
                [$anio + 1]
            );

            // Copia congelada (solo lectura) de cómo quedó el año al cerrarlo.
            // Si no se puede guardar, el cierre se cancela completo.
            $archivoCreado = $this->guardarCongelado($this->historial($anio, false));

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
        if (!$this->generacionAutomatica()) {
            return $cerrados;
        }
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
