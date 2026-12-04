<?php
declare(strict_types=1);

/** ReporteAgrupado
 * Un reporte que, además de la tabla normal, sabe partir sus filas en grupos
 * (por ejemplo, una sección por categoría). */
interface ReporteAgrupado extends ReporteDatos
{
    /** Lista de grupos en orden: [['titulo' => 'Sub-15', 'filas' => [[...], ...]], ...]
     *  Cada fila tiene los valores en el mismo orden que getColumnas(). */
    public function getGrupos(): array;
}
