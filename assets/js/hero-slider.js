(() => {
  'use strict';

  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const smallScreen = window.matchMedia('(max-width: 767px)');

  document.querySelectorAll('.sk-hero-slider').forEach((slider) => {
    const slides = Array.from(slider.children).filter((child) => child.classList.contains('sk-hero-slide'));
    if (!slides.length) return;

    const chinese = slider.dataset.skLanguage === 'zh';
    let current = 0;
    let timer = null;
    let hovered = false;
    let focused = false;
    let touchStart = null;
    let manualPlayback = false;
    let userPaused = false;

    slider.setAttribute('role', 'region');
    slider.setAttribute('aria-roledescription', 'carousel');
    slider.setAttribute('aria-label', chinese ? '精选家具' : 'Featured furniture');

    slides.forEach((slide, index) => {
      slide.setAttribute('role', 'group');
      slide.setAttribute('aria-roledescription', 'slide');
      slide.setAttribute('aria-label', chinese
        ? `第 ${index + 1} 张，共 ${slides.length} 张`
        : `${index + 1} of ${slides.length}`);
      slide.hidden = index !== 0;
    });

    const controls = document.createElement('div');
    controls.className = 'sk-hero-controls';
    controls.setAttribute('role', 'group');
    controls.setAttribute('aria-label', chinese ? '轮播控制' : 'Slideshow controls');

    const previous = document.createElement('button');
    previous.type = 'button';
    previous.className = 'sk-hero-control';
    previous.setAttribute('aria-label', chinese ? '上一张' : 'Previous slide');
    previous.textContent = '←';

    const dotsContainer = document.createElement('div');
    dotsContainer.className = 'sk-hero-dots';
    const dots = slides.map((slide, index) => {
      const dot = document.createElement('button');
      dot.type = 'button';
      dot.className = 'sk-hero-dot';
      dot.setAttribute('aria-label', chinese
        ? `显示第 ${index + 1} 张，共 ${slides.length} 张`
        : `Show slide ${index + 1} of ${slides.length}`);
      dot.addEventListener('click', () => goTo(index, true));
      dotsContainer.append(dot);
      return dot;
    });

    const next = document.createElement('button');
    next.type = 'button';
    next.className = 'sk-hero-control';
    next.setAttribute('aria-label', chinese ? '下一张' : 'Next slide');
    next.textContent = '→';

    const pauseButton = document.createElement('button');
    pauseButton.type = 'button';
    pauseButton.className = 'sk-hero-control sk-hero-toggle';

    function updatePauseButton() {
      pauseButton.hidden = smallScreen.matches || reducedMotion.matches;
      pauseButton.setAttribute('aria-label', userPaused
        ? (chinese ? '继续自动轮播' : 'Resume slideshow')
        : (chinese ? '暂停自动轮播' : 'Pause slideshow'));
      pauseButton.setAttribute('aria-pressed', userPaused ? 'true' : 'false');
      pauseButton.textContent = userPaused ? '▶' : 'Ⅱ';
    }

    const status = document.createElement('span');
    status.className = 'sk-hero-status';
    status.setAttribute('aria-live', 'polite');
    status.setAttribute('aria-atomic', 'true');

    if (slides.length > 1) {
      controls.append(previous, dotsContainer, next, pauseButton, status);
      slider.append(controls);
    }
    slider.classList.add('is-enhanced');

    function updateDots() {
      dots.forEach((dot, index) => {
        if (index === current) dot.setAttribute('aria-current', 'true');
        else dot.removeAttribute('aria-current');
      });
    }

    function stop() {
      if (timer !== null) window.clearTimeout(timer);
      timer = null;
    }

    function pauseVideo(slide, restart = false) {
      const video = slide.querySelector('video[data-sk-video-src]');
      if (!video) return;
      video.pause();
      if (restart && video.readyState > 0) {
        try { video.currentTime = 0; } catch (_) { /* A not-yet-seekable stream is fine. */ }
      }
    }

    function syncVideo(fromUser = false) {
      const slide = slides[current];
      const video = slide.querySelector('video[data-sk-video-src]');
      if (!video) return;
      const playButton = slide.querySelector('.sk-hero-video-play');
      const mayAutoplay = !smallScreen.matches && !reducedMotion.matches && !document.hidden;
      if (!fromUser && !mayAutoplay) {
        pauseVideo(slide);
        if (playButton) playButton.hidden = false;
        return;
      }

      video.muted = true;
      video.playsInline = true;
      // Let the page finish loading (poster = LCP) before the video starts downloading.
      if (!video.src && !fromUser && document.readyState !== 'complete') {
        if (!video.dataset.skWaiting) {
          video.dataset.skWaiting = '1';
          window.addEventListener('load', () => window.setTimeout(() => {
            delete video.dataset.skWaiting;
            if (slides[current] === slide) syncVideo();
          }, 1500), { once: true });
        }
        return;
      }
      if (!video.src) video.src = video.dataset.skVideoSrc;
      const attempt = video.play();
      if (playButton) playButton.hidden = true;
      if (attempt && typeof attempt.catch === 'function') {
        attempt.catch(() => {
          if (slides[current] === slide && playButton) playButton.hidden = false;
        });
      }
    }

    function schedule() {
      stop();
      if (slides.length < 2 || reducedMotion.matches || smallScreen.matches || userPaused || hovered || (focused && document.activeElement !== pauseButton) || document.hidden || manualPlayback) return;
      timer = window.setTimeout(() => {
        goTo(current + 1, false);
        schedule();
      }, 7000);
    }

    function announce() {
      const active = slides[current];
      const heading = active.querySelector('.sk-hero-title');
      const description = heading ? heading.textContent.trim() : (active.dataset.skSlideTitle || '');
      status.textContent = chinese
        ? `第 ${current + 1} 张，共 ${slides.length} 张：${description}`
        : `Slide ${current + 1} of ${slides.length}: ${description}`;
    }

    function goTo(index, manual) {
      const target = (index + slides.length) % slides.length;
      if (target === current) {
        if (manual && slides[current].querySelector('video')) {
          manualPlayback = true;
          syncVideo(true);
        }
        if (manual) schedule();
        return;
      }

      pauseVideo(slides[current], true);
      slides[current].hidden = true;
      slides[current].classList.remove('is-entering');
      current = target;
      manualPlayback = false;
      const active = slides[current];
      active.hidden = false;
      if (!reducedMotion.matches) {
        active.classList.remove('is-entering');
        void active.offsetWidth;
        active.classList.add('is-entering');
      }

      const userSelectedVideo = manual && Boolean(active.querySelector('video'));
      if (userSelectedVideo) manualPlayback = true;
      syncVideo(userSelectedVideo);
      updateDots();
      if (manual) announce();
      schedule();
    }

    slides.forEach((slide) => {
      const playButton = slide.querySelector('.sk-hero-video-play');
      if (!playButton) return;
      playButton.addEventListener('click', () => {
        if (slides[current] !== slide) return;
        manualPlayback = true;
        syncVideo(true);
        stop();
      });
    });

    previous.addEventListener('click', () => goTo(current - 1, true));
    next.addEventListener('click', () => goTo(current + 1, true));
    pauseButton.addEventListener('click', () => {
      userPaused = !userPaused;
      if (!userPaused) manualPlayback = false;
      updatePauseButton();
      schedule();
    });
    slider.addEventListener('mouseenter', () => { hovered = true; stop(); });
    slider.addEventListener('mouseleave', () => { hovered = false; schedule(); });
    slider.addEventListener('focusin', () => { focused = true; stop(); });
    slider.addEventListener('focusout', (event) => {
      if (!slider.contains(event.relatedTarget)) { focused = false; schedule(); }
    });
    document.addEventListener('visibilitychange', () => {
      if (document.hidden) {
        pauseVideo(slides[current]);
        manualPlayback = false;
      } else {
        syncVideo();
      }
      schedule();
    });
    reducedMotion.addEventListener('change', () => { syncVideo(); updatePauseButton(); schedule(); });
    smallScreen.addEventListener('change', () => { syncVideo(); updatePauseButton(); schedule(); });

    slider.addEventListener('touchstart', (event) => {
      if (event.touches.length !== 1 || event.target.closest('a, button')) return;
      touchStart = { x: event.touches[0].clientX, y: event.touches[0].clientY };
    }, { passive: true });
    slider.addEventListener('touchend', (event) => {
      if (!touchStart || event.changedTouches.length !== 1) return;
      const dx = event.changedTouches[0].clientX - touchStart.x;
      const dy = event.changedTouches[0].clientY - touchStart.y;
      touchStart = null;
      if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) * 1.3) {
        goTo(current + (dx < 0 ? 1 : -1), true);
      }
    }, { passive: true });
    slider.addEventListener('touchcancel', () => { touchStart = null; }, { passive: true });

    updateDots();
    updatePauseButton();
    syncVideo();
    schedule();
  });
})();
