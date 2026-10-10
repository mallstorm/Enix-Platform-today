<?php
require_once __DIR__ . '/SpecializedTemplateController.php';

class SaasLandingController extends SpecializedTemplateController
{
    protected function module(): array
    {
        return [
            'page' => 'saas_landing',
            'template' => 'ai_nova',
            'title' => 'Лендинг сервиса',
            'description' => 'Преимущества, тарифы, метрики, кейсы, отзывы, партнёры и блоки призыва к действию.',
            'tabs' => [
                'feature' => [
                    'title' => 'Преимущества',
                    'add_label' => 'Добавить преимущество',
                    'title_label' => 'Название преимущества',
                    'description_label' => 'Описание преимущества',
                    'show_description' => true,
                    'fields' => [
                        ['name'=>'icon','label'=>'Иконка','type'=>'text'],
                        ['name'=>'metric','label'=>'Короткая метрика','type'=>'text'],
                    ],
                ],
                'ticket' => [
                    'title' => 'Тарифы',
                    'add_label' => 'Добавить тариф',
                    'title_label' => 'Название тарифа',
                    'description_label' => 'Краткое описание тарифа',
                    'show_description' => true,
                    'show_url' => true,
                    'url_label' => 'Ссылка кнопки тарифа',
                    'fields' => [
                        ['name'=>'price','label'=>'Цена','type'=>'text','required'=>true],
                        ['name'=>'billing_period','label'=>'Период оплаты','type'=>'text'],
                        ['name'=>'features','label'=>'Возможности тарифа','type'=>'textarea'],
                        ['name'=>'popular','label'=>'Выделить тариф','type'=>'checkbox'],
                        ['name'=>'button_text','label'=>'Текст кнопки','type'=>'text'],
                    ],
                ],
                'metric' => [
                    'title' => 'Метрики',
                    'add_label' => 'Добавить метрику',
                    'title_label' => 'Название показателя',
                    'fields' => [
                        ['name'=>'value','label'=>'Значение','type'=>'text','required'=>true],
                        ['name'=>'unit','label'=>'Единица измерения','type'=>'text'],
                    ],
                ],
                'case' => [
                    'title' => 'Кейсы',
                    'add_label' => 'Добавить кейс',
                    'title_label' => 'Название кейса',
                    'description_label' => 'Описание кейса',
                    'show_description' => true,
                    'show_image' => true,
                    'show_url' => true,
                    'url_label' => 'Ссылка на подробности кейса',
                    'fields' => [
                        ['name'=>'company','label'=>'Компания','type'=>'text'],
                        ['name'=>'result','label'=>'Результат','type'=>'text'],
                    ],
                ],
                'testimonial' => [
                    'title' => 'Отзывы',
                    'add_label' => 'Добавить отзыв',
                    'title_label' => 'Заголовок отзыва',
                    'description_label' => 'Текст отзыва',
                    'show_description' => true,
                    'show_image' => true,
                    'fields' => [
                        ['name'=>'author','label'=>'Автор','type'=>'text'],
                        ['name'=>'role','label'=>'Должность','type'=>'text'],
                    ],
                ],
                'partner' => [
                    'title' => 'Партнёры',
                    'add_label' => 'Добавить партнёра',
                    'title_label' => 'Название партнёра',
                    'show_image' => true,
                    'show_url' => true,
                    'url_label' => 'Сайт партнёра',
                    'fields' => [],
                ],
                'cta' => [
                    'title' => 'Призывы к действию',
                    'add_label' => 'Добавить блок',
                    'title_label' => 'Заголовок блока',
                    'description_label' => 'Текст блока',
                    'show_description' => true,
                    'show_url' => true,
                    'url_label' => 'Ссылка кнопки',
                    'fields' => [
                        ['name'=>'button_text','label'=>'Текст кнопки','type'=>'text'],
                        ['name'=>'style','label'=>'Вариант оформления','type'=>'select','options'=>['primary'=>'Основной','secondary'=>'Дополнительный']],
                    ],
                ],
            ],
            'seed' => [
                ['item_type'=>'feature','title'=>'Единое пространство данных','description'=>'Объединяйте источники и рабочие процессы в одном интерфейсе.','meta'=>['icon'=>'◈','metric'=>'+24% к скорости работы'],'position'=>10],
                ['item_type'=>'feature','title'=>'Автоматизация процессов','description'=>'Сокращайте ручные операции и контролируйте выполнение задач.','meta'=>['icon'=>'⌁','metric'=>'24/7'],'position'=>20],
                ['item_type'=>'ticket','title'=>'Стартовый','description'=>'Для знакомства с платформой.','url'=>'#contact','meta'=>['price'=>'0 ₽','billing_period'=>' / месяц','features'=>'Базовые сценарии\nОдин проект\nПоддержка сообщества','button_text'=>'Начать бесплатно'],'position'=>10],
                ['item_type'=>'ticket','title'=>'Командный','description'=>'Для растущих продуктов и рабочих групп.','url'=>'#contact','meta'=>['price'=>'14 900 ₽','billing_period'=>' / месяц','features'=>'Безлимитные сценарии\nКомандные роли\nПриоритетная поддержка','popular'=>1,'button_text'=>'Подключить тариф'],'position'=>20],
                ['item_type'=>'metric','title'=>'Обработано операций','meta'=>['value'=>'8,54 млн','unit'=>' / день'],'position'=>10],
                ['item_type'=>'metric','title'=>'Средняя доступность','meta'=>['value'=>'99,9','unit'=>'%'],'position'=>20],
                ['item_type'=>'case','title'=>'Ускорение аналитики','description'=>'Команда сократила время подготовки регулярных отчётов.','image'=>'https://images.unsplash.com/photo-1551288049-bebda4e38f71?auto=format&fit=crop&w=1400&q=85','meta'=>['company'=>'ВольтЭдж','result'=>'+38% к скорости'],'position'=>10],
                ['item_type'=>'testimonial','title'=>'Отзыв продуктовой команды','description'=>'Платформа помогла собрать данные и автоматизации в одном рабочем пространстве.','meta'=>['author'=>'Анна Волкова','role'=>'Руководитель продукта'],'position'=>10],
                ['item_type'=>'partner','title'=>'Нексора','url'=>'https://example.com','position'=>10],
                ['item_type'=>'cta','title'=>'Начните работу с платформой','description'=>'Создайте первый проект и оцените возможности сервиса.','url'=>'#tariffs','meta'=>['button_text'=>'Выбрать тариф','style'=>'primary'],'position'=>10],
            ],
        ];
    }
}
