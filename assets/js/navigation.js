(() => {
  'use strict';

  const isTouchLayout = () => window.matchMedia('(max-width: 1024px)').matches;

  const applyTouchState = (toggle, expanded) => {
    const item = toggle.parentElement;

    toggle.dataset.skMobileExpanded = String(expanded);
    toggle.setAttribute('aria-expanded', String(expanded));
    item.dataset.skMobileOpen = String(expanded);
  };

  const resetTouchSubmenus = (navigation, desiredStates) => {
    if (!isTouchLayout()) {
      return;
    }

    navigation.querySelectorAll(
      '.wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation-item.has-child'
    ).forEach((item) => {
      const toggle = item.querySelector(':scope > .wp-block-navigation-submenu__toggle');

      if (!toggle) {
        return;
      }

      desiredStates.set(toggle, false);
      applyTouchState(toggle, false);
    });
  };

  const boundResponsiveContainers = new WeakMap();

  const initializeNavigation = (navigation) => {
    const responsiveContainer = navigation.querySelector(
      '.wp-block-navigation__responsive-container'
    );

    if (!responsiveContainer) {
      return;
    }

    if (boundResponsiveContainers.get(navigation) === responsiveContainer) {
      return;
    }

    boundResponsiveContainers.set(navigation, responsiveContainer);

    const desiredStates = new WeakMap();
    let menuWasOpen = false;
    let syncing = false;

    const reconcileTouchStates = () => {
      if (!isTouchLayout() || !responsiveContainer.classList.contains('is-menu-open')) {
        return;
      }

      syncing = true;
      navigation.querySelectorAll(
        '.wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation-item.has-child'
      ).forEach((item) => {
        const toggle = item.querySelector(':scope > .wp-block-navigation-submenu__toggle');

        if (!toggle) {
          return;
        }

        const expanded = desiredStates.has(toggle) ? desiredStates.get(toggle) : false;
        desiredStates.set(toggle, expanded);
        applyTouchState(toggle, expanded);
      });
      window.queueMicrotask(() => { syncing = false; });
    };

    navigation.addEventListener('click', (event) => {
      if (!isTouchLayout()) {
        const toggle = event.target.closest('.wp-block-navigation-submenu__toggle');

        if (toggle && navigation.contains(toggle)) {
          toggle.parentElement.classList.remove('sk-nav-escape-closed');
        }

        return;
      }

      const toggle = event.target.closest(
        '.wp-block-navigation__responsive-container.is-menu-open .wp-block-navigation-submenu__toggle'
      );

      if (!toggle || !navigation.contains(toggle)) {
        return;
      }

      event.preventDefault();
      event.stopImmediatePropagation();

      const expanded = desiredStates.has(toggle)
        ? desiredStates.get(toggle)
        : 'true' === toggle.getAttribute('aria-expanded');
      const nextExpanded = !expanded;

      desiredStates.set(toggle, nextExpanded);
      applyTouchState(toggle, nextExpanded);
      toggle.focus({ preventScroll: true });
    }, true);

    document.addEventListener('keydown', (event) => {
      if ('Escape' !== event.key || navigation.querySelector('.wp-block-navigation__responsive-container') !== responsiveContainer) {
        return;
      }

      if (isTouchLayout()) {
        if (!responsiveContainer.classList.contains('is-menu-open')) {
          return;
        }

        const expandedItems = [...responsiveContainer.querySelectorAll(
          '.wp-block-navigation-item.has-child[data-sk-mobile-open="true"]'
        )];
        const item = expandedItems.at(-1);

        if (!item) {
          return;
        }

        const toggle = item.querySelector(':scope > .wp-block-navigation-submenu__toggle');

        if (!toggle) {
          return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();
        desiredStates.set(toggle, false);
        applyTouchState(toggle, false);
        toggle.focus({ preventScroll: true });
        return;
      }

      const openItems = [...navigation.querySelectorAll('.wp-block-navigation-item.has-child')]
        .filter((item) => {
          const panel = item.querySelector(':scope > .wp-block-navigation__submenu-container');
          return panel && 'visible' === window.getComputedStyle(panel).visibility;
        });

      if (!openItems.length) {
        return;
      }

      event.preventDefault();
      event.stopImmediatePropagation();

      openItems.reverse().forEach((item) => {
        const toggle = item.querySelector(':scope > .wp-block-navigation-submenu__toggle');

        if (toggle && 'true' === toggle.getAttribute('aria-expanded')) {
          toggle.click();
        }

        item.classList.add('sk-nav-escape-closed');
      });
    }, true);

    navigation.addEventListener('pointerout', (event) => {
      const item = event.target.closest('.sk-nav-escape-closed');

      if (item && !item.contains(event.relatedTarget)) {
        item.classList.remove('sk-nav-escape-closed');
      }
    });

    navigation.addEventListener('focusout', (event) => {
      const item = event.target.closest('.sk-nav-escape-closed');

      if (item && !item.contains(event.relatedTarget)) {
        item.classList.remove('sk-nav-escape-closed');
      }
    });

    const observer = new MutationObserver(() => {
      const menuIsOpen = responsiveContainer.classList.contains('is-menu-open');

      if (syncing) {
        return;
      }

      if (menuIsOpen && !menuWasOpen) {
        menuWasOpen = true;
        window.requestAnimationFrame(() => resetTouchSubmenus(navigation, desiredStates));
      } else if (!menuIsOpen) {
        menuWasOpen = false;
      } else if (menuIsOpen) {
        window.requestAnimationFrame(reconcileTouchStates);
      }
    });

    observer.observe(responsiveContainer, {
      attributes: true,
      childList: true,
      subtree: true,
      attributeFilter: ['class', 'aria-expanded'],
    });
  };

  const scanNavigations = () => {
    document.querySelectorAll('.sk-primary-navigation').forEach(initializeNavigation);
  };

  const observeNavigations = () => {
    scanNavigations();

    if (!document.body) {
      return;
    }

    new MutationObserver(scanNavigations).observe(document.body, {
      childList: true,
      subtree: true,
    });
  };

  if (document.body) {
    observeNavigations();
  } else {
    document.addEventListener('DOMContentLoaded', observeNavigations, { once: true });
  }
})();
