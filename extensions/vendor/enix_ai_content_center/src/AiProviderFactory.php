<?php
namespace EnixExtension\AiContentCenter;

require_once __DIR__.'/ProviderRegistry.php';
require_once __DIR__.'/AiProviderClientInterface.php';
require_once __DIR__.'/GeminiInteractionsClient.php';
require_once __DIR__.'/OpenRouterClient.php';
require_once __DIR__.'/OpenAICompatibleClient.php';
require_once __DIR__.'/CohereClient.php';
require_once __DIR__.'/AnthropicClient.php';

use RuntimeException;

final class AiProviderFactory
{
    public static function create(array $settings): AiProviderClientInterface
    {
        $settings=ProviderRegistry::runtime($settings);
        return match ((string)($settings['provider_driver'] ?? '')) {
            'gemini' => new GeminiInteractionsClient($settings),
            'openrouter' => new OpenRouterClient($settings),
            'openai' => new OpenAICompatibleClient($settings),
            'cohere' => new CohereClient($settings),
            'anthropic' => new AnthropicClient($settings),
            default => throw new RuntimeException('Неизвестный драйвер AI-провайдера.'),
        };
    }
    public static function providerId(array $settings): string { return ProviderRegistry::normalize((string)($settings['provider'] ?? 'openrouter')); }
    public static function title(array $settings): string { return ProviderRegistry::title(self::providerId($settings)); }
}
