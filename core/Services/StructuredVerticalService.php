<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use Enix\Modules\StructuredVerticalCatalog;
use RuntimeException;
use Throwable;

/**
 * Enix Platform 2.1.0: shared typed service for the eight business verticals.
 * Each module has its own SQL tables and domain workflows; showcase_items is never used.
 */
class StructuredVerticalService
{
    protected DatabaseInterface $db;
    protected string $module;
    /** @var array<string,mixed> */
    protected array $spec;

    public function __construct(DatabaseInterface $db, string $module)
    {
        $this->db=$db;$this->module=$module;$spec=StructuredVerticalCatalog::get($module);
        if(!$spec){throw new RuntimeException('Неизвестный профильный модуль: '.$module);}$this->spec=$spec;
    }

    public function module(): string{return $this->module;}
    /** @return array<string,mixed> */ public function spec(): array{return $this->spec;}
    /** @return array<string,mixed> */ public function entities(): array{return (array)($this->spec['entities']??[]);}
    /** @return array<string,mixed> */ public function entitySpec(string $entity): array{$row=(array)($this->entities()[$entity]??[]);if(!$row){throw new RuntimeException('Неизвестная сущность модуля: '.$entity);}return $row;}

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        $rows=[];$counts=[];
        foreach($this->entities() as $key=>$entity){$list=$this->safeFindAll((string)$entity['table'],[],['order'=>'updated_at DESC, id DESC']);$rows[(string)$key]=$list;$counts[(string)$key]=count($list);}
        return ['structured_module'=>$this->spec,'structured_rows'=>$rows,'structured_counts'=>$counts,'structured_kpi'=>$this->kpi($rows)];
    }

    /** @param array<string,mixed> $input */
    public function saveEntity(string $entity, array $input): int
    {
        if($this->module==='crypto_portfolio'){$this->assertNoCryptoSecrets($input);}
        if($this->module==='saas_status'&&$entity==='subscribers'&&(int)($input['id']??0)<1){$created=$this->createStatusSubscription($input+['privacy_consent'=>1]);return (int)$created['id'];}
        $spec=$this->entitySpec($entity);$table=(string)$spec['table'];$id=(int)($input['id']??0);$now=$this->now();$data=[];
        foreach((array)$spec['fields'] as $field){$name=(string)($field['name']??'');if($name===''){continue;}$type=(string)($field['type']??'text');$default=$field['default']??'';$raw=array_key_exists($name,$input)?$input[$name]:$default;
            if($name==='slug'){$source=(string)($input['slug']??($input[(string)$spec['primary']]??''));$value=$this->uniqueSlug($table,$source,$id);}
            elseif($type==='checkbox'){$value=!empty($raw)?1:0;}
            elseif($type==='number'){$value=is_numeric($raw)?(float)$raw:0; if(str_ends_with($name,'_id')||in_array($name,['year','position','timeout_ms','home_score','away_score','played','won','drawn','lost','goals_for','goals_against','points'],true)){$value=(int)$value;}}
            elseif($type==='fk'){$value=(int)$raw;if($value<1){throw new RuntimeException('Заполните поле: '.(string)$field['label']);}$target=$this->entitySpec((string)$field['entity']);if(!$this->safeFindOne((string)$target['table'],['id'=>$value])){throw new RuntimeException('Связанная запись не найдена: '.(string)$field['label']);}}
            elseif($type==='url'){$value=$this->safeUrl((string)$raw,(string)$field['label']);}
            else{$value=trim((string)$raw);}
            if(!empty($field['required'])&&($value===''||$value===null)){throw new RuntimeException('Заполните поле: '.(string)$field['label']);}
            if($type==='select'){$options=(array)($field['options']??[]);if(!in_array((string)$value,$options,true)){$value=(string)($field['default']??($options[0]??''));}}
            if(!empty($field['unique'])&&$value!==''){$old=$this->safeFindOne($table,[$name=>$value]);if($old&&(int)($old['id']??0)!==$id){throw new RuntimeException((string)$field['label'].' уже используется.');}}
            $data[$name]=$value;
        }
        $data['updated_at']=$now;
        $old=$id>0?$this->safeFindOne($table,['id'=>$id]):null;
        if($old){$this->db->update($table,$data,['id'=>$id]);$saved=$id;}else{$data['created_at']=$now;$saved=$this->db->insert($table,$data);}
        if($this->module==='knowledge_base'&&$entity==='articles'){$this->saveKnowledgeRevision($saved,$data);}
        if($this->module==='sports_league'&&$entity==='matches'&&(string)($data['status']??'')==='finished'){$this->recalculateStandings((int)($data['season_id']??0));}
        if($this->module==='company_directory'&&$entity==='reviews'){$this->recalculateCompanyRating((int)($data['company_id']??0));}
        return $saved;
    }

    /** @return array<int,array<string,mixed>> */ public function listEntity(string $entity): array{$spec=$this->entitySpec($entity);return $this->safeFindAll((string)$spec['table'],[],['order'=>'updated_at DESC, id DESC']);}

    /** @return array<string,mixed> */
    public function publicSnapshot(): array
    {
        $out=['module'=>$this->spec,'entities'=>[]];
        foreach($this->entities() as $key=>$entity){if(empty($entity['public'])){continue;}$conditions=[];$publicStatus=(string)($entity['publicStatus']??'');if($publicStatus!==''){$conditions['status']=$publicStatus;}$rows=$this->safeFindAll((string)$entity['table'],$conditions,['order'=>'updated_at DESC, id DESC','limit'=>100]);if($this->module==='crypto_portfolio'&&$key==='portfolios'){$rows=array_values(array_filter($rows,static fn(array $r):bool=>!empty($r['is_public'])));} $out['entities'][(string)$key]=$this->publicRows($rows);}
        if($this->module==='sports_league'){$out['standings']=$this->listEntity('standings');}
        if($this->module==='crypto_portfolio'){$out['snapshots']=$this->listEntity('snapshots');}
        if($this->module==='saas_status'){$out['overall_status']=$this->overallSaasStatus();}
        return $out;
    }

    /** @return array<string,mixed>|null */
    public function publicDetail(string $slug): ?array
    {
        $primary=(string)$this->spec['primary'];$entity=$this->entitySpec($primary);$conditions=['slug'=>$slug];$publicStatus=(string)($entity['publicStatus']??'');if($publicStatus!==''){$conditions['status']=$publicStatus;}$row=$this->safeFindOne((string)$entity['table'],$conditions);if(!$row){return null;}$row=$this->publicRow($row);
        if($this->module==='company_directory'){$row['reviews']=$this->safeFindAll('directory_reviews',['company_id'=>(int)$row['id'],'status'=>'published'],['order'=>'id DESC']);}
        if($this->module==='knowledge_base'){$row['feedback_count']=$this->db->count('kb_article_feedback',['article_id'=>(int)$row['id']]);}
        if($this->module==='charity_foundation'){$row['raised_amount']=$this->paidDonationTotal((int)$row['id']);}
        if($this->module==='sports_league'){$row['matches']=$this->teamMatches((int)$row['id']);}
        if($this->module==='crypto_portfolio'){$row['assets']=$this->safeFindAll('crypto_assets',['portfolio_id'=>(int)$row['id'],'status'=>'active'],['order'=>'symbol ASC']);$row['snapshots']=$this->safeFindAll('crypto_portfolio_snapshots',['portfolio_id'=>(int)$row['id']],['order'=>'captured_at DESC, id DESC','limit'=>30]);}
        return $row;
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function createDealerLead(int $carId,array $input,string $type='lead'): array
    {
        $this->requirePrivacy($input);$this->requireRow('dealer_cars',$carId,'Автомобиль');$token=$this->token();$now=$this->now();$table=$type==='test_drive'?'dealer_test_drive_requests':'dealer_leads';$data=['car_id'=>$carId,'customer_name'=>$this->required($input['customer_name']??'','Имя'),'email'=>$this->email((string)($input['email']??''),false),'phone'=>substr(trim((string)($input['phone']??'')),0,80),'comment'=>substr(trim((string)($input['comment']??'')),0,4000),'manage_token_hash'=>hash('sha256',$token),'status'=>'new','created_at'=>$now,'updated_at'=>$now];if($type==='test_drive'){$data['preferred_at']=$this->datetime((string)($input['preferred_at']??''),'Желаемая дата');}else{$data['request_type']='lead';}$id=$this->db->insert($table,$data);return ['id'=>$id,'token'=>$token,'url'=>'/cars/request/'.$token];
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function createJobApplication(int $vacancyId,array $input): array
    {
        $this->requirePrivacy($input);$this->requireRow('jobs_vacancies',$vacancyId,'Вакансия');$token=$this->token();$now=$this->now();$id=$this->db->insert('jobs_applications',['vacancy_id'=>$vacancyId,'candidate_name'=>$this->required($input['candidate_name']??'','Имя кандидата'),'email'=>$this->email((string)($input['email']??''),true),'phone'=>substr(trim((string)($input['phone']??'')),0,80),'cover_letter'=>substr(trim((string)($input['cover_letter']??'')),0,6000),'manage_token_hash'=>hash('sha256',$token),'status'=>'new','created_at'=>$now,'updated_at'=>$now]);return ['id'=>$id,'token'=>$token,'url'=>'/jobs/application/'.$token];
    }

    /** @param array<string,mixed> $input */
    public function createDirectoryReview(int $companyId,array $input): int
    {
        $this->requirePrivacy($input);$this->requireRow('directory_companies',$companyId,'Компания');$rating=(int)($input['rating']??0);if($rating<1||$rating>5){throw new RuntimeException('Оценка должна быть от 1 до 5.');}$now=$this->now();return $this->db->insert('directory_reviews',['company_id'=>$companyId,'author_name'=>$this->required($input['author_name']??'','Имя автора'),'rating'=>$rating,'comment'=>$this->required($input['comment']??'','Комментарий'),'status'=>'pending','created_at'=>$now,'updated_at'=>$now]);
    }

    /** @param array<string,mixed> $input */
    public function submitKbFeedback(int $articleId,array $input): int
    {
        $this->requireRow('kb_articles',$articleId,'Статья');$now=$this->now();return $this->db->insert('kb_article_feedback',['article_id'=>$articleId,'helpful'=>!empty($input['helpful'])?1:0,'comment'=>substr(trim((string)($input['comment']??'')),0,2000),'status'=>'new','created_at'=>$now,'updated_at'=>$now]);
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function createDonation(int $campaignId,array $input): array
    {
        $this->requirePrivacy($input);$campaign=$this->requireRow('charity_campaigns',$campaignId,'Сбор');$amount=(float)($input['amount']??0);if($amount<=0){throw new RuntimeException('Укажите сумму пожертвования.');}$token=$this->token();$now=$this->now();$id=$this->db->insert('charity_donations',['campaign_id'=>$campaignId,'donor_name'=>substr(trim((string)($input['donor_name']??'')),0,180),'email'=>$this->email((string)($input['email']??''),false),'amount'=>round($amount,2),'currency'=>(string)($campaign['currency']??'RUB'),'is_anonymous'=>!empty($input['is_anonymous'])?1:0,'manage_token_hash'=>hash('sha256',$token),'status'=>'pending','created_at'=>$now,'updated_at'=>$now]);return ['id'=>$id,'token'=>$token,'url'=>'/charity/request/'.$token];
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function createVolunteerRequest(int $projectId,array $input): array
    {
        $this->requirePrivacy($input);$project=$this->safeFindOne('charity_projects',['id'=>$projectId]);if(!$project){$campaign=$this->safeFindOne('charity_campaigns',['id'=>$projectId]);$projectId=(int)($campaign['project_id']??0);}$this->requireRow('charity_projects',$projectId,'Проект');$token=$this->token();$now=$this->now();$id=$this->db->insert('charity_volunteer_requests',['project_id'=>$projectId,'display_name'=>$this->required($input['display_name']??'','Имя'),'email'=>$this->email((string)($input['email']??''),true),'phone'=>substr(trim((string)($input['phone']??'')),0,80),'comment'=>substr(trim((string)($input['comment']??'')),0,4000),'manage_token_hash'=>hash('sha256',$token),'status'=>'new','created_at'=>$now,'updated_at'=>$now]);return ['id'=>$id,'token'=>$token,'url'=>'/charity/request/'.$token];
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function createStatusSubscription(array $input): array
    {
        $this->requirePrivacy($input);$email=$this->email((string)($input['email']??''),true);$token=$this->token();$now=$this->now();$existing=$this->safeFindOne('status_subscribers',['email'=>$email]);$data=['email'=>$email,'confirmation_status'=>'pending','confirm_token_hash'=>hash('sha256',$token),'unsubscribe_token_hash'=>hash('sha256',$token.'unsubscribe'),'status'=>'active','updated_at'=>$now];if($existing){$id=(int)$existing['id'];$this->db->update('status_subscribers',$data,['id'=>$id]);}else{$data['created_at']=$now;$id=$this->db->insert('status_subscribers',$data);}return ['id'=>$id,'token'=>$token,'url'=>'/status/subscription/'.$token];
    }

    /** @return array<string,mixed> */
    public function confirmStatusSubscription(string $token): array
    {
        $row=$this->safeFindOne('status_subscribers',['confirm_token_hash'=>hash('sha256',$token)]);if(!$row){throw new RuntimeException('Ссылка подтверждения недействительна.');}$this->db->update('status_subscribers',['confirmation_status'=>'confirmed','confirmed_at'=>$this->now(),'updated_at'=>$this->now()],['id'=>(int)$row['id']]);unset($row['confirm_token_hash'],$row['unsubscribe_token_hash']);$row['confirmation_status']='confirmed';return $row;
    }

    /** @return array<string,mixed> */
    public function privateRequestByToken(string $token): array
    {
        $hash=hash('sha256',$token);$tables=['dealer_leads','dealer_test_drive_requests','jobs_applications','charity_donations','charity_volunteer_requests'];foreach($tables as $table){$row=$this->safeFindOne($table,['manage_token_hash'=>$hash]);if($row){unset($row['manage_token_hash'],$row['email'],$row['phone']);return ['table'=>$table,'row'=>$row];}}throw new RuntimeException('Приватная ссылка недействительна.');
    }

    public function recalculateStandings(int $seasonId): void
    {
        if($seasonId<1){return;}$teams=$this->safeFindAll('league_teams',['status'=>'active']);$stats=[];foreach($teams as $team){$id=(int)$team['id'];$stats[$id]=['season_id'=>$seasonId,'team_id'=>$id,'team_title'=>(string)($team['title']??''),'played'=>0,'won'=>0,'drawn'=>0,'lost'=>0,'goals_for'=>0,'goals_against'=>0,'points'=>0,'updated_at'=>$this->now()];}$matches=$this->safeFindAll('league_matches',['season_id'=>$seasonId,'status'=>'finished']);foreach($matches as $m){$home=(int)($m['home_team_id']??0);$away=(int)($m['away_team_id']??0);if(!isset($stats[$home],$stats[$away])||$home===$away){continue;}$hs=(int)($m['home_score']??0);$as=(int)($m['away_score']??0);$stats[$home]['played']++;$stats[$away]['played']++;$stats[$home]['goals_for']+=$hs;$stats[$home]['goals_against']+=$as;$stats[$away]['goals_for']+=$as;$stats[$away]['goals_against']+=$hs;if($hs>$as){$stats[$home]['won']++;$stats[$away]['lost']++;$stats[$home]['points']+=3;}elseif($hs<$as){$stats[$away]['won']++;$stats[$home]['lost']++;$stats[$away]['points']+=3;}else{$stats[$home]['drawn']++;$stats[$away]['drawn']++;$stats[$home]['points']++;$stats[$away]['points']++;}}
        foreach($stats as $row){$existing=$this->safeFindOne('league_standings',['season_id'=>$seasonId,'team_id'=>(int)$row['team_id']]);if($existing){$this->db->update('league_standings',$row,['id'=>(int)$existing['id']]);}else{$row['created_at']=$this->now();$this->db->insert('league_standings',$row);}}
    }

    /** @return array<string,mixed> */
    public function rebuildCryptoSnapshot(int $portfolioId): array
    {
        $portfolio=$this->requireRow('crypto_portfolios',$portfolioId,'Портфель');$assets=$this->safeFindAll('crypto_assets',['portfolio_id'=>$portfolioId,'status'=>'active']);$total=0.0;foreach($assets as $asset){$total+=(float)($asset['quantity']??0)*(float)($asset['last_price']??0);}$now=$this->now();$id=$this->db->insert('crypto_portfolio_snapshots',['portfolio_id'=>$portfolioId,'total_value'=>round($total,8),'base_currency'=>(string)($portfolio['base_currency']??'USD'),'captured_at'=>$now,'created_at'=>$now,'updated_at'=>$now]);return ['id'=>$id,'total_value'=>round($total,8),'base_currency'=>(string)($portfolio['base_currency']??'USD')];
    }

    public function validateUptimeTarget(string $url): string
    {
        $url=$this->safeUrl($url,'URL проверки');$parts=parse_url($url);$host=(string)($parts['host']??'');if($host===''){throw new RuntimeException('Не удалось определить host проверки.');}$ips=[];if(filter_var($host,FILTER_VALIDATE_IP)){$ips[]=$host;}else{$records=@dns_get_record($host,DNS_A);foreach((array)$records as $r){if(!empty($r['ip'])){$ips[]=(string)$r['ip'];}}}if(!$ips){throw new RuntimeException('Host проверки не разрешается в публичный IPv4.');}foreach($ips as $ip){if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)){throw new RuntimeException('Uptime-проверка внутренних и зарезервированных адресов запрещена.');}}return $url;
    }

    /** @return array<string,mixed> */
    public function seedDemo(): array
    {
        return match($this->module){
            'auto_dealer'=>$this->seedDealer(),'job_board'=>$this->seedJobs(),'company_directory'=>$this->seedDirectory(),'knowledge_base'=>$this->seedKnowledge(),'charity_foundation'=>$this->seedCharity(),'sports_league'=>$this->seedLeague(),'crypto_portfolio'=>$this->seedCrypto(),'saas_status'=>$this->seedStatus(),default=>[]};
    }

    /** @return array<string,int> */
    protected function kpi(array $rows): array
    {
        $out=[];foreach($rows as $key=>$list){$out[$key]=count($list);}return $out;
    }

    /** @return array<string,mixed> */
    private function seedDealer(): array{$brand=$this->existingOrSave('brands','name','Aurora Motors',['name'=>'Aurora Motors','slug'=>'aurora']);$model=$this->existingOrSave('models','name','Roadster X',['brand_id'=>$brand,'name'=>'Roadster X','slug'=>'roadster-x','body_type'=>'Кроссовер']);$car=$this->existingOrSave('cars','vin','DEMO-VIN-0001',['brand_id'=>$brand,'model_id'=>$model,'title'=>'Aurora Roadster X','slug'=>'aurora-roadster-x','vin'=>'DEMO-VIN-0001','year'=>2026,'price'=>3200000,'currency'=>'RUB','mileage_km'=>0,'engine'=>'2.0 Hybrid','transmission'=>'AT','color'=>'Синий','description'=>'Демонстрационный автомобиль','status'=>'published']);return compact('brand','model','car');}
    /** @return array<string,int> */ private function seedJobs(): array{$emp=$this->existingOrSave('employers','name','Enix Studio',['name'=>'Enix Studio','slug'=>'enix-studio','description'=>'Продуктовая команда','status'=>'published']);$cat=$this->existingOrSave('categories','title','Разработка',['title'=>'Разработка','slug'=>'development','status'=>'active']);$loc=$this->existingOrSave('locations','title','Удалённо',['title'=>'Удалённо','slug'=>'remote','country'=>'Worldwide','status'=>'active']);$vac=$this->existingOrSave('vacancies','title','PHP-разработчик',['employer_id'=>$emp,'category_id'=>$cat,'location_id'=>$loc,'title'=>'PHP-разработчик','slug'=>'php-developer','description'=>'Разработка модулей CMS','employment_type'=>'full-time','salary_from'=>150000,'salary_to'=>250000,'currency'=>'RUB','remote_allowed'=>1,'status'=>'published']);return compact('emp','cat','loc','vac');}
    /** @return array<string,int> */ private function seedDirectory(): array{$cat=$this->existingOrSave('categories','title','IT-компании',['title'=>'IT-компании','slug'=>'it','status'=>'active']);$city=$this->existingOrSave('cities','title','Москва',['title'=>'Москва','slug'=>'moscow','country'=>'Россия','status'=>'active']);$company=$this->existingOrSave('companies','name','Enix Studio',['category_id'=>$cat,'city_id'=>$city,'name'=>'Enix Studio','slug'=>'enix-studio','description'=>'Разработка цифровых продуктов','status'=>'published']);return compact('cat','city','company');}
    /** @return array<string,int> */ private function seedKnowledge(): array{$cat=$this->existingOrSave('categories','title','Начало работы',['title'=>'Начало работы','slug'=>'getting-started','status'=>'active']);$ver=$this->existingOrSave('versions','title','2.1.0',['title'=>'2.1.0','slug'=>'2.1.0','released_at'=>date('Y-m-d'),'status'=>'active']);$article=$this->existingOrSave('articles','title','Как начать работу',['category_id'=>$cat,'version_id'=>$ver,'title'=>'Как начать работу','slug'=>'quick-start','summary'=>'Базовая инструкция','content'=>'Создайте первый материал и настройте шаблон.','position'=>10,'status'=>'published']);return compact('cat','ver','article');}
    /** @return array<string,int> */ private function seedCharity(): array{$project=$this->existingOrSave('projects','title','Помощь детям',['title'=>'Помощь детям','slug'=>'help-children','description'=>'Адресная программа помощи','status'=>'published']);$campaign=$this->existingOrSave('campaigns','title','Сбор на реабилитацию',['project_id'=>$project,'title'=>'Сбор на реабилитацию','slug'=>'rehabilitation','description'=>'Целевой сбор','goal_amount'=>500000,'currency'=>'RUB','deadline'=>date('Y-m-d',strtotime('+60 day')),'status'=>'published']);return compact('project','campaign');}
    /** @return array<string,int> */ private function seedLeague(): array{$season=$this->existingOrSave('seasons','title','Сезон 2026',['title'=>'Сезон 2026','starts_at'=>date('Y-01-01'),'ends_at'=>date('Y-12-31'),'status'=>'active']);$home=$this->existingOrSave('teams','title','Север',['title'=>'Север','slug'=>'north','city'=>'Москва','status'=>'active']);$away=$this->existingOrSave('teams','title','Юг',['title'=>'Юг','slug'=>'south','city'=>'Сочи','status'=>'active']);$match=$this->existingOrSave('matches','title','Север — Юг',['season_id'=>$season,'home_team_id'=>$home,'away_team_id'=>$away,'title'=>'Север — Юг','starts_at'=>$this->now(),'venue'=>'Арена','home_score'=>2,'away_score'=>1,'status'=>'finished']);$this->recalculateStandings($season);return compact('season','home','away','match');}
    /** @return array<string,int> */ private function seedCrypto(): array{$portfolio=$this->existingOrSave('portfolios','title','Публичный портфель',['title'=>'Публичный портфель','slug'=>'public-portfolio','base_currency'=>'USD','is_public'=>1,'status'=>'active']);$wallet=$this->existingOrSave('wallets','address','0xDEMO_PUBLIC_ADDRESS',['portfolio_id'=>$portfolio,'title'=>'Read-only wallet','network'=>'Ethereum','address'=>'0xDEMO_PUBLIC_ADDRESS','status'=>'active']);$asset=$this->existingOrSave('assets','symbol','ETH',['portfolio_id'=>$portfolio,'wallet_id'=>$wallet,'symbol'=>'ETH','quantity'=>2,'last_price'=>3500,'quote_currency'=>'USD','status'=>'active']);$this->rebuildCryptoSnapshot($portfolio);return compact('portfolio','wallet','asset');}
    /** @return array<string,int> */ private function seedStatus(): array{$component=$this->existingOrSave('components','title','API',['title'=>'API','slug'=>'api','description'=>'Основное API','current_status'=>'operational','position'=>10,'status'=>'active']);$maintenance=$this->existingOrSave('maintenances','title','Плановое обновление',['title'=>'Плановое обновление','description'=>'Обновление инфраструктуры','starts_at'=>date('Y-m-d H:i:s',strtotime('+7 day')),'ends_at'=>date('Y-m-d H:i:s',strtotime('+7 day +1 hour')),'status'=>'scheduled']);return compact('component','maintenance');}

    private function existingOrSave(string $entity,string $field,string $value,array $data): int{$spec=$this->entitySpec($entity);$old=$this->safeFindOne((string)$spec['table'],[$field=>$value]);return $old?(int)$old['id']:$this->saveEntity($entity,$data);}
    private function saveKnowledgeRevision(int $articleId,array $data): void{$now=$this->now();$this->db->insert('kb_article_revisions',['article_id'=>$articleId,'title'=>(string)($data['title']??''),'summary'=>(string)($data['summary']??''),'content'=>(string)($data['content']??''),'created_at'=>$now]);}
    private function recalculateCompanyRating(int $companyId): void{if($companyId<1){return;}$rows=$this->safeFindAll('directory_reviews',['company_id'=>$companyId,'status'=>'published']);$sum=0;foreach($rows as $r){$sum+=(int)($r['rating']??0);}$avg=$rows?round($sum/count($rows),2):0;$old=$this->safeFindOne('directory_rating_snapshots',['company_id'=>$companyId]);$data=['company_id'=>$companyId,'reviews_count'=>count($rows),'rating'=>$avg,'updated_at'=>$this->now()];if($old){$this->db->update('directory_rating_snapshots',$data,['id'=>(int)$old['id']]);}else{$data['created_at']=$this->now();$this->db->insert('directory_rating_snapshots',$data);}}
    private function paidDonationTotal(int $campaignId): float{$sum=0.0;foreach($this->safeFindAll('charity_donations',['campaign_id'=>$campaignId,'status'=>'paid']) as $r){$sum+=(float)($r['amount']??0);}return round($sum,2);}
    /** @return array<int,array<string,mixed>> */ private function teamMatches(int $teamId): array{$rows=$this->safeFindAll('league_matches',['status'=>'finished'],['order'=>'starts_at DESC, id DESC']);return array_values(array_filter($rows,static fn(array $r):bool=>(int)($r['home_team_id']??0)===$teamId||(int)($r['away_team_id']??0)===$teamId));}
    private function overallSaasStatus(): string{foreach($this->safeFindAll('status_components',['status'=>'active']) as $c){if((string)($c['current_status']??'operational')!=='operational'){return 'degraded';}}return 'operational';}
    private function assertNoCryptoSecrets(array $input): void{foreach($input as $key=>$value){$key=strtolower((string)$key);if(preg_match('/seed|mnemonic|private.?key|secret|passphrase|api.?key|password/',$key)){throw new RuntimeException('Крипто-портфель принимает только публичные read-only данные. Секреты и приватные ключи запрещены.');}}}
    private function requirePrivacy(array $input): void{if(empty($input['privacy_consent'])){throw new RuntimeException('Необходимо согласие на обработку персональных данных.');}}
    /** @return array<string,mixed> */ private function requireRow(string $table,int $id,string $label): array{$row=$id>0?$this->safeFindOne($table,['id'=>$id]):null;if(!$row){throw new RuntimeException($label.' не найден.');}return $row;}
    private function required(mixed $value,string $label): string{$value=trim((string)$value);if($value===''){throw new RuntimeException('Заполните поле: '.$label);}return $value;}
    private function email(string $value,bool $required): string{$value=trim($value);if($value===''&&!$required){return '';}if(!filter_var($value,FILTER_VALIDATE_EMAIL)){throw new RuntimeException('Укажите корректный email.');}return strtolower($value);}
    private function safeUrl(string $value,string $label): string{$value=trim($value);if($value===''){return '';}if(!preg_match('#^https?://#i',$value)||!filter_var($value,FILTER_VALIDATE_URL)){throw new RuntimeException($label.': разрешены только ссылки http:// и https://.');}return $value;}
    private function datetime(string $value,string $label): string{$value=trim($value);if($value===''){throw new RuntimeException('Заполните поле: '.$label);}$ts=strtotime($value);if($ts===false){throw new RuntimeException('Некорректная дата: '.$label);}return date('Y-m-d H:i:s',$ts);}
    private function token(): string{return bin2hex(random_bytes(32));}
    private function slugify(string $value): string{$value=function_exists('mb_strtolower')?mb_strtolower(trim($value),'UTF-8'):strtolower(trim($value));$value=preg_replace('/[^a-z0-9а-яё]+/ui','-',$value);return trim((string)$value,'-')?:'item';}
    private function uniqueSlug(string $table,string $value,int $ignoreId=0): string{$base=$this->slugify($value);$slug=$base;$i=2;while($row=$this->safeFindOne($table,['slug'=>$slug])){if((int)($row['id']??0)===$ignoreId){return $slug;}$slug=$base.'-'.$i++;}return $slug;}
    /** @return array<int,array<string,mixed>> */ private function safeFindAll(string $table,array $conditions=[],array $options=[]): array{try{return $this->db->findAll($table,$conditions,$options);}catch(Throwable $e){return [];}}
    /** @return array<string,mixed>|null */ private function safeFindOne(string $table,array $conditions=[]): ?array{try{return $this->db->findOne($table,$conditions);}catch(Throwable $e){return null;}}
    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */ private function publicRows(array $rows): array{return array_map(fn(array $row):array=>$this->publicRow($row),$rows);}
    /** @param array<string,mixed> $row @return array<string,mixed> */ private function publicRow(array $row): array{foreach(array_keys($row) as $key){if(preg_match('/token|hash|email|phone|address/i',(string)$key)){unset($row[$key]);}}return $row;}
    private function now(): string{return date('Y-m-d H:i:s');}
}
