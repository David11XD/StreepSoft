<?php
declare(strict_types=1);

/**
 * GeneradorDeudas
 *
 * Este generador funciona como respaldo del ciclo automático.
 * La operación normal ocurre en Deuda::registrarPago():
 * deuda activa -> historial -> nueva deuda.
 *
 * Si por alguna razón no existe la nueva deuda (por ejemplo, una
 * ejecución interrumpida fuera de la transacción), este servicio puede
 * reconstruir el siguiente ciclo a partir del último registro histórico.
 */
class GeneradorDeudas
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function generarDeudasProximoMes(): array
    {
        $resultado = [
            'generadas' => 0,
            'errores' => [],
            'mensaje' => '',
        ];

        try {
            $jugadores = $this->pdo->query(
                "SELECT id_jugadores
                 FROM jugadores
                 WHERE estado = 'activo'
                 ORDER BY id_jugadores"
            )->fetchAll(PDO::FETCH_ASSOC);

            $modelo = new Deuda($this->pdo);
            foreach ($jugadores as $jugador) {
                $idJugador = (int) $jugador['id_jugadores'];
                $this->pdo->beginTransaction();
                try {
                    $lock = $this->pdo->prepare('SELECT estado FROM jugadores WHERE id_jugadores = ? FOR UPDATE');
                    $lock->execute([$idJugador]);
                    $estado = $lock->fetchColumn();
                    if ($estado === 'activo' && $modelo->asegurarEnero($idJugador) > 0) {
                        $resultado['generadas']++;
                    }
                    $activa = $this->pdo->prepare('SELECT id_deudas FROM deudas WHERE id_jugadores = ? LIMIT 1');
                    $activa->execute([$idJugador]);
                    if ($estado === 'activo' && !$activa->fetchColumn()) {
                        $stmt = $this->pdo->prepare('SELECT * FROM historial_deuda WHERE id_jugadores = ? ORDER BY anio DESC, FIELD(mes, \'Enero\',\'Febrero\',\'Marzo\',\'Abril\',\'Mayo\',\'Junio\',\'Julio\',\'Agosto\',\'Septiembre\',\'Octubre\',\'Noviembre\',\'Diciembre\') DESC, id_historial DESC LIMIT 1');
                        $stmt->execute([$idJugador]);
                        $ultimo = $stmt->fetch(PDO::FETCH_ASSOC);
                        if ($ultimo && $modelo->crearSiguienteDeuda($ultimo) > 0) {
                            $resultado['generadas']++;
                        }
                    }
                    $this->pdo->commit();
                } catch (Throwable $e) {
                    if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                    error_log('GeneradorDeudas: ' . $e->getMessage());
                    $resultado['errores'][] = "Jugador {$idJugador}: " . $e->getMessage();
                }
            }
        } catch (Throwable $e) {
            error_log('GeneradorDeudas::generarDeudasProximoMes - ' . $e->getMessage());
            $resultado['errores'][] = $e->getMessage();
        }

        $resultado['mensaje'] =
            "Se generaron {$resultado['generadas']} deudas de respaldo.";

        return $resultado;
    }

    /**
     * Cambia a mora únicamente después del día de gracia configurado.
     */
    public function actualizarMoras(): array
    {
        $resultado = [
            'actualizadas' => 0,
            'errores' => [],
        ];

        try {
            $diasGracia = (new Configuracion($this->pdo))->obtenerDiasGracia();

            $sql = "
                UPDATE deudas
                SET pago = 'mora'
                WHERE pago = 'pendiente'
                  AND DATEDIFF(CURDATE(), fecha_limite_pago) > :dias_gracia
            ";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':dias_gracia' => $diasGracia]);
            $resultado['actualizadas'] = $stmt->rowCount();
        } catch (Throwable $e) {
            error_log('GeneradorDeudas::actualizarMoras - ' . $e->getMessage());
            $resultado['errores'][] = $e->getMessage();
        }

        return $resultado;
    }
}
?>
 