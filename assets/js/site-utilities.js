/* Site utilities: floating WhatsApp + Back to Top, footer fade, Fastbots placement,
   and the Hardware quote form's Company field. Replaces utility-dock.js + back-to-top.js. */
(function () {
  'use strict';

  var doc = document;
  var root = doc.documentElement;
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)');

  // Keep a minimal public surface for scripts that used the old dock (journal.js).
  window.SpacekonceptUtilityDock = {
    active: false,
    scrollElement: null,
    getScrollTop: function () { return window.pageYOffset || root.scrollTop; },
    getViewportHeight: function () { return window.innerHeight; },
    scrollTo: function (options) { window.scrollTo(options); },
    protectOverlays: function () {}
  };

  /* The shortcodes render inside footer paragraphs; fixed controls belong to <body>. */
  function moveToBody(control) {
    if (!control || !doc.body || control.parentElement === doc.body) return;
    var source = control.parentElement;
    doc.body.appendChild(control);
    if (source && source.matches('.sk-site-footer p, .sk-site-footer > p') && !source.textContent.trim() && !source.children.length) {
      source.remove();
    }
  }

  function initFloats() {
    var whatsapp = doc.querySelector('.sk-whatsapp-float');
    var top = doc.querySelector('.sk-back-to-top');
    moveToBody(whatsapp);
    moveToBody(top);

    if (top) {
      top.hidden = false;
      var frame = 0;
      var update = function () {
        frame = 0;
        var visible = (window.pageYOffset || root.scrollTop) > 400;
        top.classList.toggle('is-visible', visible);
        top.setAttribute('aria-hidden', visible ? 'false' : 'true');
        top.tabIndex = visible ? 0 : -1;
      };
      window.addEventListener('scroll', function () {
        if (!frame) frame = window.requestAnimationFrame(update);
      }, { passive: true });
      top.addEventListener('click', function () {
        window.scrollTo({ top: 0, behavior: reduceMotion && reduceMotion.matches ? 'auto' : 'smooth' });
      });
      update();
    }

    var footer = doc.querySelector('.sk-site-footer');
    if (footer && 'IntersectionObserver' in window) {
      new IntersectionObserver(function (entries) {
        doc.body.classList.toggle('sk-utility-footer-visible', entries[entries.length - 1].isIntersecting);
      }, { rootMargin: '0px 0px -72px 0px' }).observe(footer);
    }
  }

  /* Fastbots writes inline styles on its bubble and panel, which stylesheets cannot
     override without !important. Apply the theme's CSS variables to them instead. */
  function initChatbot() {
    var bubbleSelector = '#chat-widget-push-to-talk';
    var panelSelector = 'iframe[src*="app.fastbots.ai/embed"]';
    var watched = new WeakSet();

    function cssVar(name) {
      return getComputedStyle(root).getPropertyValue(name).trim();
    }
    // Browsers re-serialise calc() values, so remember what our value reads back as.
    var applied = new WeakMap();
    function set(el, prop, value) {
      if (!value || value === 'none') return;
      var mine = applied.get(el) || {};
      var current = el.style.getPropertyValue(prop);
      if (mine[prop] && mine[prop].source === value && mine[prop].serialised === current) return;
      el.style.setProperty(prop, value);
      mine[prop] = { source: value, serialised: el.style.getPropertyValue(prop) };
      applied.set(el, mine);
    }
    function place() {
      var bubble = doc.querySelector(bubbleSelector);
      var panel = doc.querySelector(panelSelector);
      root.classList.toggle('sk-has-chatbot', !!bubble);
      var right = cssVar('--sk-chat-right');
      if (bubble) {
        set(bubble, 'right', right);
        set(bubble, 'bottom', cssVar('--sk-chat-bottom'));
        watch(bubble);
      }
      if (panel) {
        set(panel, 'right', right);
        set(panel, 'bottom', cssVar('--sk-chat-panel-bottom'));
        var maxHeight = cssVar('--sk-chat-panel-max-height');
        if (maxHeight && maxHeight !== 'none') { set(panel, 'max-height', maxHeight); }
        watch(panel);
      }
      return !!bubble;
    }
    function watch(el) {
      if (watched.has(el) || !('MutationObserver' in window)) return;
      watched.add(el);
      // Re-apply if the widget rewrites its own style; set() only writes on a real change, so no loop.
      new MutationObserver(function () { place(); }).observe(el, { attributes: true, attributeFilter: ['style'] });
    }

    if (!place() && 'MutationObserver' in window) {
      var finder = new MutationObserver(function () {
        if (place()) finder.disconnect();
      });
      finder.observe(doc.body, { childList: true, subtree: true });
      window.setTimeout(function () { finder.disconnect(); }, 30000);
    }
    var resizeTimer = 0;
    window.addEventListener('resize', function () {
      window.clearTimeout(resizeTimer);
      resizeTimer = window.setTimeout(place, 150);
    }, { passive: true });
  }

  /* Hardware quote form: Company name only for customer types priced as Company
     (WooCommerce → Hardware quote settings, sent by the plugin as data-company-types). */
  function initQuoteCompany() {
    var type = doc.getElementById('skq-industry');
    var company = doc.getElementById('skq-company');
    if (!type || !company) return;
    var wrap = company.closest('.sk-v3-field') || company.parentNode;
    var label = wrap.querySelector('label[for="skq-company"]');
    var needsCompany = ['manufacturer', 'construction'];
    try {
      var listed = JSON.parse(type.getAttribute('data-company-types') || 'null');
      if (Array.isArray(listed)) needsCompany = listed;
    } catch (e) { /* keep the fallback list */ }
    if (label) label.innerHTML = 'Company name <span aria-hidden="true">*</span>';
    function sync() {
      var show = needsCompany.indexOf(type.value) !== -1;
      wrap.hidden = !show;
      company.required = show;
      company.disabled = !show;
      if (!show) company.value = '';
    }
    type.addEventListener('change', sync);
    sync();
  }

  function init() {
    initFloats();
    initChatbot();
    initQuoteCompany();
    doc.dispatchEvent(new CustomEvent('spacekoncept:utility-dock-ready'));
  }

  if (doc.readyState === 'loading') {
    doc.addEventListener('DOMContentLoaded', init, { once: true });
  } else {
    init();
  }
}());
