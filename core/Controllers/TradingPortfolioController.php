<?php
namespace Enix\Controllers;

use Enix\Services\Trading\TradingPortfolioComparisonService;
use Enix\Services\Trading\TradingPortfolioService;

final class TradingPortfolioController extends BaseController
{
    private function service(): TradingPortfolioService { return new TradingPortfolioService($this->db, ROOT_DIR); }
    private function comparison(): TradingPortfolioComparisonService { return new TradingPortfolioComparisonService($this->db, ROOT_DIR); }

    public function indexAction(): void
    {
        $comparison=$this->comparison();
        $this->render('trading/index',[
            'accounts'=>$this->service()->publicAccounts(),
            'portfolios'=>$comparison->publicPortfolios(),
            'rankings'=>array_slice($comparison->rankAccounts([],true,false),0,6),
            'current_page'=>'trading','layout_context'=>'trading','hide_sidebar'=>true,
        ]);
    }

    public function accountAction(): void
    {
        $account=$this->service()->publicAccount((int)($this->params['id']??0));
        if(!$account){http_response_code(404);}
        $this->render('trading/account',['account'=>$account,'current_page'=>'trading-account','layout_context'=>'trading','hide_sidebar'=>true]);
    }

    public function portfolioAction(): void
    {
        $portfolio=$this->comparison()->publicPortfolioBySlug((string)($this->params['slug']??''));
        if(!$portfolio){http_response_code(404);}
        $this->render('trading/portfolio',['portfolio'=>$portfolio,'current_page'=>'trading-portfolio','layout_context'=>'trading','hide_sidebar'=>true]);
    }

    public function compareAction(): void
    {
        $filters=$_GET;
        $this->render('trading/compare',['rows'=>$this->comparison()->compareAccounts($filters,true),'filters'=>$filters,'current_page'=>'trading-compare','layout_context'=>'trading','hide_sidebar'=>true]);
    }

    public function ratingAction(): void
    {
        $filters=$_GET;
        $this->render('trading/rating',['rows'=>$this->comparison()->rankAccounts($filters,true,false),'filters'=>$filters,'current_page'=>'trading-rating','layout_context'=>'trading','hide_sidebar'=>true]);
    }
}
