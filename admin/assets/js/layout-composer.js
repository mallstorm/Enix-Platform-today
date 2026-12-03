(function () {
    'use strict';
    // Layout Builder Studio R59F1: whole-card desktop drag plus long-press touch move.
    // Unified constructor U5: one editor for header (site-wide), page body (per context)
    // and footer (site-wide); own-content blocks stored in composition.blocks_data.

    const boot = window.ENIX_LAYOUT_COMPOSER || {};
    const root = document.getElementById('layout-composer-page');
    const canvas = document.getElementById('composer-canvas');
    const mobilePalette = document.getElementById('composer-token-drawer-list');
    const tokenSearch = document.getElementById('composer-token-search');
    const inspectorTitle = document.getElementById('composer-inspector-title');
    const inspectorBadge = document.getElementById('composer-inspector-badge');
    const inspectorBody = document.getElementById('composer-inspector-body');
    const selectionBreadcrumb = document.getElementById('composer-selection-breadcrumb');
    const stageViewport = document.getElementById('composer-stage-viewport');
    const form = document.getElementById('layout-composer-form');
    const output = document.getElementById('layout-composer-json');
    const shellOutput = document.getElementById('layout-composer-shell-json');
    const shellForm = document.getElementById('shell-geometry-form');
    const shellGeometryOutput = document.getElementById('shell-geometry-json');
    const mainWidthModeField = document.querySelector('[data-shell="main.width"]');
    const mainMaxWidthField = document.querySelector('[data-shell="main.max_width"]');
    const mainMaxWidthLabel = document.querySelector('[data-main-max-width-label]');
    const mainWidthHint = document.getElementById('composer-main-width-hint');
    const statusbar = document.getElementById('composer-statusbar');
    const statusText = document.getElementById('composer-status-text');
    const lastLocalSave = document.getElementById('composer-last-local-save');
    const blockDrawer = document.getElementById('composer-block-drawer');
    const moveDrawer = document.getElementById('composer-move-drawer');
    const moveTargets = document.getElementById('composer-move-targets');
    const widthDrawer = document.getElementById('composer-width-drawer');
    const widthRange = document.getElementById('composer-width-range');
    const widthOutput = document.getElementById('composer-width-output');
    const widthApply = document.getElementById('composer-width-apply');
    const selectedColumnLabel = document.getElementById('composer-selected-column-label');
    const studioMenuRowForm = document.getElementById('studio-menu-row-form');
    const studioMenuRowEnabled = document.getElementById('studio-menu-row-enabled');
    const studioMenuRowMode = document.getElementById('studio-menu-row-mode');
    const studioMenuRowItemsInput = document.getElementById('studio-menu-row-items-json');
    const studioMenuRowControls = Array.from(document.querySelectorAll('.studio-menu-row-control'));
    const studioTileBuilder = document.getElementById('studio-tile-builder');
    const studioTileSourceSelect = document.getElementById('studio-tile-source-select');
    const studioAddTileSource = document.getElementById('studio-add-tile-source');
    const studioAddCustomTile = document.getElementById('studio-add-custom-tile');
    const studioCustomTileLabel = document.getElementById('studio-custom-tile-label');
    const studioCustomTileCaption = document.getElementById('studio-custom-tile-caption');
    const studioCustomTileUrl = document.getElementById('studio-custom-tile-url');
    const studioTileList = document.getElementById('studio-tile-list');
    const customDrawer = document.getElementById('composer-custom-drawer');
    const customFields = document.getElementById('composer-custom-fields');
    const customTitle = document.getElementById('composer-custom-title');
    const customApply = document.getElementById('composer-custom-apply');
    const canvasTitle = document.getElementById('composer-canvas-title');
    const regionsOutput = document.getElementById('layout-composer-regions-json');
    const mobileQuery = window.matchMedia('(max-width: 720px)');
    const coarsePointerQuery = window.matchMedia('(pointer: coarse)');

    if (!root || !canvas || !form || !output) return;

    const esc = (value) => String(value ?? '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    const uid = (prefix) => prefix + '_' + Math.random().toString(36).slice(2, 9);
    const clone = (value) => JSON.parse(JSON.stringify(value));
    const clamp = (value, min, max) => Math.max(min, Math.min(max, Number.parseInt(value, 10) || min));
    const pathKey = (path) => path ? [path.s, path.r, path.c].join(':') : '';
    const BASIS_TOTAL = 1000;
    const MIN_BASIS = 20;
    const percentLabel = (basis) => {
        const value = Math.round((Number(basis || 0) / 10) * 10) / 10;
        return Number.isInteger(value) ? String(value) + '%' : value.toFixed(1).replace('.', ',') + '%';
    };

    let state = clone(boot.draft || {schema: 5, context: 'home', sections: []});
    const REGIONS = ['header', 'main', 'footer'];
    const regionDefaults = boot.regionDefaults && typeof boot.regionDefaults === 'object' ? boot.regionDefaults : {};
    const regionLabels = boot.regionLabels && typeof boot.regionLabels === 'object' ? boot.regionLabels : {};
    const customTypes = boot.customTypes && typeof boot.customTypes === 'object' ? boot.customTypes : {};
    const bootRegion = (name) => {
        const raw = boot.regions && boot.regions[name];
        if (raw && Array.isArray(raw.sections) && raw.sections.length) return clone(raw);
        return clone(regionDefaults[name] || {schema: 5, region: name, sections: []});
    };
    const documentState = {main: state, header: bootRegion('header'), footer: bootRegion('footer')};
    const regionSelections = {header: null, main: null, footer: null};
    let activeRegion = 'main';
    let customEditToken = null;
    let shell = clone(boot.shell || {});
    let selected = null;
    let inspectorSelection = null;
    let previewDevice = mobileQuery.matches ? 'mobile' : 'desktop';
    let dragPayload = null;
    let movePayload = null;
    let touchDragState = null;
    let suppressTouchClickUntil = 0;
    let widthPath = null;
    let dirty = false;
    let menuRowDirty = false;
    let localSaveTimer = null;
    let currentStep = 1;

    const localKey = 'enix-layout-composer:' + String(boot.template || 'default') + ':' + String(boot.context || 'home');
    const builderContext = String(boot.context || 'home');
    const rawTokenDefs = Array.isArray(boot.tokens) ? boot.tokens : [];
    const contextTokenDefs = rawTokenDefs.filter((item) => {
        if (!item || typeof item !== 'object') return false;
        return !Array.isArray(item.contexts) || item.contexts.length === 0 || item.contexts.includes(builderContext);
    });
    const regionTokenDefs = (region) => contextTokenDefs
        .filter((item) => !item.classic_only)
        .filter((item) => !Array.isArray(item.regions) || item.regions.length === 0 || item.regions.includes(region));
    let tokenDefs = regionTokenDefs('main');
    const CUSTOM_RE = /^\{(text|html|links|image|button):([a-z0-9_-]{2,40})\}$/i;
    const parseCustom = (token) => {
        const match = CUSTOM_RE.exec(String(token || ''));
        return match ? {type: match[1].toLowerCase(), id: match[2].toLowerCase()} : null;
    };
    const isRepeatable = (token) => token === '{spacer}' || token === '{divider}';
    const homeFragmentTokens = new Set(['{home_hero}', '{home_pinned}', '{home_quick_topics}', '{home_news}', '{home_categories}']);
    const primaryTokenByContext = {
        home: '{home_news}', post: '{post_content}', page: '{page_content}',
        category: '{category_content}', gallery: '{gallery_content}', search: '{search_content}'
    };
    const contextContentTokens = new Set([
        ...homeFragmentTokens, '{post_content}', '{page_content}', '{category_content}', '{gallery_content}', '{search_content}'
    ]);
    const contextPrimaryToken = primaryTokenByContext[builderContext] || '{home_news}';
    const legacyExpansion = builderContext === 'home'
        ? ['{home_hero}', '{home_pinned}', '{home_quick_topics}', '{home_news}', '{home_categories}']
        : [contextPrimaryToken];
    const tokenMeta = (token) => {
        const custom = parseCustom(token);
        if (custom) {
            const type = customTypes[custom.type] || {label: custom.type, description: ''};
            const data = (state.blocks_data && state.blocks_data[custom.id]) || {};
            const caption = String(data.title || data.label || '').trim();
            return {token, label: type.label + (caption ? ': ' + caption : ''), description: type.description || '', custom: custom.type};
        }
        return contextTokenDefs.find((item) => item && item.token === token) || {token, label: token, description: ''};
    };
    const tileSources = boot.tileSources && typeof boot.tileSources === 'object' ? boot.tileSources : {system: [], categories: [], pages: []};
    let menuRowItems = Array.isArray(boot.menuRow?.items) ? clone(boot.menuRow.items) : [];

    function normalizeBlockList(blocks) {
        const normalized = [];
        const isMain = activeRegion === 'main';
        (Array.isArray(blocks) ? blocks : []).forEach((rawToken) => {
            const legacy = rawToken === '{content}' || rawToken === '{news}';
            if (!isMain && legacy) return;
            const expansion = legacy ? legacyExpansion : [rawToken];
            expansion.forEach((token) => {
                if (contextContentTokens.has(token) && (!isMain || !tokenDefs.some((item) => item.token === token))) return;
                if (normalized.includes(token) && !isRepeatable(token)) return;
                normalized.push(token);
            });
        });
        return normalized;
    }

    function regionFallbackBlocks() {
        return activeRegion === 'main' ? [contextPrimaryToken] : [];
    }

    function switchRegion(region) {
        if (!REGIONS.includes(region) || region === activeRegion) return;
        documentState[activeRegion] = state;
        regionSelections[activeRegion] = {selected, inspectorSelection};
        activeRegion = region;
        state = documentState[region];
        tokenDefs = regionTokenDefs(region);
        const saved = regionSelections[region];
        selected = saved ? saved.selected : null;
        inspectorSelection = saved ? saved.inspectorSelection : null;
        root.dataset.activeRegion = region;
        root.querySelectorAll('[data-region-tab]').forEach((button) => {
            const active = button.dataset.regionTab === region;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        if (canvasTitle) canvasTitle.textContent = 'Холст: ' + String(regionLabels[region] || region);
        render();
    }

    function documentPayload() {
        documentState[activeRegion] = state;
        ensureState();
        return {
            main: documentState.main,
            regions: {header: documentState.header, footer: documentState.footer}
        };
    }

    function purgeExclusiveToken(token) {
        if (!contextContentTokens.has(token)) return;
        state.sections.forEach((section) => section.rows.forEach((row) => row.columns.forEach((column) => {
            column.blocks = column.blocks.filter((item) => item !== token);
        })));
    }

    function isMobile() {
        return mobileQuery.matches;
    }

    function hasTouchInput() {
        return Number(window.navigator.maxTouchPoints || 0) > 0
            || coarsePointerQuery.matches
            || 'ontouchstart' in window;
    }

    function pathFromKey(value) {
        const parts = String(value || '').split(':').map((item) => Number(item));
        if (parts.length !== 3 || parts.some((item) => !Number.isInteger(item) || item < 0)) return null;
        return {s: parts[0], r: parts[1], c: parts[2]};
    }

    function setStatus(text, kind) {
        if (statusText) statusText.textContent = text;
        if (statusbar) {
            statusbar.classList.remove('is-dirty', 'is-saved', 'is-warning');
            if (kind) statusbar.classList.add('is-' + kind);
        }
    }

    function saveLocalBackup() {
        try {
            documentState[activeRegion] = state;
            localStorage.setItem(localKey, JSON.stringify({document: documentState, shell, savedAt: Date.now()}));
            if (lastLocalSave) {
                const time = new Date();
                lastLocalSave.textContent = 'Локальная копия: ' + time.toLocaleTimeString([], {hour: '2-digit', minute: '2-digit'});
            }
        } catch (error) {
            setStatus('Не удалось сохранить локальную резервную копию', 'warning');
        }
    }

    function markDirty() {
        dirty = true;
        setStatus('Есть несохранённые изменения', 'dirty');
        window.clearTimeout(localSaveTimer);
        localSaveTimer = window.setTimeout(saveLocalBackup, 700);
    }

    function clearDirty() {
        dirty = false;
        setStatus('Черновик отправлен на сохранение', 'saved');
        try { localStorage.removeItem(localKey); } catch (error) {}
    }

    function ensureShell() {
        shell.header = Object.assign({mode: 'classic', height: 'normal', min_height: 72, width: 'boxed', sticky: false, rows: 1, padding_y: 12}, shell.header || {});
        shell.main = Object.assign({width: 'boxed', max_width: 1240, gap: 24, padding_y: 24}, shell.main || {});
        shell.footer = Object.assign({mode: 'classic', height: 'normal', min_height: 0, width: 'boxed', columns: 'auto', gap: 24, padding_y: 28}, shell.footer || {});
    }

    function makeColumn(span, blocks, basis) {
        const desktopSpan = clamp(span || 12, 1, 12);
        const desktopBasis = clamp(basis || Math.round((desktopSpan / 12) * BASIS_TOTAL), MIN_BASIS, BASIS_TOTAL);
        return {
            id: uid('column'), title: 'Колонка',
            span: {desktop: desktopSpan, tablet: desktopSpan >= 6 ? 12 : 6, mobile: 12},
            basis: {desktop: desktopBasis},
            min_height: 0, align: 'stretch', blocks: Array.isArray(blocks) ? blocks : []
        };
    }

    function allocateWeights(weights, total) {
        const safe = weights.map((value) => Math.max(1, Number(value) || 1));
        const sum = safe.reduce((acc, value) => acc + value, 0) || 1;
        let assigned = 0;
        return safe.map((value, index) => {
            if (index === safe.length - 1) return Math.max(MIN_BASIS, total - assigned);
            const remainingMin = MIN_BASIS * (safe.length - index - 1);
            const next = Math.max(MIN_BASIS, Math.min(total - assigned - remainingMin, Math.round((value / sum) * total)));
            assigned += next;
            return next;
        });
    }

    function makeRow(spans, blocks) {
        spans = Array.isArray(spans) && spans.length ? spans : [12];
        const bases = allocateWeights(spans, BASIS_TOTAL);
        return {
            id: uid('row'), title: 'Ряд', gap: 20, align: 'stretch',
            desktop_space: {before: 0, after: 0},
            columns: spans.map((span, index) => makeColumn(span, index === 0 ? (blocks || []) : [], bases[index]))
        };
    }

    function makeSection(spans, blocks) {
        return {
            id: uid('section'), title: 'Новая секция', width: 'boxed', padding_y: 16,
            min_height: 0, css_class: '', rows: [makeRow(spans || [12], blocks || [])]
        };
    }

    function normalizeDesktopGeometry(row) {
        row.desktop_space = Object.assign({before: 0, after: 0}, row.desktop_space || {});
        row.desktop_space.before = clamp(row.desktop_space.before, 0, 950);
        row.desktop_space.after = clamp(row.desktop_space.after, 0, 950);
        const explicitBasis = row.columns.some((column) => Number(column?.basis?.desktop || 0) > 0);
        const weights = [];
        const kinds = [];
        if (row.desktop_space.before > 0) {
            weights.push(row.desktop_space.before); kinds.push({type: 'before'});
        }
        row.columns.forEach((column, index) => {
            column.basis = Object.assign({desktop: 0}, column.basis || {});
            const value = explicitBasis ? Number(column.basis.desktop || 0) : Number(column.span?.desktop || 12);
            weights.push(Math.max(1, value)); kinds.push({type: 'column', index});
        });
        if (row.desktop_space.after > 0) {
            weights.push(row.desktop_space.after); kinds.push({type: 'after'});
        }
        const normalized = allocateWeights(weights, BASIS_TOTAL);
        row.desktop_space.before = 0;
        row.desktop_space.after = 0;
        normalized.forEach((value, index) => {
            const kind = kinds[index];
            if (kind.type === 'column') {
                const column = row.columns[kind.index];
                column.basis.desktop = value;
                column.span.desktop = clamp(Math.round((value / BASIS_TOTAL) * 12), 1, 12);
            } else {
                row.desktop_space[kind.type] = value;
            }
        });
    }

    function equalizeDesktop(row) {
        if (!row || !Array.isArray(row.columns) || !row.columns.length) return;
        row.desktop_space = {before: 0, after: 0};
        const bases = allocateWeights(row.columns.map(() => 1), BASIS_TOTAL);
        row.columns.forEach((column, index) => {
            column.basis = Object.assign({}, column.basis || {}, {desktop: bases[index]});
            column.span.desktop = clamp(Math.round((bases[index] / BASIS_TOTAL) * 12), 1, 12);
        });
    }

    function widthLabel(column) {
        const size = column.size || {};
        if (size.mode === 'px') return String(size.px) + ' px';
        if (size.mode === 'auto') return 'по содержимому';
        return percentLabel(column.basis.desktop);
    }

    function desktopTrackTemplate(row) {
        const tracks = [];
        if (row.desktop_space.before > 0) tracks.push('minmax(0,' + row.desktop_space.before + 'fr)');
        row.columns.forEach((column) => {
            const size = column.size || {};
            if (size.mode === 'px') tracks.push('minmax(72px,' + Math.round(Number(size.px || 240) * 0.6) + 'px)');
            else if (size.mode === 'auto') tracks.push('minmax(96px,max-content)');
            else tracks.push('minmax(0,' + column.basis.desktop + 'fr)');
        });
        if (row.desktop_space.after > 0) tracks.push('minmax(0,' + row.desktop_space.after + 'fr)');
        return tracks.join(' ');
    }

    function syncDesktopSpanHint(column) {
        column.span.desktop = clamp(Math.round((column.basis.desktop / BASIS_TOTAL) * 12), 1, 12);
    }

    function fillFreeSpace(row, side, path) {
        const free = clamp(row.desktop_space?.[side] || 0, 0, BASIS_TOTAL);
        if (free < MIN_BASIS || row.columns.length >= 12) return;
        const column = makeColumn(Math.max(1, Math.round((free / BASIS_TOTAL) * 12)), [], free);
        if (side === 'before') row.columns.unshift(column);
        else row.columns.push(column);
        row.desktop_space[side] = 0;
        selected = {s: path.s, r: path.r, c: side === 'before' ? 0 : row.columns.length - 1};
        inspectorSelection = {type: 'column', ...selected};
        markDirty();
        render();
    }

    function addColumnSmart(row, path) {
        if (!row || row.columns.length >= 12) return;
        const before = Number(row.desktop_space?.before || 0);
        const after = Number(row.desktop_space?.after || 0);
        if (Math.max(before, after) >= MIN_BASIS) {
            fillFreeSpace(row, after >= before ? 'after' : 'before', path);
            return;
        }
        row.columns.push(makeColumn(1, []));
        equalizeDesktop(row);
        selected = {s: path.s, r: path.r, c: row.columns.length - 1};
        inspectorSelection = {type: 'column', ...selected};
        markDirty();
        render();
    }

    function removeColumnSmart(row, index) {
        if (!row || row.columns.length <= 1 || !row.columns[index]) return;
        const removed = row.columns[index].basis.desktop;
        row.columns.splice(index, 1);
        if (row.columns.length === 1) {
            const only = row.columns[0];
            only.basis.desktop = BASIS_TOTAL - row.desktop_space.before - row.desktop_space.after;
        } else if (index === 0) {
            row.columns[0].basis.desktop += removed;
        } else if (index >= row.columns.length) {
            row.columns[row.columns.length - 1].basis.desktop += removed;
        } else {
            const leftShare = Math.floor(removed / 2);
            row.columns[index - 1].basis.desktop += leftShare;
            row.columns[index].basis.desktop += removed - leftShare;
        }
        row.columns.forEach(syncDesktopSpanHint);
    }

    function setDesktopBasis(path, desiredPercent) {
        const loc = locate(path);
        if (!loc || !loc.row || !loc.column) return;
        const row = loc.row;
        const otherColumns = row.columns.filter((column, index) => index !== path.c);
        const maxTarget = BASIS_TOTAL - (otherColumns.length * MIN_BASIS);
        const requested = Number.isFinite(Number(desiredPercent)) ? Number(desiredPercent) : 2;
        const target = Math.max(MIN_BASIS, Math.min(maxTarget, Math.round(Math.max(2, requested) * 10)));
        loc.column.basis.desktop = target;
        if (!otherColumns.length) {
            row.desktop_space = {before: 0, after: BASIS_TOTAL - target};
        } else {
            row.desktop_space = {before: 0, after: 0};
            const distributed = allocateWeights(otherColumns.map((column) => column.basis.desktop), BASIS_TOTAL - target);
            otherColumns.forEach((column, index) => { column.basis.desktop = distributed[index]; });
        }
        row.columns.forEach(syncDesktopSpanHint);
        markDirty();
    }

    function ensureState() {
        const isMain = activeRegion === 'main';
        if (!state || typeof state !== 'object') state = {schema: 5, sections: []};
        state.schema = 5;
        if (isMain) state.context = state.context || boot.context || 'home';
        else state.region = activeRegion;
        if (!state.blocks_data || typeof state.blocks_data !== 'object' || Array.isArray(state.blocks_data)) state.blocks_data = {};
        if (!Array.isArray(state.sections) || !state.sections.length) {
            state.sections = isMain
                ? [makeContextDefaultSection()]
                : clone((regionDefaults[activeRegion] && regionDefaults[activeRegion].sections) || [makeSection([12], [])]);
        }
        documentState[activeRegion] = state;
        state.sections.forEach((section) => {
            section.id = section.id || uid('section');
            section.title = section.title || 'Секция';
            section.width = ['boxed', 'wide', 'full'].includes(section.width) ? section.width : 'boxed';
            section.padding_y = clamp(section.padding_y ?? 16, 0, 140);
            section.min_height = clamp(section.min_height ?? 0, 0, 1600);
            section.css_class = section.css_class || '';
            if (!Array.isArray(section.rows) || !section.rows.length) section.rows = [makeRow([12], regionFallbackBlocks())];
            section.rows.forEach((row) => {
                row.id = row.id || uid('row');
                row.title = row.title || 'Ряд';
                row.gap = clamp(row.gap ?? 20, 0, 80);
                row.align = ['stretch', 'start', 'center', 'end'].includes(row.align) ? row.align : 'stretch';
                row.desktop_space = Object.assign({before: 0, after: 0}, row.desktop_space || {});
                row.pack = ['start', 'center', 'end', 'between'].includes(row.pack) ? row.pack : 'start';
                if (!Array.isArray(row.columns) || !row.columns.length) row.columns = [makeColumn(12, regionFallbackBlocks())];
                row.columns.forEach((column) => {
                    column.id = column.id || uid('column');
                    column.title = column.title || 'Колонка';
                    column.span = Object.assign({desktop: 12, tablet: 12, mobile: 12}, column.span || {});
                    column.span.desktop = clamp(column.span.desktop, 1, 12);
                    column.span.tablet = clamp(column.span.tablet, 1, 12);
                    column.span.mobile = clamp(column.span.mobile, 1, 12);
                    column.basis = Object.assign({desktop: 0}, column.basis || {});
                    column.basis.desktop = clamp(column.basis.desktop || 0, 0, BASIS_TOTAL);
                    column.min_height = clamp(column.min_height ?? 0, 0, 1200);
                    column.align = ['stretch', 'start', 'center', 'end'].includes(column.align) ? column.align : 'stretch';
                    column.justify = ['stretch', 'start', 'center', 'end'].includes(column.justify) ? column.justify : 'stretch';
                    column.direction = column.direction === 'row' ? 'row' : 'column';
                    column.size = Object.assign({mode: 'fr', px: 240}, column.size || {});
                    column.size.mode = ['fr', 'px', 'auto'].includes(column.size.mode) ? column.size.mode : 'fr';
                    column.size.px = clamp(column.size.px, 40, 1600);
                    column.blocks = normalizeBlockList(column.blocks);
                });
                normalizeDesktopGeometry(row);
            });
        });
        const seenContextSlots = new Set();
        state.sections.forEach((section) => section.rows.forEach((row) => row.columns.forEach((column) => {
            column.blocks = column.blocks.filter((token) => {
                if (!contextContentTokens.has(token)) return true;
                if (seenContextSlots.has(token)) return false;
                seenContextSlots.add(token);
                return true;
            });
        })));
        if (isMain && seenContextSlots.size === 0 && state.sections[0]?.rows[0]?.columns[0]) {
            state.sections[0].rows[0].columns[0].blocks.push(contextPrimaryToken);
        }
        ensureShell();
        if (!selected || !locate(selected)?.column) selected = {s: 0, r: 0, c: 0};
        const inspectorLoc = inspectorSelection ? locate(inspectorSelection) : null;
        const inspectorValid = inspectorSelection && inspectorLoc && inspectorLoc.section
            && (inspectorSelection.type !== 'row' || inspectorLoc.row)
            && (inspectorSelection.type !== 'column' || inspectorLoc.column);
        if (!inspectorValid) inspectorSelection = {type: 'column', s: selected.s, r: selected.r, c: selected.c};
    }

    function locate(path) {
        if (!path) return null;
        const section = state.sections[path.s];
        const row = section && section.rows[path.r];
        const column = row && row.columns[path.c];
        return {section, row, column};
    }

    function allColumnPaths() {
        const paths = [];
        state.sections.forEach((section, s) => section.rows.forEach((row, r) => row.columns.forEach((column, c) => {
            paths.push({s, r, c, section, row, column});
        })));
        return paths;
    }

    function findColumnLocationById(columnId) {
        if (!columnId) return null;
        let found = null;
        state.sections.some((section, s) => section.rows.some((row, r) => row.columns.some((column, c) => {
            if (String(column.id || '') !== String(columnId)) return false;
            found = {s, r, c, section, row, column};
            return true;
        })));
        return found;
    }

    function dragKind(payload) {
        if (!payload) return '';
        if (payload.token || payload.path) return 'block';
        if (payload.columnPath) return 'column';
        if (payload.rowPath) return 'row';
        if (Number.isInteger(payload.sectionIndex)) return 'section';
        return '';
    }

    function clearDragState() {
        dragPayload = null;
        root.classList.remove('is-dragging-block', 'is-dragging-column', 'is-dragging-row', 'is-dragging-section');
        delete root.dataset.dragKind;
        root.querySelectorAll('.is-drop, .is-block-drop').forEach((node) => {
            node.classList.remove('is-drop', 'is-block-drop');
        });
    }

    function beginDrag(event, payload) {
        if (isMobile()) {
            event.preventDefault();
            return;
        }
        dragPayload = payload;
        const kind = dragKind(payload);
        if (kind) {
            root.dataset.dragKind = kind;
            root.classList.add('is-dragging-' + kind);
        }
        if (event.dataTransfer) {
            event.dataTransfer.effectAllowed = payload.token ? 'copy' : 'move';
            try { event.dataTransfer.setData('text/plain', 'enix-layout-composer:' + kind); } catch (error) {}
        }
    }

    function touchPoint(list, identifier) {
        return Array.from(list || []).find((item) => Number(item.identifier) === Number(identifier)) || null;
    }

    function clearTouchDropTarget() {
        if (!touchDragState) return;
        if (touchDragState.targetCard) touchDragState.targetCard.classList.remove('is-drop', 'is-block-drop');
        if (touchDragState.targetZone) touchDragState.targetZone.classList.remove('is-drop');
        touchDragState.targetCard = null;
        touchDragState.targetZone = null;
        touchDragState.targetPath = null;
    }

    function positionTouchGhost(clientX, clientY) {
        if (!touchDragState || !touchDragState.ghost) return;
        touchDragState.ghost.style.transform = 'translate3d(' + Math.round(clientX + 14) + 'px,' + Math.round(clientY + 14) + 'px,0)';
    }

    function autoScrollTouchDrag(clientY) {
        const edge = Math.max(52, Math.min(86, window.innerHeight * .16));
        if (clientY < edge) window.scrollBy(0, -18);
        else if (clientY > window.innerHeight - edge) window.scrollBy(0, 18);
    }

    function updateTouchDropTarget(clientX, clientY) {
        if (!touchDragState || !touchDragState.active) return;
        const node = document.elementFromPoint(clientX, clientY);
        const card = node && node.closest ? node.closest('.composer-column') : null;
        const path = card ? pathFromKey(card.dataset.path) : null;
        const location = path ? locate(path) : null;
        const sourceId = String(touchDragState.payload.sourceColumnId || '');
        const targetId = location && location.column ? String(location.column.id || '') : '';
        if (!card || !root.contains(card) || !location || !location.column || (sourceId && sourceId === targetId)) {
            clearTouchDropTarget();
            return;
        }
        if (touchDragState.targetCard === card) return;
        clearTouchDropTarget();
        const zone = card.querySelector('.composer-block-zone');
        card.classList.add('is-drop', 'is-block-drop');
        if (zone) zone.classList.add('is-drop');
        touchDragState.targetCard = card;
        touchDragState.targetZone = zone;
        touchDragState.targetPath = path;
    }

    function cleanupTouchBlockDrag() {
        if (!touchDragState) return;
        window.clearTimeout(touchDragState.timer);
        clearTouchDropTarget();
        if (touchDragState.chip) touchDragState.chip.classList.remove('is-dragging', 'is-touch-armed');
        if (touchDragState.ghost) touchDragState.ghost.remove();
        document.body.classList.remove('composer-touch-dragging');
        root.classList.remove('is-dragging-block', 'is-touch-dragging');
        delete root.dataset.dragKind;
        dragPayload = null;
        touchDragState = null;
    }

    function activateTouchBlockDrag(chip, payload, identifier, clientX, clientY) {
        if (!touchDragState || touchDragState.identifier !== identifier || touchDragState.active) return;
        touchDragState.active = true;
        touchDragState.payload = payload;
        dragPayload = payload;
        root.dataset.dragKind = 'block';
        root.classList.add('is-dragging-block', 'is-touch-dragging');
        document.body.classList.add('composer-touch-dragging');
        chip.classList.remove('is-touch-armed');
        chip.classList.add('is-dragging');
        const ghost = document.createElement('div');
        ghost.className = 'composer-touch-drag-ghost';
        const meta = tokenMeta(payload.token);
        ghost.innerHTML = '<strong>' + esc(meta.label || payload.token) + '</strong><small>' + esc(payload.token) + '</small>';
        document.body.appendChild(ghost);
        touchDragState.ghost = ghost;
        positionTouchGhost(clientX, clientY);
        updateTouchDropTarget(clientX, clientY);
        setStatus('Перетащите блок в нужную колонку', 'dirty');
        try { window.navigator.vibrate?.(18); } catch (error) {}
    }

    function bindTouchBlockDrag(chip, payload) {
        if (!hasTouchInput()) return;
        chip.classList.add('is-touch-draggable');
        let pending = null;
        const cancelPending = () => {
            if (!pending) return;
            window.clearTimeout(pending.timer);
            chip.classList.remove('is-touch-armed');
            if (touchDragState && !touchDragState.active && touchDragState.chip === chip) touchDragState = null;
            pending = null;
        };
        chip.addEventListener('touchstart', (event) => {
            if (event.touches.length !== 1 || event.target.closest('button,input,select,textarea,a,summary')) return;
            if (touchDragState) cleanupTouchBlockDrag();
            const point = event.changedTouches[0];
            pending = {
                identifier: point.identifier,
                startX: point.clientX,
                startY: point.clientY,
                timer: 0
            };
            chip.classList.add('is-touch-armed');
            touchDragState = {
                active: false, chip, payload, identifier: point.identifier, timer: 0,
                targetCard: null, targetZone: null, targetPath: null, ghost: null
            };
            pending.timer = window.setTimeout(() => {
                if (!pending) return;
                touchDragState.timer = pending.timer;
                activateTouchBlockDrag(chip, payload, point.identifier, point.clientX, point.clientY);
            }, 280);
            touchDragState.timer = pending.timer;
        }, {passive: true});
        chip.addEventListener('touchmove', (event) => {
            const identifier = touchDragState && touchDragState.chip === chip
                ? touchDragState.identifier
                : pending && pending.identifier;
            if (identifier === null || identifier === undefined) return;
            const point = touchPoint(event.touches, identifier);
            if (!point) return;
            if (!touchDragState || !touchDragState.active) {
                if (pending && Math.hypot(point.clientX - pending.startX, point.clientY - pending.startY) > 10) cancelPending();
                return;
            }
            event.preventDefault();
            event.stopPropagation();
            autoScrollTouchDrag(point.clientY);
            positionTouchGhost(point.clientX, point.clientY);
            updateTouchDropTarget(point.clientX, point.clientY);
        }, {passive: false});
        chip.addEventListener('touchend', (event) => {
            const identifier = touchDragState && touchDragState.chip === chip
                ? touchDragState.identifier
                : pending && pending.identifier;
            const point = touchPoint(event.changedTouches, identifier);
            if (!touchDragState || touchDragState.chip !== chip || !touchDragState.active) {
                cancelPending();
                return;
            }
            event.preventDefault();
            event.stopPropagation();
            if (point) {
                positionTouchGhost(point.clientX, point.clientY);
                updateTouchDropTarget(point.clientX, point.clientY);
            }
            const targetPath = touchDragState.targetPath ? Object.assign({}, touchDragState.targetPath) : null;
            const move = Object.assign({}, touchDragState.payload);
            suppressTouchClickUntil = Date.now() + 650;
            cleanupTouchBlockDrag();
            pending = null;
            if (targetPath) moveBlock(move, targetPath);
        }, {passive: false});
        chip.addEventListener('touchcancel', () => {
            cancelPending();
            if (touchDragState && touchDragState.chip === chip) cleanupTouchBlockDrag();
        }, {passive: true});
        chip.addEventListener('contextmenu', (event) => {
            if ((touchDragState && touchDragState.chip === chip) || pending) event.preventDefault();
        });
        chip.addEventListener('click', (event) => {
            if (Date.now() < suppressTouchClickUntil) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        }, true);
    }

    function moveItem(list, index, delta) {
        const target = index + delta;
        if (!Array.isArray(list) || target < 0 || target >= list.length) return false;
        const item = list.splice(index, 1)[0];
        list.splice(target, 0, item);
        markDirty();
        return true;
    }

    function addCustomBlock(type, path) {
        if (!customTypes[type]) return;
        ensureState();
        let id = '';
        do { id = 'b' + Math.random().toString(36).slice(2, 9); } while (state.blocks_data[id]);
        const defaults = {
            text: {type, title: '', text: '', align: 'left'},
            html: {type, title: '', html: ''},
            links: {type, title: '', layout: 'vertical', items: []},
            image: {type, title: '', src: '', alt: '', url: '', max_width: 0},
            button: {type, title: '', label: '', url: '', style: 'primary', new_tab: false}
        };
        state.blocks_data[id] = defaults[type];
        const token = '{' + type + ':' + id + '}';
        addBlock(token, path);
        openCustomEditor(token);
    }

    function customFieldDefs(type) {
        const common = [['title', 'Заголовок блока', 'text']];
        return ({
            text: common.concat([['text', 'Текст', 'textarea'], ['align', 'Выравнивание', 'select', {left: 'Слева', center: 'По центру', right: 'Справа'}]]),
            html: common.concat([['html', 'HTML-код (выводится как есть)', 'textarea']]),
            links: common.concat([['layout', 'Расположение', 'select', {vertical: 'Столбиком', horizontal: 'В строку'}], ['items', 'Ссылки: по одной в строке «Подпись | адрес»', 'textarea']]),
            image: common.concat([['src', 'Адрес изображения', 'text'], ['alt', 'Альтернативный текст', 'text'], ['url', 'Ссылка при клике (необязательно)', 'text'], ['max_width', 'Максимальная ширина, px (0 — авто)', 'number']]),
            button: common.concat([['label', 'Надпись на кнопке', 'text'], ['url', 'Адрес', 'text'], ['style', 'Вид', 'select', {primary: 'Основная', secondary: 'Контурная', link: 'Ссылка'}], ['new_tab', 'Открывать в новой вкладке', 'checkbox']])
        })[type] || common;
    }

    function openCustomEditor(token) {
        const custom = parseCustom(token);
        if (!custom || !customDrawer || !customFields) return;
        ensureState();
        customEditToken = token;
        const data = state.blocks_data[custom.id] || {type: custom.type};
        if (customTitle) customTitle.textContent = (customTypes[custom.type] || {}).label || 'Свой блок';
        customFields.innerHTML = '';
        customFieldDefs(custom.type).forEach(([key, label, type, options]) => {
            const wrap = document.createElement('label');
            wrap.className = type === 'checkbox' ? 'custom-checkbox' : 'composer-custom-field';
            let control;
            if (type === 'textarea') {
                control = document.createElement('textarea');
                control.rows = key === 'html' ? 8 : 5;
                control.value = key === 'items'
                    ? (Array.isArray(data.items) ? data.items.map((item) => String(item.label || '') + ' | ' + String(item.url || '')).join('\n') : '')
                    : String(data[key] ?? '');
            } else if (type === 'select') {
                control = document.createElement('select');
                Object.entries(options || {}).forEach(([value, text]) => {
                    const option = document.createElement('option');
                    option.value = value;
                    option.textContent = text;
                    option.selected = String(data[key] ?? '') === value;
                    control.appendChild(option);
                });
            } else {
                control = document.createElement('input');
                control.type = type;
                if (type === 'checkbox') control.checked = Boolean(data[key]);
                else control.value = String(data[key] ?? '');
            }
            if (type !== 'checkbox') control.className = 'form-control';
            control.dataset.customKey = key;
            control.dataset.customType = type;
            if (type === 'checkbox') { wrap.appendChild(control); wrap.insertAdjacentHTML('beforeend', '<span>' + esc(label) + '</span>'); }
            else { wrap.insertAdjacentHTML('afterbegin', '<span>' + esc(label) + '</span>'); wrap.appendChild(control); }
            customFields.appendChild(wrap);
        });
        openDrawer(customDrawer);
    }

    function applyCustomEditor() {
        const custom = parseCustom(customEditToken);
        if (!custom || !customFields) return;
        const data = Object.assign({type: custom.type}, state.blocks_data[custom.id] || {});
        customFields.querySelectorAll('[data-custom-key]').forEach((control) => {
            const key = control.dataset.customKey;
            const type = control.dataset.customType;
            if (key === 'items') {
                data.items = String(control.value || '').split('\n').map((line) => {
                    const parts = line.split('|');
                    return {label: String(parts[0] || '').trim(), url: String(parts.slice(1).join('|') || '').trim()};
                }).filter((item) => item.label && item.url).slice(0, 24);
            } else if (type === 'checkbox') {
                data[key] = control.checked;
            } else if (type === 'number') {
                data[key] = Math.max(0, Math.min(1920, Number.parseInt(control.value, 10) || 0));
            } else {
                data[key] = String(control.value || '');
            }
        });
        state.blocks_data[custom.id] = data;
        customEditToken = null;
        markDirty();
        closeDrawers();
        render();
    }

    function addBlock(token, path) {
        const loc = locate(path || selected);
        if (!loc || !loc.column) return;
        if (contextContentTokens.has(token)) {
            purgeExclusiveToken(token);
        }
        if (!loc.column.blocks.includes(token) || isRepeatable(token)) {
            loc.column.blocks.push(token);
            markDirty();
        }
        selected = path || selected;
        closeDrawers();
        render();
    }

    function removeBlock(path, blockIndex) {
        const loc = locate(path);
        if (!loc || !loc.column) return;
        const meta = tokenMeta(loc.column.blocks[blockIndex]);
        if (!window.confirm('Удалить блок «' + String(meta.label || meta.token) + '»?')) return;
        loc.column.blocks.splice(blockIndex, 1);
        markDirty();
        render();
    }

    function moveBlock(from, to) {
        const targetPath = to ? {s: Number(to.s), r: Number(to.r), c: Number(to.c)} : null;
        const sourcePath = from && from.path
            ? {s: Number(from.path.s), r: Number(from.path.r), c: Number(from.path.c)}
            : null;
        const source = findColumnLocationById(from && from.sourceColumnId) || (sourcePath ? locate(sourcePath) : null);
        const target = targetPath ? locate(targetPath) : null;
        if (!source || !source.column || !target || !target.column || source.column === target.column) return false;

        let blockIndex = Number(from && from.blockIndex);
        const requestedToken = String((from && from.token) || '');
        if (!Number.isInteger(blockIndex) || source.column.blocks[blockIndex] !== requestedToken) {
            blockIndex = requestedToken ? source.column.blocks.indexOf(requestedToken) : blockIndex;
        }
        const token = source.column.blocks[blockIndex];
        if (!token) return false;

        if (contextContentTokens.has(token)) {
            state.sections.forEach((section) => section.rows.forEach((row) => row.columns.forEach((column) => {
                column.blocks = column.blocks.filter((item) => item !== token);
            })));
            target.column.blocks.push(token);
        } else {
            source.column.blocks.splice(blockIndex, 1);
            if (!target.column.blocks.includes(token)) target.column.blocks.push(token);
        }

        selected = targetPath;
        inspectorSelection = {type: 'column', s: targetPath.s, r: targetPath.r, c: targetPath.c};
        markDirty();
        closeDrawers();
        render();
        return true;
    }

    function moveColumn(from, to) {
        const source = locate(from);
        const target = locate(to);
        if (!source || !source.row || !target || !target.row || !source.column || !target.column) return;
        const item = source.row.columns.splice(from.c, 1)[0];
        let targetIndex = to.c;
        if (source.row === target.row && from.c < to.c) targetIndex -= 1;
        target.row.columns.splice(Math.max(0, targetIndex), 0, item);
        selected = {s: to.s, r: to.r, c: Math.max(0, targetIndex)};
        inspectorSelection = {type: 'column', s: selected.s, r: selected.r, c: selected.c};
        markDirty();
        render();
    }

    function moveRow(from, to) {
        const sourceSection = state.sections[from.s];
        const targetSection = state.sections[to.s];
        if (!sourceSection || !targetSection || !sourceSection.rows[from.r]) return;
        if (sourceSection === targetSection && from.r === to.r) return;
        const item = sourceSection.rows.splice(from.r, 1)[0];
        let targetIndex = to.r;
        if (sourceSection === targetSection && from.r < to.r) targetIndex -= 1;
        targetSection.rows.splice(Math.max(0, targetIndex), 0, item);
        markDirty();
        render();
    }

    function input(label, value, type, attrs, handler) {
        const wrap = document.createElement('label');
        wrap.className = 'composer-field';
        wrap.innerHTML = '<span>' + esc(label) + '</span>';
        const el = document.createElement(type === 'select' ? 'select' : 'input');
        el.className = 'form-control';
        if (type === 'select') {
            Object.entries(attrs.options || {}).forEach(([key, text]) => {
                const option = document.createElement('option');
                option.value = key;
                option.textContent = text;
                if (String(value) === String(key)) option.selected = true;
                el.appendChild(option);
            });
        } else {
            el.type = type || 'text';
            el.value = value ?? '';
            Object.entries(attrs || {}).forEach(([key, val]) => { if (key !== 'options') el.setAttribute(key, val); });
        }
        const valueOf = () => el.type === 'number' ? Number(el.value) : el.value;
        const commit = () => {
            handler(valueOf(), false);
            markDirty();
        };
        el.addEventListener('change', commit);
        if (el.type === 'text') {
            el.addEventListener('input', () => {
                handler(valueOf(), true);
                markDirty();
            });
        }
        wrap.appendChild(el);
        return wrap;
    }

    function actionButton(icon, label, handler, danger, extraClass) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'composer-action-btn' + (danger ? ' is-danger' : '') + (extraClass ? ' ' + extraClass : '');
        button.title = label;
        button.innerHTML = '<span aria-hidden="true">' + esc(icon) + '</span><b>' + esc(label) + '</b>';
        button.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            handler();
        });
        return button;
    }

    function bindColumnDropTarget(card, zone, path) {
        const accepts = () => {
            if (!dragPayload || isMobile()) return false;
            return Boolean(dragPayload.token || dragPayload.path || dragPayload.columnPath);
        };
        const setActive = (active) => {
            const blockDrop = active && Boolean(dragPayload && (dragPayload.token || dragPayload.path));
            card.classList.toggle('is-drop', active);
            card.classList.toggle('is-block-drop', blockDrop);
            zone.classList.toggle('is-drop', blockDrop);
        };
        const onDragOver = (event) => {
            if (!accepts()) return;
            event.preventDefault();
            event.stopPropagation();
            if (event.dataTransfer) event.dataTransfer.dropEffect = dragPayload.token ? 'copy' : 'move';
            setActive(true);
        };
        card.addEventListener('dragenter', onDragOver, true);
        card.addEventListener('dragover', onDragOver, true);
        card.addEventListener('dragleave', (event) => {
            if (event.relatedTarget && card.contains(event.relatedTarget)) return;
            setActive(false);
        }, true);
        card.addEventListener('drop', (event) => {
            if (!accepts()) return;
            event.preventDefault();
            event.stopPropagation();
            const payload = dragPayload;
            setActive(false);
            if (payload.token) addBlock(payload.token, path);
            else if (payload.path) moveBlock(payload, path);
            else if (payload.columnPath) moveColumn(payload.columnPath, path);
            clearDragState();
        }, true);
    }

    function renderPaletteList(target, filter) {
        if (!target) return;
        target.innerHTML = '';
        const query = String(filter || '').trim().toLocaleLowerCase('ru');
        tokenDefs.filter((def) => {
            const haystack = [def.label, def.description, def.token].join(' ').toLocaleLowerCase('ru');
            return query === '' || haystack.includes(query);
        }).forEach((def) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'composer-token-source';
            button.draggable = !isMobile();
            button.innerHTML = '<strong>' + esc(def.label || def.token) + '</strong><small>' + esc(def.description || '') + '</small>';
            button.addEventListener('click', () => addBlock(def.token, selected || {s: 0, r: 0, c: 0}));
            button.addEventListener('dragstart', (event) => beginDrag(event, {token: def.token}));
            button.addEventListener('dragend', clearDragState);
            target.appendChild(button);
        });
        Object.entries(customTypes).forEach(([type, def]) => {
            const haystack = [def.label, def.description, 'свой блок'].join(' ').toLocaleLowerCase('ru');
            if (query !== '' && !haystack.includes(query)) return;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'composer-token-source composer-token-source--custom';
            button.innerHTML = '<strong>+ ' + esc(def.label || type) + '</strong><small>' + esc(def.description || '') + '</small>';
            button.addEventListener('click', () => addCustomBlock(type, selected || {s: 0, r: 0, c: 0}));
            target.appendChild(button);
        });
        if (!target.children.length) target.innerHTML = '<p class="composer-no-results">Ничего не найдено.</p>';
    }

    function renderPalettes() {
        renderPaletteList(mobilePalette, tokenSearch ? tokenSearch.value : '');
    }

    function flattenStudioTileSources() {
        return [
            ...(Array.isArray(tileSources.system) ? tileSources.system : []),
            ...(Array.isArray(tileSources.categories) ? tileSources.categories : []),
            ...(Array.isArray(tileSources.pages) ? tileSources.pages : [])
        ];
    }

    function studioTileKey(item) {
        return [item?.type || '', item?.id || 0, item?.url || ''].join(':');
    }

    function studioTileMeta(item) {
        const key = studioTileKey(item);
        return flattenStudioTileSources().find((source) => studioTileKey(source) === key) || item || {};
    }

    function studioTileLabel(item) {
        const meta = studioTileMeta(item);
        return item?.label || meta.label || item?.url || item?.type || 'Плитка';
    }

    function studioTileCaption(item) {
        const meta = studioTileMeta(item);
        return item?.caption || meta.caption || item?.type || '';
    }

    function syncStudioMenuRowInput() {
        if (studioMenuRowItemsInput) studioMenuRowItemsInput.value = JSON.stringify(menuRowItems);
    }

    function markStudioMenuRowDirty() {
        menuRowDirty = true;
        setStatus('Строка плиток изменена и ожидает отдельного сохранения', 'dirty');
    }

    function renderStudioTileSourceSelect() {
        if (!studioTileSourceSelect) return;
        studioTileSourceSelect.innerHTML = '';
        [
            ['Системные', tileSources.system || []],
            ['Категории', tileSources.categories || []],
            ['Страницы', tileSources.pages || []]
        ].forEach(([label, rows]) => {
            if (!Array.isArray(rows) || !rows.length) return;
            const group = document.createElement('optgroup');
            group.label = label;
            rows.forEach((row) => {
                const option = document.createElement('option');
                option.value = studioTileKey(row);
                option.textContent = String(row.label || row.url || row.type) + (row.caption ? ' · ' + row.caption : '');
                group.appendChild(option);
            });
            studioTileSourceSelect.appendChild(group);
        });
    }

    function renderStudioTileList() {
        if (!studioTileList) return;
        studioTileList.innerHTML = '';
        if (!menuRowItems.length) {
            const empty = document.createElement('div');
            empty.className = 'studio-tile-empty';
            empty.textContent = 'Ручной список пуст. Добавьте категорию, страницу или собственную ссылку.';
            studioTileList.appendChild(empty);
            syncStudioMenuRowInput();
            return;
        }
        menuRowItems.forEach((item, index) => {
            const row = document.createElement('div');
            row.className = 'studio-tile-list-item';
            row.innerHTML = '<div><strong>' + esc(studioTileLabel(item)) + '</strong><small>' + esc(studioTileCaption(item)) + '</small></div>';
            const actions = document.createElement('div');
            actions.className = 'studio-tile-actions';
            const up = actionButton('↑', 'Выше', () => {
                if (index <= 0) return;
                [menuRowItems[index - 1], menuRowItems[index]] = [menuRowItems[index], menuRowItems[index - 1]];
                markStudioMenuRowDirty();
                renderStudioTileList();
            });
            const down = actionButton('↓', 'Ниже', () => {
                if (index >= menuRowItems.length - 1) return;
                [menuRowItems[index + 1], menuRowItems[index]] = [menuRowItems[index], menuRowItems[index + 1]];
                markStudioMenuRowDirty();
                renderStudioTileList();
            });
            const remove = actionButton('×', 'Удалить', () => {
                menuRowItems.splice(index, 1);
                markStudioMenuRowDirty();
                renderStudioTileList();
            }, true);
            up.disabled = index === 0;
            down.disabled = index === menuRowItems.length - 1;
            actions.append(up, down, remove);
            row.appendChild(actions);
            studioTileList.appendChild(row);
        });
        syncStudioMenuRowInput();
    }

    function addStudioTileItem(item) {
        if (!item || !item.type) return;
        menuRowItems.push(clone(item));
        markStudioMenuRowDirty();
        renderStudioTileList();
    }

    function syncStudioMenuRowState() {
        if (!studioMenuRowEnabled) return;
        const disabled = !studioMenuRowEnabled.checked;
        studioMenuRowControls.forEach((control) => { control.disabled = disabled; });
        if (studioTileBuilder && studioMenuRowMode) {
            studioTileBuilder.classList.toggle('is-hidden', disabled || studioMenuRowMode.value !== 'manual');
        }
    }

    function createAdvancedSummary(title, subtitle) {
        const summary = document.createElement('summary');
        summary.innerHTML = '<span><strong>' + esc(title) + '</strong><small>' + esc(subtitle) + '</small></span><b>Настроить</b>';
        return summary;
    }

    function updateRowGeometryDom(grid, row) {
        if (!grid) return;
        grid.style.setProperty('--composer-desktop-template', desktopTrackTemplate(row));
        grid.style.setProperty('--composer-row-pack', ({start: 'start', center: 'center', end: 'end', between: 'space-between'})[row.pack] || 'start');
        grid.querySelectorAll('[data-column-index]').forEach((card) => {
            const index = Number(card.dataset.columnIndex);
            const column = row.columns[index];
            if (!column) return;
            card.style.setProperty('--composer-basis-desktop', String(column.basis.desktop));
            const meter = card.querySelector('.composer-span-meter i');
            if (meter) meter.style.width = (column.basis.desktop / 10) + '%';
            const meterText = card.querySelector('.composer-span-meter span');
            if (meterText) meterText.textContent = 'Ширина ' + percentLabel(column.basis.desktop);
        });
        grid.querySelectorAll('[data-free-side]').forEach((slot) => {
            const side = slot.dataset.freeSide;
            const value = Number(row.desktop_space?.[side] || 0);
            slot.querySelector('small')?.replaceChildren(document.createTextNode(percentLabel(value)));
        });
    }

    function beginColumnResize(event, row, path, mode, grid) {
        if (isMobile() || previewDevice !== 'desktop' || !grid) return;
        event.preventDefault();
        event.stopPropagation();
        const startX = event.clientX;
        const width = Math.max(240, grid.getBoundingClientRect().width);
        const initialBefore = Number(row.desktop_space?.before || 0);
        const initialAfter = Number(row.desktop_space?.after || 0);
        const initial = row.columns.map((column) => Number(column.basis.desktop || 0));
        document.body.classList.add('composer-is-resizing');

        const onMove = (moveEvent) => {
            const delta = Math.round(((moveEvent.clientX - startX) / width) * BASIS_TOTAL);
            if (mode === 'outer-left') {
                const sum = initialBefore + initial[0];
                const before = Math.max(0, Math.min(sum - MIN_BASIS, initialBefore + delta));
                row.desktop_space.before = before;
                row.columns[0].basis.desktop = sum - before;
            } else if (mode === 'outer-right') {
                const lastIndex = row.columns.length - 1;
                const sum = initial[lastIndex] + initialAfter;
                const last = Math.max(MIN_BASIS, Math.min(sum, initial[lastIndex] + delta));
                row.columns[lastIndex].basis.desktop = last;
                row.desktop_space.after = sum - last;
            } else if (mode === 'inner-right') {
                const leftIndex = path.c;
                const rightIndex = leftIndex + 1;
                if (!row.columns[rightIndex]) return;
                const sum = initial[leftIndex] + initial[rightIndex];
                const left = Math.max(MIN_BASIS, Math.min(sum - MIN_BASIS, initial[leftIndex] + delta));
                row.columns[leftIndex].basis.desktop = left;
                row.columns[rightIndex].basis.desktop = sum - left;
            }
            row.columns.forEach(syncDesktopSpanHint);
            updateRowGeometryDom(grid, row);
        };

        const onUp = () => {
            document.removeEventListener('pointermove', onMove);
            document.removeEventListener('pointerup', onUp);
            document.body.classList.remove('composer-is-resizing');
            markDirty();
            render();
        };
        document.addEventListener('pointermove', onMove);
        document.addEventListener('pointerup', onUp, {once: true});
    }

    function resizeHandle(label, mode, row, path, grid) {
        const handle = document.createElement('button');
        handle.type = 'button';
        handle.className = 'composer-resize-handle is-' + mode;
        handle.title = label;
        handle.setAttribute('aria-label', label);
        handle.addEventListener('pointerdown', (event) => beginColumnResize(event, row, path, mode, grid));
        return handle;
    }

    function freeSpaceSlot(row, side, path) {
        const slot = document.createElement('button');
        slot.type = 'button';
        slot.className = 'composer-free-space is-' + side;
        slot.dataset.freeSide = side;
        slot.title = 'Добавить колонку в свободное место';
        slot.innerHTML = '<strong>+</strong><span>Свободное место</span><small>' + esc(percentLabel(row.desktop_space[side])) + '</small>';
        slot.addEventListener('click', (event) => {
            event.stopPropagation();
            fillFreeSpace(row, side, path);
        });
        return slot;
    }

    function renderColumn(column, path, row, grid) {
        const card = document.createElement('article');
        const isSelected = inspectorSelection && inspectorSelection.type === 'column' && pathKey(inspectorSelection) === pathKey(path);
        card.className = 'composer-column' + (isSelected ? ' is-selected' : '');
        card.draggable = !isMobile();
        card.style.setProperty('--composer-span', String(column.span.desktop));
        card.style.setProperty('--composer-basis-desktop', String(column.basis.desktop));
        card.style.setProperty('--composer-span-desktop', String(column.span.desktop));
        card.style.setProperty('--composer-span-tablet', String(column.span.tablet));
        card.style.setProperty('--composer-span-mobile', String(column.span.mobile));
        card.dataset.path = pathKey(path);
        card.dataset.columnId = String(column.id || '');
        card.dataset.columnIndex = String(path.c);
        card.title = 'Колонку можно перетащить за заголовок или полосу ширины';
        card.addEventListener('dragstart', (event) => {
            if (
                event.target.closest('.composer-block-chip,input,select,button,details') ||
                !event.target.closest('.composer-column-head,.composer-span-meter')
            ) {
                event.preventDefault();
                return;
            }
            beginDrag(event, {columnPath: {s: path.s, r: path.r, c: path.c}, sourceColumnId: column.id});
            event.stopPropagation();
        });
        card.addEventListener('dragend', clearDragState);
        card.addEventListener('click', (event) => {
            if (!event.target.closest('button,input,select,summary')) {
                selected = path;
                inspectorSelection = {type: 'column', s: path.s, r: path.r, c: path.c};
                render();
            }
        });

        const head = document.createElement('div');
        head.className = 'composer-column-head';
        const title = document.createElement('div');
        title.className = 'composer-card-title';
        title.innerHTML = '<strong>' + esc(column.title) + '</strong><small>' + column.blocks.length + ' блок(ов) · ' + esc(widthLabel(column)) + '</small>';
        head.appendChild(title);
        const tools = document.createElement('div');
        tools.className = 'composer-card-actions';
        tools.appendChild(actionButton('+', 'Добавить блок', () => openPalette(path), false, 'is-primary'));
        tools.appendChild(actionButton('↔', 'Ширина', () => openWidth(path)));
        tools.appendChild(actionButton('←', 'Влево', () => { if (moveItem(locate(path).row.columns, path.c, -1)) { selected = {s: path.s, r: path.r, c: Math.max(0, path.c - 1)}; inspectorSelection = {type: 'column', s: selected.s, r: selected.r, c: selected.c}; render(); } }));
        tools.appendChild(actionButton('→', 'Вправо', () => { if (moveItem(locate(path).row.columns, path.c, 1)) { selected = {s: path.s, r: path.r, c: path.c + 1}; inspectorSelection = {type: 'column', s: selected.s, r: selected.r, c: selected.c}; render(); } }));
        tools.appendChild(actionButton('×', 'Удалить', () => {
            const row = locate(path).row;
            if (row.columns.length <= 1) return;
            if (!window.confirm('Удалить колонку и все находящиеся в ней блоки?')) return;
            removeColumnSmart(row, path.c);
            selected = {s: path.s, r: path.r, c: Math.max(0, Math.min(path.c, row.columns.length - 1))};
            inspectorSelection = {type: 'column', s: selected.s, r: selected.r, c: selected.c};
            markDirty();
            render();
        }, true));
        head.appendChild(tools);
        card.appendChild(head);

        const meter = document.createElement('div');
        meter.className = 'composer-span-meter';
        meter.innerHTML = '<i style="width:' + (column.basis.desktop / 10) + '%"></i><span>Ширина ' + esc(widthLabel(column)) + '</span>';
        card.appendChild(meter);

        const zone = document.createElement('div');
        zone.className = 'composer-block-zone';
        if (!column.blocks.length) {
            const empty = document.createElement('button');
            empty.type = 'button';
            empty.className = 'composer-empty';
            empty.textContent = '+ Добавить первый блок';
            empty.addEventListener('click', () => openPalette(path));
            zone.appendChild(empty);
        }
        column.blocks.forEach((token, blockIndex) => {
            const meta = tokenMeta(token);
            const chip = document.createElement('div');
            chip.className = 'composer-block-chip';
            chip.draggable = !isMobile();
            chip.title = 'Перетащите карточку блока в нужную колонку';
            chip.innerHTML = '<span><strong>' + esc(meta.label || token) + '</strong><small>' + esc(token) + '</small></span>';
            chip.addEventListener('dragstart', (event) => {
                if (event.target.closest('button,input,select')) {
                    event.preventDefault();
                    return;
                }
                beginDrag(event, {
                    path: {s: path.s, r: path.r, c: path.c},
                    sourceColumnId: column.id,
                    blockIndex,
                    token
                });
                chip.classList.add('is-dragging');
                event.stopPropagation();
            });
            chip.addEventListener('dragend', () => {
                chip.classList.remove('is-dragging');
                clearDragState();
            });
            bindTouchBlockDrag(chip, {
                path: {s: path.s, r: path.r, c: path.c},
                sourceColumnId: column.id,
                blockIndex,
                token
            });
            const chipTools = document.createElement('div');
            chipTools.className = 'composer-block-actions';
            chipTools.appendChild(actionButton('↑', 'Выше', () => { if (moveItem(column.blocks, blockIndex, -1)) render(); }));
            chipTools.appendChild(actionButton('↓', 'Ниже', () => { if (moveItem(column.blocks, blockIndex, 1)) render(); }));
            if (parseCustom(token)) chipTools.appendChild(actionButton('✎', 'Настроить содержимое', () => openCustomEditor(token)));
            chipTools.appendChild(actionButton('⇄', 'Переместить', () => openMoveBlock(path, blockIndex)));
            chipTools.appendChild(actionButton('×', 'Удалить', () => removeBlock(path, blockIndex), true));
            chip.appendChild(chipTools);
            zone.appendChild(chip);
        });
        const dropLane = document.createElement('div');
        dropLane.className = 'composer-block-drop-lane';
        dropLane.setAttribute('aria-hidden', 'true');
        dropLane.textContent = 'Переместить блок сюда';
        zone.appendChild(dropLane);
        bindColumnDropTarget(card, zone, path);
        card.appendChild(zone);
        const isShare = (item) => !item || !item.size || item.size.mode === 'fr';
        if (!isShare(column)) return card;
        if (path.c === 0) card.appendChild(resizeHandle('Сдвинуть левый край', 'outer-left', row, path, grid));
        if (path.c < row.columns.length - 1 && isShare(row.columns[path.c + 1])) card.appendChild(resizeHandle('Изменить ширину соседних колонок', 'inner-right', row, path, grid));
        if (path.c === row.columns.length - 1) card.appendChild(resizeHandle('Сдвинуть правый край', 'outer-right', row, path, grid));
        return card;
    }

    function renderRow(row, path) {
        const card = document.createElement('div');
        const rowSelected = inspectorSelection && inspectorSelection.type === 'row' && inspectorSelection.s === path.s && inspectorSelection.r === path.r;
        card.className = 'composer-row' + (rowSelected ? ' is-selected' : '');
        card.draggable = !isMobile();
        card.addEventListener('dragstart', (event) => {
            if (event.target.closest('.composer-column,.composer-block-chip,input,select,button,details')) { event.preventDefault(); return; }
            beginDrag(event, {rowPath: path});
            event.stopPropagation();
        });
        card.addEventListener('dragend', clearDragState);
        card.addEventListener('dragover', (event) => { if (dragPayload && dragPayload.rowPath && !isMobile()) event.preventDefault(); });
        card.addEventListener('drop', (event) => {
            if (!dragPayload || !dragPayload.rowPath || isMobile()) return;
            event.preventDefault();
            event.stopPropagation();
            moveRow(dragPayload.rowPath, path);
            clearDragState();
        });

        const head = document.createElement('div');
        head.className = 'composer-row-head';
        const title = document.createElement('div');
        title.className = 'composer-card-title';
        const scheme = row.columns.map((column) => percentLabel(column.basis.desktop)).join(' / ');
        title.innerHTML = '<strong>' + esc(row.title) + '</strong><small>' + row.columns.length + ' колонок · ' + esc(scheme) + '</small>';
        head.appendChild(title);
        const tools = document.createElement('div');
        tools.className = 'composer-card-actions';
        tools.appendChild(actionButton('↑', 'Выше', () => { if (moveItem(state.sections[path.s].rows, path.r, -1)) render(); }));
        tools.appendChild(actionButton('↓', 'Ниже', () => { if (moveItem(state.sections[path.s].rows, path.r, 1)) render(); }));
        tools.appendChild(actionButton('+', 'Колонка', () => {
            if (row.columns.length >= 12) return;
            addColumnSmart(row, path);
        }, false, 'is-primary'));
        tools.appendChild(actionButton('×', 'Удалить', () => {
            const rows = state.sections[path.s].rows;
            if (rows.length <= 1) return;
            if (!window.confirm('Удалить ряд вместе с колонками и блоками?')) return;
            rows.splice(path.r, 1);
            markDirty();
            render();
        }, true));
        head.appendChild(tools);
        head.addEventListener('click', (event) => {
            if (event.target.closest('button')) return;
            inspectorSelection = {type: 'row', s: path.s, r: path.r, c: 0};
            render();
        });
        card.appendChild(head);

        const grid = document.createElement('div');
        grid.className = 'composer-columns-grid';
        grid.style.setProperty('--composer-desktop-template', desktopTrackTemplate(row));
        grid.style.setProperty('--composer-row-pack', ({start: 'start', center: 'center', end: 'end', between: 'space-between'})[row.pack] || 'start');
        if (row.desktop_space.before >= MIN_BASIS) grid.appendChild(freeSpaceSlot(row, 'before', path));
        row.columns.forEach((column, c) => grid.appendChild(renderColumn(column, {s: path.s, r: path.r, c}, row, grid)));
        if (row.desktop_space.after >= MIN_BASIS) grid.appendChild(freeSpaceSlot(row, 'after', path));
        card.appendChild(grid);
        return card;
    }

    function renderSection(section, s) {
        const card = document.createElement('section');
        const sectionSelected = inspectorSelection && inspectorSelection.type === 'section' && inspectorSelection.s === s;
        card.className = 'composer-section' + (sectionSelected ? ' is-selected' : '');
        card.draggable = !isMobile();
        card.addEventListener('dragstart', (event) => {
            if (event.target.closest('.composer-row,.composer-column,.composer-block-chip,input,select,button,details')) { event.preventDefault(); return; }
            beginDrag(event, {sectionIndex: s});
        });
        card.addEventListener('dragend', clearDragState);
        card.addEventListener('dragover', (event) => { if (!isMobile()) event.preventDefault(); });
        card.addEventListener('drop', (event) => {
            if (!dragPayload || dragPayload.sectionIndex === undefined || dragPayload.sectionIndex === s || isMobile()) return;
            event.preventDefault();
            event.stopPropagation();
            const item = state.sections.splice(dragPayload.sectionIndex, 1)[0];
            const targetIndex = dragPayload.sectionIndex < s ? s - 1 : s;
            state.sections.splice(targetIndex, 0, item);
            clearDragState();
            markDirty();
            render();
        });

        const head = document.createElement('div');
        head.className = 'composer-section-head';
        const blockCount = section.rows.reduce((total, row) => total + row.columns.reduce((sum, column) => sum + column.blocks.length, 0), 0);
        const title = document.createElement('div');
        title.className = 'composer-card-title';
        title.innerHTML = '<strong>' + esc(section.title) + '</strong><small>' + section.rows.length + ' ряд(ов) · ' + blockCount + ' блок(ов)</small>';
        head.appendChild(title);
        const tools = document.createElement('div');
        tools.className = 'composer-card-actions';
        tools.appendChild(actionButton('↑', 'Выше', () => { if (moveItem(state.sections, s, -1)) render(); }));
        tools.appendChild(actionButton('↓', 'Ниже', () => { if (moveItem(state.sections, s, 1)) render(); }));
        tools.appendChild(actionButton('+', 'Ряд', () => { section.rows.push(makeRow([12], [])); markDirty(); render(); }, false, 'is-primary'));
        tools.appendChild(actionButton('⧉', 'Копировать', () => {
            const copy = clone(section);
            copy.id = uid('section');
            copy.title += ' — копия';
            state.sections.splice(s + 1, 0, copy);
            markDirty();
            render();
        }));
        tools.appendChild(actionButton('×', 'Удалить', () => {
            if (state.sections.length <= 1) return;
            if (!window.confirm('Удалить секцию целиком?')) return;
            state.sections.splice(s, 1);
            selected = {s: 0, r: 0, c: 0};
            inspectorSelection = {type: 'column', s: 0, r: 0, c: 0};
            markDirty();
            render();
        }, true));
        head.appendChild(tools);
        head.addEventListener('click', (event) => {
            if (event.target.closest('button')) return;
            inspectorSelection = {type: 'section', s, r: 0, c: 0};
            render();
        });
        card.appendChild(head);

        section.rows.forEach((row, r) => card.appendChild(renderRow(row, {s, r})));
        return card;
    }

    function refreshSelectionBreadcrumb() {
        if (!selectionBreadcrumb) return;
        const loc = locate(selected);
        if (!loc || !loc.section || !loc.row || !loc.column) {
            selectionBreadcrumb.textContent = 'Выберите колонку на холсте';
            return;
        }
        selectionBreadcrumb.textContent = loc.section.title + ' · ' + loc.row.title + ' · ' + loc.column.title;
    }

    function inspectorField(label, value, type, attrs, handler) {
        return input(label, value, type, attrs, (next, live) => {
            handler(next, live);
            if (!live) renderCanvasOnly();
        });
    }

    function renderInspector() {
        if (!inspectorBody || !inspectorTitle || !inspectorBadge) return;
        ensureState();
        inspectorBody.innerHTML = '';
        const selection = inspectorSelection || {type: 'column', s: selected.s, r: selected.r, c: selected.c};
        const loc = locate(selection);
        if (!loc || !loc.section) {
            inspectorTitle.textContent = 'Ничего не выбрано';
            inspectorBadge.textContent = 'Выбор';
            inspectorBody.innerHTML = '<p class="composer-inspector-empty">Нажмите на секцию, ряд или колонку в центре.</p>';
            return;
        }

        const fields = document.createElement('div');
        fields.className = 'composer-inspector-fields';
        if (selection.type === 'section') {
            inspectorTitle.textContent = loc.section.title;
            inspectorBadge.textContent = 'Секция';
            fields.appendChild(inspectorField('Название', loc.section.title, 'text', {maxlength: 100}, (value) => { loc.section.title = value; }));
            fields.appendChild(inspectorField('Ширина', loc.section.width, 'select', {options: {boxed: 'В контейнере', wide: 'Широкая', full: 'На всю ширину'}}, (value) => { loc.section.width = value; }));
            fields.appendChild(inspectorField('Отступ сверху и снизу, px', loc.section.padding_y, 'number', {min: 0, max: 140}, (value) => { loc.section.padding_y = clamp(value, 0, 140); }));
            fields.appendChild(inspectorField('Минимальная высота, px', loc.section.min_height, 'number', {min: 0, max: 1600}, (value) => { loc.section.min_height = clamp(value, 0, 1600); }));
            fields.appendChild(inspectorField('Дополнительный CSS-класс', loc.section.css_class, 'text', {maxlength: 100}, (value) => { loc.section.css_class = value; }));
        } else if (selection.type === 'row') {
            inspectorTitle.textContent = loc.row ? loc.row.title : 'Ряд';
            inspectorBadge.textContent = 'Ряд';
            fields.appendChild(inspectorField('Название', loc.row.title, 'text', {maxlength: 80}, (value) => { loc.row.title = value; }));
            fields.appendChild(inspectorField('Интервал между колонками, px', loc.row.gap, 'number', {min: 0, max: 80}, (value) => { loc.row.gap = clamp(value, 0, 80); }));
            fields.appendChild(inspectorField('Вертикальное выравнивание', loc.row.align, 'select', {options: {stretch: 'Растянуть', start: 'Сверху', center: 'По центру', end: 'Снизу'}}, (value) => { loc.row.align = value; }));
            fields.appendChild(inspectorField('Колонки фиксированной ширины', loc.row.pack || 'start', 'select', {options: {start: 'Прижать влево', center: 'По центру', end: 'Прижать вправо', between: 'Разнести по краям'}}, (value) => { loc.row.pack = value; }));
            const normalize = document.createElement('button');
            normalize.type = 'button';
            normalize.className = 'btn btn-secondary inspector-wide-button';
            normalize.textContent = 'Распределить колонки поровну';
            normalize.addEventListener('click', () => { normalizeRow(loc.row); markDirty(); render(); });
            fields.appendChild(normalize);
        } else {
            inspectorTitle.textContent = loc.column ? loc.column.title : 'Колонка';
            inspectorBadge.textContent = 'Колонка';
            fields.appendChild(inspectorField('Название', loc.column.title, 'text', {maxlength: 80}, (value) => { loc.column.title = value; }));
            if (!loc.column.size || loc.column.size.mode === 'fr') fields.appendChild(inspectorField('Компьютер, ширина %', loc.column.basis.desktop / 10, 'number', {min: 2, max: 98, step: 0.1}, (value) => { setDesktopBasis({s: selection.s, r: selection.r, c: selection.c}, value); }));
            fields.appendChild(inspectorField('Планшет, долей из 12', loc.column.span.tablet, 'number', {min: 1, max: 12}, (value) => { loc.column.span.tablet = clamp(value, 1, 12); }));
            fields.appendChild(inspectorField('Телефон, долей из 12', loc.column.span.mobile, 'number', {min: 1, max: 12}, (value) => { loc.column.span.mobile = clamp(value, 1, 12); }));
            fields.appendChild(inspectorField('Минимальная высота, px', loc.column.min_height, 'number', {min: 0, max: 1200}, (value) => { loc.column.min_height = clamp(value, 0, 1200); }));
            fields.appendChild(inspectorField('Выравнивание содержимого', loc.column.align, 'select', {options: {stretch: 'Растянуть', start: 'Сверху', center: 'По центру', end: 'Снизу'}}, (value) => { loc.column.align = value; }));
            fields.appendChild(inspectorField('Ширина на компьютере', loc.column.size.mode, 'select', {options: {fr: 'Доля ряда (тянется)', px: 'Фиксированная, px', auto: 'По содержимому'}}, (value) => { loc.column.size.mode = ['fr', 'px', 'auto'].includes(value) ? value : 'fr'; renderInspector(); }));
            if (loc.column.size.mode === 'px') {
                fields.appendChild(inspectorField('Фиксированная ширина, px', loc.column.size.px, 'number', {min: 40, max: 1600}, (value) => { loc.column.size.px = clamp(value, 40, 1600); }));
            }
            fields.appendChild(inspectorField('Блоки в колонке', loc.column.direction || 'column', 'select', {options: {column: 'Друг под другом', row: 'В одну строку'}}, (value) => { loc.column.direction = value === 'row' ? 'row' : 'column'; }));
            fields.appendChild(inspectorField('Размещение блоков по горизонтали', loc.column.justify || 'stretch', 'select', {options: {stretch: 'На всю ширину', start: 'Слева', center: 'По центру', end: 'Справа'}}, (value) => { loc.column.justify = value; }));
            const widthButton = document.createElement('button');
            widthButton.type = 'button';
            widthButton.className = 'btn btn-secondary inspector-wide-button';
            widthButton.textContent = 'Изменить ширину с перераспределением';
            widthButton.addEventListener('click', () => openWidth({s: selection.s, r: selection.r, c: selection.c}));
            fields.appendChild(widthButton);
        }
        inspectorBody.appendChild(fields);
    }

    function renderCanvasOnly() {
        ensureState();
        canvas.innerHTML = '';
        state.sections.forEach((section, index) => canvas.appendChild(renderSection(section, index)));
        refreshSelectionBreadcrumb();
        updateSelectedLabel();
    }

    function setPreviewDevice(device) {
        previewDevice = ['desktop', 'tablet', 'mobile'].includes(device) ? device : 'desktop';
        if (stageViewport) stageViewport.dataset.device = previewDevice;
        root.querySelectorAll('[data-preview-device]').forEach((button) => {
            button.classList.toggle('is-active', button.dataset.previewDevice === previewDevice);
        });
    }

    function render() {
        renderCanvasOnly();
        renderPalettes();
        renderInspector();
        setPreviewDevice(previewDevice);
    }

    function presetSection(name) {
        const content = activeRegion === 'main' ? [contextPrimaryToken] : [];
        const schemes = {
            single: [12],
            '9-3': [9, 3],
            '8-4': [8, 4],
            '7-5': [7, 5],
            '6-6': [6, 6],
            '5-7': [5, 7],
            '4-8': [4, 8],
            '3-9': [3, 9],
            thirds: [4, 4, 4],
            '2-8-2': [2, 8, 2],
            '3-6-3': [3, 6, 3],
            '2-5-5': [2, 5, 5],
            '5-5-2': [5, 5, 2],
            '6-3-3': [6, 3, 3],
            '3-3-6': [3, 3, 6],
            quarters: [3, 3, 3, 3],
            six: [2, 2, 2, 2, 2, 2],
            'twelve-row': [1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1]
        };
        if (name === 'footer-brand-columns') {
            const section = makeSection([4, 2, 2, 2, 2], []);
            section.title = 'Подвал: эмблема и колонки';
            const row = section.rows[0];
            row.title = 'Эмблема слева, колонки справа';
            row.gap = 30;
            row.align = 'start';
            row.pack = 'end';
            row.columns.forEach((column, index) => {
                if (index === 0) {
                    column.title = 'Эмблема';
                    column.blocks = activeRegion === 'footer' ? ['{footer_brand}'] : [];
                    column.size = {mode: 'fr', px: 240};
                } else {
                    column.title = 'Колонка ' + index;
                    column.size = {mode: 'px', px: 154};
                    column.span = {desktop: 2, tablet: 6, mobile: 6};
                }
            });
            return section;
        }
        if (name === 'twelve') {
            const section = makeSection([2, 2, 2, 2, 2, 2], content);
            section.title = 'Сетка из двенадцати блоков';
            section.rows.push(makeRow([2, 2, 2, 2, 2, 2], []));
            return section;
        }
        if (name === 'eight') {
            const section = makeSection([3, 3, 3, 3], content);
            section.title = 'Сетка из восьми блоков';
            section.rows.push(makeRow([3, 3, 3, 3], []));
            return section;
        }
        return makeSection(schemes[name] || [12], content);
    }

    function filterAvailableTokens(tokens) {
        const available = new Set(tokenDefs.map((item) => item.token));
        return (Array.isArray(tokens) ? tokens : []).filter((token) => available.has(token));
    }

    function makeContextDefaultSection() {
        const defaults = {
            home: {
                spans: [8, 4],
                titles: ['Главная область', 'Навигация главной'],
                blocks: [
                    ['{home_hero}', '{home_pinned}', '{home_quick_topics}', '{home_news}', '{home_categories}'],
                    ['{categories}', '{popular}', '{gallery}', '{tags}', '{rss_widgets}', '{banner}']
                ]
            },
            post: {
                spans: [8, 4],
                titles: ['Материал', 'Дополнительно'],
                blocks: [['{post_content}'], ['{popular}', '{tags}', '{banner}', '{profile}']]
            },
            page: {
                spans: [8, 4],
                titles: ['Страница', 'Дополнительно'],
                blocks: [['{page_content}'], ['{categories}', '{banner}']]
            },
            category: {
                spans: [8, 4],
                titles: ['Лента категории', 'Разделы и теги'],
                blocks: [['{category_content}'], ['{categories}', '{popular}', '{gallery}', '{tags}']]
            },
            gallery: {
                spans: [12],
                titles: ['Галерея'],
                blocks: [['{gallery_content}']]
            },
            search: {
                spans: [8, 4],
                titles: ['Результаты поиска', 'Навигация поиска'],
                blocks: [['{search_content}'], ['{tags}', '{categories}', '{popular}']]
            }
        };
        const definition = defaults[builderContext] || defaults.home;
        const section = makeSection(definition.spans, []);
        section.title = 'Основная структура раздела';
        section.rows[0].columns.forEach((column, index) => {
            column.title = definition.titles[index] || 'Колонка ' + (index + 1);
            column.blocks = filterAvailableTokens(definition.blocks[index] || []);
        });
        return section;
    }

    function resetToContextDefault() {
        if (!window.confirm('Сбросить черновик к рекомендуемой схеме этого раздела? Все текущие секции и блоки в Studio будут заменены.')) return;
        if (activeRegion === 'main') {
            state.sections = [makeContextDefaultSection()];
        } else {
            state.sections = clone((regionDefaults[activeRegion] && regionDefaults[activeRegion].sections) || [makeSection([12], [])]);
            state.blocks_data = {};
        }
        selected = {s: 0, r: 0, c: 0};
        inspectorSelection = {type: 'column', s: 0, r: 0, c: 0};
        markDirty();
        render();
        goStep(3);
    }

    function applyPreset(name) {
        const section = presetSection(name);
        const replace = window.confirm('Заменить текущую структуру этой схемой?\n\nОК — заменить.\nОтмена — добавить как новую секцию.');
        if (replace) {
            state.sections = [section];
        } else {
            const hasPrimaryContent = state.sections.some((existingSection) => existingSection.rows.some((row) => row.columns.some((column) => column.blocks.includes(contextPrimaryToken))));
            if (hasPrimaryContent) section.rows.forEach((row) => row.columns.forEach((column) => { column.blocks = column.blocks.filter((token) => token !== contextPrimaryToken); }));
            state.sections.push(section);
        }
        selected = replace ? {s: 0, r: 0, c: 0} : {s: state.sections.length - 1, r: 0, c: 0};
        inspectorSelection = {type: 'column', s: selected.s, r: selected.r, c: selected.c};
        markDirty();
        render();
        goStep(3);
    }

    function normalizeRow(row) {
        equalizeDesktop(row);
    }

    function updateSelectedLabel() {
        const loc = locate(selected);
        if (!selectedColumnLabel) return;
        selectedColumnLabel.textContent = loc && loc.column ? 'Колонка: ' + loc.column.title : 'Выберите колонку';
    }

    function openDrawer(drawer) {
        closeDrawers();
        if (!drawer) return;
        drawer.hidden = false;
        drawer.setAttribute('aria-hidden', 'false');
        document.body.classList.add('composer-drawer-open');
    }

    function closeDrawers() {
        [blockDrawer, moveDrawer, widthDrawer, customDrawer].forEach((drawer) => {
            if (!drawer) return;
            drawer.hidden = true;
            drawer.setAttribute('aria-hidden', 'true');
        });
        document.body.classList.remove('composer-drawer-open');
        movePayload = null;
    }

    function openPalette(path) {
        if (path) {
            selected = path;
            inspectorSelection = {type: 'column', s: path.s, r: path.r, c: path.c};
        }
        updateSelectedLabel();
        renderPaletteList(mobilePalette, tokenSearch ? tokenSearch.value : '');
        openDrawer(blockDrawer);
        window.setTimeout(() => tokenSearch && tokenSearch.focus(), 80);
    }

    function openMoveBlock(path, blockIndex) {
        openDrawer(moveDrawer);
        const source = locate(path);
        movePayload = {path: {s: path.s, r: path.r, c: path.c}, sourceColumnId: source && source.column ? source.column.id : '', blockIndex, token: source && source.column ? source.column.blocks[blockIndex] : ''};
        moveTargets.innerHTML = '';
        allColumnPaths().forEach((item) => {
            if (pathKey(item) === pathKey(path)) return;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'composer-move-target';
            button.innerHTML = '<strong>' + esc(item.column.title) + '</strong><small>' + esc(item.section.title) + ' · ' + esc(item.row.title) + ' · ' + item.column.blocks.length + ' блок(ов)</small>';
            button.addEventListener('click', () => moveBlock(movePayload, {s: item.s, r: item.r, c: item.c}));
            moveTargets.appendChild(button);
        });
        if (!moveTargets.children.length) moveTargets.innerHTML = '<p class="composer-no-results">Других колонок пока нет.</p>';
    }

    function openWidth(path) {
        widthPath = path;
        const loc = locate(path);
        if (!loc || !loc.column) return;
        widthRange.min = '2';
        widthRange.max = '98';
        widthRange.step = '0.1';
        widthRange.value = String(loc.column.basis.desktop / 10);
        widthOutput.textContent = String(widthRange.value).replace('.', ',') + '%';
        openDrawer(widthDrawer);
    }

    function readShellFields() {
        ensureShell();
        document.querySelectorAll('[data-shell]').forEach((field) => {
            const parts = field.dataset.shell.split('.');
            const area = parts[0];
            const key = parts[1];
            if (!shell[area]) shell[area] = {};
            shell[area][key] = field.type === 'checkbox' ? field.checked : field.type === 'number' ? Number(field.value) : field.value;
        });
        return shell;
    }

    function updateShellFieldAvailability() {
        if (!mainWidthModeField || !mainMaxWidthField) return;
        const mode = String(mainWidthModeField.value || 'boxed');
        const full = mode === 'full';
        mainMaxWidthField.disabled = full;
        mainMaxWidthField.setAttribute('aria-disabled', full ? 'true' : 'false');
        if (mainMaxWidthLabel) mainMaxWidthLabel.classList.toggle('is-disabled', full);
        if (mainWidthHint) {
            mainWidthHint.textContent = full
                ? 'Режим «На всю ширину» следует ширине окна. Числовой предел не используется.'
                : mode === 'wide'
                    ? 'Широкий режим использует до 94% окна, но не больше указанного предела.'
                    : 'Контейнер ограничивается указанной максимальной шириной.';
        }
    }

    function fillShellFields() {
        ensureShell();
        document.querySelectorAll('[data-shell]').forEach((field) => {
            const parts = field.dataset.shell.split('.');
            const value = shell[parts[0]][parts[1]];
            if (field.type === 'checkbox') field.checked = Boolean(value);
            else field.value = String(value ?? '');
        });
        updateShellFieldAvailability();
    }

    function goStep(step) {
        currentStep = clamp(step, 1, 5);
        root.dataset.mobileStep = String(currentStep);
        root.querySelectorAll('[data-builder-step]').forEach((button) => button.classList.toggle('is-active', Number(button.dataset.builderStep) === currentStep));
        root.querySelectorAll('[data-builder-panel]').forEach((panel) => panel.classList.toggle('is-active', Number(panel.dataset.builderPanel) === currentStep));
        if (isMobile() && currentStep === 3) setPreviewDevice('mobile');
        if (isMobile()) window.scrollTo({top: Math.max(0, root.getBoundingClientRect().top + window.scrollY - 70), behavior: 'smooth'});
    }

    form.addEventListener('submit', () => {
        const payload = documentPayload();
        output.value = JSON.stringify(payload.main);
        if (regionsOutput) regionsOutput.value = JSON.stringify(payload.regions);
        if (shellOutput) shellOutput.value = JSON.stringify(readShellFields());
        clearDirty();
    });

    // Publish the state currently visible on the canvas, including unsaved edits.
    document.getElementById('layout-publish-form')?.addEventListener('submit', () => {
        const payload = documentPayload();
        document.getElementById('layout-publish-json').value = JSON.stringify(payload.main);
        const publishRegions = document.getElementById('layout-publish-regions-json');
        if (publishRegions) publishRegions.value = JSON.stringify(payload.regions);
        document.getElementById('layout-publish-shell-json').value = JSON.stringify(readShellFields());
        clearDirty();
    });

    if (shellForm) shellForm.addEventListener('submit', () => {
        if (shellGeometryOutput) shellGeometryOutput.value = JSON.stringify(readShellFields());
        clearDirty();
    });

    document.querySelectorAll('[data-shell]').forEach((field) => field.addEventListener('change', () => {
        readShellFields();
        updateShellFieldAvailability();
        markDirty();
    }));
    document.querySelectorAll('[data-preset]').forEach((button) => button.addEventListener('click', () => applyPreset(button.dataset.preset)));
    document.getElementById('composer-add-section')?.addEventListener('click', () => {
        state.sections.push(makeSection([12], []));
        selected = {s: state.sections.length - 1, r: 0, c: 0};
        inspectorSelection = {type: 'column', s: selected.s, r: selected.r, c: selected.c};
        markDirty();
        render();
        goStep(3);
    });
    document.getElementById('composer-reset-context')?.addEventListener('click', resetToContextDefault);
    root.querySelectorAll('[data-region-tab]').forEach((button) => button.addEventListener('click', () => {
        switchRegion(button.dataset.regionTab);
        if (button.closest('.builder-mode-region')) goStep(2);
    }));
    if (customApply) customApply.addEventListener('click', applyCustomEditor);
    document.getElementById('composer-open-palette')?.addEventListener('click', () => openPalette(selected));
    document.getElementById('composer-open-publish')?.addEventListener('click', () => {
        goStep(5);
        window.setTimeout(() => document.getElementById('composer-version-label')?.focus(), 350);
    });

    root.querySelectorAll('[data-builder-step]').forEach((button) => button.addEventListener('click', () => goStep(Number(button.dataset.builderStep))));
    root.querySelectorAll('[data-go-step]').forEach((button) => button.addEventListener('click', () => goStep(Number(button.dataset.goStep))));
    document.querySelectorAll('[data-close-drawer]').forEach((button) => button.addEventListener('click', closeDrawers));
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape') closeDrawers(); });

    if (tokenSearch) tokenSearch.addEventListener('input', () => renderPaletteList(mobilePalette, tokenSearch.value));
    root.querySelectorAll('[data-preview-device]').forEach((button) => button.addEventListener('click', () => setPreviewDevice(button.dataset.previewDevice)));
    if (widthRange) widthRange.addEventListener('input', () => { widthOutput.textContent = String(widthRange.value).replace('.', ',') + '%'; });
    document.querySelectorAll('[data-width]').forEach((button) => button.addEventListener('click', () => {
        const value = Math.min(Number(button.dataset.width), Number(widthRange.max));
        widthRange.value = String(value);
        widthOutput.textContent = value + '%';
    }));
    if (widthApply) widthApply.addEventListener('click', () => {
        if (!widthPath) return;
        setDesktopBasis(widthPath, Number(widthRange.value));
        closeDrawers();
        render();
    });

    if (studioMenuRowEnabled) studioMenuRowEnabled.addEventListener('change', () => {
        syncStudioMenuRowState();
        markStudioMenuRowDirty();
    });
    if (studioMenuRowMode) studioMenuRowMode.addEventListener('change', () => {
        syncStudioMenuRowState();
        markStudioMenuRowDirty();
    });
    studioMenuRowControls.forEach((control) => {
        if (control === studioMenuRowMode) return;
        control.addEventListener('change', markStudioMenuRowDirty);
    });
    if (studioAddTileSource && studioTileSourceSelect) studioAddTileSource.addEventListener('click', () => {
        const source = flattenStudioTileSources().find((item) => studioTileKey(item) === studioTileSourceSelect.value);
        if (source) addStudioTileItem({type: source.type, id: source.id || 0});
    });
    if (studioAddCustomTile) studioAddCustomTile.addEventListener('click', () => {
        const label = studioCustomTileLabel ? studioCustomTileLabel.value.trim() : '';
        const caption = studioCustomTileCaption ? studioCustomTileCaption.value.trim() : '';
        const url = studioCustomTileUrl ? studioCustomTileUrl.value.trim() : '';
        if (!label || !url) {
            window.alert('Укажите название и ссылку своей плитки.');
            return;
        }
        addStudioTileItem({type: 'custom', label, caption, url});
        if (studioCustomTileLabel) studioCustomTileLabel.value = '';
        if (studioCustomTileCaption) studioCustomTileCaption.value = '';
        if (studioCustomTileUrl) studioCustomTileUrl.value = '';
    });
    if (studioMenuRowForm) studioMenuRowForm.addEventListener('submit', () => {
        syncStudioMenuRowInput();
        menuRowDirty = false;
    });

    mobileQuery.addEventListener?.('change', () => {
        if (touchDragState) cleanupTouchBlockDrag();
        previewDevice = isMobile() ? 'mobile' : 'desktop';
        render();
    });
    window.addEventListener('beforeunload', (event) => {
        if (!dirty && !menuRowDirty) return;
        event.preventDefault();
        event.returnValue = '';
    });

    window.setInterval(() => { if (dirty) saveLocalBackup(); }, 30000);

    root.dataset.activeRegion = activeRegion;
    renderStudioTileSourceSelect();
    renderStudioTileList();
    syncStudioMenuRowState();
    ensureState();
    fillShellFields();
    render();
    goStep(1);
    root.dataset.composerReady = '1';
})();
