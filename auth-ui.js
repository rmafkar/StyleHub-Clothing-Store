/*
 * StyleHub shared logged-in header and checkout experience.
 * Include after script.js on all public pages. On checkout.html,
 * include after checkout-handler.js to preserve its form setup.
 * Login status is checked against PHP/MySQL: never use localStorage
 * as proof that a customer is authenticated.
 */
(() => {
    'use strict';

    const STATUS_URL = 'auth/status.php';

    function setCustomerHeader(customer) {
        const name = String(customer.full_name || 'Customer').trim();
        const firstName = name.split(/\s+/u)[0] || 'Customer';

        // Reuse the website's existing button CSS, rather than redesigning it.
        const links = document.querySelectorAll(
            '.header-actions a.login-button, ' +
            '.header-actions a[href="login.html"]'
        );
        links.forEach(link => {
            link.href = 'account.php';
            link.textContent = `👤 ${firstName}`;
            link.setAttribute('aria-label', `My account: ${name}`);
            link.setAttribute('title', `My account: ${name}`);
            link.classList.add('account-header-link');
        });
    }

    function updateCheckoutGuestNotice(customer) {
        // This is only PRESENTATION. Checkout API must independently
        // require the PHP customer session and verify prices/stock.
        document.querySelectorAll('.guest-checkout-notice').forEach(notice => {
            const info = document.createElement('div');
            const heading = document.createElement('h3');
            const summary = document.createElement('p');

            heading.textContent = 'You are signed in';
            summary.textContent = `Ordering as ${customer.full_name}. Your order will appear in My Account.`;
            info.append(heading, summary);

            const accountLink = document.createElement('a');
            accountLink.href = 'account.php';
            accountLink.textContent = 'My Account';
            notice.replaceChildren(info, accountLink);
        });
    }

    function fillCheckoutFields(customer) {
        const form = document.querySelector('#checkout-form');
        if (!form) return;

        const values = [
            [['recipient_name', 'name', 'full_name', 'customer_name'], customer.full_name],
            [['email', 'customer_email'], customer.email],
            [['phone', 'customer_phone'], customer.phone]
        ];

        for (const [names, value] of values) {
            if (!value) continue;
            for (const fieldName of names) {
                const field = form.elements.namedItem(fieldName);
                if (field && typeof field.value === 'string' && !field.value.trim()) {
                    field.value = value;
                }
            }
        }
    }

    async function initializeAuthUI() {
        try {
            const response = await fetch(STATUS_URL, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Accept': 'application/json' }
            });
            if (!response.ok) return;
            const result = await response.json();

            if (!result.success || !result.authenticated || !result.customer) {
                return;  // Show the original Login/Guest UI when signed out.
            }

            setCustomerHeader(result.customer);
            updateCheckoutGuestNotice(result.customer);
            fillCheckoutFields(result.customer);
        } catch (error) {
            // Preserve the original static page if the server is unavailable.
            console.warn('[StyleHub] Unable to load login status.');
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initializeAuthUI, {once: true});
    } else {
        initializeAuthUI();
    }
})();
