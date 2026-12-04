<?php
declare(strict_types=1);

/** ExportadorAgrupado
 * Un formato (PDF, Word, Excel) que sabe dibujar un reporte por secciones:
 * un título por grupo y su tabla debajo. */
interface ExportadorAgrupado
{
    /** $grupos = [['titulo' => 'Sub-15', 'filas' => [[...], ...]], ...]
     *  Envía el archivo al navegador como descarga, igual que exportar(). */
    public function exportarAgrupado(string $titulo, array $columnas, array $grupos): void;
}
