<?php
declare(strict_types=1);
/** @var array $pago */
/** @var array $metodos */
/** @var string $csrfToken */

$esc = static fn($valor): string => htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
$nombreJugador = trim(($pago['nombres'] ?? '') . ' ' . ($pago['apellidos'] ?? ''));
$fechaLimite = !empty($pago['fecha_limite_pago']) ? date('Y-m-d', strtotime($pago['fecha_limite_pago'])) : '';
$fechaPago = !empty($pago['fecha_pago']) ? date('Y-m-d', strtotime($pago['fecha_pago'])) : '';
$descuentoActual = (float) ($pago['descuento_valor'] ?? 0);
$matriculaActual = (float) ($pago['matricula'] ?? 0);
$mensualidadActual = (float) ($pago['mensualidad'] ?? max(0, (float) ($pago['totalidad'] ?? 0) - $matriculaActual));
$totalActual = $matriculaActual + $mensualidadActual;
$valorCalculadoActual = (float) ($pago['valor_pagado'] ?? ($totalActual - $descuentoActual));
$errores = [
    'csrf' => 'La sesión de seguridad expiró. Recarga la página e inténtalo de nuevo.',
    'datos' => 'Revisa los importes, las fechas y el descuento. Hay algún valor inválido.',
    'metodo' => 'El método de pago seleccionado no es válido.',
    'guardar' => 'No se pudo actualizar el pago. Inténtalo nuevamente.',
];
?>
<link rel="stylesheet" href="/streepsoft/public/css/nuevo/historialPago.css">
<div class="card-pagos">
    <div class="card-text">
        <div class="text-pagos">
            <h2>Editar pago registrado</h2>
            <p><?= $esc($nombreJugador) ?><?= !empty($pago['categoria']) ? ' - ' . $esc($pago['categoria']) : '' ?></p>
            <p>Mensualidad de <?= $esc($pago['mes']) ?> de <?= (int) $pago['anio'] ?></p>
        </div>
    </div>

    <?php if (isset($_GET['error'])): ?>
        <p style="color:#e74c3c;font-weight:bold;padding:0 30px;">
            <?= $esc($errores[$_GET['error']] ?? 'Ocurrió un error al editar el pago.') ?>
        </p>
    <?php endif; ?>

    <form action="/streepsoft/jugadores/deudas/historial/actualizar/<?= (int) $pago['id_historial'] ?>"
          method="POST" id="formEditarHistorial">
        <input type="hidden" name="_token" value="<?= $esc($csrfToken ?? '') ?>">

        <div class="card-detalle-pago">
            <div class="card-seleccion">
                <div class="card-registros">
                    <div class="registro">
                        <p>Matrícula (COP)</p>
                        <div class="card-info">
                            <input class="input-pago" type="number" name="matricula" min="0" step="0.01" required value="<?= $esc(number_format((float) ($pago['matricula'] ?? 0), 2, '.', '')) ?>">
                        </div>
                    </div>
                    <div class="registro">
                        <p>Mensualidad (COP)</p>
                        <div class="card-info">
                            <input class="input-pago" type="number" id="mensualidadHistorial" name="mensualidad" min="0" step="0.01" required value="<?= $esc(number_format($mensualidadActual, 2, '.', '')) ?>">
                        </div>
                    </div>
                    <div class="registro">
                        <p>Valor calculado a guardar (COP)</p>
                        <div class="card-info">
                            <input class="input-pago" type="text" id="valorPagadoCalculadoHistorial" readonly value="<?= $esc(number_format($valorCalculadoActual, 0, ',', '.')) ?>">
                        </div>
                    </div>
                    <div class="registro">
                        <p>Fecha límite de pago</p>
                        <div class="card-info">
                            <input class="input-pago" type="date" name="fecha_limite_pago" required value="<?= $esc($fechaLimite) ?>">
                        </div>
                    </div>
                    <div class="registro">
                        <p>Fecha en que se pagó</p>
                        <div class="card-info">
                            <input class="input-pago" type="date" name="fecha_pago" required value="<?= $esc($fechaPago) ?>">
                        </div>
                    </div>
                    <div class="registro">
                        <p>Método de pago</p>
                        <div class="card-info select-tipo">
                            <select class="custom-select" name="id_metodo_pago">
                                <option value="">Sin método registrado</option>
                                <?php foreach ($metodos as $metodo): ?>
                                    <option value="<?= (int) $metodo['id_metodo_pago'] ?>"
                                        <?= (int) ($pago['id_metodo_pago'] ?? 0) === (int) $metodo['id_metodo_pago'] ? 'selected' : '' ?>>
                                        <?= $esc($metodo['tipo_metodo_pago']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="registro">
                        <p>Descuento aplicado (COP)</p>
                        <div class="card-info select-tipo">
                            <input class="input-pago" type="number" name="descuento_valor" min="0" step="0.01" required value="<?= $esc(number_format($descuentoActual, 2, '.', '')) ?>">
                        </div>
                    </div>
                    <div class="registro">
                        <p>Concepto</p>
                        <div class="card-info">
                            <input class="input-pago" type="text" name="concepto" maxlength="255" value="<?= $esc($pago['concepto'] ?? '') ?>" placeholder="Concepto del pago">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card-guardar">
            <div class="card-g-pago">
                <div class="btn-cancelar">
                    <button type="button" onclick="window.parent.postMessage('cerrarModalPago', window.location.origin)">Cancelar</button>
                </div>
                <div class="btn-aceptar">
                    <button type="submit">Guardar </button>
                </div>
            </div>
        </div>
    </form>
</div>

<?php if (isset($_GET['actualizado'])): ?>
<script>
    // Se ejecuta dentro del iframe después de que el controlador confirme la actualización.
    if (window.parent !== window) {
        window.parent.postMessage(
            { tipo: 'pago-historial-actualizado' },
            window.location.origin
        );
    }
</script>
<?php endif; ?>

<script>
(() => {
    const matricula = document.querySelector('input[name="matricula"]');
    const mensualidad = document.getElementById('mensualidadHistorial');
    const descuento = document.querySelector('input[name="descuento_valor"]');
    const valorCalculado = document.getElementById('valorPagadoCalculadoHistorial');

    if (!matricula || !mensualidad || !descuento || !valorCalculado) return;

    const formatoCOP = new Intl.NumberFormat('es-CO', {
        maximumFractionDigits: 2
    });

    const inicial = [Number(matricula.value), Number(mensualidad.value), Number(descuento.value)];
    const pagadoOriginal = <?= json_encode($valorCalculadoActual) ?>;
    const actualizarValor = () => {
        const valorMatricula = Math.max(0, Number(matricula.value) || 0);
        const valorMensualidad = Math.max(0, Number(mensualidad.value) || 0);
        const descuentoValor = Number(descuento.value);

        // Total bruto = matrícula + mensualidad.
        // Valor guardado = total bruto menos el descuento aplicado.
        const totalBruto = valorMatricula + valorMensualidad;
        descuento.max = totalBruto.toFixed(2);
        const sinCambio = valorMatricula === inicial[0] && valorMensualidad === inicial[1] && descuentoValor === inicial[2];
        const totalConDescuento = sinCambio ? pagadoOriginal : totalBruto - descuentoValor;

        valorCalculado.value = descuento.validity.valid ? formatoCOP.format(totalConDescuento) : "Descuento inválido";
    };

    matricula.addEventListener('input', actualizarValor);
    mensualidad.addEventListener('input', actualizarValor);
    descuento.addEventListener('input', actualizarValor);
    actualizarValor();
})();
</script>

<!-- RQNF022: pedir confirmación antes de guardar la corrección de un pago. -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
(() => {
    const formulario = document.getElementById('formEditarHistorial');
    if (!formulario || typeof Swal === 'undefined') return;

    const nombreJugador = <?= json_encode($nombreJugador, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const mes = <?= json_encode((string) ($pago['mes'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    const anio = <?= (int) ($pago['anio'] ?? 0) ?>;

    const esc = (txt) => {
        const d = document.createElement('div');
        d.appendChild(document.createTextNode(String(txt)));
        return d.innerHTML;
    };

    formulario.addEventListener('submit', (event) => {
        event.preventDefault();

        // Evitar confirmaciones duplicadas.
        if (formulario.dataset.confirmando === 'true') return;

        Swal.fire({
            icon: 'question',
            title: '¿Guardar los cambios del pago?',
            html: `<p>¿Desea corregir el pago de <strong>${esc(mes)} de ${anio}</strong>
                   del jugador <strong>${esc(nombreJugador)}</strong>?</p>`,
            showCancelButton: true,
            confirmButtonText: 'Sí, guardar cambios',
            cancelButtonText: 'Cancelar',
            reverseButtons: true,
            background: '#242424',
            color: '#ffffff',
            confirmButtonColor: '#d6a000',
            cancelButtonColor: '#555555',
            focusCancel: true,
            allowOutsideClick: false
        }).then((resultado) => {
            if (resultado.isConfirmed) {
                formulario.dataset.confirmando = 'true';
                formulario.submit();
            }
        });
    });
})();
</script>
