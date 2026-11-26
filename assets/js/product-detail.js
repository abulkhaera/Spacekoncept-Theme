/* Product-only enhancements. WooCommerce owns gallery activation and SKU values. */
(function () {
  'use strict';

  function initialise() {
    document.querySelectorAll('main.sk-single-product').forEach(function (product) {
      var label = (window.SpacekonceptProductDetail || {}).imageLabel || 'View product image %1$d of %2$d';

      function sync() {
        product.querySelectorAll('.woocommerce-product-gallery .flex-control-thumbs').forEach(function (rail) {
          var images = rail.querySelectorAll('img');
          images.forEach(function (image, index) {
            var button = image.closest('button');
            if (!button) {
              // Retain the original image node, all native listeners, and the
              // slider's controlNav references. Native button keys generate
              // one click; FlexSlider's broad image-keyup handler is not used.
              button = document.createElement('button');
              button.type = 'button';
              button.className = 'sk-gallery-thumbnail';
              image.parentNode.insertBefore(button, image);
              button.appendChild(image);
              button.addEventListener('click', function (event) {
                if (event.target !== image) image.click();
              });
              button.addEventListener('focus', function () {
                var bounds = rail.getBoundingClientRect();
                var card = button.getBoundingClientRect();
                var delta = card.left < bounds.left + 6 ? card.left - bounds.left - 6
                  : card.right > bounds.right - 6 ? card.right - bounds.right + 6 : 0;
                if (delta) rail.scrollLeft = Math.max(0, Math.min(rail.scrollWidth - rail.clientWidth, rail.scrollLeft + delta));
              });
            }
            if (!button.classList.contains('sk-gallery-thumbnail')) return;
            var name = label.replace('%1$d', index + 1).replace('%2$d', images.length);
            if (image.alt.trim()) name += ': ' + image.alt.trim();
            button.setAttribute('aria-label', name);
            button.setAttribute('aria-pressed', image.classList.contains('flex-active') ? 'true' : 'false');
          });
        });

        product.querySelectorAll('[data-sk-product-sku]').forEach(function (row) {
          var sku = row.querySelector('.sku');
          // Do not calculate, replace or cache SKUs. The native variation
          // script updates/restores .product_meta .sku; we only hide empties.
          row.hidden = !sku || !sku.textContent.trim();
        });
      }

      sync();
      if (window.MutationObserver) {
        new window.MutationObserver(sync).observe(product, {
          childList: true, subtree: true, characterData: true,
          attributes: true, attributeFilter: ['class', 'alt']
        });
      }
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialise, { once: true });
  else initialise();
})();
