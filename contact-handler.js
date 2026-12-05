/* StyleHub Step 30 — connects existing Contact HTML form to api/contact.php.
 * PHP/MySQL is the source of truth; requires same-origin XAMPP hosting.
 */
(() => {
  "use strict";
  const endpoint = "api/contact.php";

  const init = async () => {
    const form = document.querySelector(
      "#contact-form, form[data-stylehub-contact], .contact-form-container form"
    );
    if (!form) return;

    const submitButton = form.querySelector('button[type="submit"], input[type="submit"]');
    let status = form.querySelector("#contact-form-status, .contact-form-status");
    if (!status) {
      status = document.createElement("p");
      status.id = "contact-form-status";
      status.className = "contact-form-status";
      form.appendChild(status);
    }
    status.setAttribute("role", "status");
    status.setAttribute("aria-live", "polite");

    const readField = (selectors) => {
      const field = form.querySelector(selectors);
      return field && typeof field.value === "string" ? field.value.trim() : "";
    };
    const say = (text, error = false) => {
      status.textContent = text;
      status.classList.toggle("is-error", error);
      status.classList.toggle("is-success", !error && !!text);
    };
    let csrfToken = "";
    let busy = false;
    if (submitButton) submitButton.disabled = true;

    try {
      const response = await fetch(`${endpoint}?action=csrf`, {
        credentials: "same-origin", cache: "no-store"
      });
      const data = await response.json();
      if (!response.ok || !data.success || typeof data.csrf_token !== "string") {
        throw new Error("CSRF token unavailable");
      }
      csrfToken = data.csrf_token;
      if (submitButton) submitButton.disabled = false;
    } catch (_) {
      say("Contact server unavailable. Open StyleHub through http://localhost/StyleHub/.", true);
      return;
    }

    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      if (busy || !csrfToken || !form.reportValidity()) return;

      const firstName = readField('[name="first_name"], #contact-first-name');
      const lastName = readField('[name="last_name"], #contact-last-name');
      const payload = {
        sender_name: readField('[name="sender_name"], [name="full_name"], [name="name"], #contact-name, #contact-full-name') || [firstName, lastName].filter(Boolean).join(" "),
        sender_email: readField('[name="sender_email"], [name="email"], #contact-email'),
        subject: readField('[name="subject"], #contact-subject'),
        message: readField('[name="message"], #contact-message'),
        website: readField('[name="website"]')
      };
      busy = true;
      if (submitButton) submitButton.disabled = true;
      say("Sending your message...");

      try {
        const response = await fetch(endpoint, {
          method: "POST",
          credentials: "same-origin",
          headers: {
            "Content-Type": "application/json",
            "X-CSRF-Token": csrfToken
          },
          body: JSON.stringify(payload)
        });
        const data = await response.json();
        if (!response.ok || !data.success) {
          say(data.message || "Unable to send your message.", true);
          if (response.status === 403) csrfToken = "";
          return;
        }
        form.reset();
        if (typeof data.csrf_token === "string") csrfToken = data.csrf_token;
        say(data.message || "Message saved successfully.");
      } catch (_) {
        say("Network error. Check XAMPP and try again.", true);
      } finally {
        busy = false;
        if (submitButton) submitButton.disabled = !csrfToken;
      }
    });
  };

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init, { once: true });
  } else {
    init();
  }
})();
