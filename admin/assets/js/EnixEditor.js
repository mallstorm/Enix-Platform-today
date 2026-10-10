(function (global) {
    'use strict';

    var MODE_VISUAL = 'visual';
    var MODE_SOURCE = 'source';

    function toTextarea(target) {
        if (!target) {
            return null;
        }
        if (typeof target === 'string') {
            return document.getElementById(target);
        }
        if (target.tagName && target.tagName.toLowerCase() === 'textarea') {
            return target;
        }
        return null;
    }

    function escapeHtml(value) {
        return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function readSelection(textarea) {
        var start = textarea.selectionStart || 0;
        var end = textarea.selectionEnd || 0;
        var value = textarea.value || '';
        return {
            start: start,
            end: end,
            value: value,
            selected: value.slice(start, end)
        };
    }

    function wrapSourceSelection(textarea, prefix, suffix, placeholder) {
        var sel = readSelection(textarea);
        var chunk = prefix + (sel.selected || placeholder) + suffix;
        textarea.value = sel.value.slice(0, sel.start) + chunk + sel.value.slice(sel.end);
        var from = sel.start + prefix.length;
        var to = from + (sel.selected || placeholder).length;
        textarea.focus();
        textarea.setSelectionRange(from, to);
    }

    function replaceSourceSelection(textarea, text) {
        var sel = readSelection(textarea);
        textarea.value = sel.value.slice(0, sel.start) + text + sel.value.slice(sel.end);
        var pos = sel.start + text.length;
        textarea.focus();
        textarea.setSelectionRange(pos, pos);
    }

    function hasHtml(raw) {
        return /<[a-z][\s\S]*>/i.test(String(raw || ''));
    }

    function bbToHtml(input) {
        var html = String(input || '');
        html = html.replace(/\r\n?/g, '\n');
        html = escapeHtml(html);

        html = html.replace(/\[b\]([\s\S]*?)\[\/b\]/gi, '<strong>$1</strong>');
        html = html.replace(/\[i\]([\s\S]*?)\[\/i\]/gi, '<em>$1</em>');
        html = html.replace(/\[u\]([\s\S]*?)\[\/u\]/gi, '<u>$1</u>');
        html = html.replace(/\[s\]([\s\S]*?)\[\/s\]/gi, '<s>$1</s>');
        html = html.replace(/\[h2\]([\s\S]*?)\[\/h2\]/gi, '<h2>$1</h2>');
        html = html.replace(/\[h3\]([\s\S]*?)\[\/h3\]/gi, '<h3>$1</h3>');
        html = html.replace(/\[sub\]([\s\S]*?)\[\/sub\]/gi, '<sub>$1</sub>');
        html = html.replace(/\[sup\]([\s\S]*?)\[\/sup\]/gi, '<sup>$1</sup>');
        html = html.replace(/\[quote\]([\s\S]*?)\[\/quote\]/gi, '<blockquote>$1</blockquote>');
        html = html.replace(/\[code\]([\s\S]*?)\[\/code\]/gi, '<pre><code>$1</code></pre>');
        html = html.replace(/\[spoiler\]([\s\S]*?)\[\/spoiler\]/gi, '<details><summary>Спойлер</summary>$1</details>');
        html = html.replace(/\[color=([#a-z0-9_-]{3,20})\]([\s\S]*?)\[\/color\]/gi, '<span style="color:$1">$2</span>');
        html = html.replace(/\[url=([^\]\s]+)\]([\s\S]*?)\[\/url\]/gi, '<a href="$1">$2</a>');
        html = html.replace(/\[url\]([^\[]+)\[\/url\]/gi, '<a href="$1">$1</a>');
        html = html.replace(/\[img\]([^\[]+)\[\/img\]/gi, '<img src="$1" alt="">');
        html = html.replace(/\[hr\]/gi, '<hr>');
        html = html.replace(/\[center\]([\s\S]*?)\[\/center\]/gi, '<div style="text-align:center">$1</div>');
        html = html.replace(/\[left\]([\s\S]*?)\[\/left\]/gi, '<div style="text-align:left">$1</div>');
        html = html.replace(/\[right\]([\s\S]*?)\[\/right\]/gi, '<div style="text-align:right">$1</div>');

        html = html.replace(/\[list\]([\s\S]*?)\[\/list\]/gi, function (m, body) {
            var items = String(body).split(/\[\*\]/).map(function (x) {
                return x.trim();
            }).filter(Boolean);
            if (!items.length) {
                return '<ul><li>Пункт списка</li></ul>';
            }
            return '<ul>' + items.map(function (x) { return '<li>' + x + '</li>'; }).join('') + '</ul>';
        });

        html = html.replace(/\[list=1\]([\s\S]*?)\[\/list\]/gi, function (m, body) {
            var items = String(body).split(/\[\*\]/).map(function (x) {
                return x.trim();
            }).filter(Boolean);
            if (!items.length) {
                return '<ol><li>Пункт списка</li></ol>';
            }
            return '<ol>' + items.map(function (x) { return '<li>' + x + '</li>'; }).join('') + '</ol>';
        });

        html = html.replace(/\[table\]([\s\S]*?)\[\/table\]/gi, function (m, body) {
            var rows = String(body).match(/\[tr\]([\s\S]*?)\[\/tr\]/gi) || [];
            if (!rows.length) {
                return '<table><tr><td>Значение</td></tr></table>';
            }
            var htmlRows = rows.map(function (rowRaw) {
                var rowBody = rowRaw.replace(/\[\/?tr\]/gi, '');
                var heads = rowBody.match(/\[th\]([\s\S]*?)\[\/th\]/gi) || [];
                var cols = rowBody.match(/\[td\]([\s\S]*?)\[\/td\]/gi) || [];
                if (heads.length) {
                    return '<tr>' + heads.map(function (cell) {
                        return '<th>' + cell.replace(/\[\/?th\]/gi, '') + '</th>';
                    }).join('') + '</tr>';
                }
                if (cols.length) {
                    return '<tr>' + cols.map(function (cell) {
                        return '<td>' + cell.replace(/\[\/?td\]/gi, '') + '</td>';
                    }).join('') + '</tr>';
                }
                return '<tr><td>' + rowBody + '</td></tr>';
            });
            return '<table>' + htmlRows.join('') + '</table>';
        });

        html = html.replace(/\n{2,}/g, '</p><p>');
        html = '<p>' + html.replace(/\n/g, '<br>') + '</p>';
        html = html.replace(/<p>\s*<\/p>/g, '');
        return html;
    }

    function htmlToBb(input) {
        var raw = String(input || '');
        var bb = raw;
        bb = bb.replace(/\r\n?/g, '\n');
        bb = bb.replace(/<br\s*\/?>/gi, '\n');
        bb = bb.replace(/<(strong|b)>([\s\S]*?)<\/(strong|b)>/gi, '[b]$2[/b]');
        bb = bb.replace(/<(em|i)>([\s\S]*?)<\/(em|i)>/gi, '[i]$2[/i]');
        bb = bb.replace(/<u>([\s\S]*?)<\/u>/gi, '[u]$1[/u]');
        bb = bb.replace(/<(s|strike)>([\s\S]*?)<\/(s|strike)>/gi, '[s]$2[/s]');
        bb = bb.replace(/<h2>([\s\S]*?)<\/h2>/gi, '[h2]$1[/h2]');
        bb = bb.replace(/<h3>([\s\S]*?)<\/h3>/gi, '[h3]$1[/h3]');
        bb = bb.replace(/<sub>([\s\S]*?)<\/sub>/gi, '[sub]$1[/sub]');
        bb = bb.replace(/<sup>([\s\S]*?)<\/sup>/gi, '[sup]$1[/sup]');
        bb = bb.replace(/<blockquote>([\s\S]*?)<\/blockquote>/gi, '[quote]$1[/quote]');
        bb = bb.replace(/<pre><code>([\s\S]*?)<\/code><\/pre>/gi, '[code]$1[/code]');
        bb = bb.replace(/<details><summary>[\s\S]*?<\/summary>([\s\S]*?)<\/details>/gi, '[spoiler]$1[/spoiler]');
        bb = bb.replace(/<a[^>]*href=['"]([^'"]+)['"][^>]*>([\s\S]*?)<\/a>/gi, '[url=$1]$2[/url]');
        bb = bb.replace(/<img[^>]*src=['"]([^'"]+)['"][^>]*>/gi, '[img]$1[/img]');
        bb = bb.replace(/<hr\s*\/?>/gi, '[hr]');
        bb = bb.replace(/<ul>([\s\S]*?)<\/ul>/gi, function (m, body) {
            var items = body.match(/<li>([\s\S]*?)<\/li>/gi) || [];
            if (!items.length) {
                return '[list]\n[*]Пункт списка\n[/list]';
            }
            return '[list]\n' + items.map(function (it) {
                return '[*]' + it.replace(/<\/?li>/gi, '').trim();
            }).join('\n') + '\n[/list]';
        });
        bb = bb.replace(/<ol>([\s\S]*?)<\/ol>/gi, function (m, body) {
            var items = body.match(/<li>([\s\S]*?)<\/li>/gi) || [];
            if (!items.length) {
                return '[list=1]\n[*]Пункт списка\n[/list]';
            }
            return '[list=1]\n' + items.map(function (it) {
                return '[*]' + it.replace(/<\/?li>/gi, '').trim();
            }).join('\n') + '\n[/list]';
        });

        bb = bb.replace(/<table>([\s\S]*?)<\/table>/gi, function (m, body) {
            var rows = body.match(/<tr>([\s\S]*?)<\/tr>/gi) || [];
            if (!rows.length) {
                return '[table]\n[tr][td]Значение[/td][/tr]\n[/table]';
            }
            var bbRows = rows.map(function (row) {
                var cells = row.match(/<(th|td)>([\s\S]*?)<\/(th|td)>/gi) || [];
                if (!cells.length) {
                    return '[tr][td]' + row.replace(/<\/?tr>/gi, '').trim() + '[/td][/tr]';
                }
                var rowCells = cells.map(function (cell) {
                    if (/^<th>/i.test(cell)) {
                        return '[th]' + cell.replace(/<\/?th>/gi, '') + '[/th]';
                    }
                    return '[td]' + cell.replace(/<\/?td>/gi, '') + '[/td]';
                });
                return '[tr]' + rowCells.join('') + '[/tr]';
            });
            return '[table]\n' + bbRows.join('\n') + '\n[/table]';
        });

        bb = bb.replace(/<\/?p>/gi, '\n');
        bb = bb.replace(/<\/?[^>]+>/g, '');
        bb = bb
            .replace(/&nbsp;/g, ' ')
            .replace(/&lt;/g, '<')
            .replace(/&gt;/g, '>')
            .replace(/&amp;/g, '&')
            .replace(/\n{3,}/g, '\n\n')
            .trim();
        return bb;
    }

    function sourceToHtml(raw) {
        var source = String(raw || '');
        if (hasHtml(source)) {
            return source;
        }
        return bbToHtml(source);
    }

    function ensureExecContext(editable) {
        editable.focus();
    }

    function applyExec(editable, command, value) {
        ensureExecContext(editable);
        try {
            document.execCommand(command, false, value || null);
        } catch (e) {
            return false;
        }
        return true;
    }

    function insertHtmlAtCursor(editable, html) {
        applyExec(editable, 'insertHTML', html);
    }

    function createActionMap() {
        return {
            bold: {
                title: 'Жирный',
                visual: function (ctx) { applyExec(ctx.visual, 'bold'); },
                source: function (ctx) { wrapSourceSelection(ctx.source, '[b]', '[/b]', 'текст'); }
            },
            italic: {
                title: 'Курсив',
                visual: function (ctx) { applyExec(ctx.visual, 'italic'); },
                source: function (ctx) { wrapSourceSelection(ctx.source, '[i]', '[/i]', 'текст'); }
            },
            underline: {
                title: 'Подчерк',
                visual: function (ctx) { applyExec(ctx.visual, 'underline'); },
                source: function (ctx) { wrapSourceSelection(ctx.source, '[u]', '[/u]', 'текст'); }
            },
            strike: {
                title: 'Зачерк',
                visual: function (ctx) { applyExec(ctx.visual, 'strikeThrough'); },
                source: function (ctx) { wrapSourceSelection(ctx.source, '[s]', '[/s]', 'текст'); }
            },
            h2: {
                title: 'Заг. H2',
                visual: function (ctx) { applyExec(ctx.visual, 'formatBlock', '<h2>'); },
                source: function (ctx) { wrapSourceSelection(ctx.source, '[h2]', '[/h2]', 'Заголовок'); }
            },
            h3: {
                title: 'Заг. H3',
                visual: function (ctx) { applyExec(ctx.visual, 'formatBlock', '<h3>'); },
                source: function (ctx) { wrapSourceSelection(ctx.source, '[h3]', '[/h3]', 'Подзаголовок'); }
            },
            paragraph: {
                title: 'Абзац',
                visual: function (ctx) { applyExec(ctx.visual, 'formatBlock', '<p>'); },
                source: function (ctx) { wrapSourceSelection(ctx.source, '', '', 'Абзац'); }
            },
            quote: {
                title: 'Цитата',
                visual: function (ctx) { applyExec(ctx.visual, 'formatBlock', '<blockquote>'); },
                source: function (ctx) { wrapSourceSelection(ctx.source, '[quote]', '[/quote]', 'Текст цитаты'); }
            },
            code: {
                title: 'Код',
                visual: function (ctx) { insertHtmlAtCursor(ctx.visual, '<pre><code>code</code></pre>'); },
                source: function (ctx) { wrapSourceSelection(ctx.source, '[code]', '[/code]', 'code'); }
            },
            pre: {
                title: 'Блок кода',
                visual: function (ctx) { applyExec(ctx.visual, 'formatBlock', '<pre>'); },
                source: function (ctx) { wrapSourceSelection(ctx.source, '[code]', '[/code]', 'preformatted'); }
            },
            ul: {
                title: 'Список',
                visual: function (ctx) { applyExec(ctx.visual, 'insertUnorderedList'); },
                source: function (ctx) { replaceSourceSelection(ctx.source, '[list]\n[*]Пункт 1\n[*]Пункт 2\n[/list]'); }
            },
            ol: {
                title: 'Нумер.',
                visual: function (ctx) { applyExec(ctx.visual, 'insertOrderedList'); },
                source: function (ctx) { replaceSourceSelection(ctx.source, '[list=1]\n[*]Пункт 1\n[*]Пункт 2\n[/list]'); }
            },
            link: {
                title: 'Ссылка',
                visual: function (ctx) {
                    var href = global.prompt('Введите URL:', 'https://');
                    if (!href) { return; }
                    applyExec(ctx.visual, 'createLink', href);
                },
                source: function (ctx) {
                    var href = global.prompt('Введите URL:', 'https://');
                    if (!href) { return; }
                    var sel = readSelection(ctx.source);
                    var text = sel.selected || 'Ссылка';
                    replaceSourceSelection(ctx.source, '[url=' + href + ']' + text + '[/url]');
                }
            },
            unlink: {
                title: 'Убр. ссылку',
                visual: function (ctx) { applyExec(ctx.visual, 'unlink'); },
                source: function (ctx) {
                    var sel = readSelection(ctx.source);
                    replaceSourceSelection(
                        ctx.source,
                        sel.selected.replace(/\[url=[^\]]+\]([\s\S]*?)\[\/url\]/gi, '$1').replace(/\[url\]([\s\S]*?)\[\/url\]/gi, '$1')
                    );
                }
            },
            image: {
                title: 'Картинка',
                visual: function (ctx) {
                    var src = global.prompt('Введите URL изображения:', 'https://');
                    if (!src) { return; }
                    insertHtmlAtCursor(ctx.visual, '<img src="' + src + '" alt="">');
                },
                source: function (ctx) {
                    var src = global.prompt('Введите URL изображения:', 'https://');
                    if (!src) { return; }
                    replaceSourceSelection(ctx.source, '[img]' + src + '[/img]');
                }
            },
            hr: {
                title: 'Линия',
                visual: function (ctx) { insertHtmlAtCursor(ctx.visual, '<hr>'); },
                source: function (ctx) { replaceSourceSelection(ctx.source, '[hr]'); }
            },
            left: {
                title: 'Влево',
                visual: function (ctx) { applyExec(ctx.visual, 'justifyLeft'); },
                source: function (ctx) { wrapSourceSelection(ctx.source, '[left]', '[/left]', 'текст'); }
            },
            center: {
                title: 'Центр',
                visual: function (ctx) { applyExec(ctx.visual, 'justifyCenter'); },
                source: function (ctx) { wrapSourceSelection(ctx.source, '[center]', '[/center]', 'текст'); }
            },
            right: {
                title: 'Вправо',
                visual: function (ctx) { applyExec(ctx.visual, 'justifyRight'); },
                source: function (ctx) { wrapSourceSelection(ctx.source, '[right]', '[/right]', 'текст'); }
            },
            sub: {
                title: 'Нижний',
                visual: function (ctx) { applyExec(ctx.visual, 'subscript'); },
                source: function (ctx) { wrapSourceSelection(ctx.source, '[sub]', '[/sub]', '2'); }
            },
            sup: {
                title: 'Верхний',
                visual: function (ctx) { applyExec(ctx.visual, 'superscript'); },
                source: function (ctx) { wrapSourceSelection(ctx.source, '[sup]', '[/sup]', '2'); }
            },
            spoiler: {
                title: 'Спойлер',
                visual: function (ctx) { insertHtmlAtCursor(ctx.visual, '<details><summary>Спойлер</summary>Скрытый текст</details>'); },
                source: function (ctx) { wrapSourceSelection(ctx.source, '[spoiler]', '[/spoiler]', 'Скрытый текст'); }
            },
            color: {
                title: 'Цвет',
                visual: function (ctx) {
                    var color = global.prompt('Цвет текста (#hex или css):', '#d946ef');
                    if (!color) { return; }
                    applyExec(ctx.visual, 'foreColor', color);
                },
                source: function (ctx) {
                    var color = global.prompt('Цвет текста (#hex или css):', '#d946ef');
                    if (!color) { return; }
                    wrapSourceSelection(ctx.source, '[color=' + color + ']', '[/color]', 'текст');
                }
            },
            table: {
                title: 'Таблица',
                visual: function (ctx) {
                    insertHtmlAtCursor(ctx.visual, '<table><tr><th>Колонка 1</th><th>Колонка 2</th></tr><tr><td>Значение 1</td><td>Значение 2</td></tr></table>');
                },
                source: function (ctx) {
                    replaceSourceSelection(ctx.source, '[table]\n[tr][th]Колонка 1[/th][th]Колонка 2[/th][/tr]\n[tr][td]Значение 1[/td][td]Значение 2[/td][/tr]\n[/table]');
                }
            }
        };
    }

    function attach(options) {
        var opts = options || {};
        var target = toTextarea(opts.target);
        if (!target) {
            return null;
        }

        var parent = target.parentNode;
        if (!parent) {
            return null;
        }

        var ownerId = target.id || ('editor_' + Date.now());
        if (!target.id) {
            target.id = ownerId;
        }

        var existing = parent.querySelector('.enix-editor-shell[data-owner="' + ownerId + '"]');
        if (existing) {
            return {
                destroy: function () {
                    if (existing && existing.parentNode) {
                        existing.parentNode.removeChild(existing);
                    }
                    target.style.display = '';
                }
            };
        }

        var shell = document.createElement('div');
        shell.className = 'enix-editor-shell';
        shell.setAttribute('data-owner', ownerId);

        var toolbar = document.createElement('div');
        toolbar.className = 'enix-editor-toolbar';

        var modeSwitch = document.createElement('div');
        modeSwitch.className = 'enix-editor-mode-switch';

        var btnVisualMode = document.createElement('button');
        btnVisualMode.type = 'button';
        btnVisualMode.className = 'enix-ed-mode-btn';
        btnVisualMode.textContent = 'Визуальный';

        var btnSourceMode = document.createElement('button');
        btnSourceMode.type = 'button';
        btnSourceMode.className = 'enix-ed-mode-btn';
        btnSourceMode.textContent = 'HTML / BBCode';

        modeSwitch.appendChild(btnVisualMode);
        modeSwitch.appendChild(btnSourceMode);

        var visual = document.createElement('div');
        visual.className = 'enix-editor-visual';
        visual.setAttribute('contenteditable', 'true');
        visual.innerHTML = target.value || '';

        var source = document.createElement('textarea');
        source.className = 'enix-editor-source form-control';
        source.rows = 16;
        source.value = htmlToBb(target.value || '');

        shell.appendChild(toolbar);
        shell.appendChild(modeSwitch);
        shell.appendChild(visual);
        shell.appendChild(source);

        parent.insertBefore(shell, target);
        target.style.display = 'none';

        var actionsMap = createActionMap();
        var mode = (opts.defaultMode === MODE_SOURCE) ? MODE_SOURCE : MODE_VISUAL;

        function dispatchChange() {
            target.dispatchEvent(new Event('input', { bubbles: true }));
            if (typeof opts.onChange === 'function') {
                opts.onChange(target.value, mode);
            }
        }

        function syncFromVisual() {
            target.value = visual.innerHTML;
            dispatchChange();
        }

        function syncFromSource() {
            target.value = sourceToHtml(source.value);
            dispatchChange();
        }

        function syncSourceFromCanonical() {
            source.value = htmlToBb(target.value || '');
        }

        function syncVisualFromCanonical() {
            visual.innerHTML = target.value || '';
        }

        function setMode(newMode) {
            if (newMode === mode) {
                return;
            }

            if (newMode === MODE_SOURCE) {
                syncFromVisual();
                syncSourceFromCanonical();
            } else {
                syncFromSource();
                syncVisualFromCanonical();
            }

            mode = newMode;
            renderMode();
        }

        function renderMode() {
            var visualOn = mode === MODE_VISUAL;
            visual.style.display = visualOn ? 'block' : 'none';
            source.style.display = visualOn ? 'none' : 'block';
            btnVisualMode.classList.toggle('is-active', visualOn);
            btnSourceMode.classList.toggle('is-active', !visualOn);
        }

        function runAction(action) {
            var def = actionsMap[action];
            if (!def) {
                return;
            }
            var ctx = { visual: visual, source: source, target: target };
            if (mode === MODE_VISUAL && typeof def.visual === 'function') {
                def.visual(ctx);
                syncFromVisual();
            } else if (mode === MODE_SOURCE && typeof def.source === 'function') {
                def.source(ctx);
                syncFromSource();
            }
        }

        var actionOrder = Array.isArray(opts.buttons) && opts.buttons.length
            ? opts.buttons
            : [
                'bold', 'italic', 'underline', 'strike',
                'h2', 'h3', 'paragraph',
                'quote', 'code', 'pre',
                'ul', 'ol',
                'link', 'unlink', 'image', 'hr',
                'left', 'center', 'right',
                'sub', 'sup',
                'spoiler', 'color', 'table'
            ];

        actionOrder.forEach(function (action) {
            var def = actionsMap[action];
            if (!def) {
                return;
            }

            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'enix-ed-btn';
            btn.textContent = def.title;
            btn.setAttribute('data-action', action);
            btn.addEventListener('click', function () {
                runAction(action);
            });
            toolbar.appendChild(btn);
        });

        btnVisualMode.addEventListener('click', function () {
            setMode(MODE_VISUAL);
        });
        btnSourceMode.addEventListener('click', function () {
            setMode(MODE_SOURCE);
        });

        visual.addEventListener('input', function () {
            if (mode !== MODE_VISUAL) {
                return;
            }
            syncFromVisual();
        });

        source.addEventListener('input', function () {
            if (mode !== MODE_SOURCE) {
                return;
            }
            syncFromSource();
        });

        if (target.form) {
            target.form.addEventListener('submit', function () {
                if (mode === MODE_SOURCE) {
                    syncFromSource();
                } else {
                    syncFromVisual();
                }
            });
        }

        renderMode();
        if (mode === MODE_VISUAL) {
            syncFromVisual();
        } else {
            syncFromSource();
        }

        return {
            destroy: function () {
                target.style.display = '';
                if (shell.parentNode) {
                    shell.parentNode.removeChild(shell);
                }
            },
            setMode: setMode,
            getMode: function () { return mode; },
            sync: function () {
                if (mode === MODE_SOURCE) {
                    syncFromSource();
                } else {
                    syncFromVisual();
                }
            }
        };
    }

    global.EnixEditor = {
        attach: attach
    };
})(window);
