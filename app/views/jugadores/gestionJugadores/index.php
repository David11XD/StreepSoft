<?php
/** @var array $jugadores */
/** @var array $jugadoresVisibles */
/** @var int $diasGracia */
$diasGracia = max(0, min(30, (int)($diasGracia ?? 5))); 

$totalAlumnos = count($jugadores);
$totalActivos = 0;
$totalInactivos = 0;
$totalRetirados = 0;
$totalConDeuda = 0;
$totalVencePronto = 0;
$hoy = new DateTime();

foreach ($jugadores as $j){
    switch ($j['estado'] ?? '') {
        case 'Activo':
            $totalActivos++;
            break;
        case 'Retirado':
            $totalRetirados++;
            break;
        default:
            $totalInactivos++;
    }

    if (!empty($j['pago'])){
        $totalConDeuda++;
    }
}

$pct = fn($n) => $totalAlumnos > 0 ? round($n / $totalAlumnos * 100, 1) : 0;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/streepsoft/public/css/jugadores/tablejugadores.css?v=20261203-3">
    <link rel="shortcut icon" href="/streepsoft/public/assets/img/logofavi.ico" type="image/x-icon">
    <title>Jugadores</title>
</head>
<body>

    <div id="nav-card"></div>

    <div class="main-content">
        <div class="card-body">
            <div class="text-card">
                <h1>Registro | Jugadores </h1>
            </div>
            <?php if (isset($_GET['success'])): ?>
                <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                <script>
                    Swal.fire({
                        icon: 'success',
                        title: <?= json_encode([
                            'creado' => 'Jugador registrado exitosamente',
                        ][$_GET['success']] ?? 'Operación exitosa') ?>,
                        confirmButtonText: 'Aceptar',
                        confirmButtonColor: '#f5c400',
                        background: '#232323',
                        color: '#ffffff',
                        iconColor: '#2ecc71'
                    }).then(() => {
                        // Limpia el ?success=... de la URL para que no
                        // vuelva a salir el mensaje si recargas la página
                        window.history.replaceState({}, '', '/streepsoft/jugadores/gestion');
                    });
                </script>
            <?php endif; ?>

            <?php if (isset($_GET['error'])): ?>
                <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
                <script>
                    Swal.fire({
                        icon: 'error',
                        title: <?= json_encode([
                            'csrf' => 'Token de seguridad inválido, intenta de nuevo.',
                            'campos_vacios' => 'Faltan campos obligatorios por completar.',
                            'fecha_invalida' => 'La fecha ingresada no es válida.',
                            'creacion_fallida' => 'No se pudo registrar el jugador.',
                        ][$_GET['error']] ?? 'Ocurrió un error.') ?>,
                        confirmButtonText: 'Aceptar',
                        confirmButtonColor: '#f5c400',
                        background: '#232323',
                        color: '#ffffff',
                        iconColor: '#e74c3c'
                    }).then(() => {
                        window.history.replaceState({}, '', '/streepsoft/jugadores/gestion');
                    });
                </script>
            <?php endif; ?>

            <div class="card-ets">
                <div class="card-alumno">
                    <div class="icon-circle">
                        <div class="circle">
                            <div class="mingcute--user-add-fill"></div>
                        </div>
                    </div>
                    <div class="text-alumno">
                        <h2><?= number_format((int) $totalAlumnos, 0, ',', '.') ?></h2>
                        <h3>Total de Alumnos</h3>
                        <p>esta temporada</p>
                    </div>
                </div>

                <div class="card-alumno">
                    <div class="icon-circle">
                        <div class="circle-1">
                            <div class="boxicons--user-filled"></div>
                        </div>
                    </div>
                    <div class="text-alumno">
                        <h2><?= number_format((int) $totalActivos, 0, ',', '.') ?></h2>
                        <h3>Activos</h3>
                        <p><?= $pct($totalActivos) ?>% del total</p>
                    </div>
                </div>

                <div class="card-alumno">
                    <div class="icon-circle">
                        <div class="circle-2">
                            <div class="boxicons--user-filled-1"></div>
                        </div>
                    </div>
                    <div class="text-alumno">
                        <h2><?= number_format((int) $totalInactivos, 0, ',', '.') ?></h2>
                        <h3>Inactivos</h3>
                        <p><?= $pct($totalInactivos) ?>% del total</p>
                    </div>
                </div>
                
                <div class="card-alumno">
                    <div class="icon-circle">
                        <div class="circle">
                            <div class="si--money-fill"></div>
                        </div>
                    </div>
                    <div class="text-alumno">
                        <h2><?= number_format((int) $totalConDeuda, 0, ',', '.') ?></h2>
                        <h3>con deuda</h3>
                        <p><?= $pct($totalConDeuda) ?>% del total</p>
                    </div>
                </div>

                <div class="card-alumno">
                    <div class="icon-circle">
                        <div class="circle">
                            <div class="solar--calendar-broken "></div>
                        </div>
                    </div>
                    <div class="text-alumno">
                        <h2><?= number_format((int) $totalVencePronto, 0, ',', '.') ?></h2>
                        <h3>Vence pronto</h3>
                        <p>proximos 30 dias</p>
                    </div>
                </div>
            </div>

            <div class="card-otp">
                <div class="card-options">
                    <div class="card-one">
                        <div class="card-buscar">
                            <div class="buscar">
                                <button aria-label="Buscar">
                                    <div class="basil--search-solid"></div>
                                </button>
                                
                                <input type="text" 
                                id="buscarJugador" aria-label="Buscar alumno"
                                placeholder="Buscar alumno"
                                autocomplete="off">
                            </div>    
                        </div>

                        <div class="card-select">
                            <div class="select-tipo">
                                <label class="la--users"></label>
                                <select class="custom-select" id="filtroBeca" aria-label="Filtrar por beca">
                                    <option value="todo">Todas las becas</option>
                                    <option value="Beca completa">Beca completa</option>
                                    <option value="Media beca">Media beca</option>
                                    <option value="Sin beca">Sin beca</option>
                                </select>
                            </div>

                            <div class="select-tipo">
                                <span class="material-symbols--brightness-1"></span>
                                <select class="custom-select" id="filtroEstado" aria-label="Filtrar por estado">
                                    <option value="todo">Estado</option>
                                    <option value="Inactivo">Inactivo</option>
                                    <option value="Activo">Activo</option>
                                </select>
                            </div>

                            <div class="select-tipo">
                                <span class="tdesign--money-filled"></span>
                                <select class="custom-select" id="filtroPago" aria-label="Filtrar por estado de pago">
                                    <option value="todo">Estado de pago</option>
                                    <option value="vigente">Vigente</option>
                                    <option value="pendiente">Pendiente</option>
                                    <option value="mora">Mora</option>
                                </select>
                            </div>
                        </div>

                        <div class="card-filter">
                            <button class="btn-filtro" id="btnFiltro" aria-label="Ordenar">
                                <i class="tabler--filter-filled"></i>
                            </button>

                            <div class="menu-filtro" id="menuFiltro">

                                <div class="filtro-seccion">
                                    <span class="filtro-titulo">
                                        Ordenar
                                    </span>
                                    <button class="opcion-filtro" data-orden="az">
                                        A → Z
                                    </button>
                                    <button class="opcion-filtro" data-orden="za">
                                        Z → A
                                    </button>
                                </div>

                                <div class="filtro-seccion">
                                    <span class="filtro-titulo">
                                        Columnas
                                    </span>
                                    <label>
                                        <input type="checkbox" data-columna="0" checked>
                                        Foto
                                    </label>
                                    <label>
                                        <input type="checkbox" data-columna="1" checked>
                                        Apellidos
                                    </label>
                                    <label>
                                        <input type="checkbox" data-columna="2" checked>
                                        Nombres
                                    </label>
                                    <label>
                                        <input type="checkbox" data-columna="3" checked>
                                        Edad
                                    </label>
                                    <label>
                                        <input type="checkbox" data-columna="4" checked>
                                        Categoria
                                    </label>
                                    <label>
                                        <input type="checkbox" data-columna="5" checked>
                                        Acudientes
                                    </label>
                                    
                                    <label>
                                        <input type="checkbox" data-columna="6" checked>
                                        Instructor
                                    </label>
                                    <label>
                                        <input type="checkbox" data-columna="7" checked>
                                        Estado
                                    </label>
                                    <label>
                                        <input type="checkbox" data-columna="8" checked>
                                        fecha limite
                                    </label>
                                </div>
                            
                            </div>
                        </div>
                    </div>

                    <div class="card-two">
                        <div class="card-registrar">
                            <a href="#"  id="btnNuevoJugador"  class="registrar">
                                <span class="ic--round-plus"></span>
                                <h2>Nuevo Jugador</h2>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card-tb">
                <div class="card-tables">
                    <div class="table-responsive">
                        <table id="tablaJugadores">
                            <thead>
                                <tr>
                                    <th></th>
                                    <th>Apellidos</th>
                                    <th>Nombres</th>
                                    <th>Edad</th>
                                    <th>Categorias</th>
                                    <th>Acudientes</th>
                                    <th>Instructor</th>
                                    <th>Estado</th>
                                    <th>Fecha limite</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($jugadoresVisibles)): ?>
                                    <tr>
                                        <td colspan="10" style="text-align: center;">
                                            No hay jugadores activos o retirados para mostrar.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                                <?php foreach ($jugadoresVisibles as $jugador): ?>
                                <?php
                                    $becaFila = trim((string)($jugador['tipo_beca'] ?? 'Sin beca'));
                                    if ($becaFila === '') $becaFila = 'Sin beca';
                                    $fechaLimiteFila = $jugador['fecha_limite_pago'] ?? null;
                                    $pagoRegistradoFila = strtolower(trim((string)($jugador['pago'] ?? '')));
                                    $estadoPagoFiltro = 'vigente';
                                    if ($pagoRegistradoFila === 'pagado') {
                                        $estadoPagoFiltro = 'pagado';
                                    } elseif (!empty($fechaLimiteFila)) {
                                        try {
                                            $limiteFiltro = new DateTimeImmutable((string)$fechaLimiteFila);
                                            $hoyFiltro = new DateTimeImmutable('today');
                                            $diasVencidosFiltro = (int)$hoyFiltro->diff($limiteFiltro)->format('%r%a') * -1;
                                            if ($diasVencidosFiltro > $diasGracia) {
                                                $estadoPagoFiltro = 'mora';
                                            } elseif ($diasVencidosFiltro > 0) {
                                                $estadoPagoFiltro = 'pendiente';
                                            }
                                        } catch (Throwable $e) {
                                            $estadoPagoFiltro = $pagoRegistradoFila === 'mora' ? 'mora' : 'pendiente';
                                        }
                                    } else {
                                        $estadoPagoFiltro = $pagoRegistradoFila === 'mora' ? 'mora' : ($pagoRegistradoFila === 'pagado' ? 'pagado' : 'pendiente');
                                    }
                                    ?>
                                <tr data-beca="<?= htmlspecialchars($becaFila, ENT_QUOTES, 'UTF-8') ?>" data-estado="<?= htmlspecialchars(mb_strtolower(trim((string)($jugador['estado'] ?? ''))), ENT_QUOTES, 'UTF-8') ?>" data-pago="<?= htmlspecialchars($estadoPagoFiltro, ENT_QUOTES, 'UTF-8') ?>">
                                    <td>
                                        <div class="foto">
                                            <?php if (!empty($jugador['foto'])): ?>
                                                <img src="/streepsoft/public/Image/jugadores/<?= htmlspecialchars($jugador['foto'] ?? '') ?>" alt="Foto">
                                            <?php else: ?>
                                                <?php
                                                    // Usa las iniciales guardadas; si no hay, las calcula 
                                                    // A partir del primer nombre y primer apellido.
                                                    $iniciales = trim((string)($jugador['iniciales'] ?? ''));
                                                    if($iniciales === ''){
                                                        $iniciales = mb_strtoupper(
                                                            mb_substr((string)($jugador['nombres'] ?? ''), 0, 1) .
                                                            mb_substr((string)($jugador['apellidos'] ?? ''), 0, 1)
                                                        );
                                                    }
                                                    echo htmlspecialchars($iniciales);
                                                ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="table-text">
                                            <h3><?= htmlspecialchars($jugador['apellidos']) ?></h3>
                                            <p><?= htmlspecialchars(trim(($jugador['tipo_documento'] ?? '') . ' ' . ($jugador['documentos'] ?? ''))) ?></p>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="table-text">
                                            <h2><?= htmlspecialchars($jugador['nombres'])  ?></h2>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="table-text">
                                            <h3><?= htmlspecialchars($jugador['edad']) ?></h3>
                                            <p><?= htmlspecialchars($jugador['fecha_nacimiento']) ?></p>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="table-text">
                                            <h2><?= htmlspecialchars($jugador['categoria']) ?></h2>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="table-text">
                                            <h3><?= htmlspecialchars($jugador['responsable_nombre']) ?></h3>
                                            <p><?= htmlspecialchars($jugador['numero_acudiente']) ?></p>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="table-text">
                                            <h2><?= htmlspecialchars($jugador['instructor']) ?></h2>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="estado">
                                            <?php
                                                $claseCirculo = [
                                                    'Activo'   => 'ci',
                                                    'Inactivo' => 'ci-i',
                                                    'Retirado' => 'ci-r',
                                                ][$jugador['estado'] ?? ''] ?? 'ci';
                                            ?>
                                            <div class="<?= $claseCirculo ?>"></div>
                                            <p><?= htmlspecialchars($jugador['estado'] ?? '') ?></p>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="table-text">
                                            <h3><?= htmlspecialchars($jugador['fecha_limite_pago']) ?></h3>
                                            <?php 
                                                $fechaLimite = new DateTimeImmutable($jugador['fecha_limite_pago']);
                                                $hoy = new DateTimeImmutable('today');
                                                // Positivo: días que faltan. Negativo: días transcurridos desde el vencimiento.
                                                $diasParaVencer = (int)$hoy->diff($fechaLimite)->format('%r%a');
                                                $estadoDeuda = strtolower(trim((string)($jugador['pago'] ?? 'pendiente')));
                                                $diasVencidos = max(0, -$diasParaVencer);

                                                if ($estadoDeuda === 'pagado') {
                                                    $estadoTexto = 'Pagado';
                                                    $claseEstado = 'estado-pagado';
                                                } elseif ($diasVencidos > $diasGracia) {
                                                    $estadoTexto = 'Mora ' . $diasVencidos . ' días';
                                                    $claseEstado = 'estado-mora';
                                                } elseif ($diasVencidos > 0) {
                                                    $estadoTexto = 'Pendiente';
                                                    $claseEstado = 'estado-pendiente';
                                                } else {
                                                    $estadoTexto = 'Vigente';
                                                    $claseEstado = 'estado-vigente';
                                                }
                                            ?>
                                            <p class="table-text-estado <?= $claseEstado ?>"><?= $estadoTexto ?></p>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="table-accion">
                                            <button class="btn-menu-accion" type="button" aria-label="Acciones del jugador">
                                                <span class="uil--ellipsis-v"></span>
                                            </button>

                                            <div class="menu-acciones">
                                                <button class="btn-editar" type="button" data-id-jugador="<?= (int) $jugador['id_jugadores'] ?>">Editar</button>
                                                <button class="btn-perfil" type="button" data-id-jugador="<?= (int) $jugador['id_jugadores'] ?>">ver perfil</button>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach;?>
                            </tbody>
                        </table>
                    </div>


                    <div class="card-paginacion">

                        <div class="info-registros" id="infoRegistros">
                            <P>Mostrando 1 - 5 de 12 Jugadores</P>
                        </div>

                        <div class="paginacion" id="paginacion">
                            <div class="Pagina">
                                <button class="pagina-btn anterior" id="btnAnterior">
                                    Anterior
                                </button>

                                <div id="numerosPaginas"></div>

                                <button class="pagina-btn siguiente" id="btnSiguiente">
                                    siguiente
                                </button>
                            </div>
                        </div>

                        <div class="cantidad-registros">
                            <div class="registros">
                                <label for="cantidadRegistros">
                                    Mostrar
                                </label>

                                <select id="cantidadRegistros">
                                    <option value="5" selected>5</option>
                                    <option value="10">10</option>
                                    <option value="15">15</option>
                                    <option value="20">20</option>
                                </select>

                                <span>registros</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal-registro" id="modalRegistro">
        <div class="modal-registro-contenido">
            <button class="cerrar-registro" id="cerrarRegistro">&times;</button>
            <iframe src="" class="iframe-registro" id="iframeRegistro"></iframe>
        </div>
    </div>

    <script src="/streepsoft/public/js/dashboard/dashboard.js"></script>
    <script src="/streepsoft/public/js/jugadores/table.js?v=20261203-1"></script>

    <?php if (!empty($avisoRegistro)): ?>
        <?php // guardar() rechazó el registro: se reabre el modal del formulario y se muestra el aviso ?>
        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script>
            window.AVISO_FORMULARIO = <?= json_encode($avisoRegistro, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        </script>
        <script src="/streepsoft/public/js/nuevo/avisosFormulario.js?v=<?= @filemtime(dirname(__DIR__, 4) . '/public/js/nuevo/avisosFormulario.js') ?: 1 ?>"></script>
        <script>
            abrirModalRegistro('/streepsoft/jugadores/crear');
        </script>
    <?php endif; ?>
    <script type="module" src="/streepsoft/public/js/nav/export.js?v=20261204-1"></script>
</body>
</html>