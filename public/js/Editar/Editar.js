
    const pasosFormulario = document.querySelectorAll(".paso-formulario");
    const indicadores = document.querySelectorAll(".paso");

    const btnSiguiente = document.getElementById("btnSiguiente");
    const btnAnterior = document.getElementById("btnAnterior");
    const btnGuardar = document.getElementById("btnGuardar");

    let pasoActual = 0;


    function mostrarPaso() {

        // Ocultar todos los pasos
        pasosFormulario.forEach((paso) => {
            paso.classList.remove("activo");
        });

        // Mostrar solamente el paso actual
        pasosFormulario[pasoActual].classList.add("activo");


        // Actualizar los indicadores superiores
        indicadores.forEach((indicador, indice) => {

            indicador.classList.remove("activo", "completado");

            if (indice === pasoActual) {
                indicador.classList.add("activo");
            }

            if (indice < pasoActual) {
                indicador.classList.add("completado");
            }

        });


        // Ocultar el botón anterior en el primer paso
        btnAnterior.style.display =
            pasoActual === 0 ? "none" : "inline-flex";


        // Cambiar entre Siguiente y Guardar
        if (pasoActual === pasosFormulario.length - 1) {

            btnSiguiente.style.display = "none";
            btnGuardar.style.display = "inline-flex";

        } else {

            btnSiguiente.style.display = "inline-flex";
            btnGuardar.style.display = "none";

        }

    }


    // SIGUIENTE
    btnSiguiente.addEventListener("click", () => {

        if (pasoActual < pasosFormulario.length - 1) {

            pasoActual++;
            mostrarPaso();

        }

    });


    // ANTERIOR
    btnAnterior.addEventListener("click", () => {

        if (pasoActual > 0) {

            pasoActual--;
            mostrarPaso();

        }

    });


    // Iniciar en la primera página
    mostrarPaso();

const inputFoto = document.getElementById('inputFoto');
const zonaFoto = document.getElementById('zonaFoto');
const fotoMiniatura = document.getElementById('fotoMiniatura');
const btnModificarFoto = document.getElementById('btnModificarFoto');
const btnEliminarFoto = document.getElementById('btnEliminarFoto');
const modalRecorte = document.getElementById('modalRecorte');
const imagenRecorte = document.getElementById('imagenRecorte');
const cerrarRecorte = document.getElementById('cerrarRecorte');
const cancelarRecorte = document.getElementById('cancelarRecorte');
const aceptarRecorte = document.getElementById('aceptarRecorte');
const fotoBase64 = document.getElementById('fotoBase64');

let cropper = null;
let imagenSeleccionada = null;
let fotoEliminada = false;

function mostrarFoto(src) {
    if (!src) return;

    fotoMiniatura.src = src;
    fotoMiniatura.style.display = 'block';
    zonaFoto.classList.add('con-foto');
    zonaFoto.parentElement.classList.add('con-foto');
    fotoEliminada = false;
}

function quitarFoto() {
    fotoMiniatura.src = '#';
    fotoMiniatura.style.display = 'none';
    zonaFoto.classList.remove('con-foto');
    zonaFoto.parentElement.classList.remove('con-foto');
    fotoBase64.value = '';
    inputFoto.value = '';
    fotoEliminada = true;
}

zonaFoto.addEventListener('click', () => inputFoto.click());

btnModificarFoto.addEventListener('click', (e) => {
    e.preventDefault();
    e.stopPropagation();
    inputFoto.click();
});

btnEliminarFoto.addEventListener('click', (e) => {
    e.preventDefault();
    e.stopPropagation();
    quitarFoto();
});

inputFoto.addEventListener('change', (e) => {
    const file = e.target.files[0];
    if (!file) return;

    if (file.size > 3 * 1024 * 1024) {
        alert('La imagen no debe superar los 2 MB.');
        inputFoto.value = '';
        return;
    }

    if (!['image/jpeg', 'image/png'].includes(file.type)) {
        alert('Solo se permiten JPG o PNG.');
        inputFoto.value = '';
        return;
    }

    const reader = new FileReader();
    reader.onload = (event) => {
        imagenSeleccionada = event.target.result;
        abrirModalRecorte(imagenSeleccionada);
    };
    reader.readAsDataURL(file);
});

function abrirModalRecorte(src) {
    imagenRecorte.src = src;
    modalRecorte.classList.add('activo');

    imagenRecorte.onload = () => {
        if (cropper) {
            cropper.destroy();
            cropper = null;
        }

        cropper = new Cropper(imagenRecorte, {
            aspectRatio: 1,
            viewMode: 1,
            dragMode: 'move',
            autoCropArea: 0.8,
            responsive: true,
            restore: false,
            guides: true,
            center: true,
            highlight: false,
            cropBoxMovable: true,
            cropBoxResizable: true,
            toggleDragModeOnDblclick: false,
        });
    };

    if (imagenRecorte.complete) imagenRecorte.onload();
}

function cerrarModalRecorte() {
    modalRecorte.classList.remove('activo');

    if (cropper) {
        cropper.destroy();
        cropper = null;
    }

    inputFoto.value = '';
}

cerrarRecorte.addEventListener('click', cerrarModalRecorte);
cancelarRecorte.addEventListener('click', cerrarModalRecorte);

aceptarRecorte.addEventListener('click', () => {
    if (!cropper) return;

    const dataURL = cropper.getCroppedCanvas({
        width: 300,
        height: 300,
        imageSmoothingEnabled: true,
        imageSmoothingQuality: 'high',
    }).toDataURL('image/jpeg', 0.9);

    mostrarFoto(dataURL);
    fotoBase64.value = dataURL;
    fotoEliminada = false;
    cerrarModalRecorte();
});

// Cerrar modal al hacer clic fuera del contenido
modalRecorte.addEventListener('click', (e) => {
    if (e.target === modalRecorte) {
        cerrarModalRecorte();
    }
});

// Cerrar con tecla ESC
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        cerrarModalRecorte();
    }
});

// Modo nuevo / editar
const params = new URLSearchParams(window.location.search);
const modoFormulario = params.get('modo');
const fotoInicial = params.get('foto');
const tituloFormulario = document.getElementById('tituloFormulario');
const subtituloFormulario = document.getElementById('subtituloFormulario');
const btnGuardarFormulario = document.getElementById('btnGuardar');

if (modoFormulario === 'editar') {
    tituloFormulario.textContent = 'Editar jugador';
    subtituloFormulario.textContent = 'Modifique los datos del jugador y guarde los cambios.';
    if (btnGuardarFormulario) btnGuardarFormulario.textContent = 'Guardar cambios';

    if (fotoInicial) {
        mostrarFoto(fotoInicial);
        fotoBase64.value = fotoInicial;
    }
} else {
    // Modo nuevo: el módulo de foto queda vacío.
    fotoEliminada = false;
}

const btnCancelar = document.getElementById('cerrarRegistro');

if (btnCancelar) {
    btnCancelar.addEventListener('click', function (e) {
        e.preventDefault(); // Por si acaso

        // Buscar el modal en el documento padre (tablaJugadores.html)
        const modalPadre = window.parent.document.getElementById('modalRegistro');

        if (modalPadre) {
            modalPadre.classList.remove('activo');
        }
    });
}

const fechaNacimientoInput = document.querySelector('input[name="fecha_nacimiento"]');
const edadInput = document.querySelector('input[name="edad"]');
const mensajeEdad = 'La edad debe estar entre 0 y 100 años y coincidir con la fecha de nacimiento.';
function calcularEdadJugador(valor) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(valor)) return null;
    const [y,m,d] = valor.split('-').map(Number);
    const hoy = new Date();
    return hoy.getFullYear() - y - ((hoy.getMonth()+1 < m || (hoy.getMonth()+1 === m && hoy.getDate() < d)) ? 1 : 0);
}
function validarEdadJugador() {
    const edad = calcularEdadJugador(fechaNacimientoInput.value);
    const valido = /^\d+$/.test(edadInput.value) && edad !== null && edad >= 0 && edad <= 100 && Number(edadInput.value) === edad;
    edadInput.setCustomValidity(valido ? '' : mensajeEdad);
    return valido;
}
function sincronizarEdadJugador() {
    const edad = calcularEdadJugador(fechaNacimientoInput.value);
    edadInput.value = edad === null ? '' : String(edad);
    validarEdadJugador();
}
fechaNacimientoInput.addEventListener('change', sincronizarEdadJugador);
edadInput.addEventListener('input', function () {
    const edad = Number(this.value);
    if (!/^\d+$/.test(this.value) || edad < 0 || edad > 100) {
        fechaNacimientoInput.value = '';
        validarEdadJugador();
        return;
    }
    if (calcularEdadJugador(fechaNacimientoInput.value) !== edad) {
        const hoy = new Date();
        const y = hoy.getFullYear() - edad;
        const m = hoy.getMonth();
        const d = Math.min(hoy.getDate(), new Date(y, m+1, 0).getDate());
        fechaNacimientoInput.value = `${y}-${String(m+1).padStart(2,'0')}-${String(d).padStart(2,'0')}`;
    }
    validarEdadJugador();
});
if (fechaNacimientoInput.value) sincronizarEdadJugador();


const metodoPago = document.getElementById('metodoPago');
const grupoComprobante = document.getElementById('grupoComprobante');
const comprobanteInput = document.getElementById('comprobante');

if (metodoPago && grupoComprobante) {
    metodoPago.addEventListener('change', function() {
        const valor = this.value;
        if (valor === 'Nequi' || valor === 'Transferencia') {
            grupoComprobante.style.display = 'block';
            comprobanteInput.required = true; // Opcional: hacerlo obligatorio
        } else {
            grupoComprobante.style.display = 'none';
            comprobanteInput.value = '';
            comprobanteInput.required = false;
        }
    });
}

document.getElementById('formjugador').addEventListener('submit', function(e) {
    if (!validarEdadJugador()) { e.preventDefault(); edadInput.reportValidity(); }
});
