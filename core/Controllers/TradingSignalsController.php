<?php
namespace Enix\Controllers;

use Enix\Services\Trading\TradingSignalsCatalogService;

final class TradingSignalsController extends BaseController
{
    private function service(): TradingSignalsCatalogService { return new TradingSignalsCatalogService($this->db,ROOT_DIR); }
    public function indexAction(): void { $filters=$_GET;$this->render('trading/signals',['signals'=>$this->service()->publicCatalog($filters),'filters'=>$filters,'current_page'=>'trading-signals','layout_context'=>'trading','hide_sidebar'=>true]); }
    public function productAction(): void { $signal=$this->service()->publicProductBySlug((string)($this->params['slug']??''));if(!$signal){http_response_code(404);}$this->render('trading/signal',['signal'=>$signal,'current_page'=>'trading-signal','layout_context'=>'trading','hide_sidebar'=>true]); }
    public function providerAction(): void { $provider=$this->service()->publicProviderBySlug((string)($this->params['slug']??''));if(!$provider){http_response_code(404);}$this->render('trading/signal-provider',['provider'=>$provider,'current_page'=>'trading-signal-provider','layout_context'=>'trading','hide_sidebar'=>true]); }
}
