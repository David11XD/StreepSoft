
<?php
/**
 * Vista: registrar pago adelantado (anticipo de mensualidades).
 *
 * Variables que recibe del controlador:
 *   array       $jugadores  Jugadores activos: id_jugadores, nombres, apellidos.
 *   array       $metodos    Métodos de pago: id_metodo_pago, tipo_metodo_pago.
 *   array       $filas      Periodos cotizados: mes, anio, matricula, mensualidad, totalidad.
 *                           Vacío mientras no se haya consultado un jugador.
 *   int         $id         Jugador seleccionado (se compara con ===, debe ser int).
 *   int         $cantidad   Mensualidades seleccionadas, de 1 a 12 (se compara con ===, debe ser int).
 *   string|null $error      Mensaje de error al guardar el anticipo.
 *   string      $csrfToken  Token CSRF del formulario de guardado.
 *
 * Los id, name y class de los elementos los usan anticipo.js y nuevoPago.css:
 * no se deben renombrar.
 */

// ---------------------------------------------------------------------------
// Utilidades de presentación
// ---------------------------------------------------------------------------
$esc    = static fn($valor): string => htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
$moneda = static fn($valor): string => number_format((float) $valor, 2, ',', '.') . ' COP';

// ---------------------------------------------------------------------------
// Datos derivados (se calculan una vez, antes de pintar el HTML)
// ---------------------------------------------------------------------------
$hayPeriodos = !empty($filas);
$total       = array_sum(array_column($filas, 'totalidad'));

// Se avisa si el controlador mandó un error o si la URL trae ?error=...
$errorPorDefecto = 'No se guardó el pago. Comprueba la cotización y vuelve a intentar.';
$mensajeError    = ($error ?? null) ?: (isset($_GET['error']) ? $errorPorDefecto : '');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Pagos adelantados</title>
    <link rel="stylesheet" href="/streepsoft/public/css/nuevo/nuevoPago.css?v=20261213-f5">
</head>
<body>
<main class="anticipo-panel">

    <header>
        <a href="/streepsoft/jugadores/deudas">Volver a deudas</a>
        <h1>Registrar pago adelantado</h1>
        <p>Selecciona cuántas mensualidades deseas pagar, desde la primera pendiente. La matrícula anual se incluye cuando corresponde.</p>
        <p class="anticipo-aviso">Solo se pueden registrar anticipos para jugadores activos en estado pendiente o mora. Los jugadores vigentes no están habilitados. Las mensualidades pendientes incluidas en la cotización se liquidan con el pago. Los periodos ya pagados no se cobran nuevamente.</p>
    </header>

    <?php if (isset($_GET['ok'])): ?>
        <p role="status" class="anticipo-ok">Pago adelantado registrado correctamente.</p>
    <?php endif; ?>

    <?php if ($mensajeError !== ''): ?>
        <p role="alert" class="anticipo-error"><?= $esc($mensajeError) ?></p>
    <?php endif; ?>

    <?php /* 1) Consulta: elegir jugador y cuántas mensualidades adelantar */ ?>
    <form method="get" action="/streepsoft/deudas/anticipos" class="anticipo-card anticipo-grid">
        <label>Jugador pendiente o en mora
            <select name="jugador" required>
                <option value="">Selecciona un jugador</option>
                <?php foreach ($jugadores as $jugador): ?>
                    <?php $idJugador = (int) $jugador['id_jugadores']; ?>
                    <option value="<?= $idJugador ?>" <?= $id === $idJugador ? 'selected' : '' ?>><?= $esc($jugador['nombres'] . ' ' . $jugador['apellidos']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>Mensualidades
            <select name="meses">
                <?php for ($mes = 1; $mes <= 12; $mes++): ?>
                    <option value="<?= $mes ?>" <?= $cantidad === $mes ? 'selected' : '' ?>><?= $mes ?></option>
                <?php endfor; ?>
            </select>
        </label>

        <button type="submit" <?= empty($jugadores) ? 'disabled' : '' ?>>Consultar periodos</button>
        <?php if (empty($jugadores)): ?><p>No hay jugadores habilitados para anticipos.</p><?php endif; ?>
    </form>

    <?php if ($hayPeriodos): ?>

        <?php /* 2) Detalle: periodos que se pagarían por adelantado */ ?>
        <section class="anticipo-card">
            <h2>Detalle del anticipo</h2>

            <div class="anticipo-tabla" tabindex="0" role="region" aria-label="Detalle de periodos y valores">
                <table>
                    <thead>
                        <tr>
                            <th>Periodo</th>
                            <th>Matrícula</th>
                            <th>Mensualidad</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($filas as $fila): ?>
                            <tr>
                                <td><?= $esc($fila['mes'] . ' ' . $fila['anio']) ?></td>
                                <td><?= $moneda($fila['matricula']) ?></td>
                                <td><?= $moneda($fila['mensualidad']) ?></td>
                                <td><?= $moneda($fila['totalidad']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <p>Subtotal: <strong><?= $moneda($total) ?></strong></p>
        </section>

        <?php /* 3) Confirmación: método de pago, descuento y guardado */ ?>
        <?php
            // Huella de la cotización mostrada: el servidor la recalcula igual para detectar cambios.
            // No cambiar la expresión (sha256 de serialize($filas)) sin cambiar también el controlador.
            $firma = hash('sha256', serialize($filas));
            $fechaRecepcion = (new DateTimeImmutable('today', new DateTimeZone('America/Bogota')))->format('Y-m-d');
        ?>
        <form class="anticipo-card" method="post" action="/streepsoft/deudas/anticipos/guardar" id="formAnticipo">
            <input type="hidden" name="_token" value="<?= $esc($csrfToken) ?>">
            <input type="hidden" name="jugador" value="<?= (int) $id ?>">
            <input type="hidden" name="meses" value="<?= (int) $cantidad ?>">
            <input type="hidden" name="firma" value="<?= $firma ?>">

            <div class="anticipo-grid">
                <label>Método de pago
                    <select name="id_metodo_pago" required>
                        <option value="">Selecciona...</option>
                        <?php foreach ($metodos as $metodo): ?>
                            <option value="<?= (int) $metodo['id_metodo_pago'] ?>"><?= $esc($metodo['tipo_metodo_pago']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label>Descuento total (COP)
                    <input type="number"
                           name="descuento_valor"
                           id="descuentoAnticipo"
                           min="0"
                           max="<?= $esc($total) ?>"
                           step="0.01"
                           value="0"
                           required>
                </label>
            </div>

            <p>Fecha de recepción: <?= $esc($fechaRecepcion) ?></p>

            <p class="anticipo-total">Total a pagar:
                <strong id="totalAnticipo" data-total="<?= $esc($total) ?>"><?= $moneda($total) ?></strong>
            </p>

            <label class="anticipo-confirmar">
                <input type="checkbox" required> Confirmo que recibí el pago indicado.
            </label>

            <button type="submit">Guardar anticipo</button>
        </form>

    <?php endif; ?>

</main>
<script src="/streepsoft/public/js/nuevo/anticipo.js?v=2"></script>
</body>
</html>