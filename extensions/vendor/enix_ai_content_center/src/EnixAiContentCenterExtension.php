<?php
namespace EnixExtension\AiContentCenter;

use Enix\Database\ActiveDatabaseRegistry;
use Enix\Extensions\EnixExtensionInterface;
use Enix\Extensions\ExtensionRegistry;

require_once __DIR__ . '/Text.php';
require_once __DIR__ . '/ProviderRegistry.php';
require_once __DIR__ . '/AiProviderApiException.php';
require_once __DIR__ . '/AiPipelineControlException.php';
require_once __DIR__ . '/AiContentSecretVault.php';
require_once __DIR__ . '/AiProviderClientInterface.php';
require_once __DIR__ . '/GeminiInteractionsClient.php';
require_once __DIR__ . '/OpenRouterClient.php';
require_once __DIR__ . '/NativeClientSupport.php';
require_once __DIR__ . '/OpenAICompatibleClient.php';
require_once __DIR__ . '/CohereClient.php';
require_once __DIR__ . '/AnthropicClient.php';
require_once __DIR__ . '/AiProviderFactory.php';
require_once __DIR__ . '/PromptLibrary.php';
require_once __DIR__ . '/EditorialArticle.php';
require_once __DIR__ . '/EditorialSourceReader.php';
require_once __DIR__ . '/EditorialOriginality.php';
require_once __DIR__ . '/EditorialAgents.php';
require_once __DIR__ . '/EditorialSanitizer.php';
require_once __DIR__ . '/EditorialDedupe.php';
require_once __DIR__ . '/EditorialStylePreview.php';
require_once __DIR__ . '/EditorialResearch.php';
require_once __DIR__ . '/EditorialEvidence.php';
require_once __DIR__ . '/EditorialRoleClient.php';
require_once __DIR__ . '/EditorialAutomation.php';
require_once __DIR__ . '/EditorialBudget.php';
require_once __DIR__ . '/EditorialService.php';
require_once __DIR__ . '/AiContentRepository.php';
require_once __DIR__ . '/ArticlePipeline.php';
require_once __DIR__ . '/AiContentWorker.php';
require_once __DIR__ . '/AdminRenderer.php';
require_once __DIR__ . '/EditorialDashboard.php';
require_once __DIR__ . '/EditorialRenderer.php';

final class EnixAiContentCenterExtension implements EnixExtensionInterface
{
    private string $rootDir;
    public function __construct(private array $manifest=[], private array $config=[], string $rootDir='')
    {
        $this->rootDir=rtrim(str_replace('\\','/',$rootDir!==''?$rootDir:dirname(__DIR__,5)),'/');
    }
    public function id(): string { return 'enix_ai_content_center'; }
    public function title(): string { return 'AI Content Center'; }

    public function register(ExtensionRegistry $registry): void
    {
        $registry->addAdminPage('workspace','AI Content Center',function(array $context=[]): string {
            if (!ActiveDatabaseRegistry::has()) {
                return '<div class="alert alert-error">Активная база данных не зарегистрирована.</div>';
            }
            $repo=new AiContentRepository(ActiveDatabaseRegistry::get());
            $vault=new AiContentSecretVault($this->rootDir);
            return (new AdminRenderer($this->rootDir,$repo,$vault))->render();
        },[
            'description'=>'Архитектор статей: Provider Hub, OpenRouter, Gemini, Groq, Mistral, бриф, структура, автор, критик, факт-контроль, SEO, версии и очередь.',
            'icon'=>'✦','menu_section'=>'content','menu_title'=>'AI Content Center','menu_badge'=>'AI','menu_badge_tone'=>'ex',
        ]);
        foreach (ProviderRegistry::all() as $providerId=>$definition) {
            $registry->addProvider('ai','aicc_'.$providerId,[
                'title'=>(string)$definition['title'],
                'factory'=>function() use ($providerId): AiProviderClientInterface {
                    $settings=(new AiContentSecretVault($this->rootDir))->load();
                    $settings['provider']=$providerId;
                    return AiProviderFactory::create($settings);
                },
            ]);
        }
    }
}
