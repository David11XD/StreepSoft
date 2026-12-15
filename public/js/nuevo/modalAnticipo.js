(() => {
    const abrir = document.getElementById('abrirAnticipo');
    const modal = document.getElementById('modalAnticipo');
    const iframe = document.getElementById('contenidoAnticipo');
    const cerrar = document.getElementById('cerrarAnticipo');
    if (!abrir || !modal || !iframe || !cerrar || !modal.showModal) return;
    let guardado = false;
    abrir.addEventListener('click', e => {
        e.preventDefault();
        guardado = false;
        iframe.src = abrir.href;
        modal.showModal();
    });
    cerrar.addEventListener('click', () => modal.close());
    modal.addEventListener('close', () => {
        iframe.removeAttribute('src');
        if (guardado) window.location.reload();
        else abrir.focus();
    });
    window.addEventListener('message', e => {
        if (e.origin === window.location.origin && e.source === iframe.contentWindow && e.data?.tipo === 'anticipo-guardado') guardado = true;
    });
})();
