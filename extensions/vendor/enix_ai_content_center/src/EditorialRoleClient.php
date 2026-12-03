<?php
declare(strict_types=1);
namespace EnixExtension\AiContentCenter;

/** Keeps credentials server-side; role routing uses existing provider profiles. ACC 3.0: per-agent provider/model, budget ledger context. */
final class EditorialRoleClient implements AiProviderClientInterface
{
    private array $clients=[];
    public function __construct(private array $settings,private array $routes=[],private $factory=null,private ?EditorialBudget $budget=null,private int $channel=0,private array $automation=[],private $beforeRequest=null,private array $models=[],private int $projectId=0) {}
    /** @return array<int,string> role followed by its fallback role, if any. */
    private static function chain(string $role): array { $f=EditorialAgents::fallbackRole($role);return $f?[$role,$f]:[$role]; }
    private function route(string $role): ?string { foreach (self::chain($role) as $r) { if (!empty($this->routes[$r])) { return (string)$this->routes[$r]; } }return null; }
    private function modelOverride(string $role): string { foreach (self::chain($role) as $r) { if (!empty($this->models[$r])) { return (string)$this->models[$r]; } }return ''; }
    private function runtime(string $role): array { return ProviderRegistry::runtime($this->settings,$this->route($role)); }
    private function client(array $runtime): AiProviderClientInterface
    {
        if (!empty($runtime['single_request'])) { return $this->factory?($this->factory)($runtime):AiProviderFactory::create($runtime); }
        $id=$runtime['provider'];return $this->clients[$id] ??= $this->factory?($this->factory)($runtime):AiProviderFactory::create($runtime);
    }
    public function interact(string $input,array $options=[]): array
    {
        if ($this->beforeRequest) { ($this->beforeRequest)(); }
        $reservation=0;
        $role=(string)($options['_role'] ?? 'planner');unset($options['_role']);$runtime=$this->runtime($role);
        $override=$this->modelOverride($role);
        if ($override!=='') { $options['model']=$override; }
        elseif ($this->route($role)!==null || empty($options['model'])) { $options['model']=$runtime[match($role){'writer'=>'writer_model','critic','factcheck'=>'critic_model',default=>'planner_model'}]; }
        if ($this->budget) {
            $runtime['single_request']=true;$runtime['max_attempts']=1;$runtime['openrouter_auto_fallback_enabled']=false;$runtime['fallback_model']='';
            $options['max_continuations']=0;$options['structured_recovery_attempts']=0;$options['max_output_tokens']=max(256,min(32768,(int)($options['max_output_tokens'] ?? 8000)));
            $runtime['input_price_per_million']=(float)$this->automation['input_price'];
            $runtime['output_price_per_million']=(float)$this->automation['output_price'];
            $inputUpper=strlen($input)+strlen(json_encode($options,JSON_THROW_ON_ERROR));
            $quote=$inputUpper/1000000*$runtime['input_price_per_million']+(int)$options['max_output_tokens']/1000000*$runtime['output_price_per_million'];
            $reservation=$this->budget->reserve($this->channel,$quote,null,$this->projectId,EditorialAgents::agentOfRole($role),$inputUpper+(int)$options['max_output_tokens'],(string)($options['model'] ?? ''));
        }
        try { $result=$this->client($runtime)->interact($input,$options); }

        catch (AiProviderApiException $e) {
            $fallback=trim((string)($runtime['fallback_model'] ?? ''));
            if ($this->budget) { $this->budget->settle($reservation,null);throw $e; }
            if ($fallback==='' || $fallback===($options['model'] ?? '') || $e->getCode()===429) { throw $e; }
            $options['model']=$fallback;$result=$this->client($runtime)->interact($input,$options);
        }
        catch (\Throwable $e) { if ($this->budget) { $this->budget->settle($reservation,null); }throw $e; }
        $u=(array)($result['usage'] ?? []);$result['estimated_cost']=((int)($u['input_tokens'] ?? 0)/1000000)*(float)($runtime['input_price_per_million'] ?? 0)+((int)($u['output_tokens'] ?? 0)/1000000)*(float)($runtime['output_price_per_million'] ?? 0);
        if ($this->budget) { $known=isset($u['input_tokens'],$u['output_tokens']);$this->budget->settle($reservation,$known?$result['estimated_cost']:null,$known?$u:null); }
        $result['provider_id']=$runtime['provider'];return $result;
    }
    public function groundingFor(string $role): bool { return !empty($this->runtime($role)['grounding_enabled']); }
    public function providerId(): string { return (string)$this->runtime('planner')['provider']; }
    public function providerTitle(): string { return ProviderRegistry::title($this->providerId()); }
    public function testConnection(): array { return $this->client($this->runtime('planner'))->testConnection(); }
    public function listAvailableTextModels(): array { return $this->client($this->runtime('planner'))->listAvailableTextModels(); }
    public function listAvailableModelCatalog(): array { return $this->client($this->runtime('planner'))->listAvailableModelCatalog(); }
}
