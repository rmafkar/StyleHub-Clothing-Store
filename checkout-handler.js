(() => {
  "use strict";

  const CART_KEY = "stylehub_cart_v1";
  const RETRY_KEY = "stylehub_checkout_retry_v1";
  const CONFIRMATION_KEY = "stylehub_checkout_confirmation_v1";
  const ENDPOINT = "api/checkout.php";

  const $ = (selector, root = document) => root.querySelector(selector);
  const formatMoney = value => `LKR ${Number(value).toLocaleString("en-LK", {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;

  function init() {
    const form = $("#checkout-form");
    if (!form) return;
    const submit = $("#place-order-button, #checkout-submit-button, button[type='submit']", form);
    const status = $("#checkout-message, .checkout-message") || (() => {
      const p = document.createElement("p");
      p.className = "checkout-message";
      p.setAttribute("role", "status");
      form.append(p);
      return p;
    })();
    const setStatus = (message, error = false) => {
      status.textContent = message;
      status.style.color = error ? "#B34242" : "#24724F";
    };
    const linkLogin = () => {
      const a = document.createElement("a");
      a.href = "login.html";
      a.textContent = "Go to Login";
      a.className = "btn btn-outline";
      status.append(" ", a);
    };

    let csrf = "";
    let quote = null;
    let busy = false;
    let quoteVersion = 0;
    if (submit) submit.disabled = true;

    // Existing checkout.html may already have some delivery fields.
    // Add only fields missing from that HTML; preserve all existing layout.
    const fields = [
      {name: "recipient_name", label: "Recipient name", aliases: ["name", "full_name", "customer_name"], required: true, autocomplete: "name"},
      {name: "phone", label: "Phone number", aliases: ["customer_phone"], required: true, autocomplete: "tel"},
      {name: "address_line1", label: "Address line 1", aliases: ["address", "street_address"], required: true, autocomplete: "address-line1"},
      {name: "address_line2", label: "Address line 2 (optional)", aliases: [], required: false, autocomplete: "address-line2"},
      {name: "city", label: "City", aliases: [], required: true, autocomplete: "address-level2"},
      {name: "district", label: "District (optional)", aliases: ["province"], required: false, autocomplete: "address-level1"},
      {name: "postal_code", label: "Postal code (optional)", aliases: ["zip_code"], required: false, autocomplete: "postal-code"},
      {name: "customer_notes", label: "Order notes (optional)", aliases: ["notes"], required: false, autocomplete: "off"},
    ];

    const getField = spec => {
      for (const name of [spec.name, ...spec.aliases]) {
        const input = form.elements.namedItem(name);
        if (input && typeof input.value === "string") return input;
      }
      return null;
    };

    const fieldset = document.createElement("fieldset");
    fieldset.className = "checkout-fieldset";
    const legend = document.createElement("legend");
    legend.textContent = "Delivery information";
    fieldset.append(legend);
    let added = 0;
    for (const spec of fields) {
      if (getField(spec)) continue;
      const group = document.createElement("div");
      group.className = "form-group";
      const label = document.createElement("label");
      const input = spec.name === "customer_notes"
        ? document.createElement("textarea")
        : document.createElement("input");
      input.id = `secure-${spec.name}`;
      input.name = spec.name;
      if (input.tagName === "INPUT") input.type = spec.name === "phone" ? "tel" : "text";
      input.required = spec.required;
      input.autocomplete = spec.autocomplete;
      input.maxLength = spec.name === "customer_notes" ? 2000 :
        spec.name === "recipient_name" ? 120 : spec.name === "phone" ? 25 :
        spec.name.startsWith("address") ? 190 : spec.name === "postal_code" ? 20 : 100;
      label.htmlFor = input.id;
      label.textContent = spec.label;
      group.append(label, input);
      fieldset.append(group);
      added++;
    }
    if (added) form.prepend(fieldset);

    // Card payments are intentionally NOT implemented. Never collect card details here.
    const payment = form.elements.namedItem("payment_method");
    if (!payment) {
      const info = document.createElement("p");
      info.className = "checkout-payment-notice";
      info.textContent = "Payment: Cash on delivery (demo). No online payment is processed. Shipping fee: LKR 0.00 (demo only).";
      form.append(info);
    }

    function readCart() {
      let raw;
      try { raw = JSON.parse(localStorage.getItem(CART_KEY) || "[]"); }
      catch (_) { throw new Error("Unable to read your cart. Refresh the page."); }
      if (!Array.isArray(raw) || raw.length === 0 || raw.length > 20) {
        throw new Error("Your cart is empty or contains too many items.");
      }
      return raw.map(row => ({
        id: row.id,
        quantity: row.quantity,
        size: row.size,
        color: row.color || "Standard"
      }));
    }

    async function callApi(payload) {
      const response = await fetch(ENDPOINT, {
        method: "POST",
        credentials: "same-origin",
        cache: "no-store",
        headers: {"Content-Type": "application/json", "X-CSRF-Token": csrf},
        body: JSON.stringify(payload),
      });
      let data;
      try { data = await response.json(); }
      catch (_) { throw new Error(`Unexpected server response (HTTP ${response.status}).`); }
      if (!response.ok || !data.success) {
        const error = new Error(data.message || "Checkout failed.");
        error.httpStatus = response.status;
        throw error;
      }
      return data;
    }

    function showQuote(result) {
      const list = $("#checkout-summary-items, .checkout-summary-items");
      if (list) {
        list.replaceChildren();
        for (const item of result.items) {
          const row = document.createElement("div");
          row.className = "summary-row";
          const label = document.createElement("span");
          label.textContent = `${item.name} (${item.size}, ${item.color}) × ${item.quantity}`;
          const price = document.createElement("strong");
          price.textContent = formatMoney(item.line_total);
          row.append(label, price);
          list.append(row);
        }
      }
      document.querySelectorAll("#checkout-subtotal, [data-checkout-subtotal]")
        .forEach(el => { el.textContent = formatMoney(result.subtotal); });
      document.querySelectorAll("#checkout-total, [data-checkout-total]")
        .forEach(el => { el.textContent = formatMoney(result.total); });
      setStatus("Prices and stock verified against MySQL. Complete the delivery form.");
    }

    async function refreshQuote() {
      const version = ++quoteVersion;
      quote = null;
      if (submit) submit.disabled = true;
      if (!csrf) return;
      try {
        const data = await callApi({action: "quote", cart: readCart()});
        if (version !== quoteVersion) return;
        quote = data.quote;
        showQuote(quote);
        if (submit && !busy) submit.disabled = false;
      } catch (err) {
        if (version !== quoteVersion) return;
        setStatus(err.message || "Could not verify checkout.", true);
        if (err.httpStatus === 401) linkLogin();
      }
    }

    const getOrCreateId = cart => {
      const fingerprint = JSON.stringify(cart);
      try {
        const stored = JSON.parse(sessionStorage.getItem(RETRY_KEY) || "null");
        if (stored && stored.fingerprint === fingerprint && /^[a-f0-9]{32}$/.test(stored.id)) {
          return stored.id;
        }
      } catch (_) { /* Start a new request. */ }
      if (!window.crypto || typeof crypto.getRandomValues !== "function") {
        throw new Error("Your browser cannot generate a secure request ID.");
      }
      const bytes = crypto.getRandomValues(new Uint8Array(16));
      const id = Array.from(bytes, b => b.toString(16).padStart(2, "0")).join("");
      sessionStorage.setItem(RETRY_KEY, JSON.stringify({id, fingerprint}));
      return id;
    };

    // Capture before the old script.js demo submit listener, which intentionally
    // blocked orders in the prototype. Keep original script.js unchanged.
    form.addEventListener("submit", async event => {
      event.preventDefault();
      event.stopImmediatePropagation();
      if (busy || !csrf || !quote || !form.reportValidity()) return;
      const cart = readCart();
      const shipping = {};
      for (const spec of fields) {
        shipping[spec.name] = getField(spec)?.value.trim() || "";
      }
      shipping.payment_method = form.elements.namedItem("payment_method")?.value || "cash_on_delivery";
      busy = true;
      if (submit) submit.disabled = true;
      setStatus("Saving your order securely...");
      try {
        const result = await callApi({
          action: "place",
          request_id: getOrCreateId(cart),
          expected_total: quote.total,
          cart,
          shipping,
        });
        localStorage.setItem(CART_KEY, "[]");
        sessionStorage.removeItem(RETRY_KEY);
        quote = null;
        form.querySelectorAll("input, select, textarea").forEach(field => { field.disabled = true; });
        setStatus(`Order saved! Number: ${result.order_number}. Payment is still unpaid.`);
        const link = document.createElement("a");
        link.href = "account.php#account-orders";
        link.textContent = "View My Orders";
        link.className = "btn btn-primary";
        status.append(" ", link);
        const summary = $("#checkout-summary-items, .checkout-summary-items");
        if (summary) summary.replaceChildren();
      } catch (err) {
        setStatus(err.message || "Order could not be saved.", true);
        if (err.httpStatus === 401) linkLogin();
        if (submit && quote) submit.disabled = false;
      } finally {
        busy = false;
      }
    }, {capture: true});

    window.addEventListener("storage", event => {
      if (event.key === CART_KEY && csrf && !busy) {
        // The prototype script may repaint a local-only price first.
        // Restore the server-verified summary after its storage handler.
        queueMicrotask(refreshQuote);
      }
    });

    (async () => {
      try {
        const response = await fetch(`${ENDPOINT}?action=csrf`, {
          credentials: "same-origin", cache: "no-store"
        });
        const data = await response.json();
        if (!response.ok || !data.success || !data.csrf_token) {
          const error = new Error(data.message || "Please sign in before checkout.");
          error.httpStatus = response.status;
          throw error;
        }
        csrf = data.csrf_token;
        await refreshQuote();
      } catch (error) {
        setStatus(error.message || "Checkout server unavailable.", true);
        if (error.httpStatus === 401) linkLogin();
      }
    })();
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init, {once: true});
  } else {
    init();
  }
})();
