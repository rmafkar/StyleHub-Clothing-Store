/* ============================================================
   STYLEHUB STEP 31 — LIVE MYSQL GALLERY
   Compatible with existing Step 26 script.js (do not replace it).
   ============================================================ */
(() => {
  'use strict';

  const API = 'api/gallery.php';
  const IMAGE_PATH = /^images\/[A-Za-z0-9_./-]+\.(?:jpe?g|png|webp)$/i;
  const make = (tag, className, text) => {
    const el = document.createElement(tag);
    if (className) el.className = className;
    if (text !== undefined) el.textContent = text;
    return el;
  };

  async function init() {
    const grid = document.querySelector('.gallery-grid, [data-gallery-grid], #gallery-grid');
    if (!grid) return;
    const buttons = [...document.querySelectorAll('[data-gallery-filter]')];
    let counter = document.querySelector('#gallery-results, .gallery-results');
    if (!counter) {
      counter = make('p', 'gallery-results');
      grid.parentNode.insertBefore(counter, grid);
    }
    counter.setAttribute('role', 'status');
    counter.setAttribute('aria-live', 'polite');
    let data;
    try {
      const response = await fetch(API, { credentials: 'same-origin', cache: 'no-store' });
      if (!response.ok) throw new Error(`Gallery API returned ${response.status}`);
      data = await response.json();
      if (data.success !== true || !Array.isArray(data.images)) {
        throw new Error('Invalid Gallery API response');
      }
    } catch (error) {
      console.error('[StyleHub Gallery]', error);
      // Do not delete any static gallery images when the API is unavailable.
      counter.textContent = 'Live gallery temporarily unavailable. Showing the page preview.';
      return;
    }

    const images = data.images.filter(item => {
      return item && typeof item.image === 'string'
        && IMAGE_PATH.test(item.image)
        && !item.image.includes('..') && !item.image.includes('//');
    });
    let activeCategory = 'all';
    const records = [];
    const fragment = document.createDocumentFragment();
    const empty = document.querySelector('#gallery-empty, .gallery-empty') || make('p', 'sh-gallery-empty');
    if (!empty.parentElement) grid.insertAdjacentElement('afterend', empty);
    empty.hidden = true;

    for (const item of images) {
      const figure = make('figure', 'gallery-item');
      figure.setAttribute('data-gallery-item', '');
      figure.dataset.category = String(item.category || '').toLowerCase();
      const anchor = make('a', 'gallery-image-link');
      anchor.href = '#sh-gallery-live-dialog';
      anchor.setAttribute('data-sh-gallery-open', '');
      anchor.setAttribute('aria-label', `View ${String(item.title || 'gallery photo')}`);
      const img = make('img', 'sh-gallery-image');
      img.src = item.image;
      img.alt = String(item.alt || item.title || 'StyleHub gallery image');
      img.loading = 'lazy';
      img.decoding = 'async';
      img.addEventListener('error', () => {
        figure.classList.add('sh-gallery-broken');
        anchor.textContent = 'Image unavailable';
      });
      anchor.append(img);
      const caption = make('figcaption', 'gallery-caption');
      caption.append(make('h3', '', String(item.title || 'StyleHub Collection')));
      if (item.description) caption.append(make('p', 'sh-gallery-description', String(item.description)));
      figure.append(anchor, caption);
      fragment.append(figure);
      records.push({ element: figure, data: item });
    }

    // Replacing the demo figures after the original script initialized is safe:
    // its gallery handlers are attached only to the removed demo figures.
    grid.replaceChildren(fragment);

    // Use a separate modal so old script.js modal navigation cannot collide.
    const modal = make('dialog', 'sh-gallery-modal');
    modal.id = 'sh-gallery-live-dialog';
    const panel = make('div', 'sh-gallery-modal-content');
    const top = make('div', 'sh-gallery-modal-header');
    const title = make('strong', '', 'StyleHub Lookbook');
    const close = make('button', 'sh-gallery-modal-close', 'Close ✕');
    close.type = 'button';
    close.setAttribute('aria-label', 'Close photo');
    top.append(title, close);
    const large = make('img', 'sh-gallery-modal-img');
    large.alt = '';
    const caption = make('p', 'sh-gallery-modal-caption');
    const controls = make('div', 'sh-gallery-modal-controls');
    const prev = make('button', '', '← Previous');
    const next = make('button', '', 'Next →');
    prev.type = 'button';
    next.type = 'button';
    controls.append(prev, next);
    panel.append(top, large, caption, controls);
    modal.append(panel);
    document.body.append(modal);

    let shown = 0;
    const visibleRecords = () => records.filter(record => !record.element.hidden);
    function show(index) {
      const available = visibleRecords();
      if (!available.length) return;
      shown = (index + available.length) % available.length;
      const item = available[shown].data;
      large.src = item.image;
      large.alt = String(item.alt || item.title || 'Gallery image');
      caption.textContent = String(item.title || 'Gallery image') +
        (item.description ? ` — ${item.description}` : '');
      prev.disabled = next.disabled = available.length < 2;
    }
    function applyFilter(category) {
      activeCategory = category;
      let count = 0;
      for (const record of records) {
        const match = category === 'all' || record.element.dataset.category === category;
        record.element.hidden = !match;
        if (match) count++;
      }
      buttons.forEach(btn => {
        const active = (btn.dataset.galleryFilter || '').toLowerCase() === category;
        btn.classList.toggle('active', active);
        btn.setAttribute('aria-pressed', String(active));
      });
      counter.textContent = `${count} photo${count === 1 ? '' : 's'} displayed`;
      empty.textContent = category === 'all'
        ? 'No gallery photos have been published yet.'
        : 'No photos in this category yet.';
      empty.hidden = count !== 0;
    }

    // Original script.js has click listeners on these buttons. A capture listener
    // takes precedence and prevents it filtering detached demo gallery nodes.
    for (const button of buttons) {
      button.addEventListener('click', event => {
        event.preventDefault();
        event.stopImmediatePropagation();
        applyFilter((button.dataset.galleryFilter || 'all').toLowerCase());
      }, { capture: true });
    }
    grid.addEventListener('click', event => {
      const link = event.target.closest('[data-sh-gallery-open]');
      if (!link || !grid.contains(link)) return;
      event.preventDefault();
      const figure = link.closest('[data-gallery-item]');
      const index = visibleRecords().findIndex(entry => entry.element === figure);
      if (index < 0) return;
      show(index);
      if (typeof modal.showModal === 'function') modal.showModal();
    });
    close.addEventListener('click', () => modal.close());
    prev.addEventListener('click', () => show(shown - 1));
    next.addEventListener('click', () => show(shown + 1));
    modal.addEventListener('click', event => { if (event.target === modal) modal.close(); });
    modal.addEventListener('keydown', event => {
      if (event.key === 'ArrowLeft') show(shown - 1);
      if (event.key === 'ArrowRight') show(shown + 1);
    });
    applyFilter(activeCategory);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
  } else {
    init();
  }
})();
