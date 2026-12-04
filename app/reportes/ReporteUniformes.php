<?php
declare(strict_types=1);

/** ReporteUniformes
 * Jugadores activos separados por categoría, con su número de camisa,
 * talla de uniforme (camisa y pantaloneta) y talla de medias.
 * Si un dato no está registrado se muestra "Sin registrar". */
class ReporteUniformes implements ReporteAgrupado
{
    private const SIN_DATO = 'Sin registrar';

    private Jugador $jugadorModel;
    private ?array $grupos = null;

    public function __construct(Jugador $jugadorModel)
    {
        $this->jugadorModel = $jugadorModel;
    }

    public function getTitulo(): string
    {
        return 'Reporte de Uniformes ' . date('Y');
    }

    public function getColumnas(): array
    {
        return ['Jugador', 'Número de camisa', 'Talla uniforme', 'Talla medias'];
    }

    /** Todas las filas seguidas (sin separar por categoría). */
    public function getFilas(): array
    {
        $filas = [];
        foreach ($this->getGrupos() as $grupo) {
            array_push($filas, ...$grupo['filas']);
        }
        return $filas;
    }

    /** Una sección por categoría; solo salen las categorías que tienen jugadores activos. */
    public function getGrupos(): array
    {
        if ($this->grupos !== null) {
            return $this->grupos;
        }

        $grupos = [];
        foreach ($this->jugadorModel->obtenerUniformesActivos() as $j) {
            $categoria = $j['categoria'] ?? 'Sin categoría';
            $grupos[$categoria] ??= ['titulo' => $categoria, 'filas' => []];
            $grupos[$categoria]['filas'][] = [
                trim($j['nombres'] . ' ' . $j['apellidos']),
                $this->dato($j['numero_camisa']),
                $this->dato($j['talla_camisa']),
                $this->dato($j['talla_media']),
            ];
        }

        return $this->grupos = array_values($grupos);
    }

    private function dato(?string $valor): string
    {
        $valor = trim((string) $valor);
        return $valor !== '' ? $valor : self::SIN_DATO;
    }
}
