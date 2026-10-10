<?php
/**
 * Enix Platform - Контроллер статических страниц
 */

namespace Enix\Controllers;

class PageController extends BaseController
{
    public function listAction(): void
    {
        $pages = $this->db->findAll('pages', ['status' => 'published'], ['order' => 'sort_order ASC, title ASC']);

        $this->setMeta($this->buildSeoMeta('pages', [
            'title' => 'Страницы сайта',
            'description' => 'Список опубликованных статических страниц.',
            'canonical' => url('pages'),
            'og_type' => 'website',
            'twitter_card' => 'summary'
        ], [
            'title' => 'Страницы сайта',
        ]));

        $this->render('pages', [
            'pages' => $pages,
            'current_page' => 'page',
            'layout_context' => 'page',
        ]);
    }

    public function viewAction(): void
    {
        $page = $this->param('page');

        if (!$page) {
            $slug = (string)$this->param('slug', '');
            $page = $this->db->findOne('pages', ['slug' => $slug]);
        }

        if (!$page || (($page['status'] ?? 'draft') !== 'published')) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $this->setMeta($this->buildSeoMeta('page', [
            'title' => $page['meta_title'] ?: $page['title'],
            'description' => $page['meta_description'] ?: generate_description($page['content'] ?? ''),
            'keywords' => $page['meta_keywords'] ?: generate_keywords($page['content'] ?? ''),
            'canonical' => page_url((string)($page['slug'] ?? '')), 
            'og_type' => 'article',
            'twitter_card' => 'summary'
        ], [
            'title' => (string)($page['title'] ?? ''),
            'description' => (string)($page['meta_description'] ?: generate_description($page['content'] ?? '')),
            'keywords' => (string)($page['meta_keywords'] ?: generate_keywords($page['content'] ?? '')),
        ]));

        $this->render('page', [
            'page' => $page,
            'categories' => $this->db->findAll('categories', [], ['order' => 'id ASC']),
            'tags' => $this->db->findAll('tags', [], ['order' => 'id DESC', 'limit' => 30]),
            'current_page' => 'page',
            'layout_context' => 'page',
        ]);
    }
}
