/*
 * Enix Platform Editor Post UX surgical asset hotfix
 * Версия: 2.1.4-editor-post-ux-surgical-no-migration
 * Назначение: исправляет чрезмерное сворачивание формы, скрывает taxonomy-поля
 * при типе "Статическая страница" и убирает дубль кнопки предпросмотра.
 */
(function () {
    'use strict';

    var VERSION = '2.1.4-editor-post-ux-surgical-no-migration';
    var MARK = 'enix-editor-post-ux-surgical-ready';
    if (document.documentElement.classList.contains(MARK)) {
        return;
    }
    document.documentElement.classList.add(MARK);

    var state = {
        image: null,
        toolbar: null,
        noticeTimer: null,
        lastBoot: 0
    };

    window.EnixEditorPostUx = window.EnixEditorPostUx || {};
    window.EnixEditorPostUx.version = VERSION;
    window.EnixEditorPostUx.loadedAt = new Date().toISOString();
    window.EnixEditorPostUx.seoAutoWrapDisabled = true;

    function toText(value) {
        return String(value || '').replace(/\s+/g, ' ').trim();
    }

    function lower(value) {
        return toText(value).toLowerCase();
    }

    function cssEscape(value) {
        if (window.CSS && CSS.escape) {
            return CSS.escape(value);
        }
        return String(value).replace(/["\\]/g, '\\$&');
    }

    function matchesAny(el, selectors) {
        if (!el || el.nodeType !== 1) {
            return false;
        }
        for (var i = 0; i < selectors.length; i += 1) {
            try {
                if (el.matches(selectors[i])) {
                    return true;
                }
            } catch (e) {}
        }
        return false;
    }

    function closestAny(el, selectors) {
        while (el && el !== document.documentElement) {
            if (matchesAny(el, selectors)) {
                return el;
            }
            el = el.parentElement;
        }
        return null;
    }

    function controlCount(node) {
        if (!node || !node.querySelectorAll) {
            return 0;
        }
        return node.querySelectorAll('input,select,textarea,button,[contenteditable="true"]').length;
    }

    function fieldName(field) {
        return lower([
            field.getAttribute('name'),
            field.getAttribute('id'),
            field.getAttribute('data-name'),
            field.getAttribute('data-field'),
            field.getAttribute('placeholder'),
            field.getAttribute('aria-label')
        ].filter(Boolean).join(' '));
    }

    function labelText(field) {
        var parts = [];
        var id = field.getAttribute('id');
        if (id) {
            try {
                document.querySelectorAll('label[for="' + cssEscape(id) + '"]').forEach(function (label) {
                    parts.push(label.textContent || '');
                });
            } catch (e) {}
        }
        var label = closestAny(field, ['label']);
        if (label) {
            parts.push(label.textContent || '');
        }
        var wrap = closestAny(field, ['.form-group', '.mb-3', '.form-row', '.field', '.admin-field', '.enix-field', '.setting-row', '.control-group', '.input-row', 'tr', 'li', '.card-body']);
        if (wrap) {
            wrap.querySelectorAll('label, .form-label, .control-label, .field-label, .admin-label, th, legend, .title, .card-title, .card-header').forEach(function (node) {
                parts.push(node.textContent || '');
            });
        }
        return lower(parts.join(' '));
    }

    function selectedText(select) {
        if (!select || !select.options || select.selectedIndex < 0) {
            return '';
        }
        return lower(select.options[select.selectedIndex].text || '');
    }

    function isAdminFormPage() {
        var href = lower(location.href);
        if (href.indexOf('/admin') !== -1 && document.querySelector('form')) {
            return true;
        }
        return !!document.querySelector('textarea[name="content"], textarea[name="full_content"], textarea[name="body"], textarea[name="text"], [contenteditable="true"]');
    }

    function isStaticPageSelected() {
        var found = false;
        document.querySelectorAll('select,input[type="hidden"],input[type="radio"]:checked').forEach(function (field) {
            if (found) {
                return;
            }
            var sig = fieldName(field) + ' ' + labelText(field) + ' ' + lower(field.value || field.getAttribute('value'));
            if (field.tagName && field.tagName.toLowerCase() === 'select') {
                sig += ' ' + selectedText(field);
            }
            var looksLikeTypeSelector = /(тип\s+материала|material\s*type|content\s*type|post\s*type|page\s*type|\btype\b|entity|kind)/.test(sig);
            var staticValue = /(статическ[^\s]*\s+страниц|\bpage\b|static_page|static-page|\bstatic\b|страница)/.test(sig);
            var newsValue = /(новост|публикац|post|article|запис)/.test(lower(field.value || '') + ' ' + selectedText(field));
            if (looksLikeTypeSelector && staticValue && !newsValue) {
                found = true;
            }
        });
        return found;
    }

    function fieldLooksTaxonomy(field) {
        var sig = fieldName(field) + ' ' + labelText(field);
        if (!sig) {
            return false;
        }
        if (/тип\s+материала|material\s*type|content\s*type/.test(sig)) {
            return false;
        }
        return /(category|categories|category_id|category_ids|rubric|rubrics|taxonomy|taxonomies|tag_ids|tags\[|\btags\b|\btag\b|рубрика|рубрики|категори|раздел|теги|метки)/.test(sig);
    }

    function blockHasMainEditorControls(node) {
        if (!node || !node.querySelectorAll) {
            return false;
        }
        if (node.querySelector('[contenteditable="true"], .enix-editor, .EnixEditor, .editor, .wysiwyg, .tox-tinymce')) {
            return true;
        }
        var bad = false;
        node.querySelectorAll('input,select,textarea').forEach(function (field) {
            var name = fieldName(field) + ' ' + labelText(field);
            if (/\b(content|full_content|body|text|short_content|excerpt|slug|status|published_at|created_at)\b|заголовок|дата\s+публикац|статус|анонс/.test(name)) {
                bad = true;
            }
        });
        return bad;
    }

    function getSmallFieldWrapper(field) {
        var selectors = ['label', '.form-group', '.mb-3', '.form-row', '.field', '.admin-field', '.enix-field', '.setting-row', '.control-group', '.input-row', 'tr', 'li'];
        var current = field;
        while (current && current !== document.body && current !== document.documentElement) {
            if (matchesAny(current, selectors) && controlCount(current) <= 3 && toText(current.textContent).length < 900) {
                return current;
            }
            current = current.parentElement;
        }
        return field.parentElement || field;
    }

    function taxonomyBlock(field) {
        var small = getSmallFieldWrapper(field);
        var current = small;
        var best = small;
        var depth = 0;
        while (current && current !== document.body && current !== document.documentElement && depth < 7) {
            var text = lower(current.textContent || '');
            var hasTaxonomyHeading = /(категори[^\n]*тег|категория\s+и\s+теги|рубрики?\s+и\s+метки|category[^\n]*tag|taxonomy)/.test(text)
                || matchesAny(current, ['.card', '.panel', '.box', '.section', 'fieldset']);
            if (hasTaxonomyHeading && !blockHasMainEditorControls(current) && controlCount(current) <= 8) {
                best = current;
            }
            current = current.parentElement;
            depth += 1;
        }
        return best;
    }

    function setTaxonomyHidden(hidden) {
        var affected = 0;
        document.querySelectorAll('.enix-editor-page-taxonomy-hidden, [data-enix-hidden-reason="static-page-has-no-taxonomy"]').forEach(function (node) {
            node.classList.remove('enix-editor-page-taxonomy-hidden', 'enix-editor-page-category-hidden');
            node.removeAttribute('aria-hidden');
            node.removeAttribute('data-enix-hidden-reason');
        });
        document.querySelectorAll('[data-enix-page-taxonomy-disabled="1"]').forEach(function (field) {
            if (field.getAttribute('data-enix-original-disabled') !== '1') {
                field.disabled = false;
            }
            field.removeAttribute('data-enix-page-taxonomy-disabled');
            field.removeAttribute('data-enix-original-disabled');
        });
        if (!hidden) {
            window.EnixEditorPostUx.staticPageTaxonomyHidden = 0;
            return;
        }
        document.querySelectorAll('input,select,textarea').forEach(function (field) {
            if (!fieldLooksTaxonomy(field)) {
                return;
            }
            if (field.disabled) {
                field.setAttribute('data-enix-original-disabled', '1');
            }
            field.disabled = true;
            field.setAttribute('data-enix-page-taxonomy-disabled', '1');
            var block = taxonomyBlock(field);
            if (block) {
                block.classList.add('enix-editor-page-taxonomy-hidden', 'enix-editor-page-category-hidden');
                block.setAttribute('aria-hidden', 'true');
                block.setAttribute('data-enix-hidden-reason', 'static-page-has-no-taxonomy');
                affected += 1;
            }
        });
        window.EnixEditorPostUx.staticPageTaxonomyHidden = affected;
    }

    function containsEditorOrMainForm(details) {
        if (!details || !details.querySelectorAll) {
            return false;
        }
        if (details.querySelector('[contenteditable="true"], .enix-editor, .EnixEditor, .editor, .wysiwyg, .tox-tinymce')) {
            return true;
        }
        if (controlCount(details) > 8) {
            return true;
        }
        var bad = false;
        details.querySelectorAll('input,select,textarea,button').forEach(function (field) {
            var sig = fieldName(field) + ' ' + labelText(field) + ' ' + lower(field.textContent);
            if (/заголовок|тип\s+материала|статус|дата\s+публикац|категори|теги|создать\s+публикац|предпросмотр|\btitle\b|\bslug\b|\bstatus\b|category|tags/.test(sig) && !/(seo|meta|canonical|robots|keywords|ключев)/.test(sig)) {
                bad = true;
            }
        });
        return bad;
    }

    function unwrapDetails(details) {
        var parent = details.parentNode;
        if (!parent) {
            return;
        }
        var body = details.querySelector('.enix-editor-seo-details__body');
        if (body) {
            while (body.firstChild) {
                parent.insertBefore(body.firstChild, details);
            }
        }
        details.parentNode.removeChild(details);
    }

    function repairBadSeoDetails() {
        // В 2.1.3 форма могла ошибочно попасть внутрь закрытого SEO-details.
        // Этот hotfix не создаёт новый SEO-wrapper, а только чинит/убирает опасные старые.
        document.querySelectorAll('.enix-editor-seo-details').forEach(function (details) {
            if (containsEditorOrMainForm(details)) {
                unwrapDetails(details);
                return;
            }
            var body = details.querySelector('.enix-editor-seo-details__body');
            if (body && !toText(body.textContent) && !body.querySelector('input,select,textarea')) {
                details.parentNode.removeChild(details);
            }
        });
    }

    function previewButtonText(el) {
        return lower(el && (el.textContent || el.value || el.getAttribute('title') || el.getAttribute('aria-label')));
    }

    function isPreviewButton(el) {
        if (!el) {
            return false;
        }
        var text = previewButtonText(el);
        return /^(предпросмотр|preview)$/.test(text) || /\bпредпросмотр\b|\bpreview\b/.test(text);
    }

    function visible(el) {
        if (!el || el.closest('.enix-editor-preview-duplicate-hidden')) {
            return false;
        }
        var style = window.getComputedStyle ? window.getComputedStyle(el) : null;
        return !style || (style.display !== 'none' && style.visibility !== 'hidden');
    }

    function hideDuplicatePreviewButtons() {
        document.querySelectorAll('.enix-editor-preview-duplicate-hidden').forEach(function (el) {
            el.classList.remove('enix-editor-preview-duplicate-hidden');
            el.removeAttribute('aria-hidden');
            el.removeAttribute('data-enix-hidden-reason');
        });
        var buttons = Array.prototype.slice.call(document.querySelectorAll('button,input[type="button"],input[type="submit"],a')).filter(function (el) {
            return isPreviewButton(el) && visible(el);
        });
        if (buttons.length < 2) {
            return;
        }
        // Нижняя кнопка обычно идёт последней в DOM. Её оставляем, верхнюю в шапке редактора убираем.
        buttons.slice(0, -1).forEach(function (button) {
            button.classList.add('enix-editor-preview-duplicate-hidden');
            button.setAttribute('aria-hidden', 'true');
            button.setAttribute('data-enix-hidden-reason', 'duplicate-preview-action');
        });
        window.EnixEditorPostUx.previewDuplicatesHidden = buttons.length - 1;
    }

    function notice(message) {
        var node = document.querySelector('.enix-editor-ux-notice');
        if (!node) {
            node = document.createElement('div');
            node.className = 'enix-editor-ux-notice';
            node.setAttribute('role', 'status');
            document.body.appendChild(node);
        }
        node.textContent = message;
        node.classList.add('is-visible');
        clearTimeout(state.noticeTimer);
        state.noticeTimer = setTimeout(function () {
            node.classList.remove('is-visible');
        }, 3200);
    }

    function fallbackCopy(text) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', 'readonly');
        ta.style.position = 'fixed';
        ta.style.left = '-9999px';
        document.body.appendChild(ta);
        ta.select();
        try {
            document.execCommand('copy');
            notice('Токен скопирован. Автор сам вставляет его в нужное место текста.');
        } catch (e) {
            notice('Не удалось скопировать токен автоматически. Скопируйте его вручную.');
        }
        document.body.removeChild(ta);
    }

    function copyText(text) {
        if (!text) {
            return;
        }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(function () {
                notice('Токен скопирован. Автор сам вставляет его в нужное место текста.');
            }).catch(function () {
                fallbackCopy(text);
            });
        } else {
            fallbackCopy(text);
        }
    }

    function enhanceTokenCopy() {
        var tokenPattern = /(?:\[image:(?:id:)?[a-z0-9_\-:.]+\]|\{\{image:[a-z0-9_\-:.]+\}\})/i;
        document.querySelectorAll('code, pre, input[type="text"], textarea, .image-token, .editor-token, [data-editor-token], [data-image-token]').forEach(function (node) {
            if (node.classList && node.classList.contains('enix-token-copy-ready')) {
                return;
            }
            var text = node.value || node.getAttribute('data-editor-token') || node.getAttribute('data-image-token') || node.textContent || '';
            var match = String(text).match(tokenPattern);
            if (!match) {
                return;
            }
            node.classList.add('enix-token-copy-ready');
            node.title = 'Нажмите, чтобы скопировать токен изображения';
            node.addEventListener('click', function () {
                copyText(match[0]);
            });
        });
    }

    function createToolbar() {
        if (state.toolbar) {
            return state.toolbar;
        }
        var bar = document.createElement('div');
        bar.className = 'enix-editor-image-toolbar';
        bar.setAttribute('role', 'toolbar');
        bar.setAttribute('aria-label', 'Действия с изображением');
        bar.innerHTML = '' +
            '<button type="button" data-action="left">Слева</button>' +
            '<button type="button" data-action="right">Справа</button>' +
            '<button type="button" data-action="center">Центр</button>' +
            '<button type="button" data-action="clear">Без обтекания</button>' +
            '<button type="button" data-action="meta">Alt/Title</button>' +
            '<button type="button" data-action="remove" class="danger">Удалить</button>';
        document.body.appendChild(bar);
        bar.addEventListener('click', function (event) {
            var button = event.target.closest('button[data-action]');
            if (!button || !state.image) {
                return;
            }
            event.preventDefault();
            applyImageAction(button.getAttribute('data-action'));
        });
        state.toolbar = bar;
        return bar;
    }

    function cleanImageClasses(img) {
        img.classList.remove('enix-img-left', 'enix-img-right', 'enix-img-center', 'alignleft', 'alignright', 'aligncenter', 'float-left', 'float-right', 'mx-auto');
        img.style.float = '';
        img.style.display = '';
        img.style.marginLeft = '';
        img.style.marginRight = '';
    }

    function syncEditorTextarea(anchor) {
        var root = closestAny(anchor, ['[contenteditable="true"]']);
        if (!root) {
            return;
        }
        var textarea = document.querySelector('textarea[name="content"], textarea[name="full_content"], textarea[name="body"], textarea[name="text"]');
        if (textarea && (textarea.offsetParent === null || textarea.hidden || textarea.style.display === 'none')) {
            textarea.value = root.innerHTML;
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
            textarea.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    function applyImageAction(action) {
        var img = state.image;
        if (!img) {
            return;
        }
        if (action === 'left') {
            cleanImageClasses(img);
            img.classList.add('enix-img-left');
        } else if (action === 'right') {
            cleanImageClasses(img);
            img.classList.add('enix-img-right');
        } else if (action === 'center') {
            cleanImageClasses(img);
            img.classList.add('enix-img-center');
        } else if (action === 'clear') {
            cleanImageClasses(img);
        } else if (action === 'meta') {
            var alt = window.prompt('Alt для изображения', img.getAttribute('alt') || '');
            if (alt !== null) {
                img.setAttribute('alt', alt.trim());
            }
            var title = window.prompt('Title для изображения', img.getAttribute('title') || '');
            if (title !== null) {
                if (title.trim()) {
                    img.setAttribute('title', title.trim());
                } else {
                    img.removeAttribute('title');
                }
            }
        } else if (action === 'remove') {
            if (img.parentNode) {
                img.parentNode.removeChild(img);
            }
            hideToolbar();
        }
        syncEditorTextarea(img);
    }

    function positionToolbar(img) {
        var bar = createToolbar();
        var rect = img.getBoundingClientRect();
        bar.style.left = Math.max(12, Math.round(rect.left + window.scrollX)) + 'px';
        bar.style.top = Math.max(12, Math.round(rect.top + window.scrollY - bar.offsetHeight - 10)) + 'px';
        bar.classList.add('is-visible');
    }

    function hideToolbar() {
        state.image = null;
        if (state.toolbar) {
            state.toolbar.classList.remove('is-visible');
        }
    }

    function enhanceImageToolbar() {
        if (document.documentElement.classList.contains('enix-editor-image-toolbar-bound')) {
            return;
        }
        document.documentElement.classList.add('enix-editor-image-toolbar-bound');
        document.addEventListener('click', function (event) {
            var img = event.target.closest && event.target.closest('[contenteditable="true"] img, .enix-editor img, .EnixEditor img, .editor img, .wysiwyg img, .tox-edit-area img');
            if (!img) {
                if (!event.target.closest || !event.target.closest('.enix-editor-image-toolbar')) {
                    hideToolbar();
                }
                return;
            }
            state.image = img;
            positionToolbar(img);
        });
        window.addEventListener('scroll', function () {
            if (state.image) {
                positionToolbar(state.image);
            }
        }, { passive: true });
        window.addEventListener('resize', function () {
            if (state.image) {
                positionToolbar(state.image);
            }
        });
    }

    function findEditorRoot(target) {
        return closestAny(target, ['[contenteditable="true"]', '.enix-editor', '.EnixEditor', '.editor', '.wysiwyg', '.editor-area', '[data-enix-editor]']);
    }

    function enhanceDragDrop() {
        if (document.documentElement.classList.contains('enix-editor-dnd-bound')) {
            return;
        }
        document.documentElement.classList.add('enix-editor-dnd-bound');
        document.addEventListener('dragover', function (event) {
            var root = findEditorRoot(event.target);
            if (!root) {
                return;
            }
            event.preventDefault();
            root.classList.add('enix-editor-drop-active');
        });
        document.addEventListener('dragleave', function (event) {
            var root = findEditorRoot(event.target);
            if (root) {
                root.classList.remove('enix-editor-drop-active');
            }
        });
        document.addEventListener('drop', function (event) {
            var root = findEditorRoot(event.target);
            if (!root || !event.dataTransfer || !event.dataTransfer.files || !event.dataTransfer.files.length) {
                return;
            }
            var files = Array.prototype.slice.call(event.dataTransfer.files).filter(function (file) {
                return /^image\//i.test(file.type || '');
            });
            if (!files.length) {
                return;
            }
            var fileInput = document.querySelector('input[type="file"][accept*="image"], input[type="file"][name*="image"], input[type="file"][name*="gallery"], input[type="file"][name*="upload"], input[type="file"][id*="image"], input[type="file"][id*="upload"]');
            if (!fileInput) {
                return;
            }
            event.preventDefault();
            root.classList.remove('enix-editor-drop-active');
            try {
                var dt = new DataTransfer();
                files.forEach(function (file) { dt.items.add(file); });
                fileInput.files = dt.files;
                fileInput.dispatchEvent(new Event('input', { bubbles: true }));
                fileInput.dispatchEvent(new Event('change', { bubbles: true }));
                notice('Изображение передано в загрузчик. После загрузки скопируйте токен и вставьте его куда нужно.');
            } catch (e) {
                notice('Браузер не разрешил передать файл в загрузчик. Используйте кнопку загрузки изображения.');
            }
        });
    }

    function bindTypeChanges() {
        if (document.documentElement.classList.contains('enix-editor-type-change-bound')) {
            return;
        }
        document.documentElement.classList.add('enix-editor-type-change-bound');
        document.addEventListener('change', function (event) {
            if (event.target && matchesAny(event.target, ['select', 'input[type="radio"]', 'input[type="hidden"]'])) {
                var rerender = function () { boot(true); };
                if (typeof queueMicrotask === 'function') {
                    queueMicrotask(rerender);
                } else {
                    Promise.resolve().then(rerender);
                }
            }
        });
    }

    function boot(force) {
        var now = Date.now();
        if (!force && now - state.lastBoot < 250) {
            return;
        }
        state.lastBoot = now;
        if (!isAdminFormPage()) {
            return;
        }
        repairBadSeoDetails();
        setTaxonomyHidden(isStaticPageSelected());
        hideDuplicatePreviewButtons();
        enhanceTokenCopy();
        enhanceImageToolbar();
        enhanceDragDrop();
        bindTypeChanges();
        window.EnixEditorPostUx.booted = true;
        window.EnixEditorPostUx.staticPageSelected = isStaticPageSelected();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { boot(true); }, { once: true });
    } else {
        boot(true);
    }

    window.addEventListener('enix:admin-content-updated', function () { boot(true); });
    window.addEventListener('enix:editor-ready', function () { boot(true); });

    try {
        console.info('Enix Platform Editor Post UX loaded:', VERSION);
    } catch (e) {}
}());
