<?php
declare(strict_types=1);

require_once __DIR__ . '/ExportadorAgrupado.php';
require_once __DIR__ . '/FormatoNumerico.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

class ExcelExportador implements FormatoExportador, ExportadorAgrupado
{
    /** Reporte por secciones (ej. Uniformes) en una sola hoja: por cada grupo
     *  una franja con su nombre, los encabezados y sus filas. */
    public function exportarAgrupado(string $titulo, array $columnas, array $grupos): void
    {
        $totalColumnas = count($columnas);
        if ($totalColumnas === 0) {
            throw new RuntimeException('El reporte no tiene columnas para exportar.');
        }

        $spreadsheet = new Spreadsheet();
        $hoja = $spreadsheet->getActiveSheet();
        $hoja->setTitle($this->tituloValido($titulo));
        $ultimaColumna = Coordinate::stringFromColumnIndex($totalColumnas);

        // 1. Encabezado institucional y título (igual que los demás reportes)
        $hoja->mergeCells("A1:{$ultimaColumna}2");
        $hoja->setCellValue('A1', 'COP COLOMBIA INTERNATIONAL');
        $hoja->getRowDimension(1)->setRowHeight(30);
        $hoja->getRowDimension(2)->setRowHeight(20);
        $hoja->getStyle("A1:{$ultimaColumna}2")->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '000000']],
            'font' => ['name' => 'Arial', 'bold' => true, 'size' => 18, 'color' => ['rgb' => 'FFD700']],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center'],
        ]);

        $hoja->mergeCells("A3:{$ultimaColumna}3");
        $hoja->setCellValue('A3', $titulo);
        $hoja->getRowDimension(3)->setRowHeight(25);
        $hoja->getStyle("A3:{$ultimaColumna}3")->applyFromArray([
            'font' => ['name' => 'Arial', 'bold' => true, 'size' => 13, 'color' => ['rgb' => '222222']],
            'alignment' => ['horizontal' => 'left', 'vertical' => 'center'],
        ]);

        $filaActual = 5;
        if ($grupos === []) {
            $hoja->setCellValue("A{$filaActual}", 'No hay registros para mostrar.');
        }

        foreach ($grupos as $grupo) {
            // 2. Franja con el nombre del grupo (ej. "Sub-15 · 2 jugadores")
            $cantidad = count($grupo['filas']);
            $hoja->mergeCells("A{$filaActual}:{$ultimaColumna}{$filaActual}");
            $hoja->setCellValue("A{$filaActual}", $grupo['titulo'] . ' · ' . $cantidad
                . ($cantidad === 1 ? ' jugador' : ' jugadores'));
            $hoja->getRowDimension($filaActual)->setRowHeight(24);
            $hoja->getStyle("A{$filaActual}:{$ultimaColumna}{$filaActual}")->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FAF6E8']],
                'font' => ['name' => 'Arial', 'bold' => true, 'size' => 12, 'color' => ['rgb' => '000000']],
                'alignment' => ['vertical' => 'center'],
                'borders' => ['left' => ['borderStyle' => Border::BORDER_THICK, 'color' => ['rgb' => 'D4AF37']]],
            ]);
            $filaActual++;

            // 3. Encabezados de columnas del grupo
            foreach ($columnas as $indice => $nombre) {
                $hoja->setCellValue(Coordinate::stringFromColumnIndex($indice + 1) . $filaActual, $nombre);
            }
            $hoja->getStyle("A{$filaActual}:{$ultimaColumna}{$filaActual}")->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '292929']],
                'font' => ['name' => 'Arial', 'bold' => true, 'color' => ['rgb' => 'FFD700'], 'size' => 10],
                'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrapText' => true],
            ]);
            $hoja->getRowDimension($filaActual)->setRowHeight(22);
            $filaActual++;

            // 4. Filas del grupo, con color alterno
            $primeraFila = $filaActual;
            foreach ($grupo['filas'] as $n => $fila) {
                foreach ($columnas as $indice => $nombre) {
                    $hoja->setCellValueExplicit(
                        Coordinate::stringFromColumnIndex($indice + 1) . $filaActual,
                        (string) ($fila[$indice] ?? ''),
                        \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
                    );
                }
                $hoja->getStyle("A{$filaActual}:{$ultimaColumna}{$filaActual}")
                    ->getFill()->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB($n % 2 === 0 ? 'FFFFFF' : 'F1F3F5');
                $hoja->getRowDimension($filaActual)->setRowHeight(22);
                $filaActual++;
            }
            if ($filaActual > $primeraFila) {
                $ultimaFila = $filaActual - 1;
                $hoja->getStyle("A{$primeraFila}:{$ultimaColumna}{$ultimaFila}")->applyFromArray([
                    'font' => ['name' => 'Arial', 'size' => 10, 'color' => ['rgb' => '222222']],
                    'borders' => ['horizontal' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['rgb' => 'D9DEE3']],
                                  'bottom' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['rgb' => 'D9DEE3']]],
                    'alignment' => ['vertical' => 'center'],
                ]);
                // Número y tallas centrados; el nombre del jugador queda a la izquierda
                if ($totalColumnas > 1) {
                    $hoja->getStyle("B{$primeraFila}:{$ultimaColumna}{$ultimaFila}")
                        ->getAlignment()->setHorizontal('center');
                }
            }
            $filaActual++; // una fila vacía entre categorías
        }

        // 5. Ajustes de lectura e impresión
        for ($i = 1; $i <= $totalColumnas; $i++) {
            $hoja->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth($i === 1 ? 34 : 20);
        }
        $hoja->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT);
        $hoja->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
        $hoja->getPageSetup()->setFitToWidth(1);
        $hoja->getPageSetup()->setFitToHeight(0);
        $hoja->getPageSetup()->setFitToPage(true);

        // 6. Descargar el archivo
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $this->nombreArchivo($titulo) . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->setPreCalculateFormulas(false);
        $writer->save('php://output');
        $spreadsheet->disconnectWorksheets();
        exit;
    }

    public function exportar(
        string $titulo,
        array $columnas,
        array $filas
    ): void {
        $spreadsheet = new Spreadsheet();
        $hoja = $spreadsheet->getActiveSheet();

        $hoja->setTitle($this->tituloValido($titulo));

        $totalColumnas = count($columnas);

        if ($totalColumnas === 0) {
            throw new RuntimeException(
                'El reporte no tiene columnas para exportar.'
            );
        }

        $ultimaColumna = Coordinate::stringFromColumnIndex(
            $totalColumnas
        );

        // 1. Encabezado institucional
        $hoja->mergeCells("A1:{$ultimaColumna}2");
        $hoja->setCellValue(
            'A1',
            'COP COLOMBIA INTERNATIONAL'
        );

        $hoja->getRowDimension(1)->setRowHeight(30);
        $hoja->getRowDimension(2)->setRowHeight(20);

        $hoja->getStyle("A1:{$ultimaColumna}2")->applyFromArray([
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '000000'],
            ],
            'font' => [
                'name' => 'Arial',
                'bold' => true,
                'size' => 18,
                'color' => ['rgb' => 'FFD700'],
            ],
            'alignment' => [
                'horizontal' => 'center',
                'vertical' => 'center',
            ],
        ]);

        // 2. Título del reporte
        $hoja->mergeCells("A3:{$ultimaColumna}3");
        $hoja->setCellValue('A3', $titulo);
        $hoja->getRowDimension(3)->setRowHeight(25);

        $hoja->getStyle("A3:{$ultimaColumna}3")->applyFromArray([
            'font' => [
                'name' => 'Arial',
                'bold' => true,
                'size' => 13,
                'color' => ['rgb' => '222222'],
            ],
            'alignment' => [
                'horizontal' => 'left',
                'vertical' => 'center',
            ],
        ]);

        // 3. Encabezados de las columnas
        $filaEncabezado = 5;
        $hoja->getRowDimension(4)->setRowHeight(8);

        foreach ($columnas as $indice => $nombre) {
            $letra = Coordinate::stringFromColumnIndex(
                $indice + 1
            );

            $hoja->setCellValue(
                $letra . $filaEncabezado,
                $nombre
            );
        }

        $hoja->getStyle(
            "A{$filaEncabezado}:{$ultimaColumna}{$filaEncabezado}"
        )->applyFromArray([
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '292929'],
            ],
            'font' => [
                'name' => 'Arial',
                'bold' => true,
                'color' => ['rgb' => 'FFD700'],
                'size' => 10,
            ],
            'alignment' => [
                'horizontal' => 'center',
                'vertical' => 'center',
                'wrapText' => true,
            ],
            'borders' => [
                'bottom' => [
                    'borderStyle' => Border::BORDER_MEDIUM,
                    'color' => ['rgb' => 'FFD700'],
                ],
            ],
        ]);

        $hoja->getRowDimension($filaEncabezado)->setRowHeight(32);

        // 4. Datos y filas alternadas
        $filaActual = $filaEncabezado + 1;

        foreach ($filas as $fila) {
            foreach ($columnas as $indice => $nombre) {
                $letra = Coordinate::stringFromColumnIndex(
                    $indice + 1
                );

                $valor = array_key_exists($indice, $fila)
                    ? $fila[$indice]
                    : '';

                $celda = $letra . $filaActual;
                if (FormatoNumerico::monetaria((string) $nombre) && is_numeric($valor)) {
                    $hoja->setCellValue($celda, (float) $valor);
                    $hoja->getStyle($celda)->getNumberFormat()->setFormatCode('#,##0" COP"');
                } elseif ($nombre === 'Documentos') {
                    $hoja->setCellValueExplicit($celda, (string) $valor, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                } else {
                    $hoja->setCellValue($celda, $valor);
                }
            }

            // Por fila solo el color alterno (gris en las impares); el resto del estilo
            // se aplica una sola vez a toda la tabla, abajo (RQNF027: más rápido con muchos datos).
            if ($filaActual % 2 !== 0) {
                $hoja->getStyle("A{$filaActual}:{$ultimaColumna}{$filaActual}")
                    ->getFill()->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('F1F3F5');
            }

            $hoja->getRowDimension($filaActual)->setRowHeight(22);
            $filaActual++;
        }

        if ($filaActual > $filaEncabezado + 1) {
            $ultimaFila = $filaActual - 1;
            $primeraFila = $filaEncabezado + 1;
            // Mismo estilo que antes tenía cada fila: fondo blanco (las grises ya lo tienen),
            // Arial 10, línea fina inferior en cada fila y centrado vertical.
            for ($f = $primeraFila; $f <= $ultimaFila; $f += 2) {
                if ($f % 2 === 0) {
                    $hoja->getStyle("A{$f}:{$ultimaColumna}{$f}")
                        ->getFill()->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setRGB('FFFFFF');
                }
            }
            $hoja->getStyle("A{$primeraFila}:{$ultimaColumna}{$ultimaFila}")->applyFromArray([
                'font' => [
                    'name' => 'Arial',
                    'size' => 10,
                    'color' => ['rgb' => '222222'],
                ],
                'borders' => [
                    'horizontal' => [
                        'borderStyle' => Border::BORDER_HAIR,
                        'color' => ['rgb' => 'D9DEE3'],
                    ],
                    'bottom' => [
                        'borderStyle' => Border::BORDER_HAIR,
                        'color' => ['rgb' => 'D9DEE3'],
                    ],
                ],
                'alignment' => [
                    'vertical' => 'center',
                ],
            ]);
        }

        // 5. Ajustes de lectura
        for ($i = 1; $i <= $totalColumnas; $i++) {
            $letra = Coordinate::stringFromColumnIndex($i);
            $hoja->getColumnDimension($letra)->setAutoSize(true);
        }

        $hoja->freezePane('A6');

        if ($filaActual > $filaEncabezado + 1) {
            $hoja->setAutoFilter(
                "A{$filaEncabezado}:{$ultimaColumna}" .
                ($filaActual - 1)
            );
        }

        // 6. Configuración de impresión
        $hoja->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);

        $hoja->getPageSetup()
            ->setFitToWidth(1);

        $hoja->getPageSetup()
            ->setFitToHeight(0);

        $hoja->getPageSetup()
            ->setPaperSize(PageSetup::PAPERSIZE_A4);

        $hoja->getPageSetup()->setFitToPage(true);

        $hoja->getPageMargins()->setTop(0.4);
        $hoja->getPageMargins()->setBottom(0.4);
        $hoja->getPageMargins()->setLeft(0.25);
        $hoja->getPageMargins()->setRight(0.25);

        // 7. Descargar el archivo
        $nombreArchivo = $this->nombreArchivo($titulo);

        header(
            'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
        header(
            'Content-Disposition: attachment; filename="' .
            $nombreArchivo . '"'
        );
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        // El reporte no tiene fórmulas: no hace falta recalcularlas al guardar (RQNF027).
        $writer->setPreCalculateFormulas(false);
        $writer->save('php://output');

        $spreadsheet->disconnectWorksheets();
        exit;
    }

    private function tituloValido(string $titulo): string
    {
        $limpio = str_replace(
            [':', '/', '\\', '?', '*', '[', ']'],
            '-',
            $titulo
        );

        return substr($limpio ?: 'Reporte', 0, 31);
    }

    private function nombreArchivo(string $titulo): string
    {
        $slug = strtolower(str_replace(' ', '_', $titulo));
        $slug = preg_replace('/[^a-z0-9_]/', '', $slug);

        return ($slug ?: 'reporte') . '.xlsx';
    }
}
