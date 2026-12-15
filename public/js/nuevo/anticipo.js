if (window.parent !== window) {
    document.documentElement.classList.add('anticipo-en-modal');
    const volver = document.querySelector('.anticipo-panel header a');
    if (volver) volver.hidden = true;
    if (document.querySelector('.anticipo-ok')) {
        window.parent.postMessage({tipo: 'anticipo-guardado'}, window.location.origin);
    }
}
(() => {
    const descuento = document.getElementById('descuentoAnticipo');
    const total = document.getElementById('totalAnticipo');
    if (!descuento || !total) return;
    const formato = new Intl.NumberFormat('es-CO', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    descuento.addEventListener('input', () => {
        total.textContent = formato.format(Math.max(0, Number(total.dataset.total) - Number(descuento.value || 0))) + ' COP';
    });
})();
