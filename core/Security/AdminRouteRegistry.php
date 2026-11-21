<?php
namespace Enix\Security;

use ReflectionMethod;

/**
 * Explicit administrative action policy. A public controller method is not a
 * route merely because it exists: its action name must be present in this
 * registry and, when a controller supplies allowedActions(), in that list too.
 */
final class AdminRouteRegistry
{
    /** @var list<string> */
    private const READ_ONLY = [
        'index','view','preview','stats','history','report','download','download_report',
        'download_playlist','download_table','attachment','poll','queuePoll','overview',
        'scan','conflicts','migrations','code','database','templates','assets','routes',
        'updates','logs','release','cleanup','quarantine','final_audit','performance',
        'image_thumbs','antivirus','marketplace','source','robots','sitemap','nofollow',
        'dle','sql','csv','wordpress','rss','cloudflare','cloud_backup'
    ];

    /** @var list<string> */
    private const FORM_ACTIONS = [
        'create','edit','settings','builder','emails','upload','process','test','flush',
        'save_source','save_rule','reply','assign','close','bulk_inbox','queue_action',
        'notifications_read','notifications_clear','icrawl_check','icrawl_create_source',
        'icrawl_rerun','icrawl_export_report','toggle_super','create_plan','execute_plan',
        'safe_clean','restore_quarantine','super_clean','protect','repair_mirror','mirror',
        'replay','resolve_conflict','heartbeat','apply','accept_checksums','rollback'
    ];

    /** @var array<string,list<string>> Controller short-name => mixed GET/POST actions. */
    private const MIXED_METHODS = [
        // These screens render through GET and submit their own protected forms
        // back to the same controller action through POST.
        'ComponentsController' => ['marketplace'],
        'DiagnosticsController' => ['quarantine'],
        'ImportController' => ['source', 'csv', 'rss'],
        'IntegrationsController' => ['cloud_backup', 'cloudflare'],
        'PostsController' => ['preview'],
        'SeoController' => ['robots', 'sitemap', 'nofollow'],
        'UtilitiesController' => ['antivirus', 'image_thumbs'],
    ];

    /**
     * Controller-scoped mutations. These actions must be explicitly known and
     * POST-only without making same-named actions in unrelated controllers
     * mutations by accident.
     *
     * @var array<string,list<string>>
     */
    private const CONTROLLER_MUTATION_ONLY = [
        'FailoverController' => [
            'save_pulse_settings',
            'heartbeat',
            'mirror',
            'repair_mirror',
            'replay',
            'protect',
            'cleanup_corrupt',
            'resolve_conflict',
        ],
        // `cleanup` is a read-only diagnostics page in another controller, but
        // in RSS Inbound it is a destructive maintenance command and must be
        // POST-only. Controller scoping prevents the two meanings colliding.
        'RssInboundController' => ['cleanup', 'notifications_read', 'notifications_clear'],
        // State-changing commands that previously ran on a plain GET (CSRF-able via <img>/link).
        'SupportController' => ['assign'],
        'TelegramNotificationsController' => ['test', 'flush'],
    ];

    private const MUTATION_ONLY = [
        'delete','delete_moderator','hard_delete','restore','move','merge','split','ban',
        'approve','reject','reviewed','resolved','dismissed','bulk','reorder','clear',
        'clear_cache','repair_cache_directories','optimize','repair','optimize_tables',
        'repair_tables','create_baseline','remove_baseline','reset_defaults','publish',
        'hide','pin','unpin','open','toggle_source','delete_source','import_source',
        'run_now','publish_due','toggle_rule','delete_rule','seed_rules','cleanup_corrupt',
        'clear_logs','migrate_legacy','icrawl_delete_report','icrawl_clear_history',
        'delete_report','upload_image','refresh','close','process'
    ];

    /**
     * @return array{ok:bool,status:int,reason:string,mutation:bool}
     */
    public static function authorize(object $controller, string $action, string $method): array
    {
        $action = trim($action);
        $method = strtoupper($method);
        if ($action === '' || str_starts_with($action, '__')) {
            return self::deny(404, 'unregistered_action');
        }

        $controllerName = (new \ReflectionClass($controller))->getShortName();
        $controllerMutations = self::CONTROLLER_MUTATION_ONLY[$controllerName] ?? [];
        $known = array_values(array_unique(array_merge(
            self::READ_ONLY,
            self::FORM_ACTIONS,
            self::MUTATION_ONLY,
            $controllerMutations
        )));
        if (!in_array($action, $known, true)) {
            return self::deny(404, 'unregistered_action');
        }
        if (!method_exists($controller, $action)) {
            return self::deny(404, 'missing_action');
        }
        $reflection = new ReflectionMethod($controller, $action);
        if (!$reflection->isPublic() || $reflection->isConstructor() || $reflection->isDestructor()) {
            return self::deny(404, 'non_route_method');
        }
        if (method_exists($controller, 'allowedActions')) {
            $allowed = array_map('strval', (array)$controller->allowedActions());
            if (!in_array($action, $allowed, true)) {
                return self::deny(404, 'controller_policy_denied');
            }
        }

        $mixedMethod = in_array($action, self::MIXED_METHODS[$controllerName] ?? [], true);
        $controllerMutation = in_array($action, $controllerMutations, true);

        $mutation = in_array($action, self::MUTATION_ONLY, true)
            || $controllerMutation
            || ($method !== 'GET' && in_array($action, self::FORM_ACTIONS, true))
            || ($method !== 'GET' && ($action === 'index' || $mixedMethod));

        if ((in_array($action, self::MUTATION_ONLY, true) || $controllerMutation) && $method !== 'POST') {
            return self::deny(405, 'post_required', true);
        }
        if (!in_array($method, ['GET', 'POST'], true)) {
            return self::deny(405, 'method_not_allowed', $mutation);
        }
        if ($method === 'POST'
            && in_array($action, self::READ_ONLY, true)
            && $action !== 'index'
            && !$mixedMethod
            && !$controllerMutation
        ) {
            return self::deny(405, 'read_only_action');
        }
        return ['ok' => true, 'status' => 200, 'reason' => '', 'mutation' => $mutation];
    }

    /** @return array{ok:false,status:int,reason:string,mutation:bool} */
    private static function deny(int $status, string $reason, bool $mutation = false): array
    {
        return ['ok' => false, 'status' => $status, 'reason' => $reason, 'mutation' => $mutation];
    }
}
