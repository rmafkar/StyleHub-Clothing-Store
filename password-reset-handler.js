/** StyleHub Step 29 - single-use password reset interface. */
(() => {
    'use strict';

    async function init() {
        const feedback = document.querySelector('#sh-reset-feedback');
        const requestForm = document.querySelector('#sh-request-reset-form');
        const resetForm = document.querySelector('#sh-perform-reset-form');
        const title = document.querySelector('#sh-reset-title');
        const description = document.querySelector('#sh-reset-description');
        if (!feedback || !requestForm || !resetForm) return;

        const url = new URL(window.location.href);
        const token = url.searchParams.get('token') || '';
        const hasToken = /^[a-f0-9]{64}$/.test(token);
        const activeForm = hasToken ? resetForm : requestForm;
        activeForm.hidden = false;

        if (hasToken) {
            title.textContent = 'Choose a New Password';
            description.textContent = 'Your one-time reset link expires 30 minutes after creation.';
            // Keep reset token out of the URL and referrer after JS reads it.
            window.history.replaceState(null, '', url.pathname);
        }

        function show(message, error = false) {
            feedback.textContent = message;
            feedback.classList.toggle('error', error);
        }

        let csrfToken = '';
        const submit = activeForm.querySelector('button[type="submit"]');
        try {
            const res = await fetch('api/reset-password.php?action=csrf', {
                credentials: 'same-origin', cache: 'no-store'
            });
            const data = await res.json();
            if (!res.ok || !data.success || typeof data.csrf_token !== 'string') {
                throw new Error('Security service unavailable');
            }
            csrfToken = data.csrf_token;
            submit.disabled = false;
        } catch (error) {
            show('Password reset server unavailable. Check PHP/XAMPP.', true);
            return;
        }

        activeForm.addEventListener('submit', async event => {
            event.preventDefault();
            if (!csrfToken || !activeForm.reportValidity()) return;
            submit.disabled = true;
            show('Processing...');
            const payload = hasToken ? {
                action: 'reset',
                token,
                new_password: resetForm.elements.new_password.value,
                confirm_password: resetForm.elements.confirm_password.value
            } : {
                action: 'request',
                email: requestForm.elements.email.value.trim()
            };
            try {
                const response = await fetch('api/reset-password.php', {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrfToken
                    },
                    body: JSON.stringify(payload)
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    show(result.message || 'Unable to complete the request.', true);
                    return;
                }
                activeForm.reset();
                show(result.message || 'Request completed.');
                if (hasToken) {
                    // Do not retain the reset token after a successful submission.
                    window.location.assign(result.redirect || 'login.html');
                }
            } catch (error) {
                show('Cannot contact the password reset server.', true);
            } finally {
                submit.disabled = false;
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();
