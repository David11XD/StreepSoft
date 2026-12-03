// Pinta el ancho de cada barra de progreso segun los documentos entregados.

document.addEventListener('DOMContentLoaded', () => {
    const barras = document.querySelectorAll('.doc-progreso');

    barras.forEach((barra) => {
        const entregados = Number(barra.dataset.entregados);
        const total = Number(barra.dataset.total);
        const porcentaje = total > 0 ? (entregados / total) * 100 : 0;

        barra.querySelector('.doc-progreso-relleno').style.width = porcentaje + '%';
    });
});


// Filtros combinados y paginacion del listado de jugadores.
document.addEventListener('DOMContentLoaded', () => {
    const tabla = document.querySelector('.doc-tabla tbody');
    if (!tabla) return;
    const filas = [...tabla.querySelectorAll('tr[data-nombre]')];
    const buscar = document.getElementById('doc-buscar');
    const categoria = document.getElementById('filtro-categoria');
    const documentacion = document.getElementById('filtro-documentacion');
    const cantidad = document.getElementById('doc-cantidad');
    const info = document.getElementById('doc-info-registros');
    const paginas = document.getElementById('doc-paginas');
    const vacio = document.getElementById('doc-sin-resultados');
    let pagina = 1;

    function actualizar() {
        const q = (buscar?.value || '').trim().toLocaleLowerCase('es');
        const cat = categoria?.value || '';
        const estado = documentacion?.value || '';
        const filtradas = filas.filter(fila =>
            (fila.dataset.nombre + ' ' + fila.dataset.documento).toLocaleLowerCase('es').includes(q) &&
            (!cat || fila.dataset.categoria === cat) &&
            (!estado || fila.dataset.estado === estado));
        const limite = [5, 10, 15, 20].includes(Number(cantidad?.value)) ? Number(cantidad.value) : 5;
        const total = filtradas.length;
        const totalPaginas = Math.max(1, Math.ceil(total / limite));
        pagina = Math.max(1, Math.min(pagina, totalPaginas));
        const inicio = (pagina - 1) * limite;
        const fin = Math.min(inicio + limite, total);
        const visibles = new Set(filtradas.slice(inicio, fin));
        filas.forEach(fila => { fila.hidden = !visibles.has(fila); });
        if (vacio) vacio.hidden = total !== 0 || filas.length === 0;
        if (info) info.textContent = `Mostrando ${total ? inicio + 1 : 0} - ${fin} de ${total} alumnos`;
        if (!paginas) return;
        paginas.replaceChildren();
        if (!total) return;
        function boton(texto, destino, deshabilitado = false, actual = false) {
            const b = document.createElement('button');
            b.type = 'button';
            b.textContent = texto;
            b.disabled = deshabilitado;
            if (actual) b.setAttribute('aria-current', 'page');
            b.addEventListener('click', () => { pagina = destino; actualizar(); });
            paginas.appendChild(b);
        }
        boton('Anterior', pagina - 1, pagina === 1);
        const primera = Math.max(1, Math.min(pagina - 2, totalPaginas - 4));
        for (let i = primera; i <= Math.min(totalPaginas, primera + 4); i++) {
            boton(String(i), i, false, i === pagina);
        }
        boton('Siguiente', pagina + 1, pagina === totalPaginas);
    }
    function reiniciar() { pagina = 1; actualizar(); }
    buscar?.addEventListener('input', reiniciar);
    categoria?.addEventListener('change', reiniciar);
    documentacion?.addEventListener('change', reiniciar);
    cantidad?.addEventListener('change', reiniciar);
    actualizar();
});
