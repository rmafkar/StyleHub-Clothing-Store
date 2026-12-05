
/* ============================================================
   STYLEHUB REGISTRATION FORM HANDLER
   File: register-handler.js
   ============================================================ */

(() => {
    "use strict";

    async function setupRegistration() {

        const form = document.querySelector(
            "#register-form"
        );

        if (!form) return;

        const submitButton = form.querySelector(
            'button[type="submit"], input[type="submit"]'
        );

        const messageElement = document.querySelector(
            "#register-message, .auth-message"
        );

        const endpoint = "auth/register.php";

        let csrfToken = "";

        function showMessage(text, isError = false) {
            if (!messageElement) return;

            messageElement.setAttribute(
                "role",
                "status"
            );

            messageElement.setAttribute(
                "aria-live",
                "polite"
            );

            messageElement.style.color = isError
                ? "#B34242"
                : "#24724F";

            messageElement.textContent = text;
        }

        function getField(...selectors) {
            for (const selector of selectors) {
                const field = form.querySelector(selector);

                if (
                    field &&
                    typeof field.value === "string"
                ) {
                    return field.value;
                }
            }

            return "";
        }

        if (submitButton) {
            submitButton.disabled = true;
        }

        /* Get CSRF token */

        try {
            const response = await fetch(
                `${endpoint}?action=csrf`,
                {
                    credentials: "same-origin",
                    cache: "no-store"
                }
            );

            if (!response.ok) {
                throw new Error(
                    "Backend unavailable"
                );
            }

            const data = await response.json();

            if (
                !data.success ||
                typeof data.csrf_token !== "string"
            ) {
                throw new Error(
                    "Invalid security token"
                );
            }

            csrfToken = data.csrf_token;

            if (submitButton) {
                submitButton.disabled = false;
            }

        } catch (error) {

            showMessage(
                "Registration server is unavailable. " +
                "Run the website through PHP localhost.",
                true
            );

            return;
        }

        /* Handle form submission */

        form.addEventListener(
            "submit",
            async event => {

                event.preventDefault();

                if (
                    !form.reportValidity() ||
                    !csrfToken
                ) {
                    return;
                }

                let fullName = getField(
                    '[name="full_name"]',
                    "#register-full-name",
                    "#full-name"
                );

                if (!fullName) {
                    fullName = [
                        getField(
                            '[name="first_name"]',
                            "#first-name"
                        ),
                        getField(
                            '[name="last_name"]',
                            "#last-name"
                        )
                    ].filter(Boolean).join(" ");
                }

                const payload = {
                    full_name: fullName,

                    email: getField(
                        '[name="email"]',
                        "#register-email"
                    ),

                    phone: getField(
                        '[name="phone"]',
                        "#register-phone"
                    ),

                    password: getField(
                        '[name="password"]',
                        "#register-password"
                    ),

                    confirm_password: getField(
                        '[name="confirm_password"]',
                        '[name="confirmPassword"]',
                        "#register-confirm-password"
                    )
                };

                if (submitButton) {
                    submitButton.disabled = true;
                }

                showMessage(
                    "Creating your account..."
                );

                try {
                    const response = await fetch(
                        endpoint,
                        {
                            method: "POST",

                            credentials: "same-origin",

                            headers: {
                                "Content-Type":
                                    "application/json",

                                "X-CSRF-Token":
                                    csrfToken
                            },

                            body: JSON.stringify(
                                payload
                            )
                        }
                    );

                    const result =
                        await response.json();

                    if (
                        !response.ok ||
                        !result.success
                    ) {
                        showMessage(
                            result.message ||
                            "Registration failed.",
                            true
                        );

                        return;
                    }

                    form.reset();

                    showMessage(
                        result.message ||
                        "Account created successfully."
                    );

                    // Login backend is not ready yet.
                    // Do not fake authentication.
                    csrfToken = "";

                    if (submitButton) {
                        submitButton.disabled = true;
                    }

                } catch (error) {

                    showMessage(
                        "Unable to contact the server. " +
                        "Please try again.",
                        true
                    );

                } finally {

                    if (
                        submitButton &&
                        csrfToken
                    ) {
                        submitButton.disabled = false;
                    }
                }
            }
        );
    }

    if (document.readyState === "loading") {
        document.addEventListener(
            "DOMContentLoaded",
            setupRegistration,
            { once: true }
        );
    } else {
        setupRegistration();
    }

})();
