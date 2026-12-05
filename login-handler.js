/* StyleHub customer login. Include after script.js on login.html. */
(() => {
    'use strict';

    async function setupLogin() {
        const form = document.querySelector('#login-form') ||
            [...document.forms].find(f =>
                f.querySelector('input[type="password"], input[name="password"], #login-password') &&
                f.querySelector('input[type="email"], input[name="email"], #login-email')
            );
        if (!form) return;

        const emailInput = form.querySelector('input[name="email"], #login-email, input[type="email"]');
        const passwordInput = form.querySelector('input[name="password"], #login-password, input[autocomplete="current-password"], input[type="password"]');
        const submit = form.querySelector('button[type="submit"], input[type="submit"], #login-submit-button, button:not([type])');

        let message = document.querySelector('#login-message, .login-message');
        if (!message) {
            message = document.createElement('p');
            message.id = 'login-message';
            form.prepend(message);
        }
        message.setAttribute('role', 'status');
        message.setAttribute('aria-live', 'polite');
        const show = (text, error = false) => {
            message.textContent = text;
            message.style.color = error ? '#B34242' : '#24724F';
        };

        if (submit) submit.disabled = true;
        if (!emailInput || !passwordInput) {
            show('Login form requires email and password fields.', true);
            return;
        }

        let csrfToken = '';
        try {
            const response = await fetch('auth/login.php?action=csrf', {
                credentials: 'same-origin', cache: 'no-store'
            });
            const data = await response.json();
            if (!response.ok || !data.success || !data.csrf_token) {
                throw new Error('CSRF endpoint unavailable');
            }
            csrfToken = data.csrf_token;
            if (submit) submit.disabled = false;
        } catch (error) {
            show('Login backend unavailable. Check the PHP server and auth/login.php.', true);
            return;
        }

        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (!csrfToken || !form.reportValidity()) return;
            if (submit) submit.disabled = true;
            show('Checking your account...');
            try {
                const response = await fetch('auth/login.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrfToken
                    },
                    body: JSON.stringify({
                        email: emailInput.value.trim(),
                        password: passwordInput.value
                    })
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    show(result.message || 'Login failed.', true);
                    return;
                }
                // The destination is a fixed, server-protected PHP page.
                window.location.assign('account.php');
            } catch (error) {
                show('Unable to contact the login server.', true);
            } finally {
                if (submit) submit.disabled = false;
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', setupLogin, { once: true });
    } else {
        setupLogin();
    }
})();
