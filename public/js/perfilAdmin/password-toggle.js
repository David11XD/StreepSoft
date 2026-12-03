(() => {
    document.querySelectorAll('input[data-password-toggle]').forEach(input => {
        const wrapper = document.createElement('span');
        wrapper.className = 'password-visibility-wrap';
        input.before(wrapper);
        wrapper.append(input);
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'password-visibility-button';
        button.setAttribute('aria-controls', input.id);
        button.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="eye-slash" d="M3 3l18 18"/></svg>';
        const setVisible = visible => {
            input.type = visible ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(visible));
            button.setAttribute('aria-label', visible ? 'Ocultar contraseña' : 'Mostrar contraseña');
            button.title = visible ? 'Ocultar contraseña' : 'Mostrar contraseña';
        };
        setVisible(false);
        button.addEventListener('click', () => setVisible(input.type === 'password'));
        input.form?.addEventListener('reset', () => setVisible(false));
        window.addEventListener('pagehide', () => setVisible(false));
        wrapper.append(button);
    });
})();
