/* ==============================================================
 *  Admin settings — section menu
 *
 *  The settings cards save independently but share one long page. The
 *  pill bar under the heading jumps to a card, and the pill for the
 *  section currently in view stays active while the page scrolls. Plain
 *  anchors remain the fallback when JavaScript is unavailable; the CSS
 *  scroll-margin keeps a jumped-to card clear of the sticky bar.
 *
 *  The Commissions entry is a native `<details>` drop-down with seven
 *  cards. It opens without this file; here it only closes after a jump,
 *  and its toggle carries the active underline while one of its cards is
 *  the section on screen.
 * ============================================================== */

(() => {
  'use strict';

  const root = document.querySelector('[data-settings-tabs]');

  if (!root) {
    return;
  }

  const links = Array.from(root.querySelectorAll('[data-settings-tab]'));
  const sections = links
    .map((link) => {
      const section = document.getElementById(link.dataset.settingsTab);

      return section ? { link, section } : null;
    })
    .filter(Boolean);

  if (sections.length === 0) {
    return;
  }

  const list = root.querySelector('.settings-tab-list');
  const groupToggles = Array.from(root.querySelectorAll('[data-settings-group-toggle]'));
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const navbar = document.getElementById('layout-navbar');
  let active = null;
  let jumping = null;
  let jumpTimer = 0;

  /* Keep the selected pill inside the horizontally scrolling strip. A
   * drop-down item is not in that strip, so it never moves it. */
  const reveal = (link) => {
    if (!list || !list.contains(link) || list.scrollWidth <= list.clientWidth) {
      return;
    }

    const linkRect = link.getBoundingClientRect();
    const listRect = list.getBoundingClientRect();

    if (linkRect.left < listRect.left) {
      list.scrollLeft -= listRect.left - linkRect.left + 12;
    } else if (linkRect.right > listRect.right) {
      list.scrollLeft += linkRect.right - listRect.right + 12;
    }
  };

  const setActive = (link) => {
    if (active === link) {
      return;
    }

    active = link;

    links.forEach((item) => {
      const selected = item === link;

      item.classList.toggle('active', selected);

      if (selected) {
        item.setAttribute('aria-current', 'location');
      } else {
        item.removeAttribute('aria-current');
      }
    });

    /* A card inside the Commissions drop-down also marks its toggle, so the
     * bar always shows which part of the page is on screen. */
    const group = link.dataset.settingsGroup || '';

    groupToggles.forEach((toggle) => {
      const selected = group !== '' && toggle.dataset.settingsGroupToggle === group;

      toggle.classList.toggle('active', selected);

      if (selected) {
        toggle.setAttribute('aria-current', 'location');
      } else {
        toggle.removeAttribute('aria-current');
      }
    });

    reveal(link);
  };

  /* A jump lands a card under the sticky bar at exactly its
   * scroll-margin-top, so that is the line the active link follows. The
   * two stay in step at every breakpoint: the bar sticks on a phone too,
   * where the cards reserve a taller offset than the navbar. */
  const readingLine = () => {
    const margin = parseFloat(window.getComputedStyle(sections[0].section).scrollMarginTop || '0');

    if (margin > 0) {
      return margin + 8;
    }

    const navbarBottom = navbar ? navbar.getBoundingClientRect().bottom : 0;
    const tabsHeight = root.getBoundingClientRect().height;
    const sticky = window.getComputedStyle(root).position === 'sticky';

    return navbarBottom + (sticky ? tabsHeight : 0) + 24;
  };

  const sync = () => {
    const line = readingLine();
    let current = sections[0];

    for (const entry of sections) {
      if (entry.section.getBoundingClientRect().top > line) {
        break;
      }

      current = entry;
    }

    /* A short last card may never reach the line; still select it once the
     * page is scrolled to the bottom. */
    const atBottom = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4;

    if (atBottom) {
      current = sections[sections.length - 1];
    }

    setActive(current.link);
  };

  /* A smooth jump fires scroll events along the way, and each section
   * passing the reading line would steal the underline from the one that
   * was pressed. The pressed link stays active from the click until the
   * scroll settles; a manual scroll hands control back to the page. */
  const endJump = () => {
    if (jumping === null) {
      return;
    }

    const link = jumping;
    jumping = null;
    window.clearTimeout(jumpTimer);

    setActive(link);
  };

  const startJump = (link) => {
    jumping = link;
    window.clearTimeout(jumpTimer);
    jumpTimer = window.setTimeout(endJump, 1500);
  };

  /* Wheel, touch and key scrolling mean the reader took over the page, so
   * the section actually on screen wins again. */
  const cancelJump = () => {
    if (jumping === null) {
      return;
    }

    jumping = null;
    window.clearTimeout(jumpTimer);
    sync();
  };

  const goTo = (link, updateHash, moveFocus = false) => {
    const section = document.getElementById(link.dataset.settingsTab);

    if (!section) {
      return;
    }

    startJump(link);
    setActive(link);

    section.scrollIntoView({
      behavior: reducedMotion.matches ? 'auto' : 'smooth',
      block: 'start',
    });

    if (moveFocus) {
      section.setAttribute('tabindex', '-1');
      section.focus({ preventScroll: true });
    }

    if (updateHash && window.location.hash !== '#' + section.id) {
      window.history.pushState(null, '', '#' + section.id);
    }
  };

  links.forEach((link) => {
    link.addEventListener('click', (event) => {
      /* Modified clicks keep the browser's own behaviour (new tab, etc.). */
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
      }

      event.preventDefault();

      /* A keyboard activation moves focus to the card, like a native
       * fragment link; a mouse click leaves focus on the pill. */
      goTo(link, true, event.detail === 0);

      const disclosure = link.closest('details');

      if (disclosure) {
        disclosure.open = false;
      }
    });
  });

  /* A native disclosure stays open until it is clicked again. Close it on
   * an outside click or Escape, like the Bootstrap drop-downs beside it. */
  const closeMenus = () => {
    root.querySelectorAll('details[data-settings-dropdown][open]').forEach((details) => {
      details.open = false;
    });
  };

  document.addEventListener('click', (event) => {
    if (!event.target.closest('details[data-settings-dropdown]')) {
      closeMenus();
    }
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      closeMenus();
    }
  });

  /* The open menu is pinned to the viewport. The strip it sits in scrolls
   * sideways on a phone, and an absolutely placed menu would be clipped by
   * that overflow (or open past the left edge of the screen). */
  const dropdowns = Array.from(root.querySelectorAll('details[data-settings-dropdown]'));

  const placeMenu = (details) => {
    const menu = details.querySelector('.section-nav-more-menu');
    const summary = details.querySelector('summary');

    if (!menu || !summary) {
      return;
    }

    const gap = 8;
    const rect = summary.getBoundingClientRect();
    const width = Math.min(menu.offsetWidth, window.innerWidth - gap * 2);

    menu.style.position = 'fixed';
    menu.style.width = width + 'px';
    menu.style.left = Math.round(Math.min(Math.max(gap, rect.right - width), window.innerWidth - width - gap)) + 'px';
    menu.style.right = 'auto';
    menu.style.top = Math.round(rect.bottom + 4) + 'px';
    menu.style.maxHeight = Math.max(120, window.innerHeight - rect.bottom - 12) + 'px';
  };

  dropdowns.forEach((details) => {
    details.addEventListener('toggle', () => {
      if (details.open) {
        placeMenu(details);
      }
    });
  });

  let ticking = false;
  const onScroll = () => {
    if (ticking) {
      return;
    }

    ticking = true;
    window.requestAnimationFrame(() => {
      if (jumping === null) {
        sync();
      }

      dropdowns.forEach((details) => {
        if (details.open) {
          placeMenu(details);
        }
      });
      ticking = false;
    });
  };

  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll);
  window.addEventListener('popstate', onScroll);
  window.addEventListener('hashchange', onScroll);

  /* scrollend marks the end of a smooth jump where it is supported; the
   * startJump timer is the fallback for browsers without it. */
  if ('onscrollend' in window) {
    window.addEventListener('scrollend', endJump, { passive: true });
  }

  ['wheel', 'touchmove', 'keydown'].forEach((type) => {
    window.addEventListener(type, cancelJump, { passive: true });
  });

  /* A save returns to /admin/settings#settings-<section>; the browser has
   * already scrolled there, so only the active pill needs updating. */
  const fromHash = () => {
    let id = '';

    try {
      id = decodeURIComponent(window.location.hash.slice(1));
    } catch (error) {
      id = '';
    }

    const entry = sections.find((item) => item.section.id === id);

    if (entry) {
      setActive(entry.link);
    } else {
      sync();
    }
  };

  fromHash();
})();
