<?php
namespace EnixExtension\AiContentCenter;

require_once __DIR__.'/ProviderRegistry.php';
require_once __DIR__.'/AiProviderClientInterface.php';
require_once __DIR__.'/GeminiInteractionsClient.php';
require_once __DIR__.'/OpenRouterClient.php';
require_once __DIR__.'/OpenAICompatibleClient.php';
require_once __DIR__.'/CohereClient.php';
require_once __DIR__.'/AnthropicClient.php';
require_once __DIR__.'/SingleRequestTransport.php';

use RuntimeException;

final class AiProviderFactory
{
    public static function create(array $settings): AiProviderClientInterface
    {
        $settings=ProviderRegistry::runtime($settings);
        $transport=!empty($settings['single_request'])?new SingleRequestTransport(max(20,min(300,(int)($settings['request_timeout'] ?? 120)))):null;
        return match ((string)($settings['provider_driver'] ?? '')) {
            'gemini' => new GeminiInteractionsClient($settings,$transport),
            'openrouter' => new OpenRouterClient($settings,$transport),
            'openai' => new OpenAICompatibleClient($settings,$transport),
            'cohere' => new CohereClient($settings,$transport),
            'anthropic' => new AnthropicClient($settings,$transport),
            default => throw new RuntimeException('Неизвестный драйвер AI-провайдера.'),
        };
    }
    public static function providerId(array $settings): string { return ProviderRegistry::normalize((string)($settings['provider'] ?? 'openrouter')); }
    public static function title(array $settings): string { return ProviderRegistry::title(self::providerId($settings)); }
}
