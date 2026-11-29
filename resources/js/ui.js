document.addEventListener('click', event => {
    const button = event.target.closest('[data-password-toggle]');
    if (!button) return;
    const field = document.getElementById(button.dataset.passwordToggle);
    if (!field) return;
    const visible = field.type === 'password';
    field.type = visible ? 'text' : 'password';
    button.setAttribute('aria-pressed', String(visible));
    button.setAttribute('aria-label', visible ? button.dataset.hide : button.dataset.show);
    button.querySelector('i').className = visible ? 'bi bi-eye-slash' : 'bi bi-eye';
});
