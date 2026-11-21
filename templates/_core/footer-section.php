<?php
/**
 * ENIX PLATFORM — one footer section from the footer content library.
 * Expects: $section (footer_sections row), $normalizeFooterUrl, $footerPageExcerpt.
 * Used by the {footer_sections} and {footer_section:key} constructor blocks.
 */
                    // Position is an open-ended sort order. Classic templates keep their
    // historical right-to-left flex flow; composer geometry can place the
                    // same sections into 1–8 responsive columns without rewriting content.
                    $sectionPosition = max(0, (int)($section['position'] ?? 0));
                    $sectionTitle = (string)($section['title'] ?? '');
                    $sectionType = (string)($section['content_type'] ?? 'text');
                    $sectionConfig = (string)($section['config'] ?? '[]');

                    // Extract style parameters
                    $fontSize = htmlspecialchars((string)($section['font_size'] ?? '14px'), ENT_QUOTES, 'UTF-8');
                    $paddingV = htmlspecialchars((string)($section['padding_vertical'] ?? '8px'), ENT_QUOTES, 'UTF-8');
                    $paddingH = htmlspecialchars((string)($section['padding_horizontal'] ?? '0px'), ENT_QUOTES, 'UTF-8');
                    $lineHeight = htmlspecialchars((string)($section['line_height'] ?? '1.6'), ENT_QUOTES, 'UTF-8');
                    $textColor = htmlspecialchars((string)($section['text_color'] ?? '#333333'), ENT_QUOTES, 'UTF-8');
                    $linkColor = htmlspecialchars((string)($section['link_color'] ?? '#0066cc'), ENT_QUOTES, 'UTF-8');
                    
                    // Inline overrides only for values changed in the section editor: untouched
                    // sections (editor defaults) follow the unified footer typography.
                    $sectionCustomStyles = [];
                    if ($fontSize !== '14px') { $sectionCustomStyles[] = 'font-size: ' . $fontSize; }
                    if ($paddingV !== '8px' || $paddingH !== '0px') { $sectionCustomStyles[] = 'padding: ' . $paddingV . ' ' . $paddingH; }
                    if ($lineHeight !== '1.6') { $sectionCustomStyles[] = 'line-height: ' . $lineHeight; }
                    if (strtolower($textColor) !== '#333333') { $sectionCustomStyles[] = 'color: ' . $textColor; }
                    $sectionLinkStyle = strtolower($linkColor) !== '#0066cc' ? 'color: ' . $linkColor . ';' : '';
                    $legacySectionStyle = sprintf(
                        'font-size: %s; padding: %s %s; line-height: %s; color: %s;',
                        $fontSize,
                        $paddingV,
                        $paddingH,
                        $lineHeight,
                        $textColor
                    );
                    $sectionStyle = !empty($footerDesignOwn) ? $legacySectionStyle : implode('; ', $sectionCustomStyles);
                    if (!empty($footerDesignOwn)) { $sectionLinkStyle = 'color: ' . $linkColor . ';'; }

                    $configData = json_decode($sectionConfig, true);
                    if (!is_array($configData)) {
                        $configData = [];
                    }
                    if (!empty($configData) && !isset($configData[0])) {
                        $configData = [$configData];
                    }
                ?>
                <div class="footer-section footer-section-<?= htmlspecialchars((string)($section['key'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-footer-position="<?= $sectionPosition ?>" style="<?= $sectionStyle ?>">
                    <?php if ($sectionTitle !== ''): ?>
                    <h4><?= htmlspecialchars($sectionTitle, ENT_QUOTES, 'UTF-8') ?></h4>
                    <?php endif; ?>

                    <?php if ($sectionType === 'links'): ?>
                        <?php if (!empty($configData)): ?>
                        <ul style="<?= $sectionLinkStyle ?>">
                            <?php foreach ($configData as $item): ?>
                                <?php
                                $itemTitle = trim((string)($item['title'] ?? ''));
                                $itemUrl = trim((string)($item['url'] ?? ''));
                                ?>
                                <?php if ($itemTitle !== ''): ?>
                                <li><a href="<?= htmlspecialchars($normalizeFooterUrl($itemUrl), ENT_QUOTES, 'UTF-8') ?>" style="<?= $sectionLinkStyle ?>"><?= htmlspecialchars($itemTitle, ENT_QUOTES, 'UTF-8') ?></a></li>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </ul>
                        <?php endif; ?>
                    <?php elseif ($sectionType === 'text'): ?>
                        <?php
                        $text = trim((string)($configData[0]['text'] ?? ''));
                        if ($text === '') {
                            $text = $footerPageExcerpt((array)($configData[0] ?? []));
                        }
                        ?>
                        <?php if ($text !== ''): ?>
                        <p><?= nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8')) ?></p>
                        <?php endif; ?>
                    <?php elseif ($sectionType === 'custom'): ?>
                        <?php if (!empty($configData[0]['html'])): ?>
                        <?= (string)$configData[0]['html'] ?>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                