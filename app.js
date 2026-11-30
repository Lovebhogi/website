(() => {
  const slideshow = document.getElementById('anniversary-slideshow');

  if (slideshow) {
    const slides = Array.from(slideshow.querySelectorAll('[data-anniversary-slide]'));
    const dots = Array.from(slideshow.querySelectorAll('[data-slide-to]'));
    const status = slideshow.querySelector('[data-slide-status]');
    const toggle = slideshow.querySelector('[data-slide-toggle]');
    let activeIndex = 0;
    let paused = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let timer = null;

    const stopSlideshow = () => {
      if (timer !== null) {
        window.clearInterval(timer);
        timer = null;
      }
    };

    const showSlide = (index) => {
      activeIndex = (index + slides.length) % slides.length;
      slides.forEach((slide, slideIndex) => {
        const active = slideIndex === activeIndex;
        slide.hidden = !active;
        slide.setAttribute('aria-hidden', String(!active));
      });
      dots.forEach((dot, dotIndex) => {
        if (dotIndex === activeIndex) {
          dot.setAttribute('aria-current', 'true');
        } else {
          dot.removeAttribute('aria-current');
        }
      });
      if (status) {
        status.textContent = `Photo ${activeIndex + 1} of ${slides.length}`;
      }
    };

    const startSlideshow = () => {
      stopSlideshow();
      if (!paused && !document.hidden && slides.length > 1) {
        timer = window.setInterval(() => showSlide(activeIndex + 1), 6000);
      }
    };

    const previous = slideshow.querySelector('[data-slide-previous]');
    const next = slideshow.querySelector('[data-slide-next]');
    if (previous && next && toggle && slides.length > 1) {
      previous.addEventListener('click', () => {
        showSlide(activeIndex - 1);
        startSlideshow();
      });
      next.addEventListener('click', () => {
        showSlide(activeIndex + 1);
        startSlideshow();
      });
      dots.forEach((dot) => {
        dot.addEventListener('click', () => {
          showSlide(Number(dot.dataset.slideTo));
          startSlideshow();
        });
      });
      toggle.addEventListener('click', () => {
        paused = !paused;
        toggle.textContent = paused ? 'Play' : 'Pause';
        toggle.setAttribute('aria-label', paused ? 'Play slideshow' : 'Pause slideshow');
        startSlideshow();
      });
      slideshow.addEventListener('mouseenter', stopSlideshow);
      slideshow.addEventListener('mouseleave', startSlideshow);
      slideshow.addEventListener('focusin', stopSlideshow);
      slideshow.addEventListener('focusout', (event) => {
        if (!slideshow.contains(event.relatedTarget)) {
          startSlideshow();
        }
      });
      document.addEventListener('visibilitychange', startSlideshow);
      toggle.textContent = paused ? 'Play' : 'Pause';
      toggle.setAttribute('aria-label', paused ? 'Play slideshow' : 'Pause slideshow');
      startSlideshow();
    }
  }

  const qrContainer = document.getElementById('registration-qr');
  const status = document.getElementById('qr-status');
  const link = document.getElementById('registration-url');
  const localNote = document.getElementById('qr-local-note');

  if (qrContainer && status && link && localNote) {
    const registrationUrl = new URL('register.php', window.location.href).href;
    link.href = registrationUrl;
    link.textContent = registrationUrl;

    if (['localhost', '127.0.0.1', '::1'].includes(window.location.hostname)) {
      localNote.textContent = 'This is a local preview. Other phones cannot reach this address; deploy the site or use a network-reachable URL before sharing the QR.';
      localNote.hidden = false;
    }

    if (typeof QRCode === 'undefined') {
      status.textContent = 'The QR generator could not load. Use the registration link above instead.';
      status.classList.add('qr-status-error');
    } else {
      new QRCode(qrContainer, {
        text: registrationUrl,
        width: 208,
        height: 208,
        colorDark: '#123c35',
        colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.M,
      });
      status.textContent = 'Scan this code to open the form.';
    }
  }

  const committeeFilter = document.getElementById('committee-filter');
  const committeeSearch = document.getElementById('committee-search');
  const committeeResults = document.getElementById('committee-results');
  const noCommitteeResults = document.getElementById('committee-no-results');
  const committeeGroups = Array.from(document.querySelectorAll('.committee-group'));

  if (!committeeFilter || !committeeSearch || !committeeResults) {
    return;
  }

  const updateCommitteeResults = () => {
    const selectedCommittee = committeeFilter.value;
    const searchTerm = committeeSearch.value.trim().toLocaleLowerCase();
    let visibleGroupCount = 0;
    let visibleMemberCount = 0;

    committeeGroups.forEach((group) => {
      const selected = selectedCommittee === 'all' || group.dataset.committeeId === selectedCommittee;
      const members = Array.from(group.querySelectorAll('.team-card'));
      let groupMemberCount = 0;

      members.forEach((member) => {
        const name = (member.dataset.memberName || '').toLocaleLowerCase();
        const matches = name.includes(searchTerm);
        member.hidden = !matches;
        if (matches) {
          groupMemberCount += 1;
        }
      });

      const hasNoSearchMatches = searchTerm !== '' && groupMemberCount === 0;
      group.hidden = !selected || hasNoSearchMatches;
      if (!group.hidden) {
        visibleGroupCount += 1;
        visibleMemberCount += groupMemberCount;
      }
    });

    if (noCommitteeResults) {
      noCommitteeResults.hidden = visibleGroupCount !== 0;
    }

    if (searchTerm !== '') {
      committeeResults.textContent = `${visibleMemberCount} matching member${visibleMemberCount === 1 ? '' : 's'} in ${visibleGroupCount} sub-committee${visibleGroupCount === 1 ? '' : 's'}.`;
    } else if (selectedCommittee === 'all') {
      committeeResults.textContent = `Showing all ${visibleGroupCount} sub-committees.`;
    } else {
      committeeResults.textContent = `Showing ${visibleGroupCount} sub-committee.`;
    }
  };

  committeeFilter.addEventListener('change', updateCommitteeResults);
  committeeSearch.addEventListener('input', updateCommitteeResults);
  updateCommitteeResults();
})();
