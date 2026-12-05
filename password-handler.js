/**
 * StyleHub Step 29 — change customer password from existing Account Settings.
 * Uses the existing #change-password-button (previously disabled).
 * Does not replace account.php, style.css, or the profile handler.
 */
(() => {
    'use strict';

    function init() {
        const opener = document.querySelector('#change-password-button');
        if (!opener) return;

        let csrfToken = '';
        let busy = false;
        let panel = null;

        opener.disabled = true;
        opener.setAttribute('aria-expanded', 'false');

        const settings = document.querySelector('#account-settings');
        if (!settings) return;

        function show(text, isError = false) {
            const output = panel?.querySelector('#sh-password-message');
            if (!output) return;
            output.textContent = text;
            output.classList.toggle('sh-password-error', isError);
        }

        function buildForm() {
            const wrapper = document.createElement('div');
            wrapper.className = 'sh-password-panel';
            wrapper.id = 'sh-password-panel';
            wrapper.hidden = true;
            // Constant, developer-authored markup: no untrusted values injected.
            wrapper.innerHTML = `
                <form id="sh-change-password-form" autocomplete="on">
                    <h4>Change your password</h4>
                    <p>Use a unique password of at least 12 characters. You will sign in again afterward.</p>
                    <div class="sh-password-fields">
                        <label for="sh-current-password">Current password</label>
                        <input id="sh-current-password" name="current_password" type="password"
                               autocomplete="current-password" required>
                        <label for="sh-new-password">New password</label>
                        <input id="sh-new-password" name="new_password" type="password"
                               autocomplete="new-password" minlength="12" maxlength="72" required>
                        <label for="sh-confirm-password">Confirm new password</label>
                        <input id="sh-confirm-password" name="confirm_password" type="password"
                               autocomplete="new-password" minlength="12" maxlength="72" required>
                    </div>
                    <div class="sh-password-actions">
                        <button type="submit" class="btn btn-primary">Update Password</button>
                        <button type="button" class="btn btn-outline" id="sh-cancel-password">Cancel</button>
                    </div>
                    <p id="sh-password-message" role="status" aria-live="polite"></p>
                </form>`;
            settings.appendChild(wrapper);
            wrapper.querySelector('#sh-cancel-password').addEventListener('click', () => {
                if (busy) return;
                wrapper.querySelector('form').reset();
                show('');
                wrapper.hidden = true;
                opener.setAttribute('aria-expanded', 'false');
                opener.focus();
            });
            wrapper.querySelector('form').addEventListener('submit', async event => {
                event.preventDefault();
                if (busy || !csrfToken) return;
                const form = event.currentTarget;
                if (!form.reportValidity()) return;
                const submit = form.querySelector('button[type="submit"]');
                busy = true;
                submit.disabled = true;
                show('Updating password...');
                try {
                    const response = await fetch('api/change-password.php', {
                        method: 'POST',
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-Token': csrfToken
                        },
                        body: JSON.stringify({
                            current_password: form.elements.current_password.value,
                            new_password: form.elements.new_password.value,
                            confirm_password: form.elements.confirm_password.value
                        })
                    });
                    const result = await response.json();
                    if (!response.ok || !result.success) {
                        show(result.message || 'Password update failed.', true);
                        if (response.status === 403 || response.status === 401) {
                            csrfToken = '';
                        }
                        return;
                    }
                    form.reset();
                    show(result.message || 'Password updated. Sign in again.');
                    window.location.assign(result.redirect || 'login.html');
                } catch (error) {
                    show('Could not contact the password service.', true);
                } finally {
                    busy = false;
                    submit.disabled = false;
                }
            });
            return wrapper;
        }

        opener.addEventListener('click', () => {
            if (!csrfToken || busy) return;
            if (!panel) panel = buildForm();
            panel.hidden = !panel.hidden;
            opener.setAttribute('aria-expanded', String(!panel.hidden));
            if (!panel.hidden) panel.querySelector('#sh-current-password').focus();
        });

        // Enable the button only when the session/CSRF endpoint works.
        fetch('api/change-password.php?action=csrf', {
            credentials: 'same-origin',
            cache: 'no-store'
        })
            .then(async response => {
                const result = await response.json();
                if (!response.ok || !result.success || typeof result.csrf_token !== 'string') {
                    throw new Error('Password service unavailable');
                }
                csrfToken = result.csrf_token;
                opener.disabled = false;
            })
            .catch(() => {
                opener.disabled = true;
                opener.title = 'Password service unavailable. Check PHP backend.';
            });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();
