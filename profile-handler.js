/**
 * StyleHub Step 28 - Customer Profile Edit / Save / Cancel
 * Works with the existing account.php IDs from Steps 22/26.
 * Does not replace or edit the main CSS / shared script.js.
 */
(() => {
    'use strict';

    function initProfileEditor() {
        const container = document.querySelector('#customer-profile-form');
        const saveButton = document.querySelector('#update-profile-button');
        const feedback = document.querySelector('#profile-update-message');
        const first = document.querySelector('#profile-first-name');
        const last = document.querySelector('#profile-last-name');
        const email = document.querySelector('#profile-email');
        const phone = document.querySelector('#profile-phone');

        if (!container || !saveButton || !first || !last || !email || !phone) {
            return; // Not an account page or missing expected HTML elements.
        }

        const endpoint = 'api/profile.php';
        const fields = { first_name: first, last_name: last, email, phone };
        let csrfToken = '';
        let saved = null;
        let editing = false;
        let loading = true;

        const actions = saveButton.closest('.dashboard-form-actions') || saveButton.parentElement;
        const cancelButton = document.createElement('button');
        cancelButton.type = 'button';
        cancelButton.id = 'profile-cancel-button';
        cancelButton.className = 'btn btn-outline';
        cancelButton.textContent = 'Cancel';
        cancelButton.hidden = true;
        if (actions) actions.appendChild(cancelButton);

        function show(message, error = false) {
            if (!feedback) return;
            feedback.textContent = message;
            feedback.classList.toggle('sh-profile-error', error);
            feedback.classList.toggle('sh-profile-success', !error && !!message);
            feedback.setAttribute('role', 'status');
            feedback.setAttribute('aria-live', 'polite');
        }

        function getValues() {
            return {
                first_name: first.value.trim(),
                last_name: last.value.trim(),
                email: email.value.trim(),
                phone: phone.value.trim()
            };
        }

        function applyValues(data) {
            for (const [key, input] of Object.entries(fields)) {
                input.value = typeof data[key] === 'string' ? data[key] : '';
            }
        }

        function setEditable(value) {
            editing = value;
            for (const input of Object.values(fields)) {
                input.disabled = false;
                input.readOnly = !value;
            }
            container.classList.toggle('sh-profile-editing', value);
            saveButton.textContent = value ? 'Save Changes' : 'Edit Profile';
            cancelButton.hidden = !value;
            saveButton.disabled = loading || !csrfToken;
            if (value) first.focus();
        }

        function syncVisibleProfile(profile) {
            const firstNameElement = document.querySelector('#customer-display-name');
            const fullNameElement = document.querySelector('#customer-sidebar-name');
            const emailElement = document.querySelector('#customer-sidebar-email');

            if (firstNameElement) firstNameElement.textContent = profile.first_name;
            if (fullNameElement) fullNameElement.textContent = profile.full_name;
            if (emailElement) emailElement.textContent = profile.email;
        }

        async function readProfile() {
            saveButton.disabled = true;
            show('Loading your profile…');
            try {
                const response = await fetch(endpoint, {
                    method: 'GET',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { 'Accept': 'application/json' }
                });
                const result = await response.json();
                if (!response.ok || !result.success || !result.profile || !result.csrf_token) {
                    throw new Error(result.message || 'Unable to load profile.');
                }
                csrfToken = result.csrf_token;
                saved = result.profile;
                applyValues(saved);
                loading = false;
                setEditable(false);
                show('Your account details are up to date.');
            } catch (error) {
                loading = false;
                saveButton.disabled = true;
                show(error.message || 'Profile service is unavailable.', true);
            }
        }

        async function saveProfile() {
            if (loading || !editing || !csrfToken) return;

            const changes = getValues();
            if (changes.first_name.length < 2) {
                show('First name must have at least 2 characters.', true);
                first.focus();
                return;
            }
            if (!email.checkValidity()) {
                show('Please enter a valid email address.', true);
                email.focus();
                return;
            }

            loading = true;
            saveButton.disabled = true;
            cancelButton.disabled = true;
            show('Saving changes…');

            try {
                const response = await fetch(endpoint, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrfToken,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(changes)
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Could not save profile.');
                }

                csrfToken = result.csrf_token;
                saved = result.profile;
                applyValues(saved);
                syncVisibleProfile(saved);
                loading = false;
                setEditable(false);
                show('Profile updated successfully.');
            } catch (error) {
                loading = false;
                show(error.message || 'Unable to save profile.', true);
            } finally {
                cancelButton.disabled = false;
                saveButton.disabled = !csrfToken;
            }
        }

        saveButton.addEventListener('click', event => {
            event.preventDefault();
            if (loading || !csrfToken) return;
            if (!editing) {
                setEditable(true);
                show('Edit your details, then click Save Changes.');
            } else {
                void saveProfile();
            }
        });

        if (container.tagName === 'FORM') {
            container.addEventListener('submit', event => {
                event.preventDefault();
                if (editing) void saveProfile();
            });
        }

        cancelButton.addEventListener('click', () => {
            if (loading || !saved) return;
            applyValues(saved);
            setEditable(false);
            show('Changes cancelled.');
        });

        void readProfile();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initProfileEditor, { once: true });
    } else {
        initProfileEditor();
    }
})();
