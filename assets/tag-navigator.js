/* Enix Platform 2.1.0: manual wide tag globe with a grid submode. */
(function () {
    'use strict';

    const allowedViews = ['globe', 'grid'];
    const normalizeView = function (value) {
        value = String(value || '').toLowerCase();
        if (allowedViews.indexOf(value) !== -1) return value;
        if (value === 'list') return 'grid';
        return 'globe';
    };
    const normalizeText = function (value) {
        return String(value || '').toLocaleLowerCase().trim();
    };

    const initialize = function (root) {
        if (!root || root.dataset.tagNavigatorInit === '1') return;
        const globe = root.querySelector('[data-tag-globe]');
        const items = Array.from(root.querySelectorAll('[data-tag-item]'));
        if (!globe || !items.length) return;

        root.dataset.tagNavigatorInit = '1';
        const stage = root.querySelector('[data-tag-stage]');
        const input = root.querySelector('[data-tag-search]');
        const status = root.querySelector('[data-tag-status]');
        const empty = root.querySelector('[data-tag-empty]');
        const reset = root.querySelector('[data-tag-reset]');
        const modeButtons = Array.from(root.querySelectorAll('[data-tag-view]'));
        const quickItems = Array.from(root.querySelectorAll('[data-tag-quick]'));
        const coordinates = [];
        const state = { rotationX: -0.10, rotationY: -0.20, zoom: 1, dragging: false, moved: false, pointerId: null, x: 0, y: 0 };

        items.forEach(function (item, index) {
            const y = 1 - (2 * (index + .5) / items.length);
            const radius = Math.sqrt(Math.max(0, 1 - y * y));
            const theta = Math.PI * (3 - Math.sqrt(5)) * index;
            coordinates.push({ x: Math.cos(theta) * radius, y: y, z: Math.sin(theta) * radius });
            item.dataset.tagName = normalizeText(item.dataset.tagName || item.textContent);
        });
        quickItems.forEach(function (item) { item.dataset.tagName = normalizeText(item.dataset.tagName || item.textContent); });

        const getView = function () { return normalizeView(root.dataset.view || root.dataset.defaultView); };

        const updateModeButtons = function () {
            const view = getView();
            root.dataset.view = view;
            modeButtons.forEach(function (button) {
                const active = normalizeView(button.dataset.tagView) === view;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-selected', active ? 'true' : 'false');
            });
        };

        const renderGlobe = function () {
            if (getView() !== 'globe') return;
            const width = Math.max(260, stage ? stage.clientWidth : root.clientWidth);
            const height = Math.max(220, stage ? stage.clientHeight : 360);
            const radiusX = Math.min(width * .42, 470) * state.zoom;
            const radiusY = Math.min(height * .37, 190) * state.zoom;
            const cosX = Math.cos(state.rotationX);
            const sinX = Math.sin(state.rotationX);
            const cosY = Math.cos(state.rotationY);
            const sinY = Math.sin(state.rotationY);

            coordinates.forEach(function (point, index) {
                const item = items[index];
                const y1 = point.y * cosX - point.z * sinX;
                const z1 = point.y * sinX + point.z * cosX;
                const x2 = point.x * cosY + z1 * sinY;
                const z2 = -point.x * sinY + z1 * cosY;
                const depth = (z2 + 1) / 2;
                const scale = .70 + depth * .56;
                const opacity = .38 + depth * .62;
                item.style.transform = 'translate3d(calc(-50% + ' + (x2 * radiusX).toFixed(2) + 'px), calc(-50% + ' + (y1 * radiusY).toFixed(2) + 'px), 0) scale(' + scale.toFixed(3) + ')';
                if (!item.classList.contains('is-filtered-out')) item.style.opacity = opacity.toFixed(3);
                item.style.zIndex = String(10 + Math.round(depth * 90));
            });
        };

        const render = function () {
            updateModeButtons();
            renderGlobe();
        };

        const setView = function (view) {
            root.dataset.view = normalizeView(view);
            render();
        };

        const applySearch = function () {
            const query = normalizeText(input ? input.value : '');
            let found = 0;
            items.forEach(function (item) {
                const matches = query === '' || String(item.dataset.tagName || '').indexOf(query) !== -1;
                item.classList.toggle('is-filtered-out', !matches);
                item.classList.toggle('is-match', query !== '' && matches);
                if (matches) found += 1;
            });
            quickItems.forEach(function (item) {
                item.classList.toggle('is-match', query !== '' && String(item.dataset.tagName || '').indexOf(query) !== -1);
            });
            if (empty) empty.hidden = found !== 0;
            if (status) status.textContent = query === '' ? 'Тегов: ' + items.length : 'Найдено: ' + found;
            renderGlobe();
        };

        modeButtons.forEach(function (button) {
            button.addEventListener('click', function () { setView(button.dataset.tagView); });
        });
        if (input) input.addEventListener('input', applySearch);
        if (reset) reset.addEventListener('click', function () {
            state.rotationX = -.10;
            state.rotationY = -.20;
            state.zoom = 1;
            if (input) input.value = '';
            applySearch();
            setView(root.dataset.defaultView || 'globe');
        });

        globe.addEventListener('pointerdown', function (event) {
            if (getView() !== 'globe' || (event.button !== 0 && event.button !== 1)) return;
            if (event.button === 1) event.preventDefault();
            state.dragging = true;
            state.moved = false;
            state.pointerId = event.pointerId;
            state.x = event.clientX;
            state.y = event.clientY;
            if (globe.setPointerCapture) globe.setPointerCapture(event.pointerId);
        });
        globe.addEventListener('pointermove', function (event) {
            if (!state.dragging || event.pointerId !== state.pointerId) return;
            const dx = event.clientX - state.x;
            const dy = event.clientY - state.y;
            if (Math.abs(dx) + Math.abs(dy) > 2) state.moved = true;
            state.x = event.clientX;
            state.y = event.clientY;
            state.rotationY += dx * .012;
            state.rotationX -= dy * .012;
            renderGlobe();
        });
        const release = function (event) {
            if (!state.dragging || (event && event.pointerId !== state.pointerId)) return;
            state.dragging = false;
            if (event && globe.releasePointerCapture) {
                try { globe.releasePointerCapture(event.pointerId); } catch (ignore) {}
            }
            window.setTimeout(function () { state.moved = false; }, 0);
        };
        globe.addEventListener('pointerup', release);
        globe.addEventListener('pointercancel', release);
        globe.addEventListener('dragstart', function (event) { event.preventDefault(); });
        globe.addEventListener('auxclick', function (event) { if (event.button === 1) event.preventDefault(); });
        globe.addEventListener('click', function (event) { if (state.moved) event.preventDefault(); }, true);
        globe.addEventListener('wheel', function (event) {
            if (getView() !== 'globe' || (!event.ctrlKey && !event.altKey)) return;
            event.preventDefault();
            state.zoom = Math.min(1.32, Math.max(.76, state.zoom + (event.deltaY < 0 ? .06 : -.06)));
            renderGlobe();
        }, { passive: false });
        globe.addEventListener('keydown', function (event) {
            if (getView() !== 'globe') return;
            const step = .10;
            if (event.key === 'ArrowLeft') state.rotationY -= step;
            else if (event.key === 'ArrowRight') state.rotationY += step;
            else if (event.key === 'ArrowUp') state.rotationX -= step;
            else if (event.key === 'ArrowDown') state.rotationX += step;
            else return;
            event.preventDefault();
            renderGlobe();
        });

        if (window.ResizeObserver && stage) new ResizeObserver(renderGlobe).observe(stage);
        else window.addEventListener('resize', renderGlobe);
        setView(root.dataset.defaultView || 'globe');
        applySearch();
    };

    const initializeAll = function () {
        document.querySelectorAll('[data-enix-tag-navigator]').forEach(initialize);
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initializeAll);
    else initializeAll();
})();
