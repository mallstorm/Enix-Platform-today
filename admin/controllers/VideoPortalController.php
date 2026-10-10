<?php
require_once __DIR__ . '/SpecializedTemplateController.php';

class VideoPortalController extends SpecializedTemplateController
{
    protected function module(): array
    {
        return [
            'page' => 'video_portal',
            'template' => 'video_stream',
            'title' => 'Видео-портал',
            'description' => 'Видео, категории, каналы и плейлисты. Фильтры и поиск на публичной странице работают по этим данным.',
            'tabs' => [
                'video' => [
                    'title' => 'Видео',
                    'add_label' => 'Добавить видео',
                    'title_label' => 'Название видео',
                    'description_label' => 'Описание видео',
                    'show_description' => true,
                    'show_image' => true,
                    'show_video' => true,
                    'required_video' => true,
                    'fields' => [
                        ['name' => 'channel', 'label' => 'Канал', 'type' => 'text', 'required' => true],
                        ['name' => 'category', 'label' => 'Категория', 'type' => 'text', 'required' => true],
                        ['name' => 'duration', 'label' => 'Длительность', 'type' => 'text'],
                        ['name' => 'views', 'label' => 'Подпись просмотров', 'type' => 'text'],
                        ['name' => 'published', 'label' => 'Подпись даты публикации', 'type' => 'text'],
                        ['name' => 'tags', 'label' => 'Теги через запятую', 'type' => 'text'],
                    ],
                ],
                'video_category' => [
                    'title' => 'Категории',
                    'add_label' => 'Добавить категорию',
                    'title_label' => 'Название категории',
                    'fields' => [
                        ['name' => 'slug', 'label' => 'Системный идентификатор', 'type' => 'text', 'required' => true],
                    ],
                ],
                'video_channel' => [
                    'title' => 'Каналы',
                    'add_label' => 'Создать канал',
                    'title_label' => 'Название канала',
                    'description_label' => 'Описание канала',
                    'show_description' => true,
                    'show_image' => true,
                    'fields' => [
                        ['name' => 'slug', 'label' => 'Системный идентификатор', 'type' => 'text', 'required' => true],
                        ['name' => 'subscribers', 'label' => 'Подпись количества подписчиков', 'type' => 'text'],
                    ],
                ],
                'video_playlist' => [
                    'title' => 'Плейлисты',
                    'add_label' => 'Создать плейлист',
                    'title_label' => 'Название плейлиста',
                    'description_label' => 'Описание плейлиста',
                    'show_description' => true,
                    'show_image' => true,
                    'fields' => [
                        ['name' => 'slug', 'label' => 'Системный идентификатор', 'type' => 'text', 'required' => true],
                        ['name' => 'video_ids', 'label' => 'ID видео через запятую', 'type' => 'text'],
                    ],
                ],
            ],
            'seed' => [
                ['item_type'=>'video','title'=>'Будущее технологий','description'=>'Короткий обзор новых инструментов и подходов.','image'=>'https://images.unsplash.com/photo-1518770660439-4636190af475?auto=format&fit=crop&w=1400&q=85','video_url'=>'https://www.youtube.com/watch?v=dQw4w9WgXcQ','meta'=>['channel'=>'Технообзор','category'=>'Технологии','duration'=>'12:34','views'=>'128 тыс. просмотров','published'=>'сегодня','tags'=>'технологии, обзор'],'position'=>10],
                ['item_type'=>'video','title'=>'Путешествие по Исландии','description'=>'Маршрут, съёмки природы и полезные наблюдения.','image'=>'https://images.unsplash.com/photo-1500534314209-a25ddb2bd4298?auto=format&fit=crop&w=1400&q=85','video_url'=>'https://www.youtube.com/watch?v=dQw4w9WgXcQ','meta'=>['channel'=>'Дорога рядом','category'=>'Путешествия','duration'=>'08:42','views'=>'56 тыс. просмотров','published'=>'2 дня назад','tags'=>'путешествия, исландия'],'position'=>20],
                ['item_type'=>'video_category','title'=>'Технологии','meta'=>['slug'=>'tehnologii'],'position'=>10],
                ['item_type'=>'video_category','title'=>'Путешествия','meta'=>['slug'=>'puteshestviya'],'position'=>20],
                ['item_type'=>'video_channel','title'=>'Технообзор','description'=>'Канал о новых продуктах и цифровых инструментах.','meta'=>['slug'=>'tehnoobzor','subscribers'=>'128 тыс. подписчиков'],'position'=>10],
                ['item_type'=>'video_channel','title'=>'Дорога рядом','description'=>'Видео о маршрутах и самостоятельных поездках.','meta'=>['slug'=>'doroga-ryadom','subscribers'=>'56 тыс. подписчиков'],'position'=>20],
                ['item_type'=>'video_playlist','title'=>'Популярное за неделю','description'=>'Подборка заметных роликов недели.','meta'=>['slug'=>'populyarnoe-nedeli','video_ids'=>'1,2'],'position'=>10],
            ],
        ];
    }
}
