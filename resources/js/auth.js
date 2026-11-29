import axios from 'axios';

const page = document.querySelector('[data-auth-page]');
const tokenKey = 'baytak_access_token';

// Only the account token is retained in this browser tab. Passwords and OTPs
// stay in the form and are never saved to browser storage.
function message(text, error = false) {
    const box = document.querySelector('[data-otp-modal].show [data-otp-message]') || document.getElementById('auth-message');
    box.textContent = text;
    box.className = error ? 'alert alert-danger' : 'alert alert-success';
    box.hidden = false;
}

function showError(error) {
    const response = error.response?.data;
    const validation = Object.values(response?.errors || {}).flat();
    message(validation[0] || response?.message || page.dataset.connectionError, true);
}

async function api(method, url, data = undefined, authenticated = false) {
    const headers = { Accept: 'application/json' };
    if (authenticated) {
        headers.Authorization = `Bearer ${sessionStorage.getItem(tokenKey)}`;
    }
    const response = await axios({ method, url, data, headers });
    return response.data;
}

function finishLogin(result) {
    sessionStorage.setItem(tokenKey, result.data.access_token);
    const role = result.data.user?.role;
    window.location.assign(role === 'seeker' ? '/bookings' : role === 'owner' ? '/owner' : role === 'admin' ? '/admin' : '/account');
}

function nextStep(form) {
    form.dataset.step = 'verify';
    form.querySelector('[data-otp-fields]').disabled = false;
    form.querySelector('[data-verify-otp]').disabled = false;
    if (form.elements.email) form.elements.email.readOnly = true;
    if (form.elements.full_name) form.elements.full_name.readOnly = true;
    if (form.elements.role) form.elements.role.disabled = true;
    form.querySelector('[data-start-otp]').hidden = true;
    form.querySelector('[data-open-otp]').hidden = false;
    const modal = form.querySelector('[data-otp-modal]');
    modal.querySelector('[data-verify-otp]').textContent = form.dataset.nextLabel;
    modal.addEventListener('shown.bs.modal', () => {
        message(page.dataset.otpSent);
        form.elements.code.focus();
    }, { once: true });
    window.bootstrap.Modal.getOrCreateInstance(modal).show();
}

function formData(form) {
    const data = Object.fromEntries(new FormData(form));
    // Role is deliberately disabled after requesting a registration code.
    if (form.elements.role) data.role = form.elements.role.value;
    return data;
}

async function submitForm(form) {
    const data = formData(form);
    const flow = form.dataset.flow;

    if (flow === 'login') {
        finishLogin(await api('post', form.getAttribute('action'), data));
        return;
    }

    if (form.dataset.step !== 'verify') {
        await api('post', form.getAttribute('action'), data);
        nextStep(form);
        return;
    }

    if (flow === 'register') {
        await api('post', '/api/v1/auth/verify-email', data);
        // Verification succeeded; use the existing login API to enter the correct workspace.
        try {
            finishLogin(await api('post', '/api/v1/auth/login', { email: data.email, password: data.password }));
        } catch {
            sessionStorage.setItem('baytak_login_notice', 'verified');
            window.location.assign('/login');
        }
    } else if (flow === 'reset') {
        await api('post', '/api/v1/auth/reset-password', data);
        sessionStorage.setItem('baytak_login_notice', 'reset');
        window.location.assign('/login');
    } else if (flow === 'admin') {
        finishLogin(await api('post', '/api/v1/admin/auth/verify-otp', data));
    } else if (flow === 'google-register') {
        finishLogin(await api('post', '/auth/google/verify', { code: data.code }));
    }
}

async function resendCode(form) {
    const data = formData(form);
    if (form.dataset.flow === 'register') {
        await api('post', '/api/v1/auth/resend-otp', { email: data.email });
    } else if (form.dataset.flow === 'reset') {
        await api('post', '/api/v1/auth/forgot-password', { email: data.email });
    } else if (form.dataset.flow === 'admin') {
        await api('post', '/api/v1/admin/auth/login', { email: data.email, password: data.password });
    } else if (form.dataset.flow === 'google-register') {
        await api('post', '/auth/google/register', { role: data.role });
    }
    form.elements.code.value = '';
    message(page.dataset.otpSent);
}

async function withBusyForm(form, work) {
    if (form.dataset.busy) return;
    form.dataset.busy = 'true';
    const buttons = [...form.querySelectorAll('button')];
    buttons.forEach(button => button.disabled = true);
    try {
        await work();
    } catch (error) {
        showError(error);
    } finally {
        buttons.forEach(button => button.disabled = button.matches('[data-verify-otp]') && form.dataset.step !== 'verify');
        delete form.dataset.busy;
    }
}

async function loadGoogle() {
    const loading = document.getElementById('google-loading');
    try {
        const result = await api('get', '/auth/google/session');
        document.getElementById('google-name').textContent = result.data.full_name;
        document.getElementById('google-email').textContent = result.data.email;
        const { action, requested_role: role } = result.data;
        if (action === 'login') {
            finishLogin(await api('post', '/auth/google/login'));
            return;
        }
        document.getElementById('google-options').hidden = false;
        if (action === 'link') {
            document.querySelector('[data-google-link]').hidden = false;
        } else if (action === 'register') {
            const form = document.querySelector('[data-google-register]');
            form.hidden = false;
            const start = selected => {
                form.elements.role.value = selected;
                form.querySelectorAll('[data-choose-google-role]').forEach(node => node.hidden = true);
                form.querySelector('[data-start-otp]').hidden = false;
                return withBusyForm(form, () => submitForm(form));
            };
            form.querySelectorAll('[data-google-role]').forEach(button => button.addEventListener('click', () => start(button.dataset.googleRole)));
            if (['seeker', 'owner'].includes(role)) await start(role);
        } else {
            message(page.dataset.googleUnavailable, true);
        }
    } catch (error) {
        showError(error);
    } finally {
        loading.hidden = true;
    }
}

if (page) {
    for (const form of page.querySelectorAll('[data-auth-form]')) {
        form.addEventListener('submit', event => {
            event.preventDefault();
            withBusyForm(form, () => submitForm(form));
        });
        form.querySelector('[data-open-otp]')?.addEventListener('click', () => window.bootstrap.Modal.getOrCreateInstance(form.querySelector('[data-otp-modal]')).show());
        form.querySelector('[data-resend]')?.addEventListener('click', () => {
            withBusyForm(form, () => resendCode(form));
        });
    }

    if (document.getElementById('google-options')) loadGoogle();
    const loginNotice = document.getElementById('login-notice');
    if (loginNotice) {
        const notice = sessionStorage.getItem('baytak_login_notice');
        sessionStorage.removeItem('baytak_login_notice');
        if (['verified', 'reset', 'expired', 'passwordChanged'].includes(notice)) {
            message(loginNotice.dataset[notice], notice === 'expired');
        }
    }
}
