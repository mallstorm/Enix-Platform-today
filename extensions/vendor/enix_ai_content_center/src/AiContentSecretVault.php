<?php
namespace EnixExtension\AiContentCenter;

require_once __DIR__.'/ProviderRegistry.php';

use RuntimeException;

final class AiContentSecretVault
{
    private string $dataDir;
    private string $settingsFile;
    private string $keyFile;

    public function __construct(string $rootDir)
    {
        $this->dataDir=rtrim($rootDir,'/\\').'/data/extensions/enix_ai_content_center';
        $this->settingsFile=$this->dataDir.'/settings.enc.json';
        $this->keyFile=rtrim($rootDir,'/\\').'/data/keys/ai_content_center.key';
        $this->ensureDir($this->dataDir,0750);
        $this->ensureDir(dirname($this->keyFile),0700);
    }

    public function defaults(): array
    {
        $settings=['provider'=>'gemini'];
        foreach(ProviderRegistry::all() as $id=>$def){
            $settings[$id.'_api_base']=(string)($def['api_base']??'');
            $settings[$id.'_api_key']='';
            $settings[$id.'_planner_model']=(string)($def['planner_model']??'');
            $settings[$id.'_writer_model']=(string)($def['writer_model']??'');
            $settings[$id.'_critic_model']=(string)($def['critic_model']??'');
            $settings[$id.'_fallback_model']=(string)($def['fallback_model']??'');
            $settings[$id.'_architect_enabled']=true;
            $settings[$id.'_writer_enabled']=true;
            $settings[$id.'_critic_enabled']=true;
            $settings[$id.'_account_id']='';
        }
        return array_replace($settings,[
            'gemini_grounding_enabled'=>true,
            'openrouter_web_search_enabled'=>false,'openrouter_web_max_results'=>5,'openrouter_site_url'=>'','openrouter_app_title'=>'Enix AI Content Center',
            'openrouter_auto_fallback_enabled'=>true,'openrouter_fallback_models_limit'=>3,'openrouter_inline_retry_cap_seconds'=>6,
            'custom_title'=>'Свой OpenAI-compatible API','custom_auth_header'=>'Authorization','custom_auth_prefix'=>'Bearer ','custom_headers_json'=>'','custom_chat_path'=>'/chat/completions','custom_models_path'=>'/models',
            'planner_max_output_tokens'=>3000,'writer_max_output_tokens'=>4500,'critic_max_output_tokens'=>4000,
            'max_continuations'=>3,'continuation_tail_chars'=>6000,'max_revision_cycles'=>2,'quality_threshold'=>82,
            'request_timeout'=>120,'max_attempts'=>3,'worker_stale_timeout_seconds'=>900,'monthly_budget'=>0.0,'input_price_per_million'=>0.0,'output_price_per_million'=>0.0,
            'brand_voice'=>'Профессиональный, точный, полезный, без воды и ложной уверенности.','forbidden_phrases'=>'',
        ]);
    }

    public function load(): array
    {
        $settings=$this->defaults();$vaultError='';
        if(is_file($this->settingsFile)){
            $env=json_decode((string)@file_get_contents($this->settingsFile),true);
            if(is_array($env)&&isset($env['payload'])){
                try{$decoded=json_decode($this->decrypt((array)$env['payload']),true);if(is_array($decoded))$settings=array_replace($settings,$this->migrateLegacyStorage($decoded));}
                catch(\Throwable $e){$vaultError=$e->getMessage();}
            }
        }
        $settings=$this->migrateLegacyModelDefaults($settings);
        // Normalize settings written by 1.1.6-1.2.1, where the UI allowed up to eight models.
        $settings['openrouter_fallback_models_limit']=max(2,min(3,(int)($settings['openrouter_fallback_models_limit']??3)));
        $settings['provider']=ProviderRegistry::normalize((string)($settings['provider']??'openrouter'));
        foreach(ProviderRegistry::all() as $id=>$def){
            $envName=(string)($def['env']??'');$envKey=$envName!==''?trim((string)(getenv($envName)?:'')):'';
            if($envKey!=='')$settings[$id.'_api_key']=$envKey;
            if(!empty($def['account_env'])){$account=trim((string)(getenv((string)$def['account_env'])?:''));if($account!=='')$settings[$id.'_account_id']=$account;}
            $settings[$id.'_api_key_source']=$envKey!==''?'environment':((string)($settings[$id.'_api_key']??'')!==''?'vault':'missing');
            $settings[$id.'_api_key_mask']=$this->mask((string)($settings[$id.'_api_key']??''));
        }
        $settings=$this->applyActiveAliases($settings);
        if($vaultError!=='')$settings['vault_error']=$vaultError;
        return$settings;
    }

    /** @param string|array<string,string>|null $newApiKeys */
    public function save(array $input,string|array|null $newApiKeys=null):array
    {
        $current=$this->load();$provider=ProviderRegistry::normalize((string)($input['provider']??$current['provider']??'gemini'));
        $input['provider']=$provider;$input=$this->mapGenericInputToProvider($input,$provider);
        $settings=$this->defaults();$secretKeys=array_map(static fn(string$id):string=>$id.'_api_key',ProviderRegistry::ids());
        foreach(array_keys($settings)as$key){
            if(in_array($key,$secretKeys,true)){$settings[$key]=(string)($current[$key]??'');continue;}
            if(array_key_exists($key,$input))$settings[$key]=$input[$key];elseif(array_key_exists($key,$current))$settings[$key]=$current[$key];
        }
        $boolKeys=['gemini_grounding_enabled','openrouter_web_search_enabled','openrouter_auto_fallback_enabled'];
        foreach(ProviderRegistry::ids() as $id){
            $boolKeys[]=$id.'_architect_enabled';
            $boolKeys[]=$id.'_writer_enabled';
            $boolKeys[]=$id.'_critic_enabled';
        }
        foreach($boolKeys as$boolKey)if(array_key_exists($boolKey,$input))$settings[$boolKey]=!empty($input[$boolKey]);
        $settings['provider']=$provider;
        $settings['max_revision_cycles']=max(0,min(3,(int)$settings['max_revision_cycles']));$settings['quality_threshold']=max(50,min(100,(int)$settings['quality_threshold']));
        $settings['request_timeout']=max(20,min(300,(int)$settings['request_timeout']));$settings['max_attempts']=max(1,min(5,(int)$settings['max_attempts']));$settings['worker_stale_timeout_seconds']=max(120,min(86400,(int)$settings['worker_stale_timeout_seconds']));
        $settings['openrouter_web_max_results']=max(1,min(10,(int)$settings['openrouter_web_max_results']));$settings['openrouter_fallback_models_limit']=max(2,min(3,(int)$settings['openrouter_fallback_models_limit']));
        $settings['openrouter_inline_retry_cap_seconds']=max(0,min(15,(int)$settings['openrouter_inline_retry_cap_seconds']));
        foreach(['planner_max_output_tokens','writer_max_output_tokens','critic_max_output_tokens']as$k)$settings[$k]=max(256,min(65536,(int)$settings[$k]));
        $settings['max_continuations']=max(0,min(5,(int)$settings['max_continuations']));$settings['continuation_tail_chars']=max(1000,min(16000,(int)$settings['continuation_tail_chars']));
        $settings['monthly_budget']=max(0.0,(float)$settings['monthly_budget']);$settings['input_price_per_million']=max(0.0,(float)$settings['input_price_per_million']);$settings['output_price_per_million']=max(0.0,(float)$settings['output_price_per_million']);
        $keys=[];if(is_string($newApiKeys))$keys[$provider.'_api_key']=trim($newApiKeys);elseif(is_array($newApiKeys))foreach($secretKeys as$key)if(array_key_exists($key,$newApiKeys))$keys[$key]=trim((string)$newApiKeys[$key]);
        foreach($secretKeys as$key)if(isset($keys[$key])&&$keys[$key]!=='')$settings[$key]=$keys[$key];
        $settings=$this->migrateLegacyModelDefaults($settings);$plain=json_encode($settings,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);if(!is_string($plain))throw new RuntimeException('Не удалось сериализовать настройки AI Content Center.');
        $packed=json_encode(['version'=>3,'updated_at'=>date('c'),'payload'=>$this->encrypt($plain)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);
        $tmp=$this->settingsFile.'.tmp.'.bin2hex(random_bytes(4));if(@file_put_contents($tmp,$packed,LOCK_EX)===false)throw new RuntimeException('Не удалось записать настройки AI Content Center.');@chmod($tmp,0600);
        if(!@rename($tmp,$this->settingsFile)){@unlink($tmp);throw new RuntimeException('Не удалось заменить файл настроек AI Content Center.');}@chmod($this->settingsFile,0600);return$this->load();
    }

    private function migrateLegacyStorage(array $stored):array
    {
        $provider=ProviderRegistry::normalize((string)($stored['provider']??'gemini'));$stored['provider']=$provider;
        if(!array_key_exists('gemini_api_key',$stored)&&array_key_exists('api_key',$stored))$stored['gemini_api_key']=(string)$stored['api_key'];
        if(!array_key_exists('gemini_api_base',$stored)&&array_key_exists('api_base',$stored))$stored['gemini_api_base']=(string)$stored['api_base'];
        foreach(['planner_model','writer_model','critic_model','fallback_model']as$name){$target='gemini_'.$name;if(!array_key_exists($target,$stored)&&array_key_exists($name,$stored))$stored[$target]=(string)$stored[$name];}
        if(!array_key_exists('gemini_grounding_enabled',$stored)&&array_key_exists('grounding_enabled',$stored))$stored['gemini_grounding_enabled']=!empty($stored['grounding_enabled']);
        foreach(['api_key','api_base','planner_model','writer_model','critic_model','fallback_model','grounding_enabled','api_key_mask','api_key_source']as$legacy)unset($stored[$legacy]);
        return$stored;
    }
    private function mapGenericInputToProvider(array$input,string$provider):array{$prefix=$provider.'_';foreach(['api_base','planner_model','writer_model','critic_model','fallback_model','account_id']as$name)if(array_key_exists($name,$input)&&!array_key_exists($prefix.$name,$input))$input[$prefix.$name]=$input[$name];if(array_key_exists('grounding_enabled',$input)){$target=$provider==='openrouter'?'openrouter_web_search_enabled':'gemini_grounding_enabled';if(!array_key_exists($target,$input))$input[$target]=$input['grounding_enabled'];}return$input;}
    private function applyActiveAliases(array$settings):array{$settings=ProviderRegistry::runtime($settings);$provider=(string)$settings['provider'];$settings['api_key_source']=(string)($settings[$provider.'_api_key_source']??'missing');$settings['api_key_mask']=(string)($settings[$provider.'_api_key_mask']??'не настроен');if($provider==='custom')$settings['provider_title']=trim((string)($settings['custom_title']??''))?:'Свой OpenAI-compatible API';return$settings;}
    private function migrateLegacyModelDefaults(array$settings):array{$map=['gemini-2.5-flash'=>'gemini-3.6-flash','gemini-2.5-flash-preview-09-2025'=>'gemini-3.6-flash','gemini-2.5-flash-preview-05-20'=>'gemini-3.6-flash','gemini-2.0-flash'=>'gemini-3.6-flash','gemini-2.0-flash-001'=>'gemini-3.6-flash','gemini-2.5-flash-lite'=>'gemini-3.5-flash-lite','gemini-2.5-flash-lite-preview-09-2025'=>'gemini-3.5-flash-lite','gemini-2.0-flash-lite'=>'gemini-3.5-flash-lite','gemini-2.0-flash-lite-001'=>'gemini-3.5-flash-lite'];foreach(['gemini_planner_model','gemini_writer_model','gemini_critic_model','gemini_fallback_model']as$key){$current=trim((string)($settings[$key]??''));if(isset($map[$current]))$settings[$key]=$map[$current];}return$settings;}

    public function diagnostics(): array
    {
        $crypto = function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')
            ? 'XChaCha20-Poly1305 (sodium)'
            : (function_exists('openssl_encrypt') ? 'AES-256-GCM (OpenSSL)' : 'недоступна');
        return [
            'data_dir_writable' => is_dir($this->dataDir) && is_writable($this->dataDir),
            'settings_file_exists' => is_file($this->settingsFile),
            'settings_file_readable' => !is_file($this->settingsFile) || is_readable($this->settingsFile),
            'key_file_exists' => is_file($this->keyFile),
            'key_dir_writable' => is_dir(dirname($this->keyFile)) && is_writable(dirname($this->keyFile)),
            'crypto' => $crypto,
        ];
    }

    public function mask(string $key): string
    {
        $key = trim($key);
        if ($key === '') { return 'не настроен'; }
        if (strlen($key) < 10) { return substr($key, 0, 2) . '••••'; }
        return substr($key, 0, 5) . str_repeat('•', 10) . substr($key, -4);
    }

    private function encrypt(string $plain): array
    {
        $key = $this->key();
        $aad = 'enix:ai-content-center:v1';
        if (function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) {
            $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
            $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain, $aad, $nonce, $key);
            return ['alg'=>'xchacha20poly1305','nonce'=>base64_encode($nonce),'data'=>base64_encode($cipher),'tag'=>''];
        }
        if (function_exists('openssl_encrypt')) {
            $nonce = random_bytes(12); $tag = '';
            $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
            if ($cipher === false) { throw new RuntimeException('Ошибка шифрования настроек AI.'); }
            return ['alg'=>'aes-256-gcm','nonce'=>base64_encode($nonce),'data'=>base64_encode($cipher),'tag'=>base64_encode($tag)];
        }
        throw new RuntimeException('На сервере отсутствуют sodium и OpenSSL.');
    }

    private function decrypt(array $env): string
    {
        $key = $this->key(); $aad = 'enix:ai-content-center:v1';
        $nonce = base64_decode((string)($env['nonce'] ?? ''), true);
        $data = base64_decode((string)($env['data'] ?? ''), true);
        if ($nonce === false || $data === false) { throw new RuntimeException('Повреждён vault AI Content Center.'); }
        if (($env['alg'] ?? '') === 'xchacha20poly1305') {
            if (!function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_decrypt')) { throw new RuntimeException('Нужен sodium для чтения vault.'); }
            $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($data, $aad, $nonce, $key);
        } else {
            $tag = base64_decode((string)($env['tag'] ?? ''), true);
            $plain = function_exists('openssl_decrypt') ? openssl_decrypt($data, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag ?: '', $aad) : false;
        }
        if (!is_string($plain)) { throw new RuntimeException('Не удалось расшифровать vault AI Content Center.'); }
        return $plain;
    }

    private function key(): string
    {
        if (is_file($this->keyFile)) {
            $raw = trim((string)@file_get_contents($this->keyFile));
            if (str_starts_with($raw, 'base64:')) {
                $decoded = base64_decode(substr($raw, 7), true);
                if (is_string($decoded) && strlen($decoded) >= 32) { return substr($decoded, 0, 32); }
            }
        }
        $key = random_bytes(32);
        if (@file_put_contents($this->keyFile, 'base64:' . base64_encode($key), LOCK_EX) === false) {
            throw new RuntimeException('Не удалось создать ключ шифрования AI Content Center.');
        }
        @chmod($this->keyFile, 0600);
        return $key;
    }

    private function ensureDir(string $dir, int $mode): void
    {
        if (!is_dir($dir) && !@mkdir($dir, $mode, true) && !is_dir($dir)) {
            throw new RuntimeException('Не удалось создать каталог: ' . $dir);
        }
        if (!is_file($dir . '/.htaccess')) { @file_put_contents($dir . '/.htaccess', "Deny from all\n"); }
    }
}
