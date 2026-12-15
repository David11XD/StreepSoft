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
        return ['Apellidos', 'Nombres', 'Categoría', 'Instructor', 'Estado', 'Saldo exigible (COP)', 'Anticipos siguiente año'];
    }

    public function getGrupos(): array
    {
        $filas = $this->getFilas();
        $activos = array_values(array_filter($this->historial['jugadores'], fn($j) => $j['estado'] === 'activo'));
        $alDia = [];
        foreach ($activos as $i => $j) if ($j['al_dia']) $alDia[] = $filas[$i];
        return [['titulo' => 'Jugadores sin deuda exigible', 'filas' => $alDia], ['titulo' => 'Todos los jugadores que pasan', 'filas' => $filas]];
    }

    public function getFilas(): array
    {
        $filas = [];
        foreach ($this->historial['jugadores'] as $j) {
            if ($j['estado'] !== 'activo') continue;
            $filas[] = [
                $j['apellidos'],
                $j['nombres'],
                $j['categoria'],
                $j['instructor'] !== '' ? $j['instructor'] : 'Sin instructor',
                ucfirst($j['estado']),
                isset($j['saldo']) ? number_format((float)$j['saldo'], 0, ',', '.') : 'No disponible',
                isset($j['anticipos']) ? (implode('; ', $j['anticipos']) ?: 'Ninguno') : 'No disponible',
            ];
        }
        return $filas;
    }
}
