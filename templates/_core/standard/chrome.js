/* Enix Platform — public chrome behaviour: profile dropdown positioning/ARIA, site menu
   subsections, "More" overflow and keyboard support. No dialogs, no dependencies. */
(function () {
    'use strict';

    function closeAll(except) {
        document.querySelectorAll('.site-nav__item.is-open, .site-nav__more.is-open').forEach(function (item) {
            if (item === except) { return; }
            item.classList.remove('is-open');
            var btn = item.querySelector(':scope > .site-nav__toggle, :scope > .site-nav__more-btn');
            if (btn) { btn.setAttribute('aria-expanded', 'false'); }
        });
    }

    // ---------- Profile dropdown ----------
    document.querySelectorAll('.header .header-actions .user-dropdown').forEach(function (dropdown) {
        var toggle = dropdown.querySelector('.user-dropdown-toggle');
        var menu = dropdown.querySelector('.user-dropdown-menu');
        if (!toggle || !menu) { return; }
        dropdown.closest('.header-actions').classList.add('has-user-dropdown');

        var pinned = false;
        var closeTimer;
        var fitMenu = function () {
            if (!dropdown.classList.contains('open')) { return; }
            dropdown.style.removeProperty('--chrome-menu-shift');
            var box = menu.getBoundingClientRect();
            var viewportWidth = document.documentElement.clientWidth;
            var scale = box.width / menu.offsetWidth;
            var overflow = Math.max(0, box.right - viewportWidth + 12) - Math.max(0, 12 - box.left);
            if (overflow && scale) {
                dropdown.style.setProperty('--chrome-menu-shift', (overflow / scale) + 'px');
            }
        };
        var setOpen = function (open) {
            clearTimeout(closeTimer);
            dropdown.classList.toggle('open', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) { fitMenu(); }
        };

        dropdown.addEventListener('pointerenter', function (event) {
            if (event.pointerType === 'mouse') { setOpen(true); }
        });
        dropdown.addEventListener('pointerleave', function (event) {
            if (event.pointerType !== 'mouse' || pinned) { return; }
            closeTimer = setTimeout(function () {
                if (!dropdown.contains(document.activeElement)) { setOpen(false); }
            }, 180);
        });
        dropdown.addEventListener('focusout', function (event) {
            if (!dropdown.contains(event.relatedTarget)) {
                pinned = false;
                setOpen(false);
            }
        });
        toggle.addEventListener('click', function () {
            pinned = !pinned;
            setOpen(pinned);
        });
        document.addEventListener('click', function (event) {
            if (!dropdown.contains(event.target) || event.target.closest('.user-dropdown-menu a')) {
                pinned = false;
                setOpen(false);
            }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && dropdown.classList.contains('open')) {
                pinned = false;
                setOpen(false);
                if (dropdown.contains(document.activeElement)) { toggle.focus(); }
            }
        });
        window.addEventListener('resize', fitMenu);
    });

    // ---------- Site navigation ----------
    document.querySelectorAll('[data-site-nav]').forEach(function (nav) {
        var list = nav.querySelector('.site-nav__list');
        var more = nav.querySelector('.site-nav__more');
        var moreList = more ? more.querySelector('.site-nav__more-list') : null;
        var moreBtn = more ? more.querySelector('.site-nav__more-btn') : null;

        nav.addEventListener('click', function (event) {
            var btn = event.target.closest('.site-nav__toggle, .site-nav__more-btn');
            if (!btn || !nav.contains(btn)) { return; }
            event.preventDefault();
            var item = btn.parentElement;
            var open = !item.classList.contains('is-open');
            closeAll(item);
            item.classList.toggle('is-open', open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            var rect = btn.getBoundingClientRect();
            document.documentElement.style.setProperty('--chrome-sub-top', Math.round(rect.bottom + 4) + 'px');
        });

        // Desktop: items that do not fit move into "More" (only when the menu is a single line).
        var relayout = function () {
            if (!more || !moreList || !list) { return; }
            var items = Array.prototype.slice.call(moreList.children);
            items.forEach(function (item) { list.insertBefore(item, more); });
            more.hidden = true;
            if (window.matchMedia('(max-width: 760px)').matches) { return; }
            var available = nav.clientWidth;
            if (list.scrollWidth <= available + 1) { return; }
            more.hidden = false;
            var candidates = Array.prototype.slice.call(list.querySelectorAll(':scope > .site-nav__item:not(.site-nav__more)'));
            for (var i = candidates.length - 1; i > 0 && list.scrollWidth > available + 1; i--) {
                moreList.insertBefore(candidates[i], moreList.firstChild);
            }
            if (moreBtn && moreList.querySelector('.is-active')) { moreBtn.classList.add('is-active'); }
        };
        relayout();
        var timer = null;
        window.addEventListener('resize', function () {
            clearTimeout(timer);
            timer = setTimeout(relayout, 120);
        });
    });

    document.addEventListener('click', function (event) {
        if (!event.target.closest('[data-site-nav]')) { closeAll(null); }
        // Homepage showcase filter (market_hub signature).
        var chip = event.target.closest('[data-sig-filter]');
        if (chip) {
            var root = chip.closest('.sig');
            var cat = chip.getAttribute('data-sig-filter');
            root.querySelectorAll('[data-sig-filter]').forEach(function (b) { b.classList.toggle('is-on', b === chip); });
            root.querySelectorAll('[data-cat]').forEach(function (tile) { tile.hidden = cat !== '' && tile.getAttribute('data-cat') !== cat; });
        }
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') { closeAll(null); }
    });
})();
