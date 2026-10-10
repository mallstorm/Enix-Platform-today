<?php
$settings = $settings ?? [];
$providerStates = $provider_states ?? [];
$previewExamples = $preview_examples ?? [];
$previewEmbeds = $preview_embeds ?? [];

$enabledProviders = 0;
foreach (['youtube_enabled', 'vimeo_enabled', 'audio_enabled'] as $key) {
    if (!empty($settings[$key])) {
        $enabledProviders++;
    }
}
?>

<?php if (isset($_GET['saved'])): ?>
    <div class="alert alert-success">Настройки медиаплееров сохранены.</div>
<?php endif; ?>

<div class="card" style="max-width:1180px;">
    <div class="card-header">
        <h3>Медиаплееры</h3>
    </div>
    <div class="card-body">
        <div style="display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:18px;">
            <div style="padding:14px;border:1px solid #e2e8f0;border-radius:14px;background:#fff;">
                <div style="font-size:12px;color:#64748b;text-transform:uppercase;">Провайдеры</div>
                <div style="font-size:24px;font-weight:700;margin-top:6px;"><?= $enabledProviders ?>/3</div>
            </div>
            <div style="padding:14px;border:1px solid #e2e8f0;border-radius:14px;background:#fff;">
                <div style="font-size:12px;color:#64748b;text-transform:uppercase;">Режим рендера</div>
                <div style="font-size:18px;font-weight:700;margin-top:6px;">
                    <?= (($settings['render_mode'] ?? 'replace_link') === 'append_player') ? 'Ссылка + плеер' : 'Замена ссылки' ?>
                </div>
            </div>
            <div style="padding:14px;border:1px solid #e2e8f0;border-radius:14px;background:#fff;">
                <div style="font-size:12px;color:#64748b;text-transform:uppercase;">Соотношение</div>
                <div style="font-size:18px;font-weight:700;margin-top:6px;"><?= htmlspecialchars((string)($settings['aspect_ratio'] ?? '16:9')) ?></div>
            </div>
            <div style="padding:14px;border:1px solid #e2e8f0;border-radius:14px;background:#fff;">
                <div style="font-size:12px;color:#64748b;text-transform:uppercase;">Макс. ширина</div>
                <div style="font-size:18px;font-weight:700;margin-top:6px;"><?= (int)($settings['iframe_max_width'] ?? 1280) ?> px</div>
            </div>
        </div>

        <form method="post" action="?page=players">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">

            <div style="display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,.8fr);gap:18px;">
                <div style="display:grid;gap:18px;">
                    <section style="border:1px solid #e5e7eb;border-radius:14px;padding:16px;background:#fff;">
                        <h4 style="margin:0 0 12px;">Провайдеры</h4>
                        <div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;">
                            <?php foreach (['youtube' => 'YouTube', 'vimeo' => 'Vimeo', 'audio' => 'HTML5 Audio'] as $key => $label): ?>
                                <?php
                                $state = $providerStates[$key] ?? ['enabled' => false, 'status' => 'limited', 'note' => ''];
                                $checkbox = $key . '_enabled';
                                $statusColor = ($state['status'] ?? 'limited') === 'ready' ? '#16a34a' : '#f59e0b';
                                ?>
                                <div style="padding:12px;border:1px solid #e2e8f0;border-radius:12px;background:#f8fafc;">
                                    <label style="display:flex;align-items:center;gap:8px;font-weight:600;">
                                        <input type="checkbox" name="<?= htmlspecialchars($checkbox) ?>" value="1" <?= !empty($settings[$checkbox]) ? 'checked' : '' ?>>
                                        <span><?= htmlspecialchars($label) ?></span>
                                    </label>
                                    <div style="margin-top:8px;font-size:13px;color:<?= $statusColor ?>;font-weight:600;">
                                        <?= (($state['status'] ?? 'limited') === 'ready') ? 'Готов к работе' : 'Ограниченный режим' ?>
                                    </div>
                                    <div style="margin-top:6px;font-size:13px;color:#64748b;">
                                        <?= htmlspecialchars((string)($state['note'] ?? '')) ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="form-group" style="margin-top:14px;">
                            <label>Разрешенные хосты</label>
                            <input class="form-control" name="allowed_hosts" value="<?= htmlspecialchars((string)($settings['allowed_hosts'] ?? 'youtube.com,youtu.be,vimeo.com')) ?>">
                            <small style="color:#64748b;">Через запятую. Ограничение применяется к видео-источникам.</small>
                        </div>
                    </section>

                    <section style="border:1px solid #e5e7eb;border-radius:14px;padding:16px;background:#fff;">
                        <h4 style="margin:0 0 12px;">Поведение и вывод</h4>
                        <div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;">
                            <label><input type="checkbox" name="autoplay" value="1" <?= !empty($settings['autoplay']) ? 'checked' : '' ?>> Автозапуск</label>
                            <label><input type="checkbox" name="mute" value="1" <?= !empty($settings['mute']) ? 'checked' : '' ?>> Запуск без звука</label>
                            <label><input type="checkbox" name="loop" value="1" <?= !empty($settings['loop']) ? 'checked' : '' ?>> Зацикливание</label>
                            <label><input type="checkbox" name="controls" value="1" <?= !array_key_exists('controls', $settings) || !empty($settings['controls']) ? 'checked' : '' ?>> Показывать controls</label>
                            <label><input type="checkbox" name="lazy_load" value="1" <?= !array_key_exists('lazy_load', $settings) || !empty($settings['lazy_load']) ? 'checked' : '' ?>> Lazy load</label>
                            <label><input type="checkbox" name="youtube_nocookie" value="1" <?= !empty($settings['youtube_nocookie']) ? 'checked' : '' ?>> YouTube nocookie</label>
                            <label><input type="checkbox" name="embed_shadow" value="1" <?= !array_key_exists('embed_shadow', $settings) || !empty($settings['embed_shadow']) ? 'checked' : '' ?>> Тень у блока</label>
                            <label><input type="checkbox" name="caption_enabled" value="1" <?= !empty($settings['caption_enabled']) ? 'checked' : '' ?>> Подпись под плеером</label>
                            <label><input type="checkbox" name="show_source_link" value="1" <?= !empty($settings['show_source_link']) ? 'checked' : '' ?>> Ссылка на источник</label>
                            <label><input type="checkbox" name="audio_download" value="1" <?= !empty($settings['audio_download']) ? 'checked' : '' ?>> Разрешить download в audio</label>
                        </div>

                        <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-top:14px;">
                            <div class="form-group">
                                <label>Режим рендера</label>
                                <select class="form-control" name="render_mode">
                                    <option value="replace_link" <?= (($settings['render_mode'] ?? 'replace_link') === 'replace_link') ? 'selected' : '' ?>>Заменять ссылку на плеер</option>
                                    <option value="append_player" <?= (($settings['render_mode'] ?? '') === 'append_player') ? 'selected' : '' ?>>Оставлять ссылку и добавлять плеер ниже</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Открытие ссылки на источник</label>
                                <select class="form-control" name="source_link_target">
                                    <option value="new_tab" <?= (($settings['source_link_target'] ?? 'new_tab') === 'new_tab') ? 'selected' : '' ?>>В новой вкладке</option>
                                    <option value="same_tab" <?= (($settings['source_link_target'] ?? '') === 'same_tab') ? 'selected' : '' ?>>В текущей вкладке</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Preload для audio</label>
                                <select class="form-control" name="preload">
                                    <option value="none" <?= (($settings['preload'] ?? '') === 'none') ? 'selected' : '' ?>>none</option>
                                    <option value="metadata" <?= (($settings['preload'] ?? 'metadata') === 'metadata') ? 'selected' : '' ?>>metadata</option>
                                    <option value="auto" <?= (($settings['preload'] ?? '') === 'auto') ? 'selected' : '' ?>>auto</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Соотношение сторон</label>
                                <select class="form-control" name="aspect_ratio">
                                    <?php foreach (['16:9', '4:3', '21:9', '1:1'] as $ratio): ?>
                                        <option value="<?= $ratio ?>" <?= (($settings['aspect_ratio'] ?? '16:9') === $ratio) ? 'selected' : '' ?>><?= $ratio ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </section>

                    <section style="border:1px solid #e5e7eb;border-radius:14px;padding:16px;background:#fff;">
                        <h4 style="margin:0 0 12px;">Размеры</h4>
                        <div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;">
                            <div class="form-group">
                                <label>Минимальная высота iframe</label>
                                <input type="number" min="240" max="1080" class="form-control" name="iframe_min_height" value="<?= (int)($settings['iframe_min_height'] ?? 420) ?>">
                            </div>
                            <div class="form-group">
                                <label>Максимальная ширина блока</label>
                                <input type="number" min="320" max="2560" class="form-control" name="iframe_max_width" value="<?= (int)($settings['iframe_max_width'] ?? 1280) ?>">
                            </div>
                            <div class="form-group">
                                <label>Скругление углов</label>
                                <input type="number" min="0" max="48" class="form-control" name="iframe_radius" value="<?= (int)($settings['iframe_radius'] ?? 12) ?>">
                            </div>
                        </div>
                    </section>
                </div>

                <aside style="display:grid;gap:18px;">
                    <section style="border:1px solid #e5e7eb;border-radius:14px;padding:16px;background:#fff;">
                        <h4 style="margin:0 0 12px;">Preview</h4>
                        <div style="display:grid;gap:14px;">
                            <div>
                                <div style="font-size:13px;color:#64748b;margin-bottom:8px;">YouTube</div>
                                <?= $previewEmbeds['youtube'] ?? '' ?>
                            </div>
                            <div>
                                <div style="font-size:13px;color:#64748b;margin-bottom:8px;">Vimeo</div>
                                <?= $previewEmbeds['vimeo'] ?? '' ?>
                            </div>
                            <div>
                                <div style="font-size:13px;color:#64748b;margin-bottom:8px;">Audio</div>
                                <?= $previewEmbeds['audio'] ?? '' ?>
                            </div>
                        </div>
                    </section>

                    <section style="border:1px solid #e5e7eb;border-radius:14px;padding:16px;background:#fff;">
                        <h4 style="margin:0 0 12px;">Тестовые ссылки</h4>
                        <div style="display:grid;gap:10px;font-size:13px;">
                            <?php foreach ($previewExamples as $key => $url): ?>
                                <div>
                                    <div style="font-weight:600;margin-bottom:4px;"><?= htmlspecialchars(ucfirst($key)) ?></div>
                                    <code style="display:block;padding:8px;background:#f8fafc;border-radius:8px;white-space:normal;word-break:break-all;"><?= htmlspecialchars((string)$url) ?></code>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>
                </aside>
            </div>

            <div style="margin-top:18px;">
                <button class="btn btn-primary">Сохранить настройки</button>
            </div>
        </form>
    </div>
</div>
