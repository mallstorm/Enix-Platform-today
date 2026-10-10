-- Seed footer sections with demo data
-- Execute this in your database

DELETE FROM `enix_footer_sections`;

INSERT INTO `enix_footer_sections` (`title`, `key`, `position`, `content_type`, `config`, `is_active`) VALUES

-- Section 1: Company (position 0 = rightmost)
('Компания', 'company', 0, 'links', '[{"title":"О нас","url":"/page/about"},{"title":"История","url":"/page/history"},{"title":"Команда","url":"/page/team"},{"title":"Карьера","url":"/page/careers"}]', 1),

-- Section 2: Products (position 1)
('Продукты', 'products', 1, 'links', '[{"title":"Основной продукт","url":"/page/product-main"},{"title":"Премиум","url":"/page/product-premium"},{"title":"Интеграции","url":"/page/integrations"},{"title":"API","url":"/page/api"}]', 1),

-- Section 3: Support (position 2)
('Поддержка', 'support', 2, 'links', '[{"title":"Документация","url":"/docs"},{"title":"Помощь","url":"/help"},{"title":"Контакты","url":"/page/contacts"},{"title":"Статус сервиса","url":"/status"}]', 1),

-- Section 4: Resources (position 3)
('Ресурсы', 'resources', 3, 'links', '[{"title":"Блог","url":"/blog"},{"title":"Форум","url":"/forum"},{"title":"Вебинары","url":"/webinars"},{"title":"Подкасты","url":"/podcasts"}]', 1),

-- Section 5: Legal (position 4 = leftmost)
('Правовые', 'legal', 4, 'links', '[{"title":"Условия использования","url":"/page/terms"},{"title":"Политика конфиденциальности","url":"/page/privacy"},{"title":"Куки","url":"/page/cookies"},{"title":"Лицензии","url":"/page/licenses"}]', 1);
