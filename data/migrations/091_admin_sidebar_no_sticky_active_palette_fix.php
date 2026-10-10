<?php
/**
 * EnixCMS 2.3.30 — admin sidebar palette no-sticky-active fix.
 *
 * После 2.3.29 левое меню начало корректно получать цвет активного шаблона,
 * но CSS-палитра вернула постоянное выделение текущего пункта меню.
 * Этот фикс оставляет палитру фона sidebar и возвращает прежнее поведение меню:
 * выбранный пункт не залипает, подсветка работает только при hover.
 */

$root = dirname(__DIR__, 2);
$backupDir = $root . '/data/backups/admin_sidebar_no_sticky_active_2330_' . date('Ymd_His');

$backupFile = static function (string $path) use ($root, $backupDir): void {
    if (!is_file($path)) {
        return;
    }
    $relative = ltrim(str_replace($root, '', $path), '/\\');
    $target = $backupDir . '/' . $relative . '.bak';
    if (!is_dir(dirname($target))) {
        @mkdir(dirname($target), 0755, true);
    }
    @copy($path, $target);
};

$writeFile = static function (string $path, string $content) use ($backupFile): void {
    if (is_file($path)) {
        $backupFile($path);
    }
    if (!is_dir(dirname($path))) {
        @mkdir(dirname($path), 0755, true);
    }
    file_put_contents($path, $content, LOCK_EX);
};

$liveCss = <<<'CSS'
/* EnixCMS 2.3.30 — live palette for admin left sidebar background only.
   Меняется фон/палитра самой левой панели. Состояние выбранного пункта меню
   специально НЕ стилизуется, чтобы не было залипания выделения раздела. */
.sidebar.admin-sidebar-live-palette {
  background: linear-gradient(180deg, var(--as-bg1, #1e3c72) 0%, var(--as-bg2, #2a5298) 100%) !important;
  color: var(--as-text, #fff) !important;
  box-shadow: inset -1px 0 var(--as-line, rgba(255,255,255,.14)), 6px 0 20px var(--as-shadow, rgba(30,60,114,.14)) !important;
  border-right-color: var(--as-line, rgba(255,255,255,.14)) !important;
}
.sidebar.admin-sidebar-live-palette .sidebar-header,
.sidebar.admin-sidebar-live-palette .sidebar-footer {
  border-color: var(--as-line, rgba(255,255,255,.14)) !important;
}
.sidebar.admin-sidebar-live-palette,
.sidebar.admin-sidebar-live-palette .sidebar-header,
.sidebar.admin-sidebar-live-palette .sidebar-header *,
.sidebar.admin-sidebar-live-palette .sidebar-footer,
.sidebar.admin-sidebar-live-palette .sidebar-footer *,
.sidebar.admin-sidebar-live-palette .nav-section-title,
.sidebar.admin-sidebar-live-palette .nav-item,
.sidebar.admin-sidebar-live-palette .submenu-item,
.sidebar.admin-sidebar-live-palette .section-toggle,
.sidebar.admin-sidebar-live-palette a,
.sidebar.admin-sidebar-live-palette button {
  color: var(--as-text, #fff) !important;
}
.sidebar.admin-sidebar-live-palette .nav-section-title,
.sidebar.admin-sidebar-live-palette .nav-caption,
.sidebar.admin-sidebar-live-palette small,
.sidebar.admin-sidebar-live-palette .muted {
  color: var(--as-muted, rgba(255,255,255,.76)) !important;
}
.sidebar.admin-sidebar-live-palette .nav-item,
.sidebar.admin-sidebar-live-palette .submenu-item,
.sidebar.admin-sidebar-live-palette .section-toggle,
.sidebar.admin-sidebar-live-palette .sidebar-footer a {
  border-left-color: transparent !important;
  box-shadow: none !important;
}
.sidebar.admin-sidebar-live-palette .submenu {
  border-color: var(--as-line, rgba(255,255,255,.14)) !important;
}
.sidebar.admin-sidebar-live-palette svg,
.sidebar.admin-sidebar-live-palette .icon {
  color: inherit !important;
}

/* ВАЖНО: не возвращаем sticky active-state.
   До палитризации меню не подсвечивало постоянно текущий пункт. Поэтому все
   active/current/selected состояния внутри sidebar принудительно нейтральны.
   Подсветка остаётся только временной при hover, как рабочее поведение меню. */
.sidebar.admin-sidebar-live-palette .nav-item.active,
.sidebar.admin-sidebar-live-palette .submenu-item.active,
.sidebar.admin-sidebar-live-palette .section-toggle.active,
.sidebar.admin-sidebar-live-palette .nav-item.is-active,
.sidebar.admin-sidebar-live-palette .submenu-item.is-active,
.sidebar.admin-sidebar-live-palette .section-toggle.is-active,
.sidebar.admin-sidebar-live-palette .nav-item.current,
.sidebar.admin-sidebar-live-palette .submenu-item.current,
.sidebar.admin-sidebar-live-palette .section-toggle.current,
.sidebar.admin-sidebar-live-palette .nav-item.selected,
.sidebar.admin-sidebar-live-palette .submenu-item.selected,
.sidebar.admin-sidebar-live-palette .section-toggle.selected,
.sidebar.admin-sidebar-live-palette .nav-item[aria-current="page"],
.sidebar.admin-sidebar-live-palette .submenu-item[aria-current="page"],
.sidebar.admin-sidebar-live-palette .section-toggle[aria-current="page"] {
  background: transparent !important;
  border-left-color: transparent !important;
  box-shadow: none !important;
  outline: 0 !important;
  color: var(--as-text, #fff) !important;
}
.sidebar.admin-sidebar-live-palette .nav-item.active *,
.sidebar.admin-sidebar-live-palette .submenu-item.active *,
.sidebar.admin-sidebar-live-palette .section-toggle.active *,
.sidebar.admin-sidebar-live-palette .nav-item.is-active *,
.sidebar.admin-sidebar-live-palette .submenu-item.is-active *,
.sidebar.admin-sidebar-live-palette .section-toggle.is-active *,
.sidebar.admin-sidebar-live-palette .nav-item.current *,
.sidebar.admin-sidebar-live-palette .submenu-item.current *,
.sidebar.admin-sidebar-live-palette .section-toggle.current *,
.sidebar.admin-sidebar-live-palette .nav-item.selected *,
.sidebar.admin-sidebar-live-palette .submenu-item.selected *,
.sidebar.admin-sidebar-live-palette .section-toggle.selected * {
  color: var(--as-text, #fff) !important;
}
.sidebar.admin-sidebar-live-palette .menu-section.active,
.sidebar.admin-sidebar-live-palette .menu-section.is-active,
.sidebar.admin-sidebar-live-palette .menu-section.current,
.sidebar.admin-sidebar-live-palette .menu-section.selected {
  background: transparent !important;
  box-shadow: none !important;
}

/* Hover не залипает; нужен только для нормальной интерактивности меню. */
.sidebar.admin-sidebar-live-palette .nav-item:hover,
.sidebar.admin-sidebar-live-palette .submenu-item:hover,
.sidebar.admin-sidebar-live-palette .section-toggle:hover,
.sidebar.admin-sidebar-live-palette .sidebar-footer a:hover {
  background: var(--as-hover, rgba(255,255,255,.12)) !important;
  color: var(--as-active-text, var(--as-text, #fff)) !important;
}
.sidebar.admin-sidebar-live-palette .nav-item:hover *,
.sidebar.admin-sidebar-live-palette .submenu-item:hover *,
.sidebar.admin-sidebar-live-palette .section-toggle:hover * {
  color: var(--as-active-text, var(--as-text, #fff)) !important;
}

@media (max-width: 768px) {
  .sidebar.admin-sidebar-live-palette {
    box-shadow: 12px 0 28px var(--as-shadow, rgba(30,60,114,.18)) !important;
  }
}
CSS;

$legacyCss = <<<'CSS'
/* EnixCMS 2.3.30 — legacy sidebar skin shim.
   Стили 2.3.27/2.3.28 оставлены как пустой безопасный слой, чтобы старый
   подключённый файл больше не добавлял sticky active-highlight. Актуальная
   палитра левого меню применяется через admin-sidebar-live-palette.css. */
CSS;

$writeFile($root . '/admin/assets/css/admin-sidebar-live-palette.css', $liveCss);
$writeFile($root . '/admin/assets/css/admin-sidebar-template-skin.css', $legacyCss);

return true;
