(function () {
  'use strict';

  var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  var focusableSelector = 'a[href], area[href], button, input, select, textarea, iframe, [tabindex], [contenteditable], audio[controls], video[controls]';
  var floatingProtectionFrame = 0;
  var scrollResetStates = new WeakMap();
  var categoryDiscoveryFocusFrames = new WeakMap();
  var protectedDialogSelector = '[role="dialog"], .cmplz-cookiebanner, #cookie-notice, #cookie-law-info-bar, .cky-consent-container';

  function omitEmptyPriceBounds(event) {
    if (!event.target || !event.target.matches || !event.target.matches('.sk-price-filter') || !event.formData) {
      return;
    }

    // WooCommerce treats a present but empty max_price as zero. Leave supplied
    // bounds and every context field intact; only omit an unentered bound.
    ['min_price', 'max_price'].forEach(function (name) {
      var value = event.formData.get(name);
      if (typeof value === 'string' && value.trim() === '') {
        event.formData.delete(name);
      }
    });
  }

  function getItems(rail) {
    return Array.prototype.filter.call(rail.children, function (item) {
      return !item.hasAttribute('data-sk-carousel-clone');
    });
  }

  function railPosition(item, rail) {
    return item.getBoundingClientRect().left - rail.getBoundingClientRect().left + rail.scrollLeft;
  }

  function getMetrics(state) {
    var items = getItems(state.rail);
    if (!items.length) {
      return null;
    }

    var styles = window.getComputedStyle(state.rail);
    var gap = parseFloat(styles.columnGap || styles.gap) || 0;
    var paddingLeft = parseFloat(styles.paddingLeft) || 0;
    var paddingRight = parseFloat(styles.paddingRight) || 0;
    var firstStart = railPosition(items[0], state.rail);
    var lastEnd = railPosition(items[items.length - 1], state.rail) + items[items.length - 1].getBoundingClientRect().width;

    return {
      items: items,
      firstStart: firstStart,
      start: firstStart - paddingLeft,
      contentWidth: lastEnd - firstStart,
      cycleWidth: lastEnd - firstStart + gap,
      viewportWidth: state.rail.clientWidth - paddingLeft - paddingRight,
      gap: gap,
      cardWidth: items[0].getBoundingClientRect().width
    };
  }

  function makeClone(item) {
    var clone = item.cloneNode(true);
    clone.setAttribute('data-sk-carousel-clone', '');
    clone.setAttribute('aria-hidden', 'true');
    clone.setAttribute('inert', '');
    clone.inert = true;
    clone.removeAttribute('id');

    Array.prototype.forEach.call(clone.querySelectorAll('[id]'), function (element) {
      element.removeAttribute('id');
    });
    Array.prototype.forEach.call(clone.querySelectorAll(focusableSelector), function (element) {
      element.setAttribute('tabindex', '-1');
    });

    return clone;
  }

  function cloneCountFor(state, metrics) {
    if (!state.loop || !metrics || metrics.items.length < 2 || metrics.contentWidth <= metrics.viewportWidth + 2) {
      return 0;
    }

    var visibleCards = Math.ceil((metrics.viewportWidth + metrics.gap) / Math.max(1, metrics.cardWidth + metrics.gap));
    return Math.min(metrics.items.length, visibleCards + 1);
  }

  function resetScrollPosition(rail, position) {
    var pending = scrollResetStates.get(rail);
    if (!pending) {
      pending = { behavior: rail.style.scrollBehavior, snap: rail.style.scrollSnapType, frame: 0 };
      scrollResetStates.set(rail, pending);
    } else {
      window.cancelAnimationFrame(pending.frame);
    }
    rail.style.scrollBehavior = 'auto';
    rail.style.scrollSnapType = 'none';
    rail.scrollLeft = position;
    pending.frame = window.requestAnimationFrame(function () {
      rail.style.scrollBehavior = pending.behavior;
      rail.style.scrollSnapType = pending.snap;
      scrollResetStates.delete(rail);
    });
  }

  function currentCardIndex(state) {
    if (!state.metrics || !state.metrics.items.length) {
      return 0;
    }

    var step = state.metrics.cardWidth + state.metrics.gap;
    var index = Math.round((state.rail.scrollLeft - state.metrics.start) / Math.max(1, step));
    var count = state.metrics.items.length;
    return ((index % count) + count) % count;
  }

  function rebuildClones(state, index) {
    Array.prototype.forEach.call(state.rail.querySelectorAll('[data-sk-carousel-clone]'), function (clone) {
      clone.remove();
    });

    state.rail.classList.add('is-carousel-enhanced');
    var metrics = getMetrics(state);
    var cloneCount = cloneCountFor(state, metrics);
    state.cloneCount = cloneCount;
    state.railWidth = state.rail.clientWidth;

    if (!cloneCount || !metrics) {
      state.metrics = metrics;
      // A non-looping rail stays a scrollable carousel whenever its cards overflow.
      var keepCarousel = !state.loop && !!metrics && metrics.contentWidth > metrics.viewportWidth + 2;
      state.rail.classList.toggle('is-carousel-enhanced', keepCarousel);
      resetScrollPosition(state.rail, 0);
      return;
    }

    var before = document.createDocumentFragment();
    var after = document.createDocumentFragment();
    metrics.items.slice(-cloneCount).forEach(function (item) {
      before.appendChild(makeClone(item));
    });
    metrics.items.slice(0, cloneCount).forEach(function (item) {
      after.appendChild(makeClone(item));
    });

    state.rail.insertBefore(before, metrics.items[0]);
    state.rail.appendChild(after);
    state.rail.classList.add('is-carousel-enhanced');
    state.metrics = getMetrics(state);
    var position = state.metrics ? state.metrics.start + (index || 0) * (state.metrics.cardWidth + state.metrics.gap) : 0;
    resetScrollPosition(state.rail, position);
  }

  function updateControls(state) {
    var metrics = getMetrics(state);
    var overflowing = !!metrics && metrics.contentWidth > metrics.viewportWidth + 2;
    state.hasOverflow = overflowing;
    state.controls.hidden = !overflowing;

    if (!overflowing) {
      state.previous.disabled = true;
      state.next.disabled = true;
      stopAutoplay(state);
      scheduleFloatingControlCollisionCheck(state);
      return;
    }

    if (state.loop) {
      state.previous.disabled = false;
      state.next.disabled = false;
    } else {
      var maxScroll = Math.max(0, state.rail.scrollWidth - state.rail.clientWidth);
      state.previous.disabled = state.rail.scrollLeft <= 2;
      state.next.disabled = state.rail.scrollLeft >= maxScroll - 2;
    }

    scheduleAutoplay(state);
    scheduleFloatingControlCollisionCheck(state);
  }

  function scheduleControlUpdate(state) {
    if (state.controlFrame) {
      return;
    }

    state.controlFrame = window.requestAnimationFrame(function () {
      state.controlFrame = 0;
      updateControls(state);
    });
  }

  function normalizeLoopPosition(state) {
    if (!state.loop || !state.metrics || !state.cloneCount) {
      return;
    }

    var position = state.rail.scrollLeft;
    var firstStart = state.metrics.start;
    var cycleWidth = state.metrics.cycleWidth;
    var normalized = position;

    if (position < firstStart - 1 || position >= firstStart + cycleWidth - 1) {
      normalized = firstStart + (((position - firstStart) % cycleWidth) + cycleWidth) % cycleWidth;
    }

    if (normalized !== position) {
      resetScrollPosition(state.rail, normalized);
    }
  }

  function finishScroll(state) {
    window.clearTimeout(state.scrollTimer);
    state.scrollTimer = window.setTimeout(function () {
      if (state.interacting) {
        return;
      }
      normalizeLoopPosition(state);
      scheduleControlUpdate(state);
    }, 140);
  }

  function scrollByCard(state, direction) {
    var metrics = getMetrics(state);
    if (!metrics || !metrics.items.length) {
      return;
    }

    var step = metrics.cardWidth + metrics.gap;
    normalizeLoopPosition(state);

    var reduced = reduceMotion.matches;
    state.rail.scrollBy({
      left: step * direction,
      behavior: reduced ? 'auto' : 'smooth'
    });
    finishScroll(state);
  }

  function stopAutoplay(state) {
    window.clearTimeout(state.autoplayTimer);
    state.autoplayTimer = 0;
  }

  function isAutoplayPaused(state) {
    return !state.autoplayInterval
      || reduceMotion.matches
      || document.hidden
      || state.pointerInside
      || state.focusInside
      || state.interacting
      || Date.now() < state.manualPauseUntil
      || !state.hasOverflow;
  }

  function scheduleAutoplay(state) {
    stopAutoplay(state);
    if (isAutoplayPaused(state)) {
      return;
    }

    state.autoplayTimer = window.setTimeout(function () {
      state.autoplayTimer = 0;
      if (!isAutoplayPaused(state)) {
        scrollByCard(state, 1);
      }
      scheduleAutoplay(state);
    }, state.autoplayInterval);
  }

  function pauseAfterInteraction(state) {
    state.manualPauseUntil = Date.now() + 5000;
    window.clearTimeout(state.resumeTimer);
    stopAutoplay(state);
    state.resumeTimer = window.setTimeout(function () {
      scheduleAutoplay(state);
    }, 5050);
  }

  function bindAutoplay(state) {
    state.section.addEventListener('pointerenter', function () {
      state.pointerInside = true;
      stopAutoplay(state);
    });
    state.section.addEventListener('pointerleave', function () {
      state.pointerInside = false;
      scheduleAutoplay(state);
    });
    state.section.addEventListener('focusin', function () {
      state.focusInside = true;
      stopAutoplay(state);
    });
    state.section.addEventListener('focusout', function (event) {
      if (!state.section.contains(event.relatedTarget)) {
        state.focusInside = false;
        scheduleAutoplay(state);
      }
    });
    state.rail.addEventListener('touchstart', function () {
      state.interacting = true;
      pauseAfterInteraction(state);
    }, { passive: true });
    state.rail.addEventListener('pointerdown', function () {
      state.interacting = true;
      pauseAfterInteraction(state);
    }, { passive: true });
    var finishInteraction = function () {
      if (!state.interacting) {
        return;
      }
      state.interacting = false;
      pauseAfterInteraction(state);
      finishScroll(state);
    };
    window.addEventListener('pointerup', finishInteraction, { passive: true });
    window.addEventListener('pointercancel', finishInteraction, { passive: true });
    window.addEventListener('touchend', finishInteraction, { passive: true });
    window.addEventListener('touchcancel', finishInteraction, { passive: true });
    state.rail.addEventListener('wheel', function () {
      pauseAfterInteraction(state);
    }, { passive: true });
    state.rail.addEventListener('keydown', function (event) {
      if (['ArrowLeft', 'ArrowRight', 'PageUp', 'PageDown', 'Home', 'End'].indexOf(event.key) !== -1) {
        pauseAfterInteraction(state);
        if (event.target === state.rail && (event.key === 'ArrowLeft' || event.key === 'ArrowRight')) {
          event.preventDefault();
          scrollByCard(state, event.key === 'ArrowLeft' ? -1 : 1);
        }
      }
    });
    document.addEventListener('visibilitychange', function () {
      if (document.hidden) {
        stopAutoplay(state);
      } else {
        scheduleAutoplay(state);
      }
    });
    var onMotionPreferenceChange = function () {
      scheduleAutoplay(state);
    };
    if (reduceMotion.addEventListener) {
      reduceMotion.addEventListener('change', onMotionPreferenceChange);
    } else if (reduceMotion.addListener) {
      reduceMotion.addListener(onMotionPreferenceChange);
    }
  }

  function assignRailId(rail, type) {
    if (rail.id && document.getElementById(rail.id) === rail) {
      return rail.id;
    }

    var base = 'sk-home-' + type + '-rail';
    var id = base;
    var suffix = 2;
    while (document.getElementById(id)) {
      id = base + '-' + suffix;
      suffix += 1;
    }
    rail.id = id;
    return id;
  }

  function rectanglesOverlap(first, second) {
    return first.left < second.right
      && first.right > second.left
      && first.top < second.bottom
      && first.bottom > second.top;
  }

  function getCurrentFloatingRise(element) {
    var positionElement = element;
    return parseFloat(window.getComputedStyle(positionElement).getPropertyValue('--sk-home-floating-rise')) || 0;
  }

  function getFloatingClearanceForRect(rect, currentRise, protectedRects) {
    var maxRaise = Math.min(Math.max(0, rect.top - 16), Math.round(window.innerHeight * 0.55));
    var hysteresis = currentRise > 0 ? 8 : 0;
    var raise = 0;

    for (var attempt = 0; attempt < 64; attempt += 1) {
      var raisedRect = {
        left: rect.left,
        right: rect.right,
        top: rect.top - raise,
        bottom: rect.bottom - raise
      };
      var collisions = protectedRects.map(function (protectedRect) {
        return hysteresis ? {
          left: protectedRect.left - hysteresis,
          right: protectedRect.right + hysteresis,
          top: protectedRect.top - hysteresis,
          bottom: protectedRect.bottom + hysteresis
        } : protectedRect;
      }).filter(function (protectedRect) {
        return rectanglesOverlap(raisedRect, protectedRect);
      });

      if (!collisions.length) {
        return { raise: raise, clear: true };
      }

      var actualCollisions = protectedRects.filter(function (protectedRect) {
        return rectanglesOverlap(raisedRect, protectedRect);
      });
      if (!actualCollisions.length) {
        return { raise: Math.max(raise, currentRise), clear: true };
      }

      var firstCollisionTop = collisions.reduce(function (top, protectedRect) {
        return Math.min(top, protectedRect.top);
      }, window.innerHeight);
      var nextRaise = rect.bottom - firstCollisionTop + 12;
      if (nextRaise <= raise) {
        nextRaise = raise + 12;
      }
      if (nextRaise > maxRaise) {
        return { raise: maxRaise, clear: false };
      }
      raise = nextRaise;
    }

    return { raise: maxRaise, clear: false };
  }

  function getFloatingClearance(element, protectedRects) {
    var currentRise = getCurrentFloatingRise(element);
    var currentRect = element.getBoundingClientRect();
    var rect = {
      left: currentRect.left,
      right: currentRect.right,
      top: currentRect.top + currentRise,
      bottom: currentRect.bottom + currentRise
    };

    return getFloatingClearanceForRect(rect, currentRise, protectedRects);
  }

  function getFloatingStackClearance(elements, protectedRects) {
    var rects = [];

    elements.forEach(function (element) {
      var deliberatelyObscured = element.matches('.sk-back-to-top.sk-home-floating-obscured');
      var styles = window.getComputedStyle(element);
      if (element.hidden || element.getClientRects().length === 0 || (styles.visibility === 'hidden' && !deliberatelyObscured)) {
        return;
      }

      var elementRise = getCurrentFloatingRise(element);
      var elementRect = element.getBoundingClientRect();
      if (elementRect.width <= 0 || elementRect.height <= 0) {
        return;
      }

      rects.push({
        left: elementRect.left,
        right: elementRect.right,
        top: elementRect.top + elementRise,
        bottom: elementRect.bottom + elementRise
      });
    });

    if (!rects.length) {
      return { raise: 0, clear: true };
    }

    var minimumTop = rects.reduce(function (top, rect) {
      return Math.min(top, rect.top);
    }, window.innerHeight);
    // Keep a small extra margin around right-side controls and mobile link targets.
    var clearance = 16;
    var maxRaise = Math.min(
      Math.max(0, minimumTop - clearance),
      Math.round(window.innerHeight * 0.55)
    );
    var raise = 0;

    // Re-test each actual translated control rectangle; moving the stack can
    // otherwise clear one target and cover a different product action.
    for (var attempt = 0; attempt < 24; attempt += 1) {
      var collisions = [];

      rects.forEach(function (rect) {
        var candidateRect = {
          left: rect.left,
          right: rect.right,
          top: rect.top - raise,
          bottom: rect.bottom - raise
        };

        protectedRects.forEach(function (protectedRect) {
          var clearanceRect = {
            left: protectedRect.left - clearance,
            right: protectedRect.right + clearance,
            top: protectedRect.top - clearance,
            bottom: protectedRect.bottom + clearance
          };

          if (rectanglesOverlap(candidateRect, clearanceRect)) {
            collisions.push({ floatingRect: rect, protectedRect: protectedRect });
          }
        });
      });

      if (!collisions.length) {
        return { raise: raise, clear: true };
      }

      var nextRaise = collisions.reduce(function (requiredRaise, collision) {
        return Math.max(
          requiredRaise,
          collision.floatingRect.bottom - collision.protectedRect.top + clearance
        );
      }, raise);
      nextRaise = Math.ceil(nextRaise);

      if (nextRaise <= raise) {
        nextRaise = raise + 1;
      }
      if (nextRaise > maxRaise) {
        return { raise: maxRaise, clear: false };
      }

      raise = nextRaise;
    }

    return { raise: maxRaise, clear: false };
  }

  function getVisibleCollisionRects(selector, excludeFloatingControls) {
    var rects = [];

    Array.prototype.forEach.call(document.querySelectorAll(selector), function (element) {
      // These fixed controls live inside the footer DOM, so footer selectors
      // must not report the controls themselves as protected content.
      if (excludeFloatingControls && (element.matches('.sk-whatsapp-float, .sk-back-to-top')
        || element.closest('.sk-whatsapp-float, .sk-back-to-top'))) {
        return;
      }
      if (element.hidden || element.getClientRects().length === 0 || window.getComputedStyle(element).visibility === 'hidden') {
        return;
      }

      var rect = element.getBoundingClientRect();
      if (rect.width > 0 && rect.height > 0 && rect.bottom > 0 && rect.top < window.innerHeight) {
        rects.push(rect);
      }
    });

    return rects;
  }

  function setFloatingProtectionState(element, raise, obscured) {
    var positionElement = element;

    positionElement.classList.toggle('sk-home-floating-raised', raise > 0);
    if (raise > 0) {
      positionElement.style.setProperty('--sk-home-floating-rise', Math.ceil(raise) + 'px');
    } else {
      positionElement.style.removeProperty('--sk-home-floating-rise');
    }

    element.classList.toggle('sk-home-floating-obscured', obscured);
  }

  function updateFloatingContentProtection() {
    return; // WhatsApp / Back to Top use fixed corners now (site.css + site-utilities.js).
  }
  function legacyFloatingContentProtection() {
    // Homepage/catalogue controls occupy their own layout track. Nothing in
    // that scrollport can pass underneath them, including titles/images/selects
    // omitted by the old selective collision list. Keep the legacy protections
    // for other pages (including product detail and checkout) unchanged.
    if (window.SpacekonceptUtilityDock && window.SpacekonceptUtilityDock.active) {
      window.SpacekonceptUtilityDock.protectOverlays(getVisibleCollisionRects(protectedDialogSelector));
      return;
    }
    var sharedCollisionSelector = [
      '.sk-carousel-control',
      '.sk-journal .sk-section-heading h2',
      '.sk-journal .sk-journal-heading .sk-eyebrow',
      '.sk-journal .sk-blog-card-excerpt .wp-block-post-excerpt__more-link',
      '.sk-journal-more a',
      '.sk-category-redesign-02__discovery .sk-category-redesign-02__section-label',
      '.sk-category-redesign-02__category-card',
      '.sk-catalog-shop .woocommerce-result-count',
      '.sk-showroom-copy a',
      '.sk-showroom-copy button',
      '.sk-showroom-address a',
      '.sk-showroom-address button',
      '.sk-catalog-shop .sk-filter-disclosure > summary',
      '.sk-catalog-shop .sk-filter-disclosure[open] .sk-filter-panel',
      '.sk-catalog-shop .wp-block-query-pagination a',
      '.sk-site-footer a:not(.sk-whatsapp-float)',
      '.sk-site-footer button',
      '.sk-site-footer input',
      protectedDialogSelector
    ].join(', ');
    var sharedCollisionRects = getVisibleCollisionRects(sharedCollisionSelector);
    var rightSharedCollisionRects = getVisibleCollisionRects(sharedCollisionSelector, true);
    var productActionRects = getVisibleCollisionRects(
      '.sk-catalog-shop .wp-block-woocommerce-product-button a, .sk-catalog-shop .wp-block-woocommerce-product-button button, '
      + '.sk-new-arrivals .wp-block-woocommerce-product-button a, .sk-new-arrivals .wp-block-woocommerce-product-button button'
    );

    var whatsapp = document.querySelector('.sk-whatsapp-float');
    if (whatsapp) {
      var whatsappFocused = whatsapp.contains(document.activeElement);
      var whatsappVisible = !whatsapp.hidden && whatsapp.getClientRects().length > 0;
      var whatsappShared = whatsappVisible && !whatsappFocused
        ? getFloatingClearance(whatsapp, sharedCollisionRects)
        : { raise: whatsappVisible ? getCurrentFloatingRise(whatsapp) : 0, clear: true };
      var whatsappActions = whatsappVisible && !whatsappFocused
        ? getFloatingClearance(whatsapp, productActionRects)
        : { raise: 0, clear: true };
      // WhatsApp stays available; shop actions can raise it but never hide it.
      setFloatingProtectionState(whatsapp, Math.max(whatsappShared.raise, whatsappActions.raise), false);
    }

    var rightUtilities = Array.prototype.slice.call(document.querySelectorAll('.sk-back-to-top'));
    var rightProtectedRects = rightSharedCollisionRects.concat(productActionRects);
    var backToTop = rightUtilities.find(function (element) {
      return element.matches('.sk-back-to-top');
    });
    var rightClearance = getFloatingStackClearance(rightUtilities, rightProtectedRects);
    var hideBackToTop = !rightClearance.clear
      && backToTop
      && !backToTop.contains(document.activeElement);

    rightUtilities.forEach(function (element) {
      setFloatingProtectionState(element, rightClearance.raise, hideBackToTop && element === backToTop);
    });
  }

  function scheduleFloatingContentProtection() {
    if (floatingProtectionFrame) {
      return;
    }
    floatingProtectionFrame = window.requestAnimationFrame(function () {
      floatingProtectionFrame = 0;
      updateFloatingContentProtection();
    });
  }

  function updateArticleControlPosition(state) {
    if (state.type !== 'articles') {
      return;
    }

    var items = getItems(state.rail);
    var image = items.length ? items[0].querySelector('.sk-blog-card-image') : null;
    var carouselRect = state.carousel.getBoundingClientRect();
    var imageRect = image ? image.getBoundingClientRect() : null;
    // Without a featured image, estimate the equivalent 16/10 image centre.
    var position = imageRect && imageRect.height > 0
      ? imageRect.top - carouselRect.top + imageRect.height / 2
      : state.rail.getBoundingClientRect().top - carouselRect.top
        + (parseFloat(window.getComputedStyle(state.rail).paddingTop) || 0)
        + (items.length ? items[0].getBoundingClientRect().width * 10 / 16 / 2 : 0);
    state.carousel.style.setProperty('--sk-carousel-control-y', Math.round(position) + 'px');
  }

  function watchDialogChanges() {
    if (!('MutationObserver' in window) || !document.body) {
      return;
    }
    // Late cookie banners and modal open/close changes may not scroll or resize
    // the page. Ignore utility-class changes so protection cannot observe itself.
    var observer = new MutationObserver(function (records) {
      var dialogChanged = records.some(function (record) {
        if (record.target.nodeType === 1 && record.target.closest(protectedDialogSelector)) {
          return true;
        }
        var changedNodes = record.type === 'childList'
          ? Array.prototype.slice.call(record.addedNodes).concat(Array.prototype.slice.call(record.removedNodes))
          : [];
        return changedNodes.some(function (node) {
          return node.nodeType === 1 && (node.matches(protectedDialogSelector) || node.querySelector(protectedDialogSelector));
        });
      });
      if (dialogChanged) {
        scheduleFloatingContentProtection();
      }
    });
    observer.observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'style', 'hidden', 'aria-hidden'] });
  }

  function updateFloatingControlCollision(state) {
    updateArticleControlPosition(state);
    state.carousel.classList.remove('sk-controls-collision');
    return;
  }
  function legacyFloatingControlCollision(state) {
    if (window.SpacekonceptUtilityDock && window.SpacekonceptUtilityDock.active) {
      state.carousel.classList.remove('sk-controls-collision');
      return;
    }
    updateFloatingContentProtection();
    var narrowQuery = state.type === 'articles' ? '(max-width: 900px)' : '(max-width: 767px)';
    if (window.matchMedia(narrowQuery).matches) {
      state.carousel.classList.remove('sk-controls-collision');
      return;
    }

    if (state.carousel.classList.contains('sk-controls-collision')) {
      var sectionRect = state.section.getBoundingClientRect();
      var focusedUtility = document.activeElement && document.activeElement.closest('.sk-whatsapp-float, .sk-back-to-top');
      if (!focusedUtility || sectionRect.bottom < 0 || sectionRect.top > window.innerHeight) {
        state.carousel.classList.remove('sk-controls-collision');
      } else {
        return;
      }
    }

    var buttons = [state.previous, state.next];
    var floating = document.querySelectorAll('.sk-whatsapp-float, .sk-back-to-top');
    var collides = buttons.some(function (button) {
      if (button.disabled || button.offsetParent === null) {
        return false;
      }
      var buttonRect = button.getBoundingClientRect();
      return Array.prototype.some.call(floating, function (element) {
        if (element.hidden || element.getClientRects().length === 0 || element.classList.contains('sk-home-floating-obscured')) {
          return false;
        }
        return rectanglesOverlap(buttonRect, element.getBoundingClientRect());
      });
    });

    if (collides) {
      state.carousel.classList.add('sk-controls-collision');
    }
  }

  function scheduleFloatingControlCollisionCheck(state) {
    if (state.collisionFrame) {
      return;
    }

    state.collisionFrame = window.requestAnimationFrame(function () {
      state.collisionFrame = 0;
      updateFloatingControlCollision(state);
      scheduleFloatingContentProtection();
    });
  }

  function initialise(section, type) {
    if (section.dataset.skCarouselInitialised === 'true') {
      return true;
    }

    var rail = type === 'products'
      ? section.querySelector('.sk-product-collection .wc-block-product-template')
      : section.querySelector('.sk-blog-query .wp-block-post-template');
    var controls = section.querySelector('[data-sk-carousel-controls="' + type + '"]');
    if (!rail || !controls) {
      return false;
    }

    var items = getItems(rail);
    if (!items.length) {
      if (type === 'articles' && section.querySelector('.sk-blog-empty, .wp-block-query-no-results')) {
        var emptyCarousel = section.querySelector('.sk-article-carousel');
        if (emptyCarousel) {
          emptyCarousel.hidden = true;
        }
        section.dataset.skCarouselInitialised = 'true';
        return true;
      }
      return false;
    }

    var previous = controls.querySelector('[data-sk-carousel-previous]');
    var next = controls.querySelector('[data-sk-carousel-next]');
    if (!previous || !next) {
      return false;
    }

    var state = {
      section: section,
      type: type,
      rail: rail,
      carousel: controls.closest('.sk-product-carousel, .sk-article-carousel') || section,
      controls: controls,
      previous: previous,
      next: next,
      loop: false, // start at the newest item, stop at the last one
      autoplayInterval: 0,
      cloneCount: 0,
      metrics: null,
      hasOverflow: false,
      controlFrame: 0,
      scrollTimer: 0,
      autoplayTimer: 0,
      resumeTimer: 0,
      manualPauseUntil: 0,
      pointerInside: section.matches(':hover'),
      focusInside: section.contains(document.activeElement),
      interacting: false,
      railWidth: 0
    };

    var railLabels = window.SpacekonceptCarouselLabels || {};
    rail.setAttribute('aria-label', type === 'products' ? railLabels.products || 'Latest products' : railLabels.articles || 'Latest articles');
    rail.setAttribute('tabindex', '0');
    var railId = assignRailId(rail, type);
    previous.setAttribute('aria-controls', railId);
    next.setAttribute('aria-controls', railId);
    section.dataset.skCarouselInitialised = 'true';

    rail.addEventListener('scroll', function () {
      scheduleControlUpdate(state);
      finishScroll(state);
    }, { passive: true });
    previous.addEventListener('click', function () {
      pauseAfterInteraction(state);
      scrollByCard(state, -1);
      scheduleFloatingControlCollisionCheck(state);
    });
    next.addEventListener('click', function () {
      pauseAfterInteraction(state);
      scrollByCard(state, 1);
      scheduleFloatingControlCollisionCheck(state);
    });
    bindAutoplay(state);

    rebuildClones(state);

    window.addEventListener('resize', function () {
      window.clearTimeout(state.resizeTimer);
      state.resizeTimer = window.setTimeout(function () {
        if (Math.abs(state.rail.clientWidth - state.railWidth) > 2) {
          rebuildClones(state, currentCardIndex(state));
        }
        scheduleControlUpdate(state);
        scheduleFloatingControlCollisionCheck(state);
      }, 120);
    }, { passive: true });
    window.addEventListener('scroll', function () {
      scheduleFloatingControlCollisionCheck(state);
    }, { passive: true });
    document.addEventListener('spacekoncept:utility-scroll', function () {
      scheduleFloatingControlCollisionCheck(state);
    });

    scheduleControlUpdate(state);
    scheduleFloatingControlCollisionCheck(state);
    return true;
  }

  function initialiseCategoryDiscoveryKeyboardFocus() {
    var rails = document.querySelectorAll('.sk-category-redesign-02 .sk-category-redesign-02__discovery ul');
    rails.forEach(function (rail) {
      rail.addEventListener('focusin', function (event) {
        var link = event.target;
        if (!link || !link.matches || !link.matches('.sk-category-redesign-02__category-card:focus-visible') || !rail.contains(link)) {
          return;
        }

        var pendingFrame = categoryDiscoveryFocusFrames.get(rail);
        if (pendingFrame !== undefined) {
          window.cancelAnimationFrame(pendingFrame);
        }

        categoryDiscoveryFocusFrames.set(rail, window.requestAnimationFrame(function () {
          categoryDiscoveryFocusFrames.delete(rail);
          if (document.activeElement !== link) {
            return;
          }

          // Measure the focused card against this rail's actual snapport. Never
          // use scrollIntoView: that can move the document vertically as well.
          var railRect = rail.getBoundingClientRect();
          var linkRect = link.getBoundingClientRect();
          var railStyles = window.getComputedStyle(rail);
          var startInset = parseFloat(railStyles.scrollPaddingInlineStart || railStyles.scrollPaddingLeft);
          var endInset = parseFloat(railStyles.scrollPaddingInlineEnd || railStyles.scrollPaddingRight);
          startInset = Math.max(8, isNaN(startInset) ? 0 : startInset);
          endInset = Math.max(8, isNaN(endInset) ? 0 : endInset);

          var scrollportLeft = railRect.left + (rail.clientLeft || 0);
          var visibleLeft = scrollportLeft + startInset;
          var visibleRight = scrollportLeft + rail.clientWidth - endInset;
          var visibleWidth = visibleRight - visibleLeft;
          var linkWidth = linkRect.width || linkRect.right - linkRect.left;
          if (visibleWidth <= 0 || linkWidth <= 0) {
            return;
          }

          var delta = 0;
          if (linkWidth > visibleWidth) {
            // If zoom or text scaling makes a card wider than the snapport,
            // expose its start; full visibility is geometrically impossible.
            delta = linkRect.left - visibleLeft;
          } else if (linkRect.left < visibleLeft) {
            delta = linkRect.left - visibleLeft;
          } else if (linkRect.right > visibleRight) {
            delta = linkRect.right - visibleRight;
          }

          if (Math.abs(delta) < 1) {
            return;
          }

          var maxScrollLeft = Math.max(0, rail.scrollWidth - rail.clientWidth);
          var nextScrollLeft = Math.max(0, Math.min(maxScrollLeft, rail.scrollLeft + delta));
          if (Math.abs(nextScrollLeft - rail.scrollLeft) < 1) {
            return;
          }

          // Instant horizontal-only correction avoids animation/snap fighting
          // and is reduced-motion safe. The existing proximity snap remains on.
          rail.scrollLeft = nextScrollLeft;
        }));
      });
    });
  }

  function initialiseAll() {
    // Capture also covers forms introduced by WooCommerce client navigation;
    // formdata does not bubble and does not require cancelling native submit.
    document.addEventListener('formdata', omitEmptyPriceBounds, true);
    initialiseCategoryDiscoveryKeyboardFocus();
    var waiting = [];
    document.querySelectorAll('.sk-new-arrivals').forEach(function (section) {
      if (!initialise(section, 'products')) {
        waiting.push([section, 'products']);
      }
    });
    document.querySelectorAll('.sk-journal').forEach(function (section) {
      if (!initialise(section, 'articles')) {
        waiting.push([section, 'articles']);
      }
    });
    window.addEventListener('scroll', scheduleFloatingContentProtection, { passive: true });
    document.addEventListener('spacekoncept:utility-scroll', scheduleFloatingContentProtection);
    document.addEventListener('spacekoncept:utility-dock-ready', scheduleFloatingContentProtection);
    window.addEventListener('resize', scheduleFloatingContentProtection, { passive: true });
    window.addEventListener('load', scheduleFloatingContentProtection, { once: true });
    if (window.visualViewport) {
      window.visualViewport.addEventListener('resize', scheduleFloatingContentProtection, { passive: true });
      window.visualViewport.addEventListener('scroll', scheduleFloatingContentProtection, { passive: true });
    }
    document.addEventListener('focusin', scheduleFloatingContentProtection);
    document.addEventListener('focusout', scheduleFloatingContentProtection);
    // Native details toggle without a resize or a fresh focus event.
    document.addEventListener('toggle', function (event) {
      if (event.target && event.target.matches && event.target.matches('.sk-catalog-shop .sk-filter-disclosure')) {
        scheduleFloatingContentProtection();
      }
    }, true);
    watchDialogChanges();
    scheduleFloatingContentProtection();

    if (!waiting.length || !('MutationObserver' in window)) {
      return;
    }

    var observer = new MutationObserver(function () {
      waiting = waiting.filter(function (entry) {
        return !initialise(entry[0], entry[1]);
      });
      if (!waiting.length) {
        observer.disconnect();
      }
    });
    waiting.forEach(function (entry) {
      observer.observe(entry[0], { childList: true, subtree: true });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initialiseAll, { once: true });
  } else {
    initialiseAll();
  }
}());
