<?php
require_once __DIR__ . '/SpecializedTemplateController.php';

class FestivalController extends SpecializedTemplateController
{
    protected function module(): array
    {
        return [
            'page' => 'festival',
            'template' => 'creative_festival',
            'title' => 'Мероприятие',
            'description' => 'Спикеры, программа, билеты, партнёры, локации и новости события.',
            'tabs' => [
                'speaker' => [
                    'title' => 'Спикеры',
                    'add_label' => 'Добавить спикера',
                    'title_label' => 'Имя спикера',
                    'description_label' => 'Описание спикера',
                    'show_description' => true,
                    'show_image' => true,
                    'show_url' => true,
                    'url_label' => 'Ссылка спикера',
                    'fields' => [
                        ['name'=>'role','label'=>'Должность','type'=>'text'],
                        ['name'=>'company','label'=>'Компания','type'=>'text'],
                    ],
                ],
                'schedule' => [
                    'title' => 'Программа',
                    'add_label' => 'Добавить событие',
                    'title_label' => 'Название события',
                    'description_label' => 'Описание события',
                    'show_description' => true,
                    'fields' => [
                        ['name'=>'date','label'=>'Дата','type'=>'date','required'=>true],
                        ['name'=>'time_start','label'=>'Время начала','type'=>'time','required'=>true],
                        ['name'=>'time_end','label'=>'Время окончания','type'=>'time'],
                        ['name'=>'speaker','label'=>'Спикер','type'=>'text'],
                        ['name'=>'hall','label'=>'Зал','type'=>'text'],
                    ],
                ],
                'ticket' => [
                    'title' => 'Билеты',
                    'add_label' => 'Добавить билет',
                    'title_label' => 'Название билета',
                    'description_label' => 'Краткое описание билета',
                    'show_description' => true,
                    'show_url' => true,
                    'url_label' => 'Ссылка покупки',
                    'fields' => [
                        ['name'=>'price','label'=>'Цена','type'=>'text','required'=>true],
                        ['name'=>'features','label'=>'Что входит в билет','type'=>'textarea'],
                        ['name'=>'button_text','label'=>'Текст кнопки покупки','type'=>'text'],
                    ],
                ],
                'festival_partner' => [
                    'title' => 'Партнёры',
                    'add_label' => 'Добавить партнёра',
                    'title_label' => 'Название партнёра',
                    'show_image' => true,
                    'show_url' => true,
                    'url_label' => 'Сайт партнёра',
                    'fields' => [],
                ],
                'festival_location' => [
                    'title' => 'Локации',
                    'add_label' => 'Добавить локацию',
                    'title_label' => 'Название локации',
                    'description_label' => 'Описание локации',
                    'show_description' => true,
                    'show_image' => true,
                    'fields' => [
                        ['name'=>'address','label'=>'Адрес','type'=>'text','required'=>true],
                        ['name'=>'map_url','label'=>'Ссылка на карту','type'=>'url'],
                    ],
                ],
                'festival_news' => [
                    'title' => 'Новости',
                    'add_label' => 'Добавить новость',
                    'title_label' => 'Заголовок новости',
                    'description_label' => 'Текст новости',
                    'show_description' => true,
                    'show_image' => true,
                    'show_url' => true,
                    'url_label' => 'Внешняя ссылка',
                    'fields' => [
                        ['name'=>'published_at','label'=>'Дата публикации','type'=>'date'],
                    ],
                ],
            ],
            'seed' => [
                ['item_type'=>'speaker','title'=>'Давид Карсон','description'=>'Графический дизайнер и арт-директор.','image'=>'https://images.unsplash.com/photo-1500648767791-00dcc994a43e?auto=format&fit=crop&w=1200&q=85','meta'=>['role'=>'Арт-директор','company'=>'Студия «Север»'],'position'=>10],
                ['item_type'=>'speaker','title'=>'Юнис Квон','description'=>'Дизайнер цифровых продуктов и визуальных систем.','image'=>'https://images.unsplash.com/photo-1494790108377-be9c29b29330?auto=format&fit=crop&w=1200&q=85','meta'=>['role'=>'Дизайнер','company'=>'Форма будущего'],'position'=>20],
                ['item_type'=>'schedule','title'=>'Открытие фестиваля','description'=>'Приветствие участников и знакомство с программой.','meta'=>['date'=>'2026-09-18','time_start'=>'10:00','time_end'=>'11:00','hall'=>'Главная сцена'],'position'=>10],
                ['item_type'=>'schedule','title'=>'Разбор творческих кейсов','description'=>'Практическая сессия о работе с идеями и визуальными решениями.','meta'=>['date'=>'2026-09-18','time_start'=>'12:00','time_end'=>'13:30','hall'=>'Зал 2'],'position'=>20],
                ['item_type'=>'ticket','title'=>'Стандартный билет','description'=>'Доступ к основной программе мероприятия.','url'=>'https://example.com/tickets','meta'=>['price'=>'149 €','features'=>'3 дня фестиваля\nОсновная программа','button_text'=>'Купить билет'],'position'=>10],
                ['item_type'=>'festival_partner','title'=>'Партнёр фестиваля','url'=>'https://example.com','position'=>10],
                ['item_type'=>'festival_location','title'=>'Главная площадка','description'=>'Основные сцены, зона регистрации и пространство для общения.','meta'=>['address'=>'Барселона, творческий квартал','map_url'=>'https://example.com/map'],'position'=>10],
                ['item_type'=>'festival_news','title'=>'Открыта регистрация','description'=>'Продажа билетов и регистрация участников уже начались.','meta'=>['published_at'=>'2026-07-10'],'position'=>10],
            ],
        ];
    }
}
