<?php
$anioActivo = (int) $anioActivo;
$anioAnterior = $anioActivo - 1;
$anioProximo = $anioActivo + 1;
$dineroCorto = static function (float $valor): string {
    return '$' . number_format($valor, 0, ',', '.');
};
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/streepsoft/public/css/cierreAnio/cierreAnio.css?v=20261214-8">
    <link rel="stylesheet" href="https://cdn-uicons.flaticon.com/2.6.0/uicons-regular-rounded/css/uicons-regular-rounded.css">
    <link rel="shortcut icon" href="/streepsoft/public/assets/img/logofavi.ico" type="image/x-icon">
    <title>Cierre y Apertura de Año | Streepsoft</title>
</head>

<body>

    <div id="nav-card"></div>

    <div class="main-content">
        <div class="cierre-anio-container">

            <h1>Cierre y Apertura de Año</h1>
            <p class="modulo-descripcion">
                <i class="fi fi-rr-info"></i>
                Aquí solo se cierran y migran jugadores. Las deudas y los pagos se manejan en el módulo Pagos.
            </p>

            <?php if ($mensajeCierre !== null): ?>
                <div class="aviso-exito" role="status">
                    <i class="fi fi-rr-check"></i> <?= htmlspecialchars($mensajeCierre) ?>
                </div>
            <?php endif; ?>

            <h2 class="seccion-subtitulo">Ciclos por año</h2>

            <div class="ciclos-anio-scroll">

                <!-- Tarjeta: año pasado (sin datos si no hay cierre registrado) -->
                <div class="tarjeta-ciclo">
                    <span class="badge-ciclo badge-cerrado"><?= $cicloAnterior ? 'Cerrado' : 'Sin datos' ?></span>
                    <h3 class="tarjeta-ciclo-anio"><?= $anioAnterior ?></h3>
                    <div class="tarjeta-ciclo-dato">
                        <span>Alumnos activos</span>
                        <strong><?= $cicloAnterior ? number_format((int) $cicloAnterior['alumnos_migrados'], 0, ',', '.') : '–' ?></strong>
                    </div>
                    <div class="tarjeta-ciclo-dato">
                        <span>Recaudado</span>
                        <strong><?= $cicloAnterior ? $dineroCorto((float) $cicloAnterior['total_recaudado']) : '–' ?></strong>
                    </div>
                    <div class="tarjeta-ciclo-dato">
                        <span>Cerrado el</span>
                        <strong><?= $cicloAnterior && $cicloAnterior['fecha_cierre'] ? htmlspecialchars((string) $cicloAnterior['fecha_cierre']) : '–' ?></strong>
                    </div>
                    <a href="#" class="tarjeta-ciclo-link" data-anio="<?= $anioAnterior ?>">
                        Ver historial completo <i class="fi fi-rr-angle-small-right"></i>
                    </a>
                </div>

                <!-- Tarjeta: año activo -->
                <div class="tarjeta-ciclo tarjeta-ciclo-activa">
                    <span class="badge-ciclo badge-activo">Ciclo activo</span>
                    <h3 class="tarjeta-ciclo-anio"><?= $anioActivo ?></h3>
                    <div class="tarjeta-ciclo-dato">
                        <span>Alumnos activos</span>
                        <strong><?= number_format((int) $activos, 0, ',', '.') ?></strong>
                    </div>
                    <div class="tarjeta-ciclo-dato">
                        <span>Recaudado</span>
                        <strong><?= $dineroCorto((float) $recaudadoActivo) ?></strong>
                    </div>
                    <a href="#" class="tarjeta-ciclo-link" data-anio="<?= $anioActivo ?>">
                        Ver detalles de año <i class="fi fi-rr-angle-small-right"></i>
                    </a>
                </div>

                <!-- Tarjeta: año próximo -->
                <div class="tarjeta-ciclo tarjeta-ciclo-proxima">
                    <span class="badge-ciclo badge-proximo">Próximo ciclo</span>
                    <h3 class="tarjeta-ciclo-anio"><?= $anioProximo ?></h3>
                    <div class="tarjeta-ciclo-dato">
                        <span>Se generará al cerrar <?= $anioActivo ?></span>
                        <strong>–</strong>
                    </div>
                    <div class="tarjeta-ciclo-dato">
                        <span>Alumnos que migrarán</span>
                        <strong>~<?= number_format((int) $activos, 0, ',', '.') ?> activos</strong>
                    </div>
                </div>

            </div>

            <!-- Panel de acción de cierre + toggle-->
            <div class="panel-accion">
                <div class="panel-accion-texto">
                    <h3>Cerrar el año <?= $anioActivo ?> y abrir el ciclo <?= $anioProximo ?></h3>
                    <p>Se guardará el registro de cada jugador al cierre de <?= $anioActivo ?> (categoría y estado)
                        y los jugadores con estado activo pasarán al ciclo <?= $anioProximo ?>. Los jugadores
                        inactivos no pasan al nuevo ciclo. Este proceso no crea ni modifica deudas
                        ni pagos. El historial de <?= $anioActivo ?> permanecerá intacto y consultable.</p>
                </div>
                <div class="accion-cierre">
                    <button type="button" class="btn-dorado" id="btn-iniciar-cierre"<?= $puedeCerrar ? '' : ' disabled' ?>>
                        <i class="fi fi-rr-lock"></i> Iniciar cierre de año
                    </button>
                    <?php if (!$puedeCerrar): ?>
                        <small class="aviso-cierre-fecha">Podrás cerrar <?= $anioActivo ?> a partir del 1 de diciembre de <?= $anioActivo ?>.</small>
                    <?php endif; ?>
                </div>
            </div>

            <div class="panel-accion panel-toggle">
                <div class="panel-accion-texto">
                    <h3>Cierre obligatorio al iniciar el año</h3>
                    <p>El cierre manual está disponible desde el 1 de diciembre. Desde el 1 de enero el cierre pendiente es obligatorio, independientemente de la configuración anterior. La tarea programada o el acceso a Deudas o Cierre de año ejecutará la transición.</p>
                </div>
                <div class="toggle-wrapper" hidden>
                    <span class="toggle-estado" id="toggle-estado-texto"><?= $generacionAutomatica ? 'Activado' : 'Desactivado' ?></span>
                    <label class="toggle-switch">
                        <input type="checkbox" id="toggle-generacion-auto" aria-label="Generación automática al iniciar el año"<?= $generacionAutomatica ? ' checked' : '' ?>>
                        <span class="toggle-slider"></span>
                    </label>
                </div>
            </div>

            <!-- Consultar o descargar historial de un ciclo -->

            <div class="panel-accion panel-historial">
                <div class="panel-historial-header">
                    <h3>Consultar historial de un ciclo</h3>
                </div>

                <div class="panel-historial-controles">
                    <select class="select-anio" id="select-anio-historial" aria-label="Año a consultar">
                        <?php foreach ($aniosConsulta as $i => $anioOpcion): ?>
                            <option value="<?= (int) $anioOpcion ?>"<?= $i === 0 ? ' selected' : '' ?>><?= (int) $anioOpcion ?><?= $anioOpcion === $anioActivo ? ' (en curso)' : '' ?></option>
                        <?php endforeach; ?>
                    </select>

                    <button type="button" class="btn-contorno" id="btn-ver-pagos-anio">
                        <i class="fi fi-rr-search"></i> Ver alumnos de ese año
                    </button>

                    <button type="button" class="btn-contorno" id="btn-descargar-reporte">
                        <i class="fi fi-rr-download"></i> Descargar reporte anual
                    </button>
                </div>
            </div>

        </div>
    </div>

    <!-- Modal de confirmación de cierre de año -->

    <div class="modal-overlay oculto" id="modalCierreAnio">
        <div class="modal-box modal-wizard">

            <div class="modal-header">
                <h2>Cerrar <?= $anioActivo ?> y abrir <?= $anioProximo ?></h2>
                <button type="button" class="modal-cerrar" data-cerrar-modal="modalCierreAnio" aria-label="Cerrar">&times;</button>
            </div>

            <div class="wizard-pasos" id="wizardIndicadorCierre">
                <div class="wizard-paso-indicador activo" data-paso-indicador="1">
                    <span class="wizard-paso-numero">1</span>
                </div>
                <div class="wizard-linea"></div>
                <div class="wizard-paso-indicador" data-paso-indicador="2">
                    <span class="wizard-paso-numero">2</span>
                </div>
            </div>

            <div class="modal-body">

                <!-- PASO 1: Resumen antes de cerrar -->
                <div class="wizard-paso-contenido" data-paso="1">
                    <h3 class="wizard-pregunta">Resumen antes de cerrar</h3>
                    <p class="wizard-subtexto">Revisa las cifras antes de continuar.</p>

                    <div class="resumen-confirmacion">
                        <div class="resumen-item">
                            <span class="resumen-etiqueta">Jugadores a migrar</span>
                            <strong><?= number_format((int) $activos, 0, ',', '.') ?></strong>
                        </div>
                        <div class="resumen-item">
                            <span class="resumen-etiqueta">Recaudado en <?= $anioActivo ?></span>
                            <strong><?= $dineroCorto((float) $recaudadoActivo) ?></strong>
                        </div>
                    </div>

                    <ul class="lista-checks">
                        <li><i class="fi fi-rr-check"></i> Los <?= number_format((int) $activos, 0, ',', '.') ?> jugadores activos pasarán al ciclo <?= $anioProximo ?>.</li>
                        <li><i class="fi fi-rr-check"></i> Los jugadores inactivos no quedarán vinculados al nuevo ciclo.</li>
                        <li><i class="fi fi-rr-check"></i> No se crean ni se modifican deudas ni pagos.</li>
                        <li><i class="fi fi-rr-check"></i> El historial de <?= $anioActivo ?> quedará disponible en solo lectura.</li>
                    </ul>
                </div>

                <!-- PASO 2: Confirmar cierre de año -->
                <div class="wizard-paso-contenido oculto" data-paso="2">
                    <h3 class="wizard-pregunta">Confirmar cierre de año</h3>
                    <p class="wizard-subtexto">Última revisión antes de ejecutar la acción.</p>

                    <div class="resumen-confirmacion">
                        <div class="resumen-item">
                            <span class="resumen-etiqueta">Año que se cierra</span>
                            <strong><?= $anioActivo ?></strong>
                        </div>
                        <div class="resumen-item">
                            <span class="resumen-etiqueta">Año que se abre</span>
                            <strong><?= $anioProximo ?></strong>
                        </div>
                        <div class="resumen-item">
                            <span class="resumen-etiqueta">Jugadores a migrar</span>
                            <strong><?= number_format((int) $activos, 0, ',', '.') ?></strong>
                        </div>
                    </div>

                    <label class="aviso-confirmacion aviso-info">
                        <input type="checkbox" id="checkConfirmarCierre">
                        <span>
                            Entiendo que esta acción abrirá el ciclo <?= $anioProximo ?> y cerrará <?= $anioActivo ?> en modo
                            solo lectura. El historial no se pierde, pero el cierre no se puede deshacer
                            desde esta pantalla.
                        </span>
                    </label>

                    <p class="mensaje-cierre oculto" id="mensajeCierre" role="alert"></p>
                </div>

            </div>

            <div class="modal-footer">
                <button type="button" class="btn-secundario" id="btnWizardCierreAtras">Cancelar</button>
                <button type="button" class="btn-primario" id="btnWizardCierreSiguiente">Continuar</button>
            </div>

        </div>
    </div>

    <!-- MODAL: Historial de un año (solo lectura) -->
    <div class="modal-overlay oculto" id="modalHistorialAnio">
        <div class="modal-box modal-historial-pagos">

            <div class="modal-header">
                <div class="modal-titulo-grupo">
                    <h2 id="historialAnioTitulo">Historial del año</h2>

                    <span class="badge-anio-estado badge-anio-cerrado oculto" id="badgeAnioCerrado">
                        <i class="fi fi-rr-lock"></i> Año cerrado · Solo lectura
                    </span>

                    <span class="badge-anio-estado badge-anio-activo oculto" id="badgeAnioActivo">
                        Ciclo activo
                    </span>
                </div>
                <button type="button" class="modal-cerrar" data-cerrar-modal="modalHistorialAnio" aria-label="Cerrar">&times;</button>
            </div>

            <div class="modal-body">

                <div class="resumen-confirmacion resumen-historial">
                    <div class="resumen-item">
                        <span class="resumen-etiqueta">Total recaudado</span>
                        <strong class="dato-recaudado" id="historialRecaudado">–</strong>
                    </div>
                    <div class="resumen-item">
                        <span class="resumen-etiqueta">Alumnos activos</span>
                        <strong id="historialActivos">–</strong>
                    </div>
                    <div class="resumen-item">
                        <span class="resumen-etiqueta">Jugadores al día</span>
                        <strong id="historialAlDia">–</strong>
                    </div>
                </div>

                <p id="historialFechaCierre"></p>
                <section class="historial-seccion-aldia">
                    <h3 class="historial-seccion-titulo"><i class="fi fi-rr-check-circle" aria-hidden="true"></i> Jugadores sin deuda exigible</h3>
                    <ul id="historialListaAlDia" aria-live="polite"></ul>
                </section>
                <h3 class="historial-seccion-titulo historial-titulo-tabla">Todos los jugadores que pasan al siguiente ciclo</h3>
                <div class="historial-filtros">
                    <div class="campo-busqueda">
                        <i class="fi fi-rr-search"></i>
                        <input type="text" id="buscarAlumnoHistorial" aria-label="Buscar alumno" placeholder="Buscar alumno">
                    </div>

                    <select id="filtroCategoriaHistorial" aria-label="Filtrar por categoría">
                        <option value="todo">Todas las categorías</option>
                    </select>

                    <select id="filtroEstadoHistorial" aria-label="Filtrar por estado">
                        <option value="todo">Todos los estados</option>
                        <option value="activo">Activo</option>
                        
                    </select>
                </div>

                <div class="table-responsive">
                    <table id="tablaHistorialPagosAnio">
                        <thead>
                            <tr>
                                <th class="col-avatar" aria-label="Iniciales"></th>
                                <th>Alumno</th>
                                <th>Categoría</th>
                                <th>Instructor</th>
                                <th>Estado</th><th>Saldo exigible</th><th>Anticipos</th>
                            </tr>
                        </thead>
                        <tbody id="historialCuerpo"></tbody>
                    </table>
                </div>

                <!-- Paginación (solo en "Ver alumnos de ese año"; mismo diseño de Jugadores) -->
                <div class="card-paginacion oculto" id="paginacionHistorial">
                    <div class="info-registros">
                        <p id="infoRegistrosHistorial" aria-live="polite">Mostrando 0 - 0 de 0 jugadores</p>
                    </div>
                    <div class="paginacion">
                        <div class="Pagina">
                            <button type="button" class="pagina-btn anterior" id="btnAnteriorHistorial">Anterior</button>
                            <div id="numerosPaginasHistorial"></div>
                            <button type="button" class="pagina-btn siguiente" id="btnSiguienteHistorial">Siguiente</button>
                        </div>
                    </div>
                    <div class="cantidad-registros">
                        <div class="registros">
                            <label for="cantidadRegistrosHistorial">Mostrar</label>
                            <select id="cantidadRegistrosHistorial">
                                <option value="5" selected>5</option>
                                <option value="10">10</option>
                                <option value="15">15</option>
                                <option value="20">20</option>
                            </select>
                            <span>registros</span>
                        </div>
                    </div>
                </div>

                <p class="nota-solo-lectura">
                    <i class="fi fi-rr-lock"></i>
                    <span id="historialNota">Esta vista es de solo consulta: aquí no se puede registrar un pago ni condonar una deuda.</span>
                </p>

            </div>

            <div class="modal-footer">
                <button type="button" class="btn-secundario" data-cerrar-modal="modalHistorialAnio">Cerrar</button>
            </div>

        </div>
    </div>

    <script>
        window.CIERRE_ANIO = {
            anioActivo: <?= $anioActivo ?>,
            csrf: <?= json_encode((string) $csrfToken) ?>
        };
    </script>
    <script src="/streepsoft/public/js/dashboard/dashboard.js"></script>
    <script type="module" src="/streepsoft/public/js/nav/export.js?v=20261204-1"></script>
    <script src="/streepsoft/public/js/cierreAnio/cierreAnio.js?v=20261214-8"></script>
</body>

</html>