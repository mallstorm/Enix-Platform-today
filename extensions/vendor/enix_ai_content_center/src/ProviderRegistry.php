<?php
namespace EnixExtension\AiContentCenter;

final class ProviderRegistry
{
    /** @return array<string,array<string,mixed>> */
    public static function all(): array
    {
        return [
            'openrouter'=>[
                'title'=>'OpenRouter','driver'=>'openrouter','api_base'=>'https://openrouter.ai/api/v1','env'=>'OPENROUTER_API_KEY',
                'planner_model'=>'openrouter/free','writer_model'=>'openrouter/free','critic_model'=>'openrouter/free','fallback_model'=>'',
                'description'=>'Единый каталог бесплатных и платных моделей разных компаний.','catalog'=>true,'billing'=>'mixed','featured'=>true,
            ],
            'gemini'=>[
                'title'=>'Google Gemini','driver'=>'gemini','api_base'=>'https://generativelanguage.googleapis.com/v1beta','env'=>'GEMINI_API_KEY',
                'planner_model'=>'gemini-3.6-flash','writer_model'=>'gemini-3.6-flash','critic_model'=>'gemini-3.5-flash','fallback_model'=>'gemini-3.5-flash-lite',
                'description'=>'Нативный Gemini Developer API с Google Search grounding.','catalog'=>true,'billing'=>'mixed','featured'=>true,
            ],
            'groq'=>[
                'title'=>'GroqCloud','driver'=>'openai','api_base'=>'https://api.groq.com/openai/v1','env'=>'GROQ_API_KEY',
                'planner_model'=>'llama-3.1-8b-instant','writer_model'=>'llama-3.1-8b-instant','critic_model'=>'llama-3.1-8b-instant','fallback_model'=>'',
                'description'=>'Очень быстрый OpenAI-совместимый API; бесплатный developer tier и платные лимиты.','catalog'=>true,'billing'=>'account','featured'=>true,
            ],
            'mistral'=>[
                'title'=>'Mistral AI','driver'=>'openai','api_base'=>'https://api.mistral.ai/v1','env'=>'MISTRAL_API_KEY',
                'planner_model'=>'mistral-small-latest','writer_model'=>'mistral-small-latest','critic_model'=>'mistral-small-latest','fallback_model'=>'',
                'description'=>'Европейский провайдер, OpenAI-совместимый Chat API.','catalog'=>true,'billing'=>'mixed','featured'=>true,
            ],
            'deepseek'=>[
                'title'=>'DeepSeek','driver'=>'openai','api_base'=>'https://api.deepseek.com','env'=>'DEEPSEEK_API_KEY',
                'planner_model'=>'deepseek-v4-flash','writer_model'=>'deepseek-v4-flash','critic_model'=>'deepseek-v4-pro','fallback_model'=>'deepseek-v4-flash',
                'description'=>'Недорогие модели для длинного текста и reasoning.','catalog'=>true,'billing'=>'paid','featured'=>true,
            ],
            'together'=>[
                'title'=>'Together AI','driver'=>'openai','api_base'=>'https://api.together.ai/v1','env'=>'TOGETHER_API_KEY',
                'planner_model'=>'openai/gpt-oss-20b','writer_model'=>'openai/gpt-oss-20b','critic_model'=>'openai/gpt-oss-120b','fallback_model'=>'',
                'description'=>'Большой выбор открытых моделей и OpenAI-совместимый API.','catalog'=>true,'billing'=>'paid',
            ],
            'cerebras'=>[
                'title'=>'Cerebras Inference','driver'=>'openai','api_base'=>'https://api.cerebras.ai/v1','env'=>'CEREBRAS_API_KEY',
                'planner_model'=>'gpt-oss-120b','writer_model'=>'gpt-oss-120b','critic_model'=>'gpt-oss-120b','fallback_model'=>'',
                'description'=>'Высокоскоростной OpenAI-совместимый inference API.','catalog'=>true,'billing'=>'mixed',
            ],
            'cloudflare'=>[
                'title'=>'Cloudflare Workers AI','driver'=>'openai','api_base'=>'https://api.cloudflare.com/client/v4/accounts/{account_id}/ai/v1','env'=>'CLOUDFLARE_API_TOKEN',
                'planner_model'=>'@cf/openai/gpt-oss-20b','writer_model'=>'@cf/openai/gpt-oss-20b','critic_model'=>'@cf/openai/gpt-oss-20b','fallback_model'=>'',
                'description'=>'Workers AI с ежедневной бесплатной квотой и оплатой сверх неё.','catalog'=>true,'billing'=>'mixed','requires_account_id'=>true,
                'account_env'=>'CLOUDFLARE_ACCOUNT_ID','models_path'=>'cloudflare-search',
            ],
            'cohere'=>[
                'title'=>'Cohere','driver'=>'cohere','api_base'=>'https://api.cohere.com','env'=>'COHERE_API_KEY',
                'planner_model'=>'command-a-03-2025','writer_model'=>'command-a-03-2025','critic_model'=>'command-a-03-2025','fallback_model'=>'',
                'description'=>'Command-модели, RAG, structured outputs и trial/production keys.','catalog'=>true,'billing'=>'mixed',
            ],
            'huggingface'=>[
                'title'=>'Hugging Face Inference Providers','driver'=>'openai','api_base'=>'https://router.huggingface.co/v1','env'=>'HF_TOKEN',
                'planner_model'=>'openai/gpt-oss-120b:fastest','writer_model'=>'openai/gpt-oss-120b:fastest','critic_model'=>'openai/gpt-oss-120b:fastest','fallback_model'=>'',
                'description'=>'Один HF token для множества inference-провайдеров и моделей.','catalog'=>true,'billing'=>'mixed',
            ],
            'openai'=>[
                'title'=>'OpenAI API','driver'=>'openai','api_base'=>'https://api.openai.com/v1','env'=>'OPENAI_API_KEY',
                'planner_model'=>'gpt-5-mini','writer_model'=>'gpt-5-mini','critic_model'=>'gpt-5-mini','fallback_model'=>'',
                'description'=>'Официальный OpenAI API для коммерческих и production-сценариев.','catalog'=>true,'billing'=>'paid',
                'max_tokens_parameter'=>'max_completion_tokens',
            ],
            'anthropic'=>[
                'title'=>'Anthropic Claude','driver'=>'anthropic','api_base'=>'https://api.anthropic.com/v1','env'=>'ANTHROPIC_API_KEY',
                'planner_model'=>'','writer_model'=>'','critic_model'=>'','fallback_model'=>'',
                'description'=>'Claude Messages API для длинных материалов и сильной редакторской критики.','catalog'=>true,'billing'=>'paid',
            ],
            'xai'=>[
                'title'=>'xAI Grok','driver'=>'openai','api_base'=>'https://api.x.ai/v1','env'=>'XAI_API_KEY',
                'planner_model'=>'grok-4.5','writer_model'=>'grok-4.5','critic_model'=>'grok-4.5','fallback_model'=>'',
                'description'=>'Grok Chat Completions API, tools и актуальные модели xAI.','catalog'=>true,'billing'=>'paid',
            ],
            'custom'=>[
                'title'=>'Свой OpenAI-compatible API','driver'=>'openai','api_base'=>'','env'=>'AICC_CUSTOM_API_KEY',
                'planner_model'=>'','writer_model'=>'','critic_model'=>'','fallback_model'=>'',
                'description'=>'Любой сервер с совместимыми /chat/completions и /models.','catalog'=>true,'billing'=>'custom','customizable'=>true,
            ],
        ];
    }

    public static function has(string $id): bool { return isset(self::all()[strtolower(trim($id))]); }
    public static function get(string $id): array { return self::all()[strtolower(trim($id))] ?? self::all()['openrouter']; }
    public static function normalize(string $id): string
    {
        $id=strtolower(trim($id));
        return self::has($id)?$id:'openrouter';
    }
    /** @return array<int,string> */
    public static function ids(): array { return array_keys(self::all()); }
    public static function title(string $id): string { return (string)(self::get($id)['title'] ?? $id); }

    public static function runtime(array $settings, ?string $provider=null): array
    {
        $provider=self::normalize($provider ?? (string)($settings['provider'] ?? 'openrouter'));
        $def=self::get($provider);
        $prefix=$provider.'_';
        $settings['provider']=$provider;
        $settings['provider_title']=$provider==='custom' && trim((string)($settings['custom_title'] ?? ''))!=='' ? trim((string)$settings['custom_title']) : (string)$def['title'];
        $settings['provider_driver']=(string)$def['driver'];
        foreach (['api_base','api_key','planner_model','writer_model','critic_model','fallback_model','account_id'] as $name) {
            $settings[$name]=(string)($settings[$prefix.$name] ?? ($def[$name] ?? ''));
        }
        $settings['architect_enabled']=!array_key_exists($prefix.'architect_enabled',$settings) || !empty($settings[$prefix.'architect_enabled']);
        $settings['writer_enabled']=!array_key_exists($prefix.'writer_enabled',$settings) || !empty($settings[$prefix.'writer_enabled']);
        $settings['critic_enabled']=!array_key_exists($prefix.'critic_enabled',$settings) || !empty($settings[$prefix.'critic_enabled']);
        $settings['planner_enabled']=$settings['architect_enabled'];
        $settings['test_model']=$settings['architect_enabled'] && trim((string)$settings['planner_model'])!==''
            ? (string)$settings['planner_model']
            : ($settings['writer_enabled'] && trim((string)$settings['writer_model'])!==''
                ? (string)$settings['writer_model']
                : (string)$settings['critic_model']);
        $settings['api_base']=self::resolveApiBase($settings['api_base'],$settings['account_id']);
        $settings['grounding_enabled']=$provider==='gemini'
            ? !empty($settings['gemini_grounding_enabled'])
            : ($provider==='openrouter' ? !empty($settings['openrouter_web_search_enabled']) : false);
        $settings['max_tokens_parameter']=(string)($def['max_tokens_parameter'] ?? 'max_tokens');
        $settings['chat_path']=$provider==='custom' ? (string)($settings['custom_chat_path'] ?? '/chat/completions') : (string)($def['chat_path'] ?? '/chat/completions');
        $settings['models_path']=$provider==='custom' ? (string)($settings['custom_models_path'] ?? '/models') : (string)($def['models_path'] ?? '/models');
        return $settings;
    }

    public static function resolveApiBase(string $base,string $accountId=''): string
    {
        return str_replace('{account_id}',rawurlencode(trim($accountId)),$base);
    }
}
