import axios from 'axios';
import { needsIdentityDocuments } from './identity-verification.js';

const page = document.querySelector('[data-auth-page]');
const tokenKey = 'baytak_access_token';

// Only the account token is retained in this browser tab. Passwords and OTPs
// stay in the form and are never saved to browser storage.
function message(text, error = false, outsideModal = false) {
    const modalMessage = outsideModal ? null : document.querySelector('[data-otp-modal].show [data-otp-message]');
    const box = modalMessage || document.getElementById('auth-message');
    box.textContent = text;
    box.className = error ? 'alert alert-danger' : 'alert alert-success';
    box.hidden = false;
}

function phoneUnavailable(error) {
    return error.response?.data?.errors?.phone?.includes('This phone number is unavailable. Please use another number.');
}

function showError(error, outsideModal = false) {
    const response = error.response?.data;
    const validation = Object.values(response?.errors || {}).flat();
    const text = phoneUnavailable(error)
        ? page.dataset.phoneUnavailable
        : validation[0] || response?.message || page.dataset.connectionError;
    message(text, true, outsideModal);
}

function restartPhoneRegistration(form) {
    // The number was taken while this registration was waiting for email verification.
    delete form.dataset.step;
    form.elements.code.value = '';
    form.querySelector('[data-otp-fields]').disabled = true;
    form.querySelector('[data-open-otp]').hidden = true;
    form.querySelector('[data-start-otp]').hidden = false;
    if (form.elements.email) form.elements.email.readOnly = false;
    if (form.elements.full_name) form.elements.full_name.readOnly = false;
    window.bootstrap.Modal.getOrCreateInstance(form.querySelector('[data-otp-modal]')).hide();
}

async function api(method, url, data = undefined, authenticated = false) {
    const headers = { Accept: 'application/json' };
    if (authenticated) {
        headers.Authorization = `Bearer ${sessionStorage.getItem(tokenKey)}`;
    }
    const response = await axios({ method, url, data, headers });
    return response.data;
}

async function finishLogin(result, newAccount = false) {
    sessionStorage.setItem(tokenKey, result.data.access_token);
    const role = result.data.user?.role;
    let destination = '/account';

    if (role === 'seeker') {
        destination = newAccount ? '/discover' : '/bookings';
    } else if (role === 'owner') {
        destination = '/owner';
        if (newAccount) {
            destination = '/owner/verification';
        } else {
            try {
                const verification = await api('get', '/api/v1/owner/identity-verification', undefined, true);
                if (needsIdentityDocuments(verification.data)) {
                    destination = '/owner/verification';
                }
            } catch {
                // If the status cannot be loaded, allow the owner to open their dashboard.
            }
        }
    } else if (role === 'admin') {
        destination = '/admin';
    }

    window.location.assign(destination);
}

function nextStep(form) {
    document.getElementById('auth-message').hidden = true;
    form.dataset.step = 'verify';
    form.querySelector('[data-otp-fields]').disabled = false;
    form.querySelector('[data-verify-otp]').disabled = false;
    if (form.elements.email) form.elements.email.readOnly = true;
    if (form.elements.full_name) form.elements.full_name.readOnly = true;
    if (form.elements.phone) form.elements.phone.readOnly = true;
    form.querySelectorAll('[name=role]').forEach(input => input.disabled = true);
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
        await finishLogin(await api('post', form.getAttribute('action'), data));
        return;
    }

    if (form.dataset.step !== 'verify') {
        const result = await api('post', form.getAttribute('action'), data);
        if (flow === 'google-register' && result.data?.access_token) {
            await finishLogin(result, true);
            return;
        }
        nextStep(form);
        return;
    }

    if (flow === 'register') {
        await api('post', '/api/v1/auth/verify-email', data);
        // Verification succeeded; use the existing login API to enter the correct workspace.
        try {
            await finishLogin(await api('post', '/api/v1/auth/login', { email: data.email, password: data.password }), true);
        } catch {
            sessionStorage.setItem('baytak_login_notice', 'verified');
            window.location.assign('/login');
        }
    } else if (flow === 'reset') {
        await api('post', '/api/v1/auth/reset-password', data);
        sessionStorage.setItem('baytak_login_notice', 'reset');
        window.location.assign('/login');
    } else if (flow === 'admin') {
        await finishLogin(await api('post', '/api/v1/admin/auth/verify-otp', data));
    } else if (flow === 'google-register') {
        await finishLogin(await api('post', '/auth/google/verify', { code: data.code }), true);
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
        await api('post', '/auth/google/register', { role: data.role, phone: data.phone });
    }
    form.elements.code.value = '';
    message(page.dataset.otpSent);
}

async function withBusyForm(form, work) {
    if (form.dataset.busy) return;
    form.dataset.busy = 'true';
    const buttons = [...form.querySelectorAll('button')];
    const roles = form.querySelectorAll('[name=role]');
    buttons.forEach(button => button.disabled = true);
    roles.forEach(input => input.disabled = true);
    if (form.elements.phone) form.elements.phone.readOnly = true;
    try {
        await work();
    } catch (error) {
        if (phoneUnavailable(error) && form.dataset.step === 'verify' && form.elements.phone) {
            restartPhoneRegistration(form);
            showError(error, true);
        } else {
            showError(error);
        }
    } finally {
        buttons.forEach(button => button.disabled = button.matches('[data-verify-otp]') && form.dataset.step !== 'verify');
        if (form.dataset.step !== 'verify') {
            roles.forEach(input => input.disabled = false);
            if (form.elements.phone) form.elements.phone.readOnly = false;
        }
        delete form.dataset.busy;
    }
}

async function loadGoogle() {
    const loading = document.getElementById('google-loading');
    try {
        const result = await api('get', '/auth/google/session');
        document.getElementById('google-name').textContent = result.data.full_name;
        document.getElementById('google-email').textContent = result.data.email;
        const { action, requires_otp: requiresOtp } = result.data;
        if (action === 'login') {
            await finishLogin(await api('post', '/auth/google/login'));
            return;
        }
        document.getElementById('google-options').hidden = false;
        if (action === 'link') {
            document.querySelector('[data-google-link]').hidden = false;
        } else if (action === 'register') {
            const form = document.querySelector('[data-google-register]');
            form.hidden = false;
            if (!requiresOtp) {
                const button = form.querySelector('[data-start-otp]');
                button.textContent = button.dataset.directLabel;
            }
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
