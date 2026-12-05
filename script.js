/* ============================================================
   STYLEHUB CLOTHING STORE — SHARED JAVASCRIPT v26.2
   Works with original style.css and the existing HTML pages.
   Front-end interactions only. PHP/MySQL handle authentication,
   payments, orders, stock verification, and admin operations.
   ============================================================ */

(() => {
  "use strict";

  // Prevent accidental double initialization if script.js is included twice.
  if (window.__stylehubSharedInitialized) return;
  window.__stylehubSharedInitialized = true;

  // Add only when JavaScript is available, enabling the CSS mobile controls.
  document.documentElement.classList.add("js");

  const CART_KEY = "stylehub_cart_v1";
  const MAX_QUANTITY = 99;
  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
  const money = amount => `LKR ${new Intl.NumberFormat("en-LK", {
    minimumFractionDigits: Number(amount) % 1 === 0 ? 0 : 2,
    maximumFractionDigits: 2
  }).format(Number(amount) || 0)}`;
  const baseUrl = new URL('.', document.currentScript?.src || window.location.href);
  const PRODUCTS_API = new URL('api/products.php', baseUrl).href;

  // Step 26: Product data comes from MySQL via api/products.php.
  // Never fall back to hard-coded demo prices when the API fails.
  let catalog = [];
  let catalogLoaded = false;
  let catalogError = null;

  const findProduct = id => catalog.find(item => item.id === String(id));
  const clampQuantity = value => Math.min(MAX_QUANTITY, Math.max(1, Math.trunc(Number(value) || 1)));

  function node(tag, className = "", text = "") {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (text) element.textContent = text;
    return element;
  }

  function announce(element, message, isError = false) {
    if (!element) return;
    element.setAttribute("role", "status");
    element.setAttribute("aria-live", "polite");
    element.style.color = isError ? "#B34242" : "#24724F";
    element.textContent = message;
  }

  /* ------------------------------------------------------------
     01. MOBILE NAVIGATION
     ------------------------------------------------------------ */
  function initMobileNavigation() {
    const toggle = $("#mobile-menu-toggle, .mobile-menu-toggle");
    const navigation = $("#main-navigation, .main-navigation");
    if (!toggle || !navigation) return;

    const setOpen = open => {
      navigation.classList.toggle("is-open", open);
      toggle.setAttribute("aria-expanded", String(open));
      toggle.setAttribute("aria-label", open ? "Close navigation menu" : "Open navigation menu");
    };

    toggle.addEventListener("click", () => {
      setOpen(toggle.getAttribute("aria-expanded") !== "true");
    });

    navigation.addEventListener("click", event => {
      if (event.target.closest("a")) setOpen(false);
    });

    document.addEventListener("keydown", event => {
      if (event.key === "Escape") setOpen(false);
    });

    document.addEventListener("click", event => {
      if (!toggle.contains(event.target) && !navigation.contains(event.target)) {
        setOpen(false);
      }
    });
  }

  /* ------------------------------------------------------------
     02. PASSWORD VISIBILITY AND REGISTER VALIDATION
     ------------------------------------------------------------ */
  function initPasswordControls() {
    $$(".password-toggle").forEach(button => {
      const inputId = button.getAttribute("aria-controls");
      const input = inputId ? document.getElementById(inputId) : null;
      if (!input) return;

      button.addEventListener("click", () => {
        const visible = input.type === "password";
        input.type = visible ? "text" : "password";
        button.textContent = visible ? "Hide" : "Show";
        button.setAttribute("aria-pressed", String(visible));
        button.setAttribute("aria-label", visible ? "Hide password" : "Show password");
      });
    });

    const register = $("#register-form");
    if (!register) return;

    const password = $("#register-password", register);
    const confirm = $("#register-confirm-password", register);
    const message = $("#register-message");
    if (!password || !confirm) return;

    const verify = () => {
      const mismatch = confirm.value.length > 0 && password.value !== confirm.value;
      confirm.setCustomValidity(mismatch ? "Passwords do not match." : "");
      if (mismatch) announce(message, "Passwords do not match.", true);
      else if (message && message.textContent === "Passwords do not match.") message.textContent = "";
    };

    password.addEventListener("input", verify);
    confirm.addEventListener("input", verify);

    // Registration stays disabled until the secure PHP endpoint exists.
  }

  /* ------------------------------------------------------------
     03. LOCAL CART STORAGE
     ------------------------------------------------------------ */
  let fallbackCart = [];
  let storageAvailable = true;

  function sanitizeCart(raw) {
    if (!Array.isArray(raw)) return [];
    return raw.flatMap(item => {
      // Keep unavailable products in storage so the customer can remove them.
      // Never silently turn an invalid/missing item into an order.
      if (!item || !/^\d+$/.test(String(item.id ?? ''))) return [];
      return [{
        id: String(item.id),
        quantity: clampQuantity(item.quantity),
        size: String(item.size || "One Size").slice(0, 30),
        color: String(item.color || "").slice(0, 40)
      }];
    });
  }

  function getCart() {
    if (!storageAvailable) return sanitizeCart(fallbackCart);
    try {
      const stored = window.localStorage.getItem(CART_KEY);
      return stored ? sanitizeCart(JSON.parse(stored)) : [];
    } catch (_) {
      storageAvailable = false;
      return sanitizeCart(fallbackCart);
    }
  }

  function setCart(cart) {
    const cleaned = sanitizeCart(cart);
    fallbackCart = cleaned;
    try {
      window.localStorage.setItem(CART_KEY, JSON.stringify(cleaned));
    } catch (_) {
      storageAvailable = false; // Use current-page memory if browser storage is restricted.
    }
    updateCartBadge();
  }

  function cartQuantity(cart = getCart()) {
    return cart.reduce((sum, item) => sum + item.quantity, 0);
  }

  function cartSubtotal(cart = getCart()) {
    return cart.reduce((sum, item) => {
      const product = findProduct(item.id);
      return sum + (product ? product.price * item.quantity : 0);
    }, 0);
  }

  function updateCartBadge() {
    const count = cartQuantity();
    $$("#cart-count, .cart-count").forEach(badge => {
      badge.textContent = String(count);
      badge.setAttribute("aria-label", `${count} items in cart`);
    });
  }

  function findVariant(product, size, color = 'Standard') {
    if (!product || !Array.isArray(product.variants)) return null;
    return product.variants.find(variant =>
      variant.size === size && variant.color === (color || 'Standard')
    ) || null;
  }

  function lineIsAvailable(item) {
    const product = findProduct(item.id);
    const variant = findVariant(product, item.size, item.color);
    return !!variant && variant.stock >= item.quantity && variant.stock > 0;
  }

  function addToCart(id, quantity = 1, size = 'One Size', color = 'Standard') {
    if (!catalogLoaded) return false;
    const product = findProduct(id);
    const variant = findVariant(product, size, color);
    if (!variant || variant.stock < 1) return false;

    const cart = getCart();
    const requested = clampQuantity(quantity);
    const storedColor = variant.color === 'Standard' ? '' : variant.color;
    const existing = cart.find(item =>
      item.id === product.id && item.size === size &&
      (item.color || 'Standard') === variant.color
    );
    const combined = requested + (existing?.quantity || 0);
    if (combined > variant.stock || combined > MAX_QUANTITY) return false;
    if (existing) existing.quantity = combined;
    else cart.push({id: product.id, quantity: requested, size, color: storedColor});
    setCart(cart);
    return true;
  }

  async function loadCatalog() {
    const response = await fetch(PRODUCTS_API, {
      credentials: 'same-origin', cache: 'no-store',
      headers: {'Accept': 'application/json'}
    });
    if (!response.ok) throw new Error(`Product API HTTP ${response.status}`);
    const payload = await response.json();
    if (!payload || payload.success !== true || !Array.isArray(payload.products)) {
      throw new Error('Invalid product API response');
    }

    catalog = payload.products.map(raw => {
      const image = typeof raw.image === 'string' &&
        /^images\/(?:[a-z0-9_-]+\/)*[a-z0-9_-][a-z0-9._-]*\.(?:jpg|jpeg|png|webp)$/i.test(raw.image)
        ? raw.image : '';
      const variants = Array.isArray(raw.variants) ? raw.variants.map(v => ({
        size: String(v.size || ''),
        color: String(v.color || 'Standard'),
        stock: Math.max(0, Math.floor(Number(v.stock) || 0))
      })).filter(v => v.size) : [];
      return {
        id: String(raw.id),
        name: String(raw.name || 'Unnamed product'),
        category: String(raw.category || 'other').toLowerCase(),
        description: String(raw.description || ''),
        price: Number(raw.price),
        image, variants,
        sizes: [...new Set(variants.map(v => v.size))],
        available: variants.some(v => v.stock > 0)
      };
    }).filter(p => /^\d+$/.test(p.id) && Number.isFinite(p.price) && p.price >= 0);
    catalogLoaded = true;
    document.documentElement.dataset.stylehubCatalog = 'mysql-v26-1';
    console.info('[StyleHub v26.2] MySQL catalogue loaded:', catalog.length, 'products');
  }

  function buildProductCard(product) {
    const card = node('article', 'product-card');
    card.dataset.productId = product.id;
    card.dataset.name = product.name;
    card.dataset.category = product.category;
    card.dataset.price = String(product.price);
    card.dataset.sizes = product.sizes.join(',');

    const link = node('a', 'product-image-link');
    link.href = `product.html?id=${encodeURIComponent(product.id)}`;
    const picture = node('div', 'product-image');
    if (product.image) {
      const img = node('img');
      img.src = product.image;
      img.alt = product.name;
      img.loading = 'lazy';
      img.addEventListener('error', () => {
        img.remove();
        picture.appendChild(node('span', 'shop-no-image', 'Image unavailable'));
      }, {once: true});
      picture.appendChild(img);
    } else {
      picture.appendChild(node('span', 'shop-no-image', 'Image coming soon'));
    }
    link.appendChild(picture);
    const info = node('div', 'product-info');
    const title = node('h3', 'product-name');
    const nameLink = node('a', '', product.name);
    nameLink.href = link.href;
    title.appendChild(nameLink);
    info.append(title, node('p', 'product-price', money(product.price)));
    if (!product.available) {
      card.classList.add('product-sold-out');
      info.appendChild(node('span', 'shop-stock-label', 'Out of stock'));
    }
    card.append(link, info);
    return card;
  }

  function renderProductGrid() {
    const grid = $('.shop-product-grid, #product-grid');
    if (!grid) return;
    grid.replaceChildren(...catalog.map(buildProductCard));
    const empty = $('#no-products, .no-products');
    if (empty) empty.hidden = catalog.length > 0;
    const count = $('#product-results, #product-results-count, .product-results');
    if (count) count.textContent = `${catalog.length} products found`;
  }

  /* ------------------------------------------------------------
     04. PRODUCTS: SEARCH, CATEGORY, SIZE, PRICE, SORT
     ------------------------------------------------------------ */
  function initProductFilters() {
    const grid = $(".shop-product-grid, #product-grid");
    const form = $("#product-filter-form");
    if (!grid || !form) return;

    const cards = $$(".product-card[data-product-id]", grid);
    cards.forEach((card, index) => {
      card.dataset.originalIndex = String(index);
    });

    const search = $('input[type="search"], input[name="search"]', form);
    const sort = $("#product-sort, #sort-products, .sort-select, select[name='sort']");
    const noResults = $("#no-products, .no-products");
    const countText = $("#product-results, #product-results-count, .product-results");

    function applyFilters() {
      const searchTerm = (search?.value || "").trim().toLowerCase();
      const category = $('input[name="category"]:checked', form)?.value.toLowerCase() || "all";
      // "All Sizes" is a wildcard, NOT an actual product size.
      const chosenSizes = $$('input[name="size"]:checked, input[name="sizes"]:checked', form)
        .map(input => String(input.value).trim().toUpperCase())
        .filter(size => !["ALL", "ANY", "*", ""].includes(size));
      const minimum = Number($('input[name="min_price"], #min-price', form)?.value || 0);
      const maximumRaw = $('input[name="max_price"], #max-price', form)?.value;
      // Blank or 0 means no maximum price restriction.
      const maximumNumber = Number(maximumRaw);
      const maximum = maximumRaw && Number.isFinite(maximumNumber) && maximumNumber > 0
        ? maximumNumber : Infinity;

      const visible = cards.filter(card => {
        const product = findProduct(card.dataset.productId);
        const name = (card.dataset.name || product?.name || "").toLowerCase();
        const type = (card.dataset.category || product?.category || "").toLowerCase();
        const price = Number(card.dataset.price || product?.price || 0);
        const sizes = (card.dataset.sizes || product?.sizes.join(",") || "")
          .toUpperCase().split(/[\s,|/]+/);
        const matches = name.includes(searchTerm)
          && (category === "all" || category === type)
          && (!chosenSizes.length || chosenSizes.some(size => sizes.includes(size)))
          && price >= (Number.isFinite(minimum) ? minimum : 0)
          && price <= (Number.isFinite(maximum) ? maximum : Infinity);
        card.hidden = !matches;
        return matches;
      });

      const mode = (sort?.value || "default").toLowerCase();
      const sorted = [...cards].sort((a, b) => {
        const aPrice = Number(a.dataset.price || findProduct(a.dataset.productId)?.price || 0);
        const bPrice = Number(b.dataset.price || findProduct(b.dataset.productId)?.price || 0);
        const aName = a.dataset.name || findProduct(a.dataset.productId)?.name || "";
        const bName = b.dataset.name || findProduct(b.dataset.productId)?.name || "";
        if (["price-low", "price_asc", "low-to-high", "price-asc"].includes(mode)) return aPrice - bPrice;
        if (["price-high", "price_desc", "high-to-low", "price-desc"].includes(mode)) return bPrice - aPrice;
        if (["name-asc", "name", "alphabetical", "a-z"].includes(mode)) return aName.localeCompare(bName);
        if (["name-desc", "z-a"].includes(mode)) return bName.localeCompare(aName);
        return Number(a.dataset.originalIndex) - Number(b.dataset.originalIndex);
      });
      sorted.forEach(card => grid.appendChild(card));

      if (noResults) noResults.hidden = visible.length > 0;
      if (countText) countText.textContent = `${visible.length} product${visible.length === 1 ? "" : "s"} found`;
    }

    form.addEventListener("submit", event => {
      event.preventDefault();
      applyFilters();
    });
    form.addEventListener("input", applyFilters);
    form.addEventListener("change", applyFilters);
    form.addEventListener("reset", () => requestAnimationFrame(applyFilters));
    sort?.addEventListener("change", applyFilters);

    const clearButton = $("#clear-filters, .clear-filters");
    clearButton?.addEventListener("click", event => {
      event.preventDefault();
      form.reset();
      if (sort) sort.selectedIndex = 0;
      applyFilters();
    });

    const params = new URLSearchParams(window.location.search);
    const initialCategory = params.get("category")?.toLowerCase();
    if (initialCategory) {
      const radio = $$('input[name="category"]', form)
        .find(input => input.value.toLowerCase() === initialCategory);
      if (radio) radio.checked = true;
    }
    applyFilters();

    const filterToggle = $(".mobile-filter-toggle, #mobile-filter-toggle");
    const sidebar = $(".shop-sidebar");
    filterToggle?.addEventListener("click", () => {
      if (!sidebar) return;
      const isOpen = sidebar.classList.toggle("is-open");
      filterToggle.setAttribute("aria-expanded", String(isOpen));
    });
  }

  /* ------------------------------------------------------------
     05. PRODUCT DETAILS AND ADD TO CART
     ------------------------------------------------------------ */
  function initProductDetails() {
    const form = $('#add-to-cart-form');
    if (!form) return;
    const requestedId = new URLSearchParams(location.search).get('id') || '1';
    const product = findProduct(requestedId);
    const status = $('#product-action-message, .product-action-message');
    const submit = $('button[type="submit"]', form);

    if (!product) {
      announce(status, 'This product is unavailable. Please return to Products.', true);
      if (submit) submit.disabled = true;
      return;
    }

    const title = $('#product-name, #product-title, .product-detail-title, [data-product-name]');
    let price = $('#product-price, #product-detail-price, .product-detail-price, .product-details-content .product-price, [data-product-price]');
    const category = $('#product-category, .product-detail-category, [data-product-category]');
    const description = $('#product-short-description, .product-short-description, [data-product-description]');
    const breadcrumb = $('.product-breadcrumb-section .breadcrumb [aria-current="page"]');
    const mainImage = $('img#product-main-image, #product-main-image img, .product-main-image img, img[data-product-image]');
    // Don't leave a hard-coded demo price if a custom HTML variant lacks the expected selector.
    if (!price) {
      const content = $('.product-details-content, .product-detail-content');
      if (content) {
        price = node('p', 'product-detail-price');
        content.insertBefore(price, form);
      }
    }

    if (title) title.textContent = product.name;
    if (price) price.textContent = money(product.price);
    if (category) category.textContent = product.category === 'men'
      ? "Men's Clothing" : product.category === 'women' ? "Women's Clothing" : product.category;
    if (description) description.textContent = product.description || 'StyleHub clothing collection.';
    if (breadcrumb) breadcrumb.textContent = product.name;
    if (mainImage) {
      const imageContainer = mainImage.closest('.product-main-image, .product-gallery-main, .product-image') || mainImage.parentElement;
      const showImageFallback = () => {
        mainImage.hidden = true;
        if (!imageContainer || imageContainer.querySelector('.shop-live-image-fallback')) return;
        const fallback = node('div', 'shop-live-image-fallback', 'Product image coming soon');
        fallback.setAttribute('role', 'img');
        fallback.setAttribute('aria-label', `${product.name} image not available`);
        imageContainer.appendChild(fallback);
      };
      mainImage.alt = product.name;
      if (product.image) {
        mainImage.addEventListener('error', showImageFallback, {once:true});
        mainImage.src = new URL(product.image, baseUrl).href;
        if (mainImage.complete && mainImage.naturalWidth === 0) showImageFallback();
      } else {
        mainImage.removeAttribute('src');
        showImageFallback();
      }
    }
    document.title = `${product.name} | StyleHub`;

    // The old static photo thumbnails/specs belong to Cotton Shirt only.
    // Until product_images is connected, don't mislabel the active product.
    const thumbnails = $('.product-thumbnail-gallery');
    if (thumbnails) thumbnails.hidden = true;
    const specs = $('.product-information-section');
    if (specs) specs.hidden = true;

    const sizeSelect = $('select[name="size"], #product-size, #size-select', form);
    let colorSelect = $('select[name="color"], select[name="colour"], #product-color', form);
    if (!colorSelect) {
      // Some versions of the HTML have no colour dropdown at all.
      const wrapper = node('div', 'product-option-group shop-live-colour');
      const label = node('label', '', 'Colour');
      colorSelect = node('select');
      colorSelect.id = 'shop-live-colour';
      colorSelect.name = 'color';
      label.htmlFor = colorSelect.id;
      wrapper.append(label, colorSelect);
      const qtyWrap = $('.quantity-selector', form);
      if (qtyWrap) form.insertBefore(wrapper, qtyWrap);
      else form.prepend(wrapper);
    }

    const quantity = $('input[name="quantity"], #product-quantity, .quantity-input', form);
    const uniqueSizes = [...new Set(product.variants.map(v => v.size))];
    const availableSizes = uniqueSizes.filter(size =>
      product.variants.some(v => v.size === size && v.stock > 0));
    if (sizeSelect) {
      sizeSelect.replaceChildren();
      if (availableSizes.length > 1) {
        const placeholder = node('option', '', 'Choose a size');
        placeholder.value = '';
        placeholder.selected = true;
        placeholder.disabled = true;
        sizeSelect.appendChild(placeholder);
      }
      uniqueSizes.forEach(size => {
        const option = node('option', '', size);
        option.value = size;
        option.disabled = !product.variants.some(v => v.size === size && v.stock > 0);
        sizeSelect.appendChild(option);
      });
      sizeSelect.required = availableSizes.length > 1;
      if (availableSizes.length === 1) sizeSelect.value = availableSizes[0];
    }

    function updateColours() {
      const size = sizeSelect?.value || uniqueSizes[0] || '';
      const colors = [...new Set(product.variants
        .filter(v => v.size === size && v.stock > 0)
        .map(v => v.color))];
      const oldValue = colorSelect.value;
      colorSelect.replaceChildren();
      if (colors.length > 1) {
        const placeholder = node('option', '', 'Choose a colour');
        placeholder.value = '';
        placeholder.disabled = true;
        colorSelect.appendChild(placeholder);
      }
      colors.forEach(color => {
        const option = node('option', '', color);
        option.value = color;
        colorSelect.appendChild(option);
      });
      const previousAvailable = colors.includes(oldValue);
      colorSelect.value = previousAvailable ? oldValue : (colors.length === 1 ? colors[0] : '');
      colorSelect.required = colors.length > 1;
      colorSelect.disabled = colors.length === 0;
      const wrapper = colorSelect.closest('.product-option-group');
      if (wrapper) wrapper.hidden = colors.length === 0;
      updateQuantity();
    }

    function updateQuantity() {
      const size = sizeSelect?.value || uniqueSizes[0] || '';
      const color = colorSelect.value || 'Standard';
      const variant = findVariant(product, size, color);
      const available = variant?.stock || 0;
      if (quantity) {
        quantity.max = String(Math.min(MAX_QUANTITY, Math.max(1, available)));
        if (available > 0 && Number(quantity.value) > available) quantity.value = String(available);
      }
      if (submit) submit.disabled = available < 1;
      if (!product.available) announce(status, 'Out of stock.', true);
      else if (available === 0 && size && colorSelect.value) announce(status, 'This combination is unavailable.', true);
      else if (status) status.textContent = '';
    }

    sizeSelect?.addEventListener('change', updateColours);
    colorSelect.addEventListener('change', updateQuantity);
    quantity?.addEventListener('change', () => {
      const max = Number(quantity.max) || MAX_QUANTITY;
      quantity.value = String(Math.min(max, clampQuantity(quantity.value)));
    });
    form.addEventListener('click', event => {
      const plus = event.target.closest('.quantity-increase, .quantity-plus, [data-quantity-increase]');
      const minus = event.target.closest('.quantity-decrease, .quantity-minus, [data-quantity-decrease]');
      if (!quantity || (!plus && !minus)) return;
      event.preventDefault();
      const max = Number(quantity.max) || MAX_QUANTITY;
      quantity.value = String(Math.min(max, clampQuantity(Number(quantity.value) + (plus ? 1 : -1))));
    });

    form.addEventListener('submit', event => {
      event.preventDefault();
      if (!form.reportValidity()) return;
      const size = sizeSelect?.value || uniqueSizes[0];
      const color = colorSelect.value || 'Standard';
      const variant = findVariant(product, size, color);
      if (!variant || variant.stock < 1) {
        announce(status, 'Selected size/colour is no longer available.', true);
        return;
      }
      const value = Math.min(Number(quantity?.value || 1), MAX_QUANTITY);
      if (!addToCart(product.id, value, size, color)) {
        announce(status, 'Not enough stock for that quantity. Check your cart.', true);
        return;
      }
      announce(status, `${product.name} added to your cart.`);
    });
    updateColours();
  }

  /* ------------------------------------------------------------
     06. CART PAGE RENDERING AND QUANTITIES
     ------------------------------------------------------------ */
  function renderCart() {
    const layout = $('#cart-layout');
    if (!layout) return;
    const empty = $('#empty-cart, #cart-empty-state, .empty-cart');
    const cart = getCart();
    const hasItems = cart.length > 0;
    layout.hidden = !hasItems;
    if (empty) empty.hidden = hasItems;
    let list = $('#cart-items-list, #cart-items, [data-cart-items]');
    const container = $('.cart-items-container');
    if (!list && container) {
      list = node('div', 'cart-items-list');
      list.id = 'cart-items-list';
      const header = $('.cart-items-header', container);
      if (header) header.insertAdjacentElement('afterend', list);
      else container.appendChild(list);
    }
    if (list) list.replaceChildren();
    const validCart = cart.every(lineIsAvailable);
    const warnings = [];
    cart.forEach((entry, index) => {
      if (!list) return;
      const product = findProduct(entry.id);
      const available = lineIsAvailable(entry);
      const article = node('article', 'cart-item');
      if (!available) article.classList.add('shop-cart-unavailable');
      if (product && product.image) {
        const imageLink = node('a', 'cart-item-image-link');
        imageLink.href = `product.html?id=${encodeURIComponent(product.id)}`;
        const img = node('img', 'cart-item-image');
        img.src = product.image;
        img.alt = product.name;
        img.loading = 'lazy';
        imageLink.appendChild(img);
        article.appendChild(imageLink);
      }
      const info = node('div', 'cart-item-info');
      const name = node('a', 'cart-item-name', product?.name || `Unavailable product #${entry.id}`);
      if (product) name.href = `product.html?id=${encodeURIComponent(product.id)}`;
      info.append(name, node('p', 'cart-item-options', `Size: ${entry.size} · Colour: ${entry.color || 'Standard'}`));
      if (product) info.appendChild(node('p', 'cart-item-unit-price', money(product.price)));
      if (!available) {
        info.appendChild(node('p', 'shop-error', 'Unavailable size/colour or insufficient stock. Remove or adjust this item.'));
        warnings.push(entry.id);
      }
      const remove = node('button', 'cart-remove-button', 'Remove');
      remove.type = 'button';
      remove.dataset.cartAction = 'remove';
      remove.dataset.cartIndex = String(index);
      info.appendChild(remove);
      const actions = node('div', 'cart-item-actions');
      const qty = node('div', 'quantity-selector');
      for (const [action, symbol] of [['decrease', '−'], ['increase', '+']]) {
        if (action === 'increase') {
          const input = node('input', 'quantity-input');
          input.type = 'number';
          input.min = '1';
          input.max = String(MAX_QUANTITY);
          input.value = String(entry.quantity);
          input.dataset.cartIndex = String(index);
          input.setAttribute('aria-label', `Quantity of ${product?.name || 'product'}`);
          qty.appendChild(input);
        }
        const button = node('button', '', symbol);
        button.type = 'button';
        button.dataset.cartAction = action;
        button.dataset.cartIndex = String(index);
        button.setAttribute('aria-label', `${action} quantity`);
        if (action === 'decrease') qty.prepend(button);
        else qty.appendChild(button);
      }
      actions.append(qty);
      if (product) actions.appendChild(node('p', 'cart-item-total', money(product.price * entry.quantity)));
      article.append(info, actions);
      list.appendChild(article);
    });
    const total = money(cartSubtotal(cart));
    $$('#cart-subtotal, [data-cart-subtotal], #cart-total, [data-cart-total]').forEach(el => { el.textContent = total; });
    $$('#cart-items-count, #cart-total-items, [data-cart-count]').forEach(el => { el.textContent = String(cartQuantity(cart)); });
    const checkout = $('#checkout-button, .checkout-button');
    if (checkout) {
      if (checkout.tagName === 'BUTTON') checkout.disabled = !hasItems || !validCart;
      if (checkout.tagName === 'A') {
        checkout.href = hasItems && validCart ? 'checkout.html' : 'cart.html';
        checkout.setAttribute('aria-disabled', String(!hasItems || !validCart));
      }
    }
    const status = $('#cart-live-status') || (() => {
      const p = node('p');
      p.id = 'cart-live-status';
      p.setAttribute('role', 'status');
      (container || layout).prepend(p);
      return p;
    })();
    status.textContent = warnings.length ? 'Your cart contains unavailable items. Update it before checkout.' : '';
    status.className = warnings.length ? 'shop-error' : '';
    updateCartBadge();
  }

  function initCartPage() {
    const layout = $("#cart-layout");
    if (!layout) return;
    renderCart();

    layout.addEventListener("click", event => {
      const button = event.target.closest("[data-cart-action]");
      if (!button) return;
      const cart = getCart();
      const index = Number(button.dataset.cartIndex);
      if (!Number.isInteger(index) || !cart[index]) return;
      const action = button.dataset.cartAction;
      if (action === "remove") cart.splice(index, 1);
      if (action === "increase") cart[index].quantity = clampQuantity(cart[index].quantity + 1);
      if (action === "decrease") {
        cart[index].quantity -= 1;
        if (cart[index].quantity < 1) cart.splice(index, 1);
      }
      setCart(cart);
      renderCart();
    });

    layout.addEventListener("change", event => {
      if (!event.target.matches("input[data-cart-index]")) return;
      const cart = getCart();
      const index = Number(event.target.dataset.cartIndex);
      if (!Number.isInteger(index) || !cart[index]) return;
      cart[index].quantity = clampQuantity(event.target.value);
      setCart(cart);
      renderCart();
    });

    const clear = $("#clear-cart, .clear-cart-button");
    clear?.addEventListener("click", event => {
      event.preventDefault();
      setCart([]);
      renderCart();
    });

    const checkout = $("#checkout-button, .checkout-button");
    if (checkout?.tagName === "BUTTON") {
      checkout.addEventListener("click", event => {
        if (!getCart().length || !getCart().every(lineIsAvailable)) {
          event.preventDefault();
          return;
        }
        // Moving to checkout is safe; submitting an order still requires PHP.
        window.location.assign("checkout.html");
      });
    }
  }

  /* ------------------------------------------------------------
     07. CHECKOUT: ORDER SUMMARY ONLY (NO FAKE ORDER PLACEMENT)
     ------------------------------------------------------------ */
  function renderCheckoutSummary() {
    const form = $('#checkout-form');
    if (!form) return;
    // Step 23 checkout-handler.js owns this form, gets the authoritative
    // quote from PHP and performs authenticated checkout. Never overwrite it.
    const secureHandler = $$('script[src]').some(script =>
      /(^|\/)checkout-handler\.js(?:\?|$)/.test(script.getAttribute('src') || '')
    );
    if (secureHandler) return;
    const submit = $('#place-order-button, #checkout-submit-button, button[type="submit"]', form);
    if (submit) submit.disabled = true;
    const status = $('#checkout-message, .checkout-message') || (() => {
      const p = node('p', 'checkout-message');
      form.append(p);
      return p;
    })();
    announce(status, 'Checkout backend missing: include checkout-handler.js from Step 23.', true);
  }

  function initCheckoutSummary() {
    renderCheckoutSummary();
  }

  /* ------------------------------------------------------------
     08. GALLERY FILTERING AND LIGHTBOX
     ------------------------------------------------------------ */
  function initGallery() {
    const items = $$('[data-gallery-item]');
    if (!items.length) return;
    const filters = $$('[data-gallery-filter]');
    const count = $("#gallery-results, .gallery-results");
    let activeCategory = "all";

    function applyGalleryFilter(category) {
      activeCategory = category;
      let visible = 0;
      items.forEach(item => {
        const itemCategory = (item.dataset.category || item.dataset.galleryCategory || "").toLowerCase();
        const matched = category === "all" || itemCategory === category;
        item.hidden = !matched;
        if (matched) visible += 1;
      });
      filters.forEach(button => {
        const selected = button.dataset.galleryFilter.toLowerCase() === category;
        button.classList.toggle("active", selected);
        button.setAttribute("aria-pressed", String(selected));
      });
      if (count) count.textContent = `${visible} image${visible === 1 ? "" : "s"} displayed`;
      const empty = $("#gallery-empty, .gallery-empty");
      if (empty) empty.hidden = visible > 0;
    }

    filters.forEach(button => {
      button.addEventListener("click", () => applyGalleryFilter(button.dataset.galleryFilter.toLowerCase()));
    });
    applyGalleryFilter("all");

    const dialog = $("#gallery-lightbox");
    if (!dialog || typeof dialog.showModal !== "function") return;
    const image = $("#lightbox-image, .lightbox-figure img, img", dialog);
    const caption = $("#lightbox-caption, .lightbox-caption, figcaption", dialog);
    const close = $(".lightbox-close, [data-lightbox-close]", dialog);
    const previous = $(".lightbox-previous, [data-lightbox-prev]", dialog);
    const next = $(".lightbox-next, [data-lightbox-next]", dialog);
    let currentIndex = 0;

    const available = () => items.filter(item => !item.hidden);
    function showItem(index) {
      const visible = available();
      if (!visible.length) return;
      currentIndex = (index + visible.length) % visible.length;
      const item = visible[currentIndex];
      const sourceImage = $("img", item);
      if (!sourceImage || !image) return;
      image.src = sourceImage.currentSrc || sourceImage.src;
      image.alt = sourceImage.alt || "StyleHub collection image";
      if (caption) caption.textContent = $("figcaption, .gallery-caption h3", item)?.textContent?.trim() || sourceImage.alt || "StyleHub Gallery";
    }

    items.forEach(item => {
      const trigger = $('[data-gallery-lightbox]', item) || (item.hasAttribute("data-gallery-lightbox") ? item : null);
      if (!trigger) return;
      trigger.addEventListener("click", event => {
        event.preventDefault();
        const index = available().indexOf(item);
        if (index < 0) return;
        showItem(index);
        if (!dialog.open) dialog.showModal();
      });
    });

    close?.addEventListener("click", () => dialog.close());
    previous?.addEventListener("click", () => showItem(currentIndex - 1));
    next?.addEventListener("click", () => showItem(currentIndex + 1));
    dialog.addEventListener("click", event => { if (event.target === dialog) dialog.close(); });
    dialog.addEventListener("keydown", event => {
      if (event.key === "ArrowLeft") showItem(currentIndex - 1);
      if (event.key === "ArrowRight") showItem(currentIndex + 1);
    });
  }

  /* ------------------------------------------------------------
     09. ADMIN SIDEBAR HIGHLIGHTING
     ------------------------------------------------------------ */
  function initAdminNavigation() {
    const links = $$(".admin-menu-link[data-admin-section]");
    if (!links.length) return;
    links.forEach(link => {
      link.addEventListener("click", () => {
        links.forEach(other => other.classList.remove("active"));
        link.classList.add("active");
      });
    });
    // Add/Edit/Delete require role-protected PHP endpoints; controls stay disabled.
  }

  /* ------------------------------------------------------------
     10. START ALL PAGE FEATURES
     ------------------------------------------------------------ */
  async function start() {
    initMobileNavigation();
    initPasswordControls();
    initGallery();
    initAdminNavigation();

    // Checkout JS and cart must see current MySQL products, not demo data.
    const needsCatalog = !!$('.shop-product-grid, #product-grid, #add-to-cart-form, #cart-layout, #checkout-form, #cart-count, .cart-count');
    if (!needsCatalog) return;
    const productSubmit = $('#add-to-cart-form button[type="submit"]');
    if (productSubmit) productSubmit.disabled = true;
    const grid = $('.shop-product-grid, #product-grid');
    if (grid) grid.replaceChildren(node('p', 'shop-loading', 'Loading current products...'));
    try {
      await loadCatalog();
      renderProductGrid();
      initProductFilters();
      initProductDetails();
      initCartPage();
      initCheckoutSummary();
      updateCartBadge();
    } catch (error) {
      catalogError = error;
      document.documentElement.dataset.stylehubCatalog = 'error';
      console.error('[StyleHub Products API]', error);
      if (grid) grid.replaceChildren(node('p', 'shop-error', 'Unable to load products from the database. Refresh or check the server.'));
      const detail = $('#product-action-message, .product-action-message');
      announce(detail, 'Unable to load this product. Please retry later.', true);
      if (productSubmit) productSubmit.disabled = true;
      if ($('#cart-layout')) {
        // Show removable unavailable cart lines instead of erasing saved items.
        initCartPage();
      }
      updateCartBadge();
      initCheckoutSummary();
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start, {once:true});
  } else {
    start();
  }

  window.addEventListener('storage', event => {
    if (event.key === CART_KEY) {
      updateCartBadge();
      if (catalogLoaded) renderCart();
    }
  });
})();




/* STYLEHUB - FLOATING SHOPPING CART */

(function () {
    "use strict";

    function setupFloatingCart() {

              // Do not display the floating cart on the login page.
        if (window.location.pathname.toLowerCase().endsWith("/login.html")) {
            return;
        }
            // Do not display the floating cart on the cart page.
        if (window.location.pathname.toLowerCase().endsWith("/cart.html")) {
            return;
        }

        if (document.querySelector(".sh-floating-cart")) {
            return;
        }

        // Hide Cart link from main navigation
        document.querySelectorAll(
            ".main-navigation a[href$='cart.html']"
        ).forEach(link => {
            const listItem = link.closest("li");

            if (listItem) {
                listItem.classList.add("sh-cart-old");
            } else {
                link.classList.add("sh-cart-old");
            }
        });

        // Keep old header badge for existing JS cart updates
        const oldBadge = document.querySelector(
            ".header-actions #cart-count, #cart-count"
        );

        document.querySelectorAll(
            ".header-actions .cart-link"
        ).forEach(link => {
            link.classList.add("sh-cart-old");
        });

        // Create floating button
        const cartButton = document.createElement("a");

        cartButton.href = "cart.html";
        cartButton.className = "sh-floating-cart";
        cartButton.setAttribute(
            "aria-label",
            "Open shopping cart"
        );
        cartButton.title = "Shopping Cart";


cartButton.innerHTML = `
    <span class="sh-cart-emoji" aria-hidden="true">🛒</span>

    <span class="cart-count sh-floating-cart-count">
        0
    </span>
`;


        document.body.appendChild(cartButton);

        const floatingCount = cartButton.querySelector(
            ".sh-floating-cart-count"
        );

        function updateCount(value) {
            const count = Math.max(
                0,
                Number.parseInt(value, 10) || 0
            );

            floatingCount.textContent = String(count);

            cartButton.setAttribute(
                "aria-label",
                `Open shopping cart, ${count} items`
            );
        }

        // Initial count from existing header or local storage
        function getInitialCount() {
            if (oldBadge) {
                return oldBadge.textContent;
            }

            try {
                const items = JSON.parse(
                    localStorage.getItem("stylehub_cart_v1")
                    || "[]"
                );

                if (!Array.isArray(items)) return 0;

                return items.reduce(
                    (sum, item) =>
                        sum + (Number(item.quantity) || 0),
                    0
                );
            } catch (_) {
                return 0;
            }
        }

        updateCount(getInitialCount());

        // Sync if existing code updates the old badge
        if (oldBadge) {
            const observer = new MutationObserver(() => {
                updateCount(oldBadge.textContent);
            });

            observer.observe(oldBadge, {
                childList: true,
                characterData: true,
                subtree: true
            });
        }

        // Sync when another browser tab changes cart
        window.addEventListener("storage", event => {
            if (event.key === "stylehub_cart_v1") {
                try {
                    const items = JSON.parse(
                        event.newValue || "[]"
                    );

                    const count = Array.isArray(items)
                        ? items.reduce(
                            (sum, item) =>
                                sum + (Number(item.quantity) || 0),
                            0
                        )
                        : 0;

                    updateCount(count);
                } catch (_) {
                    updateCount(0);
                }
            }
        });
    }

    if (document.readyState === "loading") {
        document.addEventListener(
            "DOMContentLoaded",
            setupFloatingCart
        );
    } else {
        setupFloatingCart();
    }
})();


/* StyleHub - Social Media Icons in Footer */

(function () {
    "use strict";

    function addFooterSocialIcons() {
        const footer = document.querySelector(".footer-bottom");

        if (!footer || footer.querySelector(".sh-footer-social")) {
            return;
        }

        const storeText = Array.from(
            footer.querySelectorAll("p")
        ).find(p => p.textContent.trim() === "StyleHub Clothing Store");

        if (!storeText) return;

        const footerRight = document.createElement("div");
        footerRight.className = "sh-footer-right";

        footerRight.innerHTML = `
            <span class="sh-footer-store-name">
                StyleHub Clothing Store
            </span>

            <nav class="sh-footer-social"
                 aria-label="StyleHub social media">

                <a href="https://www.instagram.com/mr.obito_103"
                   target="_blank"
                   rel="noopener noreferrer"
                   aria-label="Instagram"
                   title="Instagram"
                   class="sh-footer-social-btn instagram">
                    <i class="fa-brands fa-instagram"
                       aria-hidden="true"></i>
                </a>

                <a href="https://www.facebook.com/share/195mFE48kw/"
                   target="_blank"
                   rel="noopener noreferrer"
                   aria-label="Facebook"
                   title="Facebook"
                   class="sh-footer-social-btn facebook">
                    <i class="fa-brands fa-facebook-f"
                       aria-hidden="true"></i>
                </a>

                <a href="https://www.tiktok.com/@mr.obito_103"
                   target="_blank"
                   rel="noopener noreferrer"
                   aria-label="TikTok"
                   title="TikTok"
                   class="sh-footer-social-btn tiktok">
                    <i class="fa-brands fa-tiktok"
                       aria-hidden="true"></i>
                </a>

                <a href="https://wa.me/94XXXXXXXXX"
                   target="_blank"
                   rel="noopener noreferrer"
                   aria-label="WhatsApp"
                   title="WhatsApp"
                   class="sh-footer-social-btn whatsapp">
                    <i class="fa-brands fa-whatsapp"
                       aria-hidden="true"></i>
                </a>

            </nav>
        `;

        storeText.replaceWith(footerRight);
    }

    if (document.readyState === "loading") {
        document.addEventListener(
            "DOMContentLoaded",
            addFooterSocialIcons
        );
    } else {
        addFooterSocialIcons();
    }
})();
