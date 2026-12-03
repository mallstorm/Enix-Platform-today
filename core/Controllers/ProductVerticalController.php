<?php
namespace Enix\Controllers;

use Enix\Services\ProductVerticalRuntimeCatalogService;
use Throwable;

/**
 * Enix Platform — публичный продуктовый слой профильных вертикалей.
 * Даёт единый контракт: список → карточка → форма → заявка → lead-center.
 * Preview sample_items не попадают в production runtime.
 */
final class ProductVerticalController extends BaseController
{
    private ?ProductVerticalRuntimeCatalogService $catalog = null;

    private function catalog(): ProductVerticalRuntimeCatalogService
    {
        if ($this->catalog === null) {
            $this->catalog = new ProductVerticalRuntimeCatalogService($this->db, defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2));
        }
        return $this->catalog;
    }

    public function indexAction(): void
    {
        $slug = $this->verticalSlug();
        $definition = $this->catalog()->get($slug);
        if (!$definition) {
            http_response_code(404);
            $this->render('404', ['hide_sidebar' => true, 'layout_context' => 'product_vertical']);
            return;
        }

        $items = $this->catalog()->items($slug, 36);
        $this->setMeta($this->metaForList($slug, $definition));

        $this->render('product_vertical/index', [
            'current_page' => 'product_vertical_' . $slug,
            'layout_context' => 'product_vertical',
            'hide_sidebar' => true,
            'vertical_slug' => $slug,
            'definition' => $definition,
            'items' => $items,
            'filters' => (array)($definition['filters'] ?? []),
            'flash_messages' => $this->getFlash(),
            'category_slug' => (string)$this->param('category', ''),
        ]);
    }

    public function detailAction(): void
    {
        $slug = $this->verticalSlug();
        $definition = $this->catalog()->get($slug);
        $itemSlug = trim((string)($this->param('slug', '') ?: $this->param('id', '')));
        if (!$definition || $itemSlug === '') {
            http_response_code(404);
            $this->render('404', ['hide_sidebar' => true, 'layout_context' => 'product_vertical']);
            return;
        }

        $item = $this->catalog()->item($slug, $itemSlug);
        if (!$item) {
            http_response_code(404);
            $this->render('404', [
                'current_page' => 'product_vertical_404',
                'layout_context' => 'product_vertical',
                'hide_sidebar' => true,
            ]);
            return;
        }

        $this->setMeta($this->metaForItem($slug, $definition, $item));

        $this->render('product_vertical/detail', [
            'current_page' => 'product_vertical_' . $slug,
            'layout_context' => 'product_vertical',
            'hide_sidebar' => true,
            'vertical_slug' => $slug,
            'definition' => $definition,
            'item' => $item,
            'flash_messages' => $this->getFlash(),
            'published' => true,
            'related_items' => array_values(array_filter($this->catalog()->items($slug, 6), static function (array $candidate) use ($item): bool {
                return (string)($candidate['slug'] ?? '') !== (string)($item['slug'] ?? '');
            })),
        ]);
    }

    public function submitAction(): void
    {
        $slug = $this->verticalSlug();
        $definition = $this->catalog()->get($slug);
        if (!$definition) {
            http_response_code(404);
            $this->render('404', ['hide_sidebar' => true, 'layout_context' => 'product_vertical']);
            return;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->redirect(url((string)($definition['base_url'] ?? ('/' . $slug))));
            return;
        }

        if (!$this->verifyCsrf()) {
            $this->flash('error', 'Сессия формы устарела. Обновите страницу и отправьте заявку повторно.');
            $this->redirect($this->returnUrl($definition));
            return;
        }

        $payload = $_POST;
        $payload['item_id'] = (int)($this->param('id', 0) ?: ($_POST['item_id'] ?? 0));
        $payload['workflow'] = (string)($_POST['workflow'] ?? ((array)($definition['lead_workflows'] ?? []))[0] ?? 'lead');

        try {
            $result = $this->catalog()->saveLead($slug, $payload);
        } catch (Throwable $e) {
            $result = ['ok' => false, 'message' => 'Не удалось сохранить заявку. Попробуйте позже.'];
        }

        $this->flash(!empty($result['ok']) ? 'success' : 'error', (string)($result['message'] ?? 'Заявка обработана.'));
        if (!empty($result['ok'])) {
            $this->redirect(url('/product-vertical-success/' . rawurlencode($slug) . '?lead=' . urlencode((string)($result['id'] ?? ''))));
            return;
        }
        $this->redirect($this->returnUrl($definition));
    }

    public function successAction(): void
    {
        $slug = $this->verticalSlug();
        $definition = $this->catalog()->get($slug);
        if (!$definition) {
            http_response_code(404);
            $this->render('404', ['hide_sidebar' => true, 'layout_context' => 'product_vertical']);
            return;
        }
        $this->setMeta([
            'title' => 'Заявка принята — ' . (string)($definition['title'] ?? 'Enix Platform'),
            'description' => 'Заявка сохранена и передана администратору.',
            'canonical' => url('/product-vertical-success/' . $slug),
            'og_type' => 'website',
            'og_image' => $this->ogImage(),
        ]);
        $this->render('product_vertical/success', [
            'current_page' => 'product_vertical_success',
            'layout_context' => 'product_vertical',
            'hide_sidebar' => true,
            'vertical_slug' => $slug,
            'definition' => $definition,
            'flash_messages' => $this->getFlash(),
        ]);
    }

    private function verticalSlug(): string
    {
        return preg_replace('/[^a-z0-9_-]/i', '', (string)$this->param('vertical', '')) ?: 'catalog';
    }

    /** @param array<string,mixed> $definition @return array<string,string> */
    private function metaForList(string $slug, array $definition): array
    {
        $title = (string)($definition['title'] ?? $slug);
        return [
            'title' => $title . ' — публичная вертикаль Enix Platform',
            'description' => 'Готовая продуктовая вертикаль: список, карточки, фильтры, форма заявки, SEO и мобильная адаптация.',
            'canonical' => url((string)($definition['base_url'] ?? ('/' . $slug))),
            'og_title' => $title,
            'og_description' => 'Публичный фронт и бизнес-сценарии вертикали готовы к использованию.',
            'og_type' => 'website',
            'og_image' => $this->ogImage(),
        ];
    }

    /** @param array<string,mixed> $definition @param array<string,mixed> $item @return array<string,string> */
    private function metaForItem(string $slug, array $definition, array $item): array
    {
        $title = (string)($item['title'] ?? $definition['title'] ?? $slug);
        $description = trim(strip_tags((string)($item['description'] ?? '')));
        return [
            'title' => $title . ' — ' . (string)($definition['title'] ?? 'Enix Platform'),
            'description' => mb_substr($description !== '' ? $description : 'Карточка профильной вертикали Enix Platform.', 0, 160, 'UTF-8'),
            'canonical' => url((string)($item['url'] ?? (($definition['base_url'] ?? '/') . '/' . $slug))),
            'og_title' => $title,
            'og_description' => mb_substr($description !== '' ? $description : 'Карточка профильной вертикали.', 0, 160, 'UTF-8'),
            'og_type' => (string)($definition['schema_org'] ?? 'article'),
            'og_image' => (string)($item['image_url'] ?? '') ?: $this->ogImage(),
        ];
    }

    /** @param array<string,mixed> $definition */
    private function returnUrl(array $definition): string
    {
        $target = (string)($_POST['return_url'] ?? '');
        if (str_starts_with($target, '/') && !str_starts_with($target, '//')
            && !preg_match('#[\r\n\\\\]#', $target)
            && !str_starts_with($target, '/product-vertical-lead/')) {
            return $target;
        }
        return url((string)($definition['base_url'] ?? '/'));
    }

    private function ogImage(): string
    {
        return url('/assets/branding/enix-og.png');
    }
}
