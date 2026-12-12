document.addEventListener('DOMContentLoaded', () => {

    const CONFIG = window.CIERRE_ANIO || { anioActivo: 0, csrf: '' };

    // Envía un POST con el token CSRF y devuelve la respuesta JSON.
    async function enviarPost(url, datos) {
        const cuerpo = new URLSearchParams({ _token: CONFIG.csrf, ...datos });
        const respuesta = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: cuerpo,
            credentials: 'same-origin'
        });
        let json = null;
        try { json = await respuesta.json(); } catch (e) { json = null; }
        if (!json) json = { ok: false, mensaje: 'No se pudo completar la acción. Recarga la página.' };
        return json;
    }

    // ---------------------------------------------------------------
    // Interruptor de generación (cierre) automática: se guarda en BD
    // ---------------------------------------------------------------
    const toggleGeneracionAuto = document.getElementById('toggle-generacion-auto');
    const toggleEstadoTexto = document.getElementById('toggle-estado-texto');

    function pintarToggle() {
        if (toggleGeneracionAuto.checked) {
            toggleEstadoTexto.textContent = 'Activado';
            toggleEstadoTexto.style.color = '#2ecc71'; // verde
        } else {
            toggleEstadoTexto.textContent = 'Desactivado';
            toggleEstadoTexto.style.color = '#999'; // gris
        }
    }
    pintarToggle();

    toggleGeneracionAuto.addEventListener('change', async () => {
        const valorNuevo = toggleGeneracionAuto.checked;
        pintarToggle();
        toggleGeneracionAuto.disabled = true;
        const res = await enviarPost('/streepsoft/cierre-anio/generacion-automatica', { activa: valorNuevo ? '1' : '0' });
        toggleGeneracionAuto.disabled = false;
        if (!res.ok) {
            toggleGeneracionAuto.checked = !valorNuevo; // se devuelve al valor guardado
            pintarToggle();
            alert(res.mensaje || 'No se pudo guardar el cambio.');
        }
    });

    // ---------------------------------------------------------------
    // Asistente de cierre de año
    // ---------------------------------------------------------------
    const modalCierre = document.getElementById('modalCierreAnio');
    const btnAbrirCierre = document.getElementById('btn-iniciar-cierre');
    const btnAtras = document.getElementById('btnWizardCierreAtras');
    const btnSiguiente = document.getElementById('btnWizardCierreSiguiente');
    const indicadores = modalCierre.querySelectorAll('.wizard-paso-indicador');
    const pasosContenido = modalCierre.querySelectorAll('.wizard-paso-contenido');
    const checkConfirmarCierre = document.getElementById('checkConfirmarCierre');
    const mensajeCierre = document.getElementById('mensajeCierre');

    let pasoActual = 1;
    let cerrando = false;

    function mostrarMensajeCierre(texto) {
        mensajeCierre.textContent = texto;
        mensajeCierre.classList.toggle('oculto', texto === '');
    }

    function mostrarPaso(numeroPaso) {
        pasosContenido.forEach(paso => {
            paso.classList.toggle('oculto', paso.dataset.paso !== String(numeroPaso));
        });

        indicadores.forEach(indicador => {
            indicador.classList.toggle('activo', indicador.dataset.pasoIndicador === String(numeroPaso));
        });

        if (numeroPaso === 1) {
            btnAtras.textContent = 'Cancelar';
            btnSiguiente.textContent = 'Continuar';
        } else {
            btnAtras.textContent = 'Atrás';
            btnSiguiente.textContent = 'Confirmar cierre';
            checkConfirmarCierre.checked = false; // exige reconfirmar cada vez que se llega a este paso
        }

        mostrarMensajeCierre('');
        btnSiguiente.disabled = (numeroPaso === 2 && !checkConfirmarCierre.checked);
        pasoActual = numeroPaso;
    }

    function abrirModalCierre() {
        mostrarPaso(1);
        modalCierre.classList.remove('oculto');
    }

    function cerrarModalCierre() {
        if (cerrando) return;
        modalCierre.classList.add('oculto');
    }

    btnAbrirCierre.addEventListener('click', abrirModalCierre);

    document.querySelectorAll('[data-cerrar-modal="modalCierreAnio"]').forEach(elemento => {
        elemento.addEventListener('click', cerrarModalCierre);
    });

    btnAtras.addEventListener('click', () => {
        if (pasoActual === 1) {
            cerrarModalCierre();
        } else if (!cerrando) {
            mostrarPaso(1);
        }
    });

    btnSiguiente.addEventListener('click', async () => {
        if (pasoActual === 1) {
            mostrarPaso(2);
            return;
        }
        if (!checkConfirmarCierre.checked || cerrando) return;

        cerrando = true;
        btnSiguiente.disabled = true;
        btnAtras.disabled = true;
        btnSiguiente.textContent = 'Cerrando...';

        const res = await enviarPost('/streepsoft/cierre-anio/cerrar', { anio: String(CONFIG.anioActivo) });

        if (res.ok) {
            window.location.reload(); // las tarjetas se recargan con el nuevo ciclo
            return;
        }
        cerrando = false;
        btnAtras.disabled = false;
        btnSiguiente.textContent = 'Confirmar cierre';
        btnSiguiente.disabled = !checkConfirmarCierre.checked;
        mostrarMensajeCierre(res.mensaje || 'No se pudo cerrar el año.');
    });

    checkConfirmarCierre.addEventListener('change', () => {
        btnSiguiente.disabled = !checkConfirmarCierre.checked;
    });

    // ---------------------------------------------------------------
    // Historial de un año (solo lectura, datos reales del backend)
    // ---------------------------------------------------------------
    const LIMITE_INICIAL = 4;
    const modalHistorial = document.getElementById('modalHistorialAnio');
    const historialTitulo = document.getElementById('historialAnioTitulo');
    const badgeCerrado = document.getElementById('badgeAnioCerrado');
    const badgeActivo = document.getElementById('badgeAnioActivo');
    const datoRecaudado = document.getElementById('historialRecaudado');
    const datoActivos = document.getElementById('historialActivos');
    const datoAlDia = document.getElementById('historialAlDia');
    const cuerpoTabla = document.getElementById('historialCuerpo');
    const notaHistorial = document.getElementById('historialNota');
    const buscarAlumno = document.getElementById('buscarAlumnoHistorial');
    const filtroCategoria = document.getElementById('filtroCategoriaHistorial');
    const filtroEstado = document.getElementById('filtroEstadoHistorial');

    const NOTA_BASE = 'Esta vista es de solo consulta: aquí no se puede registrar un pago ni condonar una deuda.';
    const NOTA_LIMITADA = NOTA_BASE + ' Aquí se muestran solo los primeros ' + LIMITE_INICIAL + ' alumnos. '
        + 'Si deseas ver todos los registros o descargarlos, ve a la sección «Consultar historial de un ciclo», '
        + 'elige el año y usa «Ver alumnos de ese año» o «Descargar reporte anual».';
    const NOTA_COMPLETA = NOTA_BASE + ' Se muestran todos los alumnos del año.';

    let jugadoresAnio = [];
    let mostrarTodos = false;
    let paginaActual = 1;

    // Paginación (mismo diseño de la tabla de Jugadores)
    const paginacion = document.getElementById('paginacionHistorial');
    const infoRegistros = document.getElementById('infoRegistrosHistorial');
    const numerosPaginas = document.getElementById('numerosPaginasHistorial');
    const btnAnteriorPag = document.getElementById('btnAnteriorHistorial');
    const btnSiguientePag = document.getElementById('btnSiguienteHistorial');
    const cantidadRegistros = document.getElementById('cantidadRegistrosHistorial');

    function pintarPaginacion(total, inicio, porPagina, totalPaginas) {
        const desde = total === 0 ? 0 : inicio + 1;
        const hasta = Math.min(inicio + porPagina, total);
        infoRegistros.textContent = `Mostrando ${desde} - ${hasta} de ${total} jugadores`;

        numerosPaginas.replaceChildren();
        for (let i = 1; i <= totalPaginas; i++) {
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = 'pagina-numero' + (i === paginaActual ? ' activo' : '');
            boton.textContent = i;
            boton.setAttribute('aria-label', 'Página ' + i);
            if (i === paginaActual) boton.setAttribute('aria-current', 'page');
            boton.addEventListener('click', () => { paginaActual = i; pintarTabla(); });
            numerosPaginas.appendChild(boton);
        }
        btnAnteriorPag.disabled = paginaActual <= 1;
        btnSiguientePag.disabled = paginaActual >= totalPaginas;
    }

    btnAnteriorPag.addEventListener('click', () => { if (paginaActual > 1) { paginaActual--; pintarTabla(); } });
    btnSiguientePag.addEventListener('click', () => { paginaActual++; pintarTabla(); });
    cantidadRegistros.addEventListener('change', () => { paginaActual = 1; pintarTabla(); });

    const formatoPesos = new Intl.NumberFormat('es-CO', { maximumFractionDigits: 0, useGrouping: true });

    function iniciales(nombres, apellidos) {
        const a = (nombres || '').trim().charAt(0);
        const b = (apellidos || '').trim().charAt(0);
        return (a + b).toUpperCase() || '?';
    }

    function celda(texto, clase) {
        const td = document.createElement('td');
        if (clase) td.className = clase;
        td.textContent = texto;
        return td;
    }

    function badgeEstado(estado) {
        const span = document.createElement('span');
        // Solo existen jugadores activos o inactivos.
        span.className = 'badge-estado ' + (estado === 'activo' ? 'badge-aldia' : 'badge-mora');
        span.textContent = estado ? estado.charAt(0).toUpperCase() + estado.slice(1) : '–';
        return span;
    }

    function filaMensaje(texto) {
        const tr = document.createElement('tr');
        const td = document.createElement('td');
        td.colSpan = 5;
        td.className = 'historial-vacio';
        td.textContent = texto;
        tr.appendChild(td);
        return tr;
    }

    function pintarTabla() {
        const texto = buscarAlumno.value.trim().toLowerCase();
        const categoria = filtroCategoria.value;
        const estado = filtroEstado.value;

        let filas = jugadoresAnio.filter(j => {
            const nombre = (j.nombres + ' ' + j.apellidos).toLowerCase();
            return (texto === '' || nombre.includes(texto))
                && (categoria === 'todo' || j.categoria === categoria)
                && (estado === 'todo' || j.estado === estado);
        });
        if (mostrarTodos) {
            // Paginación: se muestra solo la página elegida.
            const porPagina = Number(cantidadRegistros.value) || 5;
            const totalPaginas = Math.max(1, Math.ceil(filas.length / porPagina));
            if (paginaActual > totalPaginas) paginaActual = totalPaginas;
            const inicio = (paginaActual - 1) * porPagina;
            pintarPaginacion(filas.length, inicio, porPagina, totalPaginas);
            filas = filas.slice(inicio, inicio + porPagina);
        } else {
            filas = filas.slice(0, LIMITE_INICIAL);
        }

        cuerpoTabla.replaceChildren();
        if (jugadoresAnio.length === 0) {
            cuerpoTabla.appendChild(filaMensaje('No hay información registrada para este año.'));
            return;
        }
        if (filas.length === 0) {
            cuerpoTabla.appendChild(filaMensaje('Ningún alumno coincide con la búsqueda.'));
            return;
        }

        filas.forEach(j => {
            const tr = document.createElement('tr');
            const tdAvatar = document.createElement('td');
            tdAvatar.className = 'col-avatar';
            const avatar = document.createElement('div');
            avatar.className = 'avatar-iniciales';
            avatar.textContent = iniciales(j.nombres, j.apellidos);
            tdAvatar.appendChild(avatar);
            tr.appendChild(tdAvatar);

            const tdAlumno = celda('', 'col-alumno');
            tdAlumno.append(j.nombres, document.createElement('br'), j.apellidos);
            tr.appendChild(tdAlumno);

            tr.appendChild(celda(j.categoria));
            tr.appendChild(celda(j.instructor || 'Sin instructor'));

            const tdEstado = document.createElement('td');
            tdEstado.appendChild(badgeEstado(j.estado));
            tr.appendChild(tdEstado);

            cuerpoTabla.appendChild(tr);
        });
    }

    function llenarCategorias() {
        const categorias = [...new Set(jugadoresAnio.map(j => j.categoria))].sort((a, b) => a.localeCompare(b, 'es', { numeric: true }));
        filtroCategoria.replaceChildren(new Option('Todas las categorías', 'todo'));
        categorias.forEach(c => filtroCategoria.appendChild(new Option(c, c)));
    }

    async function abrirHistorialAnio(anio, todos) {
        mostrarTodos = todos;
        paginaActual = 1;
        cantidadRegistros.value = '5';
        paginacion.classList.toggle('oculto', !todos); // desde las tarjetas no hay paginación
        jugadoresAnio = [];
        historialTitulo.textContent = `Historial del año ${anio}`;
        badgeCerrado.classList.add('oculto');
        badgeActivo.classList.add('oculto');
        datoRecaudado.textContent = '–';
        datoActivos.textContent = '–';
        datoAlDia.textContent = '–';
        buscarAlumno.value = '';
        filtroEstado.value = 'todo';
        filtroCategoria.replaceChildren(new Option('Todas las categorías', 'todo'));
        notaHistorial.textContent = todos ? NOTA_COMPLETA : NOTA_LIMITADA;
        cuerpoTabla.replaceChildren(filaMensaje('Cargando...'));
        modalHistorial.classList.remove('oculto');

        try {
            const respuesta = await fetch('/streepsoft/cierre-anio/historial?anio=' + encodeURIComponent(anio), { credentials: 'same-origin' });
            const datos = await respuesta.json();
            if (!datos.ok) throw new Error(datos.mensaje || 'Error');

            badgeCerrado.classList.toggle('oculto', datos.estado !== 'cerrado');
            badgeActivo.classList.toggle('oculto', datos.estado !== 'activo');
            if (datos.estado !== 'sin_datos') {
                datoRecaudado.textContent = '$' + formatoPesos.format(datos.resumen.recaudado);
                datoActivos.textContent = formatoPesos.format(datos.resumen.activos);
                datoAlDia.textContent = formatoPesos.format(datos.resumen.al_dia);
            }
            jugadoresAnio = datos.jugadores || [];
            llenarCategorias();
            pintarTabla();
        } catch (e) {
            cuerpoTabla.replaceChildren(filaMensaje('No se pudo cargar el historial. Intenta de nuevo.'));
        }
    }

    function cerrarHistorialAnio() {
        modalHistorial.classList.add('oculto');
    }

    [buscarAlumno, filtroCategoria, filtroEstado].forEach(control => {
        // Al filtrar se vuelve a la primera página.
        control.addEventListener(control === buscarAlumno ? 'input' : 'change', () => { paginaActual = 1; pintarTabla(); });
    });

    // Punto de entrada 1: links de las tarjetas (solo los primeros 4 alumnos)
    document.querySelectorAll('.tarjeta-ciclo-link').forEach(link => {
        link.addEventListener('click', (evento) => {
            evento.preventDefault();
            abrirHistorialAnio(link.dataset.anio, false);
        });
    });

    // Punto de entrada 2: sección de consulta (todos los alumnos del año)
    const selectAnioHistorial = document.getElementById('select-anio-historial');
    const btnVerPagosAnio = document.getElementById('btn-ver-pagos-anio');
    const btnDescargarReporte = document.getElementById('btn-descargar-reporte');

    btnVerPagosAnio.addEventListener('click', () => {
        const anioElegido = selectAnioHistorial.value;
        if (anioElegido === '') return;
        abrirHistorialAnio(anioElegido, true);
    });

    btnDescargarReporte.addEventListener('click', () => {
        const anioElegido = selectAnioHistorial.value;
        if (anioElegido === '') return;
        window.location.href = '/streepsoft/cierre-anio/reporte?anio=' + encodeURIComponent(anioElegido);
    });

    document.querySelectorAll('[data-cerrar-modal="modalHistorialAnio"]').forEach(elemento => {
        elemento.addEventListener('click', cerrarHistorialAnio);
    });

});
