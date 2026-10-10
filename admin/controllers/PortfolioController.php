<?php
require_once __DIR__ . '/SpecializedTemplateController.php';

class PortfolioController extends SpecializedTemplateController
{
    protected function module(): array
    {
        return [
            'page' => 'portfolio',
            'template' => 'photo_motion',
            'title' => 'Портфолио фотографа',
            'description' => 'Строгая галерея из трёх плиток в строку. Здесь управляются только фотографии и категории.',
            'tabs' => [
                'portfolio_photo' => [
                    'title' => 'Фотографии',
                    'add_label' => 'Добавить фотографию',
                    'title_label' => 'Название работы',
                    'description_label' => 'Описание работы',
                    'show_description' => true,
                    'show_image' => true,
                    'required_image' => true,
                    'fields' => [
                        ['name' => 'category', 'label' => 'Категория', 'type' => 'text', 'required' => true],
                        ['name' => 'year', 'label' => 'Год съёмки', 'type' => 'number'],
                        ['name' => 'location', 'label' => 'Место съёмки', 'type' => 'text'],
                    ],
                ],
                'portfolio_category' => [
                    'title' => 'Категории',
                    'add_label' => 'Добавить категорию',
                    'title_label' => 'Название категории',
                    'fields' => [
                        ['name' => 'slug', 'label' => 'Системный идентификатор', 'type' => 'text', 'required' => true],
                    ],
                ],
            ],
            'seed' => [
                ['item_type'=>'portfolio_photo','title'=>'Горные истории','description'=>'Серия кадров о тишине, свете и открытом пространстве.','image'=>'https://images.unsplash.com/photo-1500534314209-a25ddb2bd4298?auto=format&fit=crop&w=1400&q=85','meta'=>['category'=>'Пейзаж','year'=>'2025','location'=>'Альпы'],'position'=>10],
                ['item_type'=>'portfolio_photo','title'=>'Портрет в студии','description'=>'Минималистичная портретная съёмка с мягким естественным светом.','image'=>'https://images.unsplash.com/photo-1516035069371-29a1b244cc32?auto=format&fit=crop&w=1400&q=85','meta'=>['category'=>'Портрет','year'=>'2025','location'=>'Студия'],'position'=>20],
                ['item_type'=>'portfolio_photo','title'=>'Линии города','description'=>'Геометрия фасадов и спокойный городской ритм.','image'=>'https://images.unsplash.com/photo-1511818966892-d7d671e672a2?auto=format&fit=crop&w=1400&q=85','meta'=>['category'=>'Архитектура','year'=>'2025','location'=>'Берлин'],'position'=>30],
                ['item_type'=>'portfolio_category','title'=>'Пейзаж','meta'=>['slug'=>'pejzazh'],'position'=>10],
                ['item_type'=>'portfolio_category','title'=>'Портрет','meta'=>['slug'=>'portret'],'position'=>20],
                ['item_type'=>'portfolio_category','title'=>'Архитектура','meta'=>['slug'=>'arhitektura'],'position'=>30],
            ],
        ];
    }
}
