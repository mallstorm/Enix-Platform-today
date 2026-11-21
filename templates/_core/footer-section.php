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
                    
                    // Build style string
                    $sectionStyle = sprintf(
                        'font-size: %s; padding: %s %s; line-height: %s; color: %s;',
                        $fontSize,
                        $paddingV,
                        $paddingH,
                        $lineHeight,
                        $textColor
                    );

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
                        <ul style="color: <?= $linkColor ?>;">
                            <?php foreach ($configData as $item): ?>
                                <?php
                                $itemTitle = trim((string)($item['title'] ?? ''));
                                $itemUrl = trim((string)($item['url'] ?? ''));
                                ?>
                                <?php if ($itemTitle !== ''): ?>
                                <li><a href="<?= htmlspecialchars($normalizeFooterUrl($itemUrl), ENT_QUOTES, 'UTF-8') ?>" style="color: <?= $linkColor ?>;"><?= htmlspecialchars($itemTitle, ENT_QUOTES, 'UTF-8') ?></a></li>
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
                