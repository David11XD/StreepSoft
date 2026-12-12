<?php
declare(strict_types=1);
final class FormatoNumerico
{
    public static function monetaria(string $columna): bool
    {
        return in_array($columna, ['Valor de la deuda', 'Valor total', 'Valor pagado', 'Saldo pendiente'], true);
    }
    public static function celda(string $columna, $valor): string
    {
        if (!is_scalar($valor)) return '';
        if (self::monetaria($columna) && is_numeric($valor)) {
            return number_format((float) $valor, 0, ',', '.') . ' COP';
        }
        if (in_array($columna, ['Edad', 'Cantidad', 'Total de jugadores'], true) && is_numeric($valor)) {
            return number_format((float) $valor, 0, ',', '.');
        }
        return (string) $valor;
    }
}
 