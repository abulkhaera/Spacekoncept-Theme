/* Journal-only progressive enhancement. Native links and content work without JS. */
(function () {
  'use strict';
  var labels = window.SpacekonceptJournal || {};
  var content = document.querySelector('.sk-journal-article .sk-article-content');
  var sidebar = document.querySelector('[data-sk-article-toc]');
  function headingId(heading, index) {
    if (heading.id) return heading.id; // Preserve existing inbound anchors.
    var base = 'sk-article-section-' + (index + 1);
    var id = base;
    var suffix = 1;
    while (document.getElementById(id)) { id = base + '-' + suffix++; }
    heading.id = id;
    return id;
  }
  if (content && sidebar) {
    var headings = Array.from(content.querySelectorAll('h2, h3')).filter(function (h) { return h.textContent.trim(); });
    if (headings.length > 1) {
      var details = document.createElement('details');
      var summary = document.createElement('summary');
      summary.textContent = labels.contents || 'In this article';
      var list = document.createElement('ol');
      headings.forEach(function (heading, index) {
        var item = document.createElement('li');
        if (heading.tagName === 'H3') item.className = 'sk-article-toc__sub';
        var link = document.createElement('a');
        link.href = '#' + encodeURIComponent(headingId(heading, index));
        link.textContent = heading.textContent.trim();
        item.appendChild(link);
        list.appendChild(item);
        // Use the dock's existing scroll container rather than moving the page shell.
        link.addEventListener('click', function (event) {
          if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button > 0) return;
          var dock = window.SpacekonceptUtilityDock;
          var scroll = dock && dock.active ? dock.scrollElement : null;
          if (!scroll) return; // Native anchors already handle ordinary window scrolling.
          event.preventDefault();
          var top = scroll.scrollTop + heading.getBoundingClientRect().top - scroll.getBoundingClientRect().top - 24;
          scroll.scrollTo({top: Math.max(0, top), behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'});
          var priorTabindex = heading.getAttribute('tabindex');
          heading.setAttribute('tabindex', '-1');
          heading.focus({preventScroll: true});
          heading.addEventListener('blur', function restore() {
            if (priorTabindex === null) heading.removeAttribute('tabindex');
            else heading.setAttribute('tabindex', priorTabindex);
          }, {once: true});
          // Keep any language/sort context in the URL; do not push duplicate history entries.
          window.history.replaceState(null, '', link.href);
        });
      });
      details.appendChild(summary);
      details.appendChild(list);
      var desktop = window.matchMedia('(min-width: 1024px)');
      details.open = desktop.matches;
      desktop.addEventListener('change', function (event) { details.open = event.matches; });
      sidebar.appendChild(details);
      sidebar.hidden = false;
    }
  }
}());
