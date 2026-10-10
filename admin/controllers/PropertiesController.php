<?php
require_once __DIR__ . '/SpecializedTemplateController.php';

class PropertiesController extends SpecializedTemplateController
{
    protected function module(): array
    {
        return [
            'page' => 'properties',
            'template' => 'aurea_architecture',
            'title' => 'Объекты недвижимости',
            'description' => 'Карточки объектов, коллекции, локации и характеристики архитектурного каталога.',
            'tabs' => [
                'property' => [
                    'title' => 'Объекты',
                    'add_label' => 'Добавить объект',
                    'title_label' => 'Название объекта',
                    'description_label' => 'Описание объекта',
                    'show_description' => true,
                    'show_image' => true,
                    'required_image' => true,
                    'show_url' => true,
                    'url_label' => 'Внешняя ссылка объекта',
                    'fields' => [
                        ['name'=>'price','label'=>'Цена','type'=>'text','required'=>true],
                        ['name'=>'location','label'=>'Локация','type'=>'text','required'=>true],
                        ['name'=>'collection','label'=>'Коллекция','type'=>'text'],
                        ['name'=>'space','label'=>'Площадь','type'=>'text'],
                        ['name'=>'rooms','label'=>'Количество комнат','type'=>'number'],
                        ['name'=>'architect','label'=>'Архитектор','type'=>'text'],
                        ['name'=>'features','label'=>'Характеристики объекта','type'=>'textarea'],
                        ['name'=>'status','label'=>'Статус объекта','type'=>'select','options'=>['available'=>'В продаже','reserved'=>'Зарезервирован','sold'=>'Продан']],
                    ],
                ],
                'property_collection' => [
                    'title' => 'Коллекции',
                    'add_label' => 'Добавить коллекцию',
                    'title_label' => 'Название коллекции',
                    'description_label' => 'Описание коллекции',
                    'show_description' => true,
                    'show_image' => true,
                    'fields' => [
                        ['name'=>'slug','label'=>'Системный идентификатор','type'=>'text','required'=>true],
                    ],
                ],
                'property_location' => [
                    'title' => 'Локации',
                    'add_label' => 'Добавить локацию',
                    'title_label' => 'Название локации',
                    'description_label' => 'Описание локации',
                    'show_description' => true,
                    'show_image' => true,
                    'fields' => [
                        ['name'=>'country','label'=>'Страна','type'=>'text'],
                        ['name'=>'city','label'=>'Город','type'=>'text'],
                    ],
                ],
                'property_feature' => [
                    'title' => 'Характеристики каталога',
                    'add_label' => 'Добавить характеристику',
                    'title_label' => 'Название характеристики',
                    'fields' => [
                        ['name'=>'icon','label'=>'Иконка','type'=>'text'],
                    ],
                ],
            ],
            'seed' => [
                ['item_type'=>'property','title'=>'Дом над морем','description'=>'Частная резиденция с открытыми террасами и панорамным видом.','image'=>'https://images.unsplash.com/photo-1511818966892-d7d671e672a2?auto=format&fit=crop&w=1400&q=85','meta'=>['price'=>'6 200 000 €','location'=>'Марбелья','collection'=>'Резиденции у воды','space'=>'1 250 м²','rooms'=>'6','architect'=>'Студия «Ауреа»','features'=>'Панорамный вид\nБассейн\nТерраса','status'=>'available'],'position'=>10],
                ['item_type'=>'property','title'=>'Вилла «Горизонт»','description'=>'Современная вилла с лаконичной архитектурой и приватным садом.','image'=>'https://images.unsplash.com/photo-1518005020951-eccb494ad742?auto=format&fit=crop&w=1400&q=85','meta'=>['price'=>'4 900 000 €','location'=>'Ибица','collection'=>'Резиденции у воды','space'=>'980 м²','rooms'=>'5','architect'=>'Студия «Ауреа»','status'=>'available'],'position'=>20],
                ['item_type'=>'property_collection','title'=>'Резиденции у воды','description'=>'Коллекция домов с видом на море.','meta'=>['slug'=>'rezidencii-u-vody'],'position'=>10],
                ['item_type'=>'property_location','title'=>'Марбелья','description'=>'Южное побережье Испании.','meta'=>['country'=>'Испания','city'=>'Марбелья'],'position'=>10],
                ['item_type'=>'property_location','title'=>'Ибица','description'=>'Островные резиденции и приватные виллы.','meta'=>['country'=>'Испания','city'=>'Ибица'],'position'=>20],
                ['item_type'=>'property_feature','title'=>'Панорамный вид','meta'=>['icon'=>'◈'],'position'=>10],
                ['item_type'=>'property_feature','title'=>'Приватная территория','meta'=>['icon'=>'◆'],'position'=>20],
            ],
        ];
    }
}
