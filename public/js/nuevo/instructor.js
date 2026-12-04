// Validar todos los campos requeridos, no solo el primero que detecta el navegador.
(function () {
    const form = document.getElementById('formjugador');
    if (!form) return;
    const campos = Array.from(form.querySelectorAll('input[required], select[required], textarea[required]'));
    const nombres = /^[\p{L}\p{M}]+(?:[ '’-][\p{L}\p{M}]+)*$/u;
    let intento = false;
    function validar(campo) {
        const valor = campo.value.trim();
        let mensaje = !valor ? 'Este campo es obligatorio.' : '';
        if (!mensaje && ['nombres','apellidos'].includes(campo.name) && !nombres.test(valor)) mensaje = 'Solo se permiten letras, espacios, guiones y apóstrofos.';
        campo.setCustomValidity(mensaje);
        const invalido = !campo.validity.valid;
        campo.classList.toggle('campo-invalido', invalido && (intento || valor !== ''));
        if (invalido && (intento || valor !== '')) campo.setAttribute('aria-invalid','true');
        else campo.removeAttribute('aria-invalid');
        return !invalido;
    }
    form.noValidate = true;
    campos.forEach(campo => {
        if (['nombres','apellidos'].includes(campo.name)) {
            campo.addEventListener('beforeinput', e => {
                if (e.data && /\p{N}/u.test(e.data)) e.preventDefault();
            });
        }
        campo.addEventListener('input', () => validar(campo));
        campo.addEventListener('change', () => validar(campo));
    });
    form.addEventListener('submit', e => {
        intento = true;
        const invalidos = campos.filter(campo => !validar(campo));
        if (invalidos.length) {
            e.preventDefault();
            e.stopImmediatePropagation();
            invalidos[0].focus();
            invalidos[0].reportValidity();
        }
    });
})();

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

// Cuando cambia la fecha de nacimiento, calcular edad
fechaNacimientoInput?.addEventListener('change', function () {
    const fecha = new Date(this.value);
    if (isNaN(fecha)) {
        edadInput.value = '';
        return;
    }
    const hoy = new Date();
    let edad = hoy.getFullYear() - fecha.getFullYear();
    const mes = hoy.getMonth() - fecha.getMonth();
    if (mes < 0 || (mes === 0 && hoy.getDate() < fecha.getDate())) {
        edad--;
    }
    edadInput.value = edad >= 0 ? edad : '';
});

// Cuando cambia la edad, calcular fecha de nacimiento aproximada
edadInput?.addEventListener('input', function () {
    const edad = parseInt(this.value);
    if (isNaN(edad) || edad < 0) {
        fechaNacimientoInput.value = '';
        return;
    }
    const hoy = new Date();
    const fechaNac = new Date(hoy.getFullYear() - edad, hoy.getMonth(), hoy.getDate());
    // Ajustar si la fecha calculada es futura (puede ocurrir si la edad es 0 y hoy no ha cumplido años)
    // Pero no es necesario ajustar, porque la edad es exacta.
    // Convertir a formato YYYY-MM-DD para input type="date"
    const year = fechaNac.getFullYear();
    const month = String(fechaNac.getMonth() + 1).padStart(2, '0');
    const day = String(fechaNac.getDate()).padStart(2, '0');
    fechaNacimientoInput.value = `${year}-${month}-${day}`;
});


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