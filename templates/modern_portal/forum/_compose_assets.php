<?php
if (!function_exists('forum_compose_editor_assets')) {
    function forum_compose_editor_assets(): void
    {
        static $printed = false;
        if ($printed) {
            return;
        }
        $printed = true;
?>
<script>
(function(){
    function getTextarea(target) {
        return document.getElementById(target || 'forum-post-content') || document.querySelector('.forum-rich-textarea');
    }

    function wrapSelection(textarea, before, after, fallback) {
        if (!textarea) return;
        const start = textarea.selectionStart || 0;
        const end = textarea.selectionEnd || 0;
        const selected = textarea.value.substring(start, end);
        const value = selected || fallback || 'текст';
        textarea.value = textarea.value.substring(0, start) + before + value + after + textarea.value.substring(end);
        textarea.focus();
        const cursorStart = start + before.length;
        textarea.setSelectionRange(cursorStart, cursorStart + value.length);
        textarea.dispatchEvent(new Event('input', {bubbles:true}));
    }

    function insertAtCursor(textarea, value, cursorShift) {
        if (!textarea) return;
        const start = textarea.selectionStart || 0;
        const end = textarea.selectionEnd || 0;
        textarea.value = textarea.value.substring(0, start) + value + textarea.value.substring(end);
        textarea.focus();
        const cursor = start + (cursorShift || value.length);
        textarea.setSelectionRange(cursor, cursor);
        textarea.dispatchEvent(new Event('input', {bubbles:true}));
    }

    function bbcodeToHtml(raw) {
        let html = String(raw || '');
        html = html.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
        html = html.replace(/\[b\]([\s\S]*?)\[\/b\]/gi,'<strong>$1</strong>');
        html = html.replace(/\[i\]([\s\S]*?)\[\/i\]/gi,'<em>$1</em>');
        html = html.replace(/\[u\]([\s\S]*?)\[\/u\]/gi,'<u>$1</u>');
        html = html.replace(/\[s\]([\s\S]*?)\[\/s\]/gi,'<s>$1</s>');
        html = html.replace(/\[quote\]([\s\S]*?)\[\/quote\]/gi,'<blockquote>$1</blockquote>');
        html = html.replace(/\[code\]([\s\S]*?)\[\/code\]/gi,'<pre><code>$1</code></pre>');
        html = html.replace(/\[url=(https?:\/\/[^\]\s]+)\]([\s\S]*?)\[\/url\]/gi,'<a href="$1" target="_blank" rel="nofollow noopener">$2</a>');
        html = html.replace(/\[url\](https?:\/\/[^\]\s]+)\[\/url\]/gi,'<a href="$1" target="_blank" rel="nofollow noopener">$1</a>');
        html = html.replace(/\[img\](https?:\/\/[^\]\s]+)\[\/img\]/gi,'<img src="$1" alt="">');
        html = html.replace(/\n/g,'<br>');
        return html || '<span class="forum-editor-muted">Предпросмотр появится после ввода текста.</span>';
    }

    document.addEventListener('click', function(event){
        const button = event.target.closest('[data-editor-command]');
        if (!button) return;
        event.preventDefault();
        const textarea = getTextarea(button.getAttribute('data-target'));
        const command = button.getAttribute('data-editor-command');

        if (command === 'b') wrapSelection(textarea, '[b]', '[/b]', 'жирный текст');
        if (command === 'i') wrapSelection(textarea, '[i]', '[/i]', 'курсив');
        if (command === 'u') wrapSelection(textarea, '[u]', '[/u]', 'подчеркнутый текст');
        if (command === 's') wrapSelection(textarea, '[s]', '[/s]', 'зачеркнутый текст');
        if (command === 'quote') wrapSelection(textarea, '[quote]', '[/quote]', 'Текст цитаты');
        if (command === 'code') wrapSelection(textarea, '[code]\n', '\n[/code]', 'code');
        if (command === 'url') wrapSelection(textarea, '[url=https://example.com]', '[/url]', 'ссылка');
        if (command === 'img') insertAtCursor(textarea, '[img]https://example.com/image.jpg[/img]', 5);
        if (command === 'list') insertAtCursor(textarea, '[list]\n[*] Первый пункт\n[*] Второй пункт\n[/list]', 9);
        if (command === 'line') insertAtCursor(textarea, '\n[hr]\n');
    });

    document.addEventListener('click', function(event){
        const tab = event.target.closest('[data-editor-tab]');
        if (!tab) return;
        event.preventDefault();
        const root = tab.closest('.forum-editor-shell');
        if (!root) return;
        const mode = tab.getAttribute('data-editor-tab');
        root.querySelectorAll('[data-editor-tab]').forEach(el => el.classList.toggle('is-active', el === tab));
        root.querySelectorAll('[data-editor-panel]').forEach(el => el.classList.toggle('is-active', el.getAttribute('data-editor-panel') === mode));
        if (mode === 'preview') {
            const textarea = root.querySelector('.forum-rich-textarea');
            const preview = root.querySelector('.forum-editor-preview');
            if (preview && textarea) preview.innerHTML = bbcodeToHtml(textarea.value);
        }
    });

    document.addEventListener('input', function(event){
        const textarea = event.target.closest('.forum-rich-textarea');
        if (!textarea) return;
        const root = textarea.closest('.forum-editor-shell');
        if (!root) return;
        const counter = root.querySelector('.forum-editor-counter');
        if (counter) counter.textContent = textarea.value.length + ' символов';
        const preview = root.querySelector('.forum-editor-preview');
        const previewPanel = root.querySelector('[data-editor-panel="preview"]');
        if (preview && previewPanel && previewPanel.classList.contains('is-active')) {
            preview.innerHTML = bbcodeToHtml(textarea.value);
        }
    });

    document.querySelectorAll('.forum-rich-textarea').forEach(function(textarea){
        textarea.dispatchEvent(new Event('input', {bubbles:true}));
    });
})();
</script>
<style>
.forum-compose-page {
    display:grid;
    gap:12px;
    color:#222;
}
.forum-compose-head {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:14px;
    padding:16px;
    border:1px solid #d3d8da;
    border-radius:4px;
    background:linear-gradient(135deg,#ffffff 0%,#eef6f7 100%);
}
.forum-compose-head h1,
.forum-compose-head p {
    margin:0;
}
.forum-compose-head h1 {
    color:#050505;
    font-size:1.55rem;
    line-height:1.15;
}
.forum-compose-head p {
    margin-top:5px;
    color:#61717a;
    font-size:.86rem;
}
.forum-compose-kicker {
    display:inline-flex;
    align-items:center;
    gap:6px;
    margin-bottom:6px;
    color:#61717a;
    font-size:.82rem;
}
.forum-compose-kicker a {
    color:#314d59;
    font-weight:700;
    text-decoration:none;
}
.forum-compose-panel {
    border:1px solid #d3d8da;
    border-radius:3px;
    background:#fff;
    box-shadow:0 1px 2px rgba(15,23,42,.06);
    overflow:hidden;
}
.forum-compose-panel__head {
    min-height:42px;
    padding:12px 16px;
    background:
        linear-gradient(90deg,rgba(10,50,63,.88),rgba(89,136,111,.72)),
        linear-gradient(135deg,#123746,#7d9f86);
    color:#fff;
}
.forum-compose-panel__head h2,
.forum-compose-panel__head p {
    margin:0;
}
.forum-compose-panel__head h2 {
    font-size:.98rem;
    line-height:1.2;
}
.forum-compose-panel__head p {
    margin-top:5px;
    color:rgba(255,255,255,.78);
    font-size:.78rem;
}
.forum-compose-card {
    display:grid;
    gap:14px;
    padding:14px;
}
.forum-compose-grid {
    display:grid;
    grid-template-columns:minmax(0,1fr) minmax(190px,260px);
    gap:12px;
    align-items:start;
}
.forum-compose-main,
.forum-compose-aside {
    display:grid;
    gap:12px;
}
.forum-compose-row {
    display:grid;
    gap:7px;
}
.forum-compose-row label,
.forum-editor-label {
    color:#173e57;
    font-size:.84rem;
    font-weight:700;
}
.forum-input,
.forum-textarea {
    width:100%;
    box-sizing:border-box;
    border:1px solid #cbd5d8;
    border-radius:4px;
    background:#fff;
    color:#1f2937;
    padding:10px 11px;
    font:inherit;
}
.forum-input:focus,
.forum-textarea:focus {
    outline:2px solid rgba(23,62,87,.13);
    border-color:#8ca8b2;
}
.forum-editor-shell {
    border:1px solid #cbd5d8;
    border-radius:4px;
    background:#fff;
    overflow:hidden;
}
.forum-editor-bar {
    display:flex;
    justify-content:space-between;
    gap:10px;
    padding:9px 10px;
    border-bottom:1px solid #e2e8eb;
    background:#f7fafb;
}
.forum-editor-tabs,
.forum-editor-tools {
    display:flex;
    flex-wrap:wrap;
    gap:6px;
}
.forum-editor-tab,
.forum-editor-tools button {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-height:30px;
    padding:0 10px;
    border:1px solid #c9d3d5;
    border-radius:4px;
    background:#fff;
    color:#314d59;
    font-size:.82rem;
    font-weight:500;
    cursor:pointer;
}
.forum-editor-tab.is-active {
    background:#173e57;
    border-color:#173e57;
    color:#fff;
}
.forum-editor-panel {
    display:none;
}
.forum-editor-panel.is-active {
    display:block;
}
.forum-rich-textarea {
    display:block;
    width:100%;
    min-height:360px;
    box-sizing:border-box;
    border:0;
    border-radius:0;
    background:#fff;
    padding:14px;
    resize:vertical;
    line-height:1.58;
    font:inherit;
}
.forum-rich-textarea:focus {
    outline:0;
}
.forum-editor-preview {
    min-height:360px;
    padding:14px;
    color:#263238;
    line-height:1.58;
    background:#fff;
}
.forum-editor-preview blockquote {
    margin:10px 0;
    padding:10px 12px;
    border-left:3px solid #173e57;
    background:#f3f7f8;
}
.forum-editor-preview pre {
    overflow:auto;
    padding:12px;
    border-radius:4px;
    background:#0f172a;
    color:#e5e7eb;
}
.forum-editor-preview img {
    max-width:100%;
    height:auto;
}
.forum-editor-footer {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    padding:9px 10px;
    border-top:1px solid #e2e8eb;
    background:#f7fafb;
    color:#61717a;
    font-size:.78rem;
}
.forum-editor-counter {
    white-space:nowrap;
}
.forum-editor-muted {
    color:#87949b;
}
.forum-compose-extra,
.forum-compose-aside-card {
    border:1px solid #d3d8da;
    border-radius:4px;
    background:#fbfcfc;
    overflow:hidden;
}
.forum-compose-extra summary,
.forum-compose-aside-card__head {
    cursor:pointer;
    padding:11px 12px;
    border-bottom:1px solid #e5e9eb;
    background:#f4f7f8;
    color:#173e57;
    font-weight:700;
}
.forum-compose-extra__body,
.forum-compose-aside-card__body {
    display:grid;
    gap:12px;
    padding:12px;
}
.forum-check {
    display:flex;
    align-items:flex-start;
    gap:8px;
    color:#475569;
    font-size:.86rem;
}
.forum-days {
    display:grid;
    gap:6px;
    color:#475569;
    font-size:.86rem;
}
.forum-upload-note,
.forum-compose-help {
    color:#667782;
    font-size:.78rem;
    line-height:1.45;
}
.forum-compose-actions {
    position:sticky;
    bottom:0;
    z-index:4;
    display:flex;
    flex-wrap:wrap;
    gap:8px;
    padding:10px 14px;
    border-top:1px solid #e2e8eb;
    background:rgba(255,255,255,.94);
    backdrop-filter:blur(8px);
}
.forum-primary-btn,
.forum-secondary-btn {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-height:36px;
    padding:0 13px;
    border-radius:4px;
    text-decoration:none;
    cursor:pointer;
    font:inherit;
    font-size:.86rem;
    font-weight:500;
}
.forum-primary-btn {
    border:1px solid #173e57;
    background:#173e57;
    color:#fff;
}
.forum-secondary-btn {
    border:1px solid #c9d3d5;
    background:#fff;
    color:#314d59;
}
.forum-alert {
    padding:10px 12px;
    border:1px solid #cbd5d8;
    border-radius:4px;
    background:#fff;
    color:#334155;
}
.forum-alert--error {
    border-color:#fecaca;
    background:#fef2f2;
    color:#7f1d1d;
}
.forum-alert--success {
    border-color:#bbf7d0;
    background:#f0fdf4;
    color:#14532d;
}
@media (max-width:900px) {
    .forum-compose-grid { grid-template-columns:1fr; }
    .forum-compose-head { align-items:flex-start; flex-direction:column; }
}
@media (max-width:640px) {
    .forum-editor-bar,
    .forum-editor-footer { align-items:flex-start; flex-direction:column; }
    .forum-rich-textarea,
    .forum-editor-preview { min-height:280px; }
    .forum-compose-actions { position:static; }
}

/* compact compose buttons */
.forum-compose-actions .forum-primary-btn,
.forum-compose-actions .forum-secondary-btn {
    min-height:34px;
    padding:0 12px;
    border-radius:4px;
    font-size:.84rem;
}
</style>

<style id="forum-compose-layout-polish-2336">
/* Enix Platform 2.3.36: выравнивание формы создания/ответа темы */
.forum-compose-page {
    gap: 18px !important;
}
.forum-compose-head {
    align-items: center !important;
    gap: 18px !important;
    padding: clamp(22px, 2.8vw, 34px) !important;
    border-radius: 20px !important;
}
.forum-compose-head > div:first-child {
    flex: 1 1 auto;
    min-width: 240px;
}
.forum-compose-head h1 {
    font-size: clamp(1.45rem, 2vw, 2rem) !important;
    line-height: 1.12 !important;
}
.forum-compose-head p {
    max-width: 760px;
    line-height: 1.5;
}
.forum-compose-panel {
    border-radius: 20px !important;
    overflow: hidden;
}
.forum-compose-panel__head {
    min-height: auto !important;
    padding: 18px 22px !important;
    background:
        linear-gradient(90deg, rgba(23, 62, 87, .94), rgba(76, 122, 101, .84)),
        linear-gradient(135deg, #123746, #7d9f86) !important;
    color: #ffffff !important;
}
.forum-compose-panel__head h2 {
    color: #ffffff !important;
    font-size: 1rem !important;
    line-height: 1.25 !important;
}
.forum-compose-panel__head p {
    color: rgba(255,255,255,.84) !important;
    line-height: 1.45;
}
.forum-compose-card {
    gap: 20px !important;
    padding: clamp(18px, 2.2vw, 26px) !important;
}
.forum-compose-grid {
    grid-template-columns: minmax(0, 1fr) minmax(240px, 300px) !important;
    gap: 22px !important;
}
.forum-compose-main,
.forum-compose-aside {
    gap: 16px !important;
}
.forum-input,
.forum-textarea {
    border-radius: 14px !important;
}
.forum-compose-row--title .forum-input,
.forum-input[type="text"] {
    min-height: 48px;
}
.forum-editor-shell {
    border-radius: 16px !important;
}
.forum-editor-bar {
    align-items: center !important;
    flex-wrap: wrap !important;
    gap: 12px !important;
    padding: 12px !important;
}
.forum-editor-tools {
    justify-content: flex-end;
    margin-left: auto;
}
.forum-editor-tab,
.forum-editor-tools button {
    border-radius: 10px !important;
    min-height: 34px !important;
}
.forum-rich-textarea,
.forum-editor-preview {
    min-height: 320px !important;
}
.forum-editor-footer {
    padding: 11px 12px !important;
}
.forum-compose-extra,
.forum-compose-aside-card {
    border-radius: 16px !important;
}
.forum-compose-aside-card__head,
.forum-compose-extra summary {
    padding: 13px 14px !important;
}
.forum-compose-extra__body,
.forum-compose-aside-card__body {
    padding: 14px !important;
}
.forum-compose-actions {
    gap: 10px !important;
    padding: 14px clamp(18px, 2.2vw, 26px) !important;
}
@media (max-width: 980px) {
    .forum-compose-grid {
        grid-template-columns: 1fr !important;
    }
    .forum-compose-head {
        align-items: flex-start !important;
        flex-direction: column !important;
    }
    .forum-compose-head .forum-secondary-btn {
        width: 100%;
    }
    .forum-editor-tools {
        justify-content: flex-start;
        margin-left: 0;
    }
}
@media (max-width: 640px) {
    .forum-rich-textarea,
    .forum-editor-preview {
        min-height: 260px !important;
    }
}
</style>

<?php
    }
}
