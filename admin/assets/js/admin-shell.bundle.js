/* ENIX PLATFORM Stage 5 — stable admin shell + bounded heartbeat. */
(function () {
    'use strict';

    function bootShell() {
        var root = document.documentElement;
        var wrapper = document.querySelector('.admin-wrapper');
        var sidebarToggle = document.querySelector('.sidebar-toggle');
        var sidebarOverlay = document.querySelector('.sidebar-overlay');

        try {
            [
                'enix_admin_menu_open', 'enix_admin_sidebar_open',
                'enix_admin_sidebar_sections', 'enix_admin_open_sections',
                'enix_admin_nav_open', 'adminSidebarOpen', 'adminMenuOpen'
            ].forEach(function (key) {
                try { window.localStorage && window.localStorage.removeItem(key); } catch (e) {}
                try { window.sessionStorage && window.sessionStorage.removeItem(key); } catch (e) {}
            });
        } catch (e) {}

        function closeSidebar() {
            wrapper && wrapper.classList.remove('sidebar-open');
            sidebarToggle && sidebarToggle.setAttribute('aria-expanded', 'false');
        }
        function openSidebar() {
            wrapper && wrapper.classList.add('sidebar-open');
            sidebarToggle && sidebarToggle.setAttribute('aria-expanded', 'true');
        }

        document.querySelectorAll('.menu-section .section-toggle').forEach(function (toggle) {
            toggle.addEventListener('click', function () {
                var section = toggle.closest('.menu-section');
                if (!section) return;
                var shouldOpen = !section.classList.contains('open');
                document.querySelectorAll('.menu-section.open').forEach(function (openSection) {
                    if (openSection !== section) openSection.classList.remove('open');
                });
                section.classList.toggle('open', shouldOpen);
            });
        });

        var userMenu = document.querySelector('.user-menu');
        userMenu && userMenu.addEventListener('click', function (event) {
            event.stopPropagation();
            userMenu.classList.toggle('open');
        });
        document.addEventListener('click', function (event) {
            if (!event.target.closest('.user-menu')) userMenu && userMenu.classList.remove('open');
        });
        sidebarToggle && sidebarToggle.addEventListener('click', function () {
            wrapper && wrapper.classList.contains('sidebar-open') ? closeSidebar() : openSidebar();
        });
        sidebarOverlay && sidebarOverlay.addEventListener('click', closeSidebar);
        document.querySelectorAll('.sidebar a, .sidebar .submenu-item').forEach(function (link) {
            link.addEventListener('click', function () { if (window.innerWidth <= 992) closeSidebar(); });
        });
        window.addEventListener('resize', function () { if (window.innerWidth > 992) closeSidebar(); }, {passive: true});

        root.classList.remove('enix-admin-boot');
        root.classList.add('enix-admin-ready');
        startHeartbeat();
    }

    function startHeartbeat() {
        var body = document.body;
        if (!body) return;
        var intervalMs = Math.max(15000, Number(body.dataset.enixHeartbeatInterval || 30) * 1000);
        var csrf = String(body.dataset.enixCsrf || '');
        var storageKey = 'enix_admin_presence_heartbeat_at';
        var inFlight = false;

        function due() {
            var now = Date.now();
            try {
                var last = Number(window.sessionStorage.getItem(storageKey) || 0);
                if (last > 0 && now - last < intervalMs) return false;
                window.sessionStorage.setItem(storageKey, String(now));
            } catch (e) {}
            return true;
        }
        function send(force) {
            if (inFlight || document.hidden || (!force && !due())) return;
            inFlight = true;
            var payload = new URLSearchParams();
            payload.set('csrf_token', csrf);
            fetch('index.php?page=dashboard&action=heartbeat', {
                method: 'POST', credentials: 'same-origin', keepalive: true,
                headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                body: payload.toString()
            }).then(function (response) {
                return response.json().catch(function () { return {}; });
            }).then(function (result) {
                try { window.dispatchEvent(new CustomEvent('enix:failover-heartbeat', {detail: result.failover_sync || {}})); } catch (e) {}
            }).catch(function () {}).finally(function () { inFlight = false; });
        }

        window.setTimeout(function () { send(false); }, 1200);
        window.setInterval(function () { send(false); }, intervalMs);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) send(false); });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bootShell, {once: true});
    else bootShell();
})();
