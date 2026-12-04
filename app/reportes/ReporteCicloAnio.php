<?php
declare(strict_types=1);

/** ReporteCicloAnio
 * Implementa ReporteDatos para el reporte anual de Cierre de año:
 * jugadores del ciclo elegido (mismos datos del historial del año). */
class ReporteCicloAnio implements ReporteDatos
{
    private array $historial;

    public function __construct(array $historial)
    {
        $this->historial = $historial;
    }

    public function getTitulo(): string
    {
        $resumen = $this->historial['resumen'];
        return 'Historial del ciclo ' . $this->historial['anio']
            . ' - Recaudado $' . number_format((float) $resumen['recaudado'], 0, ',', '.')
            . ' - ' . (int) $resumen['activos'] . ' activos';
    }

    public function getColumnas(): array
    {
        return ['Apellidos', 'Nombres', 'Categoría', 'Instructor', 'Estado'];
    }

    public function getFilas(): array
    {
        $filas = [];
        foreach ($this->historial['jugadores'] as $j) {
            $filas[] = [
                $j['apellidos'],
                $j['nombres'],
                $j['categoria'],
                $j['instructor'] !== '' ? $j['instructor'] : 'Sin instructor',
                ucfirst($j['estado']),
            ];
        }
        return $filas;
    }
}
