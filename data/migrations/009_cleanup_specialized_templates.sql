-- EnixCMS 2.1.0: отключение устаревших демонстрационных секций и перевод старых демо-записей.
-- Миграция не удаляет пользовательские записи: снятые с публичной страницы блоки сохраняются неактивными.

UPDATE `{prefix}showcase_items`
SET `is_active` = 0
WHERE (`template_slug` = 'photo_motion' AND `item_type` IN ('portfolio_about', 'portfolio_settings'))
   OR (`template_slug` = 'video_stream' AND `item_type` = 'video_settings');

UPDATE `{prefix}showcase_items` SET `title` = 'Горные истории' WHERE `template_slug` = 'photo_motion' AND `item_type` = 'portfolio_photo' AND `title` = 'Wild Landscapes';
UPDATE `{prefix}showcase_items` SET `title` = 'Портреты' WHERE `template_slug` = 'photo_motion' AND `item_type` = 'portfolio_photo' AND `title` = 'Portraits';
UPDATE `{prefix}showcase_items` SET `title` = 'Архитектура' WHERE `template_slug` = 'photo_motion' AND `item_type` = 'portfolio_photo' AND `title` = 'Architecture';
UPDATE `{prefix}showcase_items` SET `title` = 'Пейзаж' WHERE `template_slug` = 'photo_motion' AND `item_type` = 'portfolio_category' AND `title` = 'Landscape';
UPDATE `{prefix}showcase_items` SET `title` = 'Портрет' WHERE `template_slug` = 'photo_motion' AND `item_type` = 'portfolio_category' AND `title` = 'Portrait';
UPDATE `{prefix}showcase_items`
SET `meta_json` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`meta_json`, '"category":"LANDSCAPE"', '"category":"Пейзаж"'), '"category":"PORTRAIT"', '"category":"Портрет"'), '"category":"ARCHITECTURE"', '"category":"Архитектура"'), '"location":"Alps"', '"location":"Альпы"'), '"location":"Studio"', '"location":"Студия"')
WHERE `template_slug` = 'photo_motion';

UPDATE `{prefix}showcase_items` SET `title` = 'Технообзор' WHERE `template_slug` = 'video_stream' AND `item_type` = 'video_channel' AND `title` = 'Demo Channel';
UPDATE `{prefix}showcase_items` SET `title` = 'Дорога рядом' WHERE `template_slug` = 'video_stream' AND `item_type` = 'video_channel' AND `title` = 'Travel Channel';
UPDATE `{prefix}showcase_items`
SET `meta_json` = REPLACE(REPLACE(`meta_json`, 'Demo Channel', 'Технообзор'), 'Travel Channel', 'Дорога рядом')
WHERE `template_slug` = 'video_stream';

UPDATE `{prefix}showcase_items` SET `title` = 'Дом над морем' WHERE `template_slug` = 'aurea_architecture' AND `item_type` = 'property' AND `title` = 'The Cliff House';
UPDATE `{prefix}showcase_items` SET `title` = 'Вилла «Горизонт»' WHERE `template_slug` = 'aurea_architecture' AND `item_type` = 'property' AND `title` = 'Villa Infinity';
UPDATE `{prefix}showcase_items` SET `title` = 'Резиденции у воды' WHERE `template_slug` = 'aurea_architecture' AND `item_type` = 'property_collection' AND `title` = 'Ocean residences';
UPDATE `{prefix}showcase_items` SET `title` = 'Марбелья' WHERE `template_slug` = 'aurea_architecture' AND `item_type` = 'property_location' AND `title` = 'Marbella';
UPDATE `{prefix}showcase_items` SET `title` = 'Панорамный вид' WHERE `template_slug` = 'aurea_architecture' AND `item_type` = 'property_feature' AND `title` = 'Panoramic view';
UPDATE `{prefix}showcase_items`
SET `meta_json` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`meta_json`, 'Marbella', 'Марбелья'), 'Ibiza', 'Ибица'), 'Spain', 'Испания'), 'AUREA Studio', 'Студия «Ауреа»'), 'm²', 'м²')
WHERE `template_slug` = 'aurea_architecture';

UPDATE `{prefix}showcase_items` SET `title` = 'Единое пространство данных', `description` = 'Объединяйте источники и рабочие процессы в одном интерфейсе.' WHERE `template_slug` = 'ai_nova' AND `item_type` = 'feature' AND `title` = 'Data Unification';
UPDATE `{prefix}showcase_items` SET `title` = 'Автоматизация процессов', `description` = 'Сокращайте ручные операции и контролируйте выполнение задач.' WHERE `template_slug` = 'ai_nova' AND `item_type` = 'feature' AND `title` = 'Workflow Automation';
UPDATE `{prefix}showcase_items` SET `title` = 'Стартовый', `description` = 'Для знакомства с платформой.' WHERE `template_slug` = 'ai_nova' AND `item_type` = 'ticket' AND `title` = 'Starter';
UPDATE `{prefix}showcase_items` SET `title` = 'Командный', `description` = 'Для растущих продуктов и рабочих групп.' WHERE `template_slug` = 'ai_nova' AND `item_type` = 'ticket' AND `title` = 'Team';
UPDATE `{prefix}showcase_items` SET `title` = 'Обработано операций' WHERE `template_slug` = 'ai_nova' AND `item_type` = 'metric' AND `title` = 'Predictions';
UPDATE `{prefix}showcase_items` SET `title` = 'Ускорение аналитики' WHERE `template_slug` = 'ai_nova' AND `item_type` = 'case' AND `title` = 'VoltEdge';
UPDATE `{prefix}showcase_items` SET `title` = 'Отзыв продуктовой команды' WHERE `template_slug` = 'ai_nova' AND `item_type` = 'testimonial' AND `title` = 'Product lead';
UPDATE `{prefix}showcase_items` SET `title` = 'Нексора', `url` = CASE WHEN COALESCE(`url`, '') = '' THEN 'https://example.com' ELSE `url` END WHERE `template_slug` = 'ai_nova' AND `item_type` = 'partner' AND `title` = 'NEXORA';
UPDATE `{prefix}showcase_items` SET `title` = 'Начните работу с платформой', `description` = 'Создайте первый проект и оцените возможности сервиса.', `url` = '#tariffs' WHERE `template_slug` = 'ai_nova' AND `item_type` = 'cta' AND `title` = 'Start building today';
UPDATE `{prefix}showcase_items`
SET `meta_json` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`meta_json`, 'Start free trial', 'Выбрать тариф'), 'Start free', 'Начать бесплатно'), '/mo', ' / месяц'), '/ day', ' / день'), 'Product Lead', 'Руководитель продукта'), 'Anna Volkova', 'Анна Волкова'), 'VoltEdge', 'ВольтЭдж'), '+38% speed', '+38% к скорости')
WHERE `template_slug` = 'ai_nova';

UPDATE `{prefix}showcase_items` SET `title` = 'Давид Карсон' WHERE `template_slug` = 'creative_festival' AND `item_type` = 'speaker' AND `title` = 'David Carson';
UPDATE `{prefix}showcase_items` SET `title` = 'Юнис Квон' WHERE `template_slug` = 'creative_festival' AND `item_type` = 'speaker' AND `title` = 'Eunice Kwon';
UPDATE `{prefix}showcase_items` SET `title` = 'Открытие фестиваля', `description` = 'Приветствие участников и знакомство с программой.' WHERE `template_slug` = 'creative_festival' AND `item_type` = 'schedule' AND `title` = 'Opening talk';
UPDATE `{prefix}showcase_items` SET `title` = 'Стандартный билет' WHERE `template_slug` = 'creative_festival' AND `item_type` = 'ticket' AND `title` = 'Regular Pass';
UPDATE `{prefix}showcase_items` SET `title` = 'Главная площадка' WHERE `template_slug` = 'creative_festival' AND `item_type` = 'festival_location' AND `title` = 'Main Hall';
UPDATE `{prefix}showcase_items`
SET `meta_json` = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(`meta_json`, 'Creative Director', 'Арт-директор'), 'Designer', 'Дизайнер'), 'Main hall', 'Главная сцена'), 'Barcelona, Creative District', 'Барселона, творческий квартал'), 'Studio North', 'Студия «Север»')
WHERE `template_slug` = 'creative_festival';
