<?php
declare(strict_types=1);
namespace EnixExtension\AiContentCenter;
use RuntimeException;

/**
 * ACC 3.0 agent registry. Seven logical agents; several may share one model.
 * Credentials never live here: a role only selects a Provider Hub profile and, optionally, a model name.
 */
final class EditorialAgents
{
    /** agent => [label, client role (null = deterministic, no AI call), fallback role]. */
    public const AGENTS=[
        'researcher' =>['Исследователь','research',null],
        'architect'  =>['Архитектор','planner',null],
        'author'     =>['Автор','writer',null],
        'critic'     =>['Критик / редактор','critic',null],
        'factchecker'=>['Фактчекер','factcheck','critic'],
        'seo'        =>['SEO-редактор','seo','planner'],
        'publisher'  =>['Публикатор',null,null],
    ];
    /** Pipeline stage => agent that is accountable for it. */
    public const STAGES=[
        'research'=>'researcher','editorial_discovery'=>'researcher',
        'brief'=>'architect','cluster_plan'=>'architect','outline'=>'architect',
        'writing'=>'author','revision'=>'author','revision_1'=>'author','revision_2'=>'author','revision_3'=>'author',
        'claims'=>'factchecker','factcheck'=>'factchecker','final_verification'=>'factchecker',
        'critique'=>'critic','quality'=>'critic',
        'seo'=>'seo',
    ];
    public static function roles(): array { $r=[];foreach (self::AGENTS as $a) { if ($a[1]!==null) { $r[]=$a[1]; } }return $r; }
    public static function agentOfRole(string $role): string
    {
        foreach (self::AGENTS as $agent=>$def) { if ($def[1]===$role) { return $agent; } }
        return 'architect';
    }
    public static function roleForStage(string $stage): string
    {
        $agent=self::STAGES[$stage] ?? 'architect';
        return self::AGENTS[$agent][1] ?? 'planner';
    }
    public static function fallbackRole(string $role): ?string
    {
        foreach (self::AGENTS as $def) { if ($def[1]===$role) { return $def[2]; } }
        return null;
    }
    public static function agentOfStage(string $stage): string { return self::STAGES[$stage] ?? 'architect'; }
    public static function label(string $agent): string { return self::AGENTS[$agent][0] ?? $agent; }
    public static function validModel(string $model): bool { return $model==='' || (bool)preg_match('#^[A-Za-z0-9][A-Za-z0-9._:/@+\-]{0,189}$#',$model); }

    /** Validates admin input for per-agent routing: providers, optional model names, per-agent USD limits. */
    public static function fromInput(array $input): array
    {
        $providers=[];$models=[];$limits=[];
        foreach (self::roles() as $role) {
            $provider=trim((string)($input[$role.'_provider'] ?? ''));
            if ($provider!=='' && !ProviderRegistry::has($provider)) { throw new RuntimeException('Неизвестный провайдер роли: '.$role.'.'); }
            $providers[$role]=$provider;
            $model=trim((string)($input[$role.'_model'] ?? ''));
            if (!self::validModel($model)) { throw new RuntimeException('Недопустимое имя модели роли: '.$role.'.'); }
            $models[$role]=$model;
            $raw=$input[$role.'_day_usd'] ?? '';
            if ($raw!=='' && $raw!==null) {
                $value=filter_var($raw,FILTER_VALIDATE_FLOAT);
                if ($value===false || !is_finite($value) || $value<0 || $value>100000) { throw new RuntimeException('Недопустимый дневной лимит агента: '.$role.'.'); }
                $limits[$role]=$value;
            }
        }
        return ['providers'=>$providers,'models'=>$models,'agent_day_usd'=>$limits];
    }
}
