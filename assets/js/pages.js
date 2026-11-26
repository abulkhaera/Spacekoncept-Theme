/* Search/filter enhancement for native, administrator-authored FAQ details.
 * Without JavaScript every question remains readable and expandable. */
(function () {
  'use strict';
  function initialise(root) {
    if (root.dataset.skFaqReady) return;
    var groups = Array.from(root.querySelectorAll('.sk-page-faq__group'));
    if (!groups.length) return;
    root.dataset.skFaqReady = '1';
    var labels = window.SpacekonceptPages || {};
    var toolbar = document.createElement('div');
    toolbar.className = 'sk-page-faq__toolbar';
    var label = document.createElement('label');
    label.className = 'sk-page-faq__search';
    label.appendChild(document.createTextNode(labels.search || 'Search questions'));
    var search = document.createElement('input');
    search.type = 'search'; search.autocomplete = 'off';
    label.appendChild(search); toolbar.appendChild(label);
    var filters = document.createElement('div');
    filters.className = 'sk-page-faq__filters';
    filters.setAttribute('role', 'group');
    filters.setAttribute('aria-label', labels.topics || 'FAQ topics');
    var status = document.createElement('p');
    status.className = 'sk-page-faq__status'; status.setAttribute('role', 'status');
    toolbar.appendChild(filters); toolbar.appendChild(status);
    root.insertBefore(toolbar, root.firstChild);
    var selected = -1;
    var buttons = [];
    function update() {
      var term = search.value.trim().toLocaleLowerCase();
      var found = 0;
      groups.forEach(function (group, index) {
        var matches = 0;
        group.querySelectorAll('details').forEach(function (item) {
          var show = (selected === -1 || selected === index)
            && (!term || item.textContent.toLocaleLowerCase().includes(term));
          item.hidden = !show;
          if (show) { matches++; found++; }
        });
        group.hidden = matches === 0;
      });
      buttons.forEach(function (button, index) { button.setAttribute('aria-pressed', String(selected === index - 1)); });
      status.textContent = String(found) + ' ' + (labels.matches || 'matching questions');
    }
    [labels.all || 'All', ...groups.map(function (group) {
      var heading = group.querySelector('h2,h3'); return heading ? heading.textContent.trim() : '';
    })].forEach(function (text, index) {
      var button = document.createElement('button');
      button.type = 'button'; button.textContent = text;
      button.addEventListener('click', function () { selected = index - 1; update(); });
      buttons.push(button); filters.appendChild(button);
    });
    search.addEventListener('input', update);
    search.addEventListener('search', update);
    update();
  }
  function start() { document.querySelectorAll('.sk-pages-04 .sk-page-faq').forEach(initialise); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once:true});
  else start();
}());

/* Pages-12 progressive enhancement. No content is persisted by this script. */
(function () {
  'use strict';
  var labels = window.SpacekonceptPages || {};
  function isoDate(value) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return null;
    var date = new Date(value + 'T00:00:00Z');
    return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value ? date : null;
  }
  function singaporeParts(epoch) {
    var parts = {};
    new Intl.DateTimeFormat('en-GB', {timeZone:'Asia/Singapore', year:'numeric', month:'2-digit', day:'2-digit', hour:'2-digit', minute:'2-digit', hourCycle:'h23'})
      .formatToParts(new Date(epoch)).forEach(function (part) { parts[part.type] = part.value; });
    return {date:parts.year + '-' + parts.month + '-' + parts.day, time:parts.hour + ':' + parts.minute};
  }
  function dateAllowed(value, now, rules) {
    var date = isoDate(value);
    return !!date && value >= now.date && rules.weekdays.includes(date.getUTCDay())
      && (value !== now.date || now.time < rules.closes);
  }
  function requestAllowed(date, time, now, rules) {
    return dateAllowed(date, now, rules) && /^(?:[01]\d|2[0-3]):[0-5]\d$/.test(time)
      && time >= rules.opens && time <= rules.closes && (date !== now.date || time > now.time);
  }
  function appointment(form) {
    if (form.dataset.skCalendarReady) return;
    var rules;
    try { rules = JSON.parse(form.dataset.skAppointmentRules); } catch (_) { return; }
    if (!rules || rules.timezone !== 'Asia/Singapore' || !Array.isArray(rules.weekdays)) return;
    var date = form.querySelector('[name=preferred_date]');
    var time = form.querySelector('[name=preferred_time]');
    if (!date || !time) return;
    form.dataset.skCalendarReady = '1';
    var clockStart = performance.now();
    function now() { return singaporeParts(rules.serverNow + performance.now() - clockStart); }
    var locale = document.documentElement.lang.toLowerCase().startsWith('zh') ? 'zh-CN' : 'en-SG';
    var picker = document.createElement('div'); picker.className = 'sk-date-picker';
    var toggle = document.createElement('button'); toggle.type = 'button';
    toggle.textContent = labels.chooseDate || 'Choose a date'; toggle.setAttribute('aria-expanded', 'false');
    var calendar = document.createElement('div'); calendar.className = 'sk-date-calendar'; calendar.hidden = true;
    calendar.id = date.id + '-calendar'; calendar.setAttribute('role', 'group'); calendar.setAttribute('aria-label', toggle.textContent);
    toggle.setAttribute('aria-controls', calendar.id);
    var header = document.createElement('div'); header.className = 'sk-date-calendar__header';
    var previous = document.createElement('button'); previous.type = 'button'; previous.textContent = '‹'; previous.setAttribute('aria-label', labels.previousMonth || 'Previous month');
    var monthLabel = document.createElement('strong'); monthLabel.setAttribute('aria-live', 'polite');
    var next = document.createElement('button'); next.type = 'button'; next.textContent = '›'; next.setAttribute('aria-label', labels.nextMonth || 'Next month');
    header.append(previous, monthLabel, next);
    var grid = document.createElement('div'); grid.className = 'sk-date-calendar__grid';
    calendar.append(header, grid); picker.append(toggle, calendar);
    date.closest('.sk-form-field').insertAdjacentElement('afterend', picker);
    // Native dates cannot disable individual weekends. Replace only this
    // control, retaining an editable ISO value and ordinary form submission.
    date.type = 'text'; date.inputMode = 'numeric'; date.pattern = '\\d{4}-\\d{2}-\\d{2}'; date.placeholder = 'YYYY-MM-DD';
    var month = isoDate(now().date); month.setUTCDate(1);
    function close(returnFocus) {
      calendar.hidden = true; toggle.setAttribute('aria-expanded', 'false');
      if (returnFocus) toggle.focus({preventScroll:true});
    }
    function draw(focusValue) {
      grid.replaceChildren();
      monthLabel.textContent = new Intl.DateTimeFormat(locale, {month:'long',year:'numeric',timeZone:'UTC'}).format(month);
      var today = now();
      previous.disabled = month.toISOString().slice(0,7) <= today.date.slice(0,7);
      for (var weekday = 0; weekday < 7; weekday++) {
        var dayLabel = document.createElement('span');
        dayLabel.textContent = new Intl.DateTimeFormat(locale, {weekday:'short',timeZone:'UTC'}).format(new Date(Date.UTC(2024,0,1 + weekday)));
        grid.appendChild(dayLabel);
      }
      var offset = (month.getUTCDay() + 6) % 7;
      for (var blank = 0; blank < offset; blank++) grid.appendChild(document.createElement('span'));
      var days = new Date(Date.UTC(month.getUTCFullYear(), month.getUTCMonth() + 1, 0)).getUTCDate();
      var buttons = [];
      for (var day = 1; day <= days; day++) {
        var value = new Date(Date.UTC(month.getUTCFullYear(), month.getUTCMonth(), day)).toISOString().slice(0,10);
        var button = document.createElement('button'); button.type = 'button'; button.textContent = String(day);
        button.dataset.date = value; button.disabled = !dateAllowed(value, today, rules);
        button.setAttribute('aria-label', new Intl.DateTimeFormat(locale, {dateStyle:'full',timeZone:'UTC'}).format(isoDate(value)));
        button.setAttribute('aria-pressed', String(date.value === value)); button.tabIndex = -1;
        button.addEventListener('click', function (event) {
          date.value = event.currentTarget.dataset.date; validate(); close(false); time.focus();
        });
        button.addEventListener('keydown', function (event) {
          var shifts = {ArrowLeft:-1,ArrowRight:1,ArrowUp:-7,ArrowDown:7};
          if (!Object.prototype.hasOwnProperty.call(shifts, event.key)) return;
          event.preventDefault();
          var target = isoDate(event.currentTarget.dataset.date);
          target.setUTCDate(target.getUTCDate() + shifts[event.key]);
          var step = shifts[event.key] < 0 ? -1 : 1;
          for (var attempt = 0; attempt < 7 && !dateAllowed(target.toISOString().slice(0,10), now(), rules); attempt++) target.setUTCDate(target.getUTCDate() + step);
          var destination = target.toISOString().slice(0,10);
          if (!dateAllowed(destination, now(), rules)) return;
          month = new Date(Date.UTC(target.getUTCFullYear(),target.getUTCMonth(),1)); draw(destination);
        });
        buttons.push(button); grid.appendChild(button);
      }
      var active = buttons.find(function (b) { return !b.disabled && b.dataset.date === (focusValue || date.value); }) || buttons.find(function (b) { return !b.disabled; });
      if (active) { active.tabIndex = 0; if (focusValue) active.focus({preventScroll:true}); }
    }
    function validate() {
      var today = now();
      date.setCustomValidity(date.value && !dateAllowed(date.value,today,rules) ? labels.scheduleError || 'Choose a future weekday date.' : '');
      time.min = rules.opens; time.max = rules.closes;
      if (date.value === today.date && today.time >= rules.opens && today.time < rules.closes) {
        var minute = isoDate(today.date); var clock = today.time.split(':');
        minute.setUTCHours(Number(clock[0]), Number(clock[1]) + 1); time.min = minute.toISOString().slice(11,16);
      }
      time.setCustomValidity(date.value && time.value && !requestAllowed(date.value,time.value,today,rules) ? labels.scheduleError || 'Choose an available future time.' : '');
    }
    toggle.addEventListener('click', function () {
      if (!calendar.hidden) { close(false); return; }
      var selected = isoDate(date.value) || isoDate(now().date);
      month = new Date(Date.UTC(selected.getUTCFullYear(),selected.getUTCMonth(),1));
      calendar.hidden = false; toggle.setAttribute('aria-expanded','true'); draw(selected.toISOString().slice(0,10));
    });
    previous.addEventListener('click', function () { month.setUTCMonth(month.getUTCMonth() - 1); draw(); });
    next.addEventListener('click', function () { month.setUTCMonth(month.getUTCMonth() + 1); draw(); });
    calendar.addEventListener('keydown', function (event) { if (event.key === 'Escape') { event.preventDefault(); close(true); } });
    date.addEventListener('input',validate); time.addEventListener('input',validate);
    date.addEventListener('change',validate); time.addEventListener('change',validate);
    form.addEventListener('focusin', validate);
    form.addEventListener('submit', function (event) { validate(); if (!form.reportValidity()) event.preventDefault(); });
    validate();
  }
  function policy(root) {
    if (!root || root.dataset.skPolicyReady) return;
    root.dataset.skPolicyReady = '1';
    var hero = root.querySelector('.sk-page-hero,.sk-policy12-heading');
    var headings = Array.from(root.querySelectorAll('h2,h3')).filter(function (h) { return !hero || !hero.contains(h); });
    var layout = document.createElement('div'); layout.className = 'sk-policy12-layout';
    var content = document.createElement('div'); content.className = 'sk-policy12-content';
    var toc = document.createElement('details'); toc.className = 'sk-policy12-toc'; toc.open = window.matchMedia('(min-width:768px)').matches;
    var summary = document.createElement('summary'); summary.textContent = labels.contents || 'On this page';
    var nav = document.createElement('nav'); nav.setAttribute('aria-label', summary.textContent);
    headings.forEach(function (h,index) {
      if (!h.id) { var id = 'policy-section-' + (index + 1); while (document.getElementById(id)) id += '-section'; h.id = id; }
      var link = document.createElement('a'); link.href = '#' + h.id; link.textContent = h.textContent.trim(); nav.appendChild(link);
    });
    toc.append(summary,nav);
    Array.from(root.childNodes).forEach(function (node) { if (node !== hero) content.appendChild(node); });
    if (hero) root.prepend(hero);
    if (headings.length) layout.appendChild(toc);
    else layout.classList.add('sk-policy12-layout--text');
    layout.appendChild(content); root.appendChild(layout);
    content.querySelectorAll('table').forEach(function (table) {
      var frame = document.createElement('div'); frame.className = 'sk-policy12-table';
      table.before(frame); frame.appendChild(table);
      if (frame.scrollWidth > frame.clientWidth) { frame.tabIndex = 0; frame.setAttribute('role','region'); frame.setAttribute('aria-label', table.caption ? table.caption.textContent : summary.textContent); }
    });
  }
  function startPages12() {
    document.querySelectorAll('.sk-pages12-policy .sk-pages-04 > .wp-block-post-content').forEach(policy);
    document.querySelectorAll('.sk-pages12-marketing form[data-sk-appointment-rules]').forEach(appointment);
    document.querySelectorAll('.sk-pages12-marketing .sk-form').forEach(function (form) {
      var submit = form.querySelector('button[type=submit]'); if (!submit) return;
      var original = submit.textContent;
      form.addEventListener('submit', function (event) {
        if (event.defaultPrevented || !form.checkValidity()) return;
        submit.disabled = true; submit.textContent = labels.sending || 'Sending enquiry…'; form.setAttribute('aria-busy','true');
      });
      window.addEventListener('pageshow', function () { submit.disabled = false; submit.textContent = original; form.removeAttribute('aria-busy'); });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', startPages12, {once:true});
  else startPages12();
}());
