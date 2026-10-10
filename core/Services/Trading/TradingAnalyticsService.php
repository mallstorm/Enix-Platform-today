<?php
namespace Enix\Services\Trading;

use Enix\Database\DatabaseInterface;
use Throwable;

/**
 * 2.1.0: connector-agnostic analytics for read-only trading accounts.
 *
 * The service calculates metrics exclusively from normalized snapshots, deals,
 * positions and cash flows. It never connects to a broker and never sends
 * trading commands.
 */
final class TradingAnalyticsService
{
    private DatabaseInterface $db;

    public function __construct(DatabaseInterface $db)
    {
        $this->db = $db;
    }

    /** @return array<string,mixed> */
    public function analyticsForAccount(int $accountId, bool $persist = false): array
    {
        $account = $this->safeFindOne('trading_accounts', ['id' => $accountId]);
        if (!$account) {
            return $this->emptyAnalytics();
        }

        $snapshots = $this->safeFindAll('trading_snapshots', ['account_id' => $accountId], ['order' => 'captured_at ASC, id ASC']);
        $deals = $this->safeFindAll('trading_deals', ['account_id' => $accountId], ['order' => 'closed_at ASC, id ASC']);
        $positions = $this->safeFindAll('trading_positions', ['account_id' => $accountId, 'status' => 'open'], ['order' => 'opened_at DESC, id DESC']);
        $orders = $this->safeFindAll('trading_orders', ['account_id' => $accountId], ['order' => 'id DESC']);
        $cashFlows = $this->safeFindAll('trading_cash_flows', ['account_id' => $accountId], ['order' => 'occurred_at ASC, id ASC']);
        $assets = $this->safeFindAll('trading_asset_allocations', ['account_id' => $accountId], ['order' => 'allocation_percent DESC, id ASC']);

        $tradeStats = $this->tradeStats($deals);
        $curveStats = $this->curveStats($snapshots, $cashFlows, (float)($tradeStats['net_profit'] ?? 0));
        $monthly = $this->monthlyStats($deals, $snapshots, $cashFlows);
        $symbols = $this->symbolStats($deals, $positions);
        $daily = $this->dailyStats($snapshots, $cashFlows);
        $exposure = $this->exposureStats($positions);
        $currencyExposure = $this->currencyExposureStats($positions);
        $riskDistribution = $this->riskDistributionStats($positions, $assets);

        $startedAt = (string)($account['started_at'] ?? $account['created_at'] ?? '');
        $startedTs = strtotime($startedAt) ?: ($snapshots ? (strtotime((string)($snapshots[0]['captured_at'] ?? '')) ?: time()) : time());
        $activeDays = max(1, (int)ceil((time() - $startedTs) / 86400));
        $activeWeeks = max(1.0, $activeDays / 7);

        $summary = array_merge($tradeStats, $curveStats, [
            'open_positions' => count($positions),
            'active_orders' => count($orders),
            'active_days' => $activeDays,
            'trades_per_week' => round(((int)$tradeStats['trades']) / $activeWeeks, 2),
            'exposed_symbols' => count($exposure),
            'exposed_currencies' => count($currencyExposure),
            'exposure_concentration_score' => (float)($riskDistribution['concentration_score'] ?? 0.0),
            'top_symbol_exposure_percent' => (float)($riskDistribution['top_symbol_share_percent'] ?? 0.0),
            'risk_score' => $this->riskScore($curveStats, $tradeStats, $riskDistribution),
        ]);

        $analytics = [
            'summary' => $summary,
            'chart_series' => $this->chartSeries($snapshots),
            'monthly' => $monthly,
            'daily' => $daily,
            'symbols' => $symbols,
            'exposure' => $exposure,
            'currency_exposure' => $currencyExposure,
            'risk_distribution' => (array)($riskDistribution['symbols'] ?? []),
            'asset_allocations' => $assets,
            'generated_at' => date('Y-m-d H:i:s'),
        ];

        if ($persist) {
            $this->persist($accountId, $analytics);
        }

        return $analytics;
    }

    /** @return array<string,mixed> */
    public function refreshAccount(int $accountId): array
    {
        return $this->analyticsForAccount($accountId, true);
    }

    public function refreshAll(): int
    {
        $count = 0;
        foreach ($this->safeFindAll('trading_accounts', [], ['order' => 'id ASC']) as $account) {
            $id = (int)($account['id'] ?? 0);
            if ($id <= 0) { continue; }
            $this->refreshAccount($id);
            $count++;
        }
        return $count;
    }

    /** @return array<string,mixed> */
    public function cachedForAccount(int $accountId): array
    {
        $row = $this->safeFindOne('trading_account_analytics', ['account_id' => $accountId]);
        $decoded = json_decode((string)($row['analytics_json'] ?? ''), true);
        return is_array($decoded) ? $decoded : $this->analyticsForAccount($accountId, false);
    }

    /** @param array<int,array<string,mixed>> $deals @return array<string,mixed> */
    private function tradeStats(array $deals): array
    {
        $grossProfit = 0.0; $grossLoss = 0.0; $netProfit = 0.0;
        $wins = 0; $losses = 0; $breakeven = 0; $totalLots = 0.0;
        $best = null; $worst = null; $holdSeconds = [];
        $currentWins = 0; $currentLosses = 0; $maxWins = 0; $maxLosses = 0;
        $long = ['trades'=>0,'profit'=>0.0]; $short = ['trades'=>0,'profit'=>0.0];

        foreach ($deals as $deal) {
            $result = $this->dealResult($deal);
            $netProfit += $result;
            $totalLots += (float)($deal['volume'] ?? 0);
            $best = $best === null ? $result : max($best, $result);
            $worst = $worst === null ? $result : min($worst, $result);
            $side = strtolower((string)($deal['side'] ?? ''));
            if ($side === 'buy') { $long['trades']++; $long['profit'] += $result; }
            if ($side === 'sell') { $short['trades']++; $short['profit'] += $result; }

            $openTs = strtotime((string)($deal['opened_at'] ?? '')) ?: 0;
            $closeTs = strtotime((string)($deal['closed_at'] ?? '')) ?: 0;
            if ($openTs > 0 && $closeTs >= $openTs) { $holdSeconds[] = $closeTs - $openTs; }

            if ($result > 0.0000001) {
                $wins++; $grossProfit += $result; $currentWins++; $currentLosses = 0; $maxWins = max($maxWins, $currentWins);
            } elseif ($result < -0.0000001) {
                $losses++; $grossLoss += abs($result); $currentLosses++; $currentWins = 0; $maxLosses = max($maxLosses, $currentLosses);
            } else {
                $breakeven++; $currentWins = 0; $currentLosses = 0;
            }
        }

        $trades = count($deals);
        return [
            'trades' => $trades,
            'wins' => $wins,
            'losses' => $losses,
            'breakeven' => $breakeven,
            'win_rate' => $trades > 0 ? round($wins / $trades * 100, 2) : 0.0,
            'profit_factor' => $grossLoss > 0 ? round($grossProfit / $grossLoss, 3) : ($grossProfit > 0 ? 999.0 : 0.0),
            'net_profit' => round($netProfit, 2),
            'gross_profit' => round($grossProfit, 2),
            'gross_loss' => round($grossLoss, 2),
            'expectancy' => $trades > 0 ? round($netProfit / $trades, 2) : 0.0,
            'average_win' => $wins > 0 ? round($grossProfit / $wins, 2) : 0.0,
            'average_loss' => $losses > 0 ? round($grossLoss / $losses, 2) : 0.0,
            'average_trade' => $trades > 0 ? round($netProfit / $trades, 2) : 0.0,
            'average_holding_seconds' => $holdSeconds ? (int)round(array_sum($holdSeconds) / count($holdSeconds)) : 0,
            'best_trade' => round((float)($best ?? 0), 2),
            'worst_trade' => round((float)($worst ?? 0), 2),
            'max_consecutive_wins' => $maxWins,
            'max_consecutive_losses' => $maxLosses,
            'total_lots' => round($totalLots, 4),
            'long_trades' => (int)$long['trades'],
            'long_profit' => round((float)$long['profit'], 2),
            'short_trades' => (int)$short['trades'],
            'short_profit' => round((float)$short['profit'], 2),
        ];
    }

    /** @param array<int,array<string,mixed>> $snapshots @param array<int,array<string,mixed>> $cashFlows @return array<string,mixed> */
    private function curveStats(array $snapshots, array $cashFlows, float $netTradeProfit): array
    {
        if (!$snapshots) {
            return [
                'gain'=>0.0,'absolute_gain'=>0.0,'balance'=>0.0,'equity'=>0.0,'starting_balance'=>0.0,
                'current_drawdown'=>0.0,'max_drawdown'=>0.0,'max_drawdown_amount'=>0.0,'recovery_factor'=>0.0,
                'current_margin_load'=>0.0,'max_margin_load'=>0.0,'sharpe_ratio'=>0.0,'net_cash_flow'=>0.0,
            ];
        }

        $first = $snapshots[0]; $last = $snapshots[count($snapshots)-1];
        $startingBalance = (float)($first['balance'] ?? 0); $endingBalance = (float)($last['balance'] ?? 0); $equity = (float)($last['equity'] ?? $endingBalance);
        $netFlow = 0.0; foreach ($cashFlows as $flow) { $netFlow += (float)($flow['amount'] ?? 0); }
        $absoluteGain = $endingBalance - $startingBalance - $netFlow;
        $gainMultiplier = 1.0; $peak = 0.0; $maxDdPct = 0.0; $maxDdAmount = 0.0; $maxMarginLoad = 0.0;
        $previous = $snapshots[0]; $returns = [];

        foreach ($snapshots as $index => $snapshot) {
            $currentEquity = (float)($snapshot['equity'] ?? $snapshot['balance'] ?? 0);
            $peak = max($peak, $currentEquity);
            $ddAmount = max(0.0, $peak - $currentEquity);
            $ddPct = $peak > 0 ? ($ddAmount / $peak * 100) : 0.0;
            $maxDdAmount = max($maxDdAmount, $ddAmount);
            $maxDdPct = max($maxDdPct, $ddPct, (float)($snapshot['drawdown_percent'] ?? 0));
            $marginLoad = $currentEquity > 0 ? ((float)($snapshot['margin'] ?? 0) / $currentEquity * 100) : 0.0;
            $maxMarginLoad = max($maxMarginLoad, $marginLoad);
            if ($index === 0) { continue; }
            $previousBalance = (float)($previous['balance'] ?? 0);
            $currentBalance = (float)($snapshot['balance'] ?? 0);
            $from = strtotime((string)($previous['captured_at'] ?? '')) ?: 0; $to = strtotime((string)($snapshot['captured_at'] ?? '')) ?: 0;
            $flow = $this->cashFlowBetween($cashFlows, $from, $to);
            if ($previousBalance > 0) {
                $return = ($currentBalance - $flow - $previousBalance) / $previousBalance;
                $gainMultiplier *= max(0.000001, 1 + $return);
                $returns[] = $return;
            }
            $previous = $snapshot;
        }

        $currentPeak = 0.0; foreach ($snapshots as $snapshot) { $currentPeak = max($currentPeak, (float)($snapshot['equity'] ?? $snapshot['balance'] ?? 0)); }
        $currentDd = $currentPeak > 0 ? max(0.0, ($currentPeak - $equity) / $currentPeak * 100) : 0.0;
        return [
            'gain' => round(($gainMultiplier - 1) * 100, 2),
            'absolute_gain' => round($absoluteGain, 2),
            'balance' => round($endingBalance, 2),
            'equity' => round($equity, 2),
            'starting_balance' => round($startingBalance, 2),
            'current_drawdown' => round($currentDd, 2),
            'max_drawdown' => round($maxDdPct, 2),
            'max_drawdown_amount' => round($maxDdAmount, 2),
            'recovery_factor' => $maxDdAmount > 0 ? round($netTradeProfit / $maxDdAmount, 3) : ($netTradeProfit > 0 ? 999.0 : 0.0),
            'current_margin_load' => $equity > 0 ? round(((float)($last['margin'] ?? 0)) / $equity * 100, 2) : 0.0,
            'max_margin_load' => round($maxMarginLoad, 2),
            'sharpe_ratio' => $this->sharpe($returns),
            'net_cash_flow' => round($netFlow, 2),
        ];
    }

    /** @param array<int,array<string,mixed>> $snapshots @param array<int,array<string,mixed>> $cashFlows @return array<int,array<string,mixed>> */
    private function monthlyStats(array $deals, array $snapshots, array $cashFlows): array
    {
        $rows = [];
        foreach ($snapshots as $snapshot) {
            $month = substr((string)($snapshot['captured_at'] ?? ''), 0, 7); if (!preg_match('/^\d{4}-\d{2}$/', $month)) { continue; }
            if (!isset($rows[$month])) { $rows[$month] = ['month'=>$month,'first_balance'=>(float)($snapshot['balance']??0),'last_balance'=>(float)($snapshot['balance']??0),'profit'=>0.0,'trades'=>0,'wins'=>0,'losses'=>0,'cash_flow'=>0.0]; }
            $rows[$month]['last_balance'] = (float)($snapshot['balance'] ?? 0);
        }
        foreach ($deals as $deal) {
            $month = substr((string)($deal['closed_at'] ?? ''), 0, 7); if (!preg_match('/^\d{4}-\d{2}$/', $month)) { continue; }
            if (!isset($rows[$month])) { $rows[$month] = ['month'=>$month,'first_balance'=>0.0,'last_balance'=>0.0,'profit'=>0.0,'trades'=>0,'wins'=>0,'losses'=>0,'cash_flow'=>0.0]; }
            $result = $this->dealResult($deal); $rows[$month]['profit'] += $result; $rows[$month]['trades']++;
            if ($result > 0) { $rows[$month]['wins']++; } elseif ($result < 0) { $rows[$month]['losses']++; }
        }
        foreach ($cashFlows as $flow) {
            $month = substr((string)($flow['occurred_at'] ?? ''), 0, 7); if (!isset($rows[$month])) { continue; }
            $rows[$month]['cash_flow'] += (float)($flow['amount'] ?? 0);
        }
        ksort($rows);
        foreach ($rows as &$row) {
            $base = (float)$row['first_balance'];
            $row['profit'] = round((float)$row['profit'], 2); $row['cash_flow'] = round((float)$row['cash_flow'], 2);
            $row['return_percent'] = $base > 0 ? round(((float)$row['last_balance'] - (float)$row['cash_flow'] - $base) / $base * 100, 2) : 0.0;
            $row['win_rate'] = (int)$row['trades'] > 0 ? round((int)$row['wins'] / (int)$row['trades'] * 100, 2) : 0.0;
            unset($row['first_balance'], $row['last_balance']);
        }
        unset($row);
        return array_values(array_reverse($rows));
    }

    /** @param array<int,array<string,mixed>> $deals @param array<int,array<string,mixed>> $positions @return array<int,array<string,mixed>> */
    private function symbolStats(array $deals, array $positions): array
    {
        $rows = [];
        foreach ($deals as $deal) {
            $symbol = strtoupper(trim((string)($deal['symbol'] ?? 'UNKNOWN'))) ?: 'UNKNOWN';
            if (!isset($rows[$symbol])) { $rows[$symbol] = ['symbol'=>$symbol,'trades'=>0,'wins'=>0,'profit'=>0.0,'lots'=>0.0,'open_positions'=>0,'open_volume'=>0.0]; }
            $result = $this->dealResult($deal); $rows[$symbol]['trades']++; $rows[$symbol]['profit'] += $result; $rows[$symbol]['lots'] += (float)($deal['volume'] ?? 0); if ($result > 0) { $rows[$symbol]['wins']++; }
        }
        foreach ($positions as $position) {
            $symbol = strtoupper(trim((string)($position['symbol'] ?? 'UNKNOWN'))) ?: 'UNKNOWN';
            if (!isset($rows[$symbol])) { $rows[$symbol] = ['symbol'=>$symbol,'trades'=>0,'wins'=>0,'profit'=>0.0,'lots'=>0.0,'open_positions'=>0,'open_volume'=>0.0]; }
            $rows[$symbol]['open_positions']++; $rows[$symbol]['open_volume'] += (float)($position['volume'] ?? 0);
        }
        foreach ($rows as &$row) {
            $row['profit'] = round((float)$row['profit'], 2); $row['lots'] = round((float)$row['lots'], 4); $row['open_volume'] = round((float)$row['open_volume'], 4);
            $row['win_rate'] = (int)$row['trades'] > 0 ? round((int)$row['wins'] / (int)$row['trades'] * 100, 2) : 0.0;
        }
        unset($row);
        uasort($rows, static fn(array $a,array $b): int => abs((float)$b['profit']) <=> abs((float)$a['profit']));
        return array_values($rows);
    }

    /** @param array<int,array<string,mixed>> $positions @return array<int,array<string,mixed>> */
    private function exposureStats(array $positions): array
    {
        $rows = []; $totalVolume = 0.0;
        foreach ($positions as $position) {
            $symbol = strtoupper(trim((string)($position['symbol'] ?? 'UNKNOWN'))) ?: 'UNKNOWN';
            if (!isset($rows[$symbol])) { $rows[$symbol] = ['symbol'=>$symbol,'positions'=>0,'volume'=>0.0,'buy_volume'=>0.0,'sell_volume'=>0.0,'net_volume'=>0.0,'floating_profit'=>0.0]; }
            $volume = abs((float)($position['volume'] ?? 0)); $side = strtolower((string)($position['side'] ?? ''));
            $rows[$symbol]['positions']++; $rows[$symbol]['volume'] += $volume; $rows[$symbol]['floating_profit'] += (float)($position['profit'] ?? 0);
            if ($side === 'sell') { $rows[$symbol]['sell_volume'] += $volume; $rows[$symbol]['net_volume'] -= $volume; }
            else { $rows[$symbol]['buy_volume'] += $volume; $rows[$symbol]['net_volume'] += $volume; }
            $totalVolume += $volume;
        }
        foreach ($rows as &$row) {
            foreach (['volume','buy_volume','sell_volume','net_volume'] as $key) { $row[$key] = round((float)$row[$key], 4); }
            $row['floating_profit'] = round((float)$row['floating_profit'], 2);
            $row['share_percent'] = $totalVolume > 0 ? round((float)$row['volume'] / $totalVolume * 100, 2) : 0.0;
        }
        unset($row);
        uasort($rows, static fn(array $a,array $b): int => (float)$b['volume'] <=> (float)$a['volume']);
        return array_values($rows);
    }

    /** @param array<int,array<string,mixed>> $positions @return array<int,array<string,mixed>> */
    private function currencyExposureStats(array $positions): array
    {
        $rows = [];
        foreach ($positions as $position) {
            [$base, $quote] = $this->splitSymbolCurrencies((string)($position['symbol'] ?? ''));
            if ($base === '' || $quote === '') { continue; }
            $volume = abs((float)($position['volume'] ?? 0)); if ($volume <= 0) { continue; }
            $factor = strtolower((string)($position['side'] ?? 'buy')) === 'sell' ? -1.0 : 1.0;
            $this->addCurrencyExposure($rows, $base, $factor * $volume, $volume);
            $this->addCurrencyExposure($rows, $quote, -$factor * $volume, $volume);
        }
        $totalGross = 0.0; foreach ($rows as $row) { $totalGross += (float)($row['gross_volume'] ?? 0); }
        foreach ($rows as &$row) {
            $net = (float)$row['net_volume'];
            $row['direction'] = abs($net) < 0.0000001 ? 'flat' : ($net > 0 ? 'long' : 'short');
            $row['net_volume'] = round($net, 4); $row['gross_volume'] = round((float)$row['gross_volume'], 4);
            $row['share_percent'] = $totalGross > 0 ? round((float)$row['gross_volume'] / $totalGross * 100, 2) : 0.0;
        }
        unset($row);
        uasort($rows, static fn(array $a,array $b): int => (float)$b['gross_volume'] <=> (float)$a['gross_volume']);
        return array_values($rows);
    }

    /** @param array<string,array<string,mixed>> $rows */
    private function addCurrencyExposure(array &$rows, string $currency, float $netVolume, float $grossVolume): void
    {
        if (!isset($rows[$currency])) { $rows[$currency] = ['currency'=>$currency,'net_volume'=>0.0,'gross_volume'=>0.0,'legs'=>0]; }
        $rows[$currency]['net_volume'] += $netVolume; $rows[$currency]['gross_volume'] += $grossVolume; $rows[$currency]['legs']++;
    }

    /** @return array{0:string,1:string} */
    private function splitSymbolCurrencies(string $symbol): array
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z]/', '', $symbol) ?? '');
        $assets = ['USDT','USDC','BTC','ETH','BNB','XAU','XAG','USD','EUR','GBP','JPY','CHF','CAD','AUD','NZD','RUB','CNY','CNH','HKD','SGD','NOK','SEK','DKK','PLN','TRY','ZAR','MXN','BRL'];
        $length = strlen($clean);
        for ($start = 0; $start < $length; $start++) {
            foreach ($assets as $base) {
                if (substr($clean, $start, strlen($base)) !== $base) { continue; }
                $offset = $start + strlen($base);
                foreach ($assets as $quote) {
                    if ($base !== $quote && substr($clean, $offset, strlen($quote)) === $quote) { return [$base, $quote]; }
                }
            }
        }
        return ['', ''];
    }

    /** @param array<int,array<string,mixed>> $positions @param array<int,array<string,mixed>> $assets @return array<string,mixed> */
    private function riskDistributionStats(array $positions, array $assets = []): array
    {
        if ($assets) {
            $rows=[];$total=0.0;
            foreach($assets as $asset){$symbol=strtoupper(trim((string)($asset['asset']??'UNKNOWN')))?:'UNKNOWN';$value=abs((float)($asset['market_value']??0));if(!isset($rows[$symbol])){$rows[$symbol]=['symbol'=>$symbol,'positions'=>0,'volume'=>0.0,'market_value'=>0.0,'floating_profit'=>0.0,'basis'=>'market_value'];}$rows[$symbol]['positions']++;$rows[$symbol]['volume']+=(float)($asset['quantity']??0);$rows[$symbol]['market_value']+=$value;$total+=$value;}
            $concentration=0.0;$top=0.0;foreach($rows as &$row){$share=$total>0?(float)$row['market_value']/$total*100:0.0;$row['volume']=round((float)$row['volume'],8);$row['market_value']=round((float)$row['market_value'],2);$row['share_percent']=round($share,2);$concentration+=($share/100)**2*100;$top=max($top,$share);}unset($row);uasort($rows,static fn(array $a,array $b):int=>(float)$b['share_percent']<=>(float)$a['share_percent']);return ['symbols'=>array_values($rows),'concentration_score'=>round($concentration,2),'top_symbol_share_percent'=>round($top,2),'basis'=>'market_value'];
        }
        $rows = []; $total = 0.0;
        foreach ($positions as $position) {
            $symbol = strtoupper(trim((string)($position['symbol'] ?? 'UNKNOWN'))) ?: 'UNKNOWN';
            if (!isset($rows[$symbol])) { $rows[$symbol] = ['symbol'=>$symbol,'positions'=>0,'volume'=>0.0,'floating_profit'=>0.0]; }
            $volume = abs((float)($position['volume'] ?? 0));
            $rows[$symbol]['positions']++; $rows[$symbol]['volume'] += $volume; $rows[$symbol]['floating_profit'] += (float)($position['profit'] ?? 0); $total += $volume;
        }
        $concentration = 0.0; $top = 0.0;
        foreach ($rows as &$row) {
            $share = $total > 0 ? (float)$row['volume'] / $total * 100 : 0.0;
            $row['volume'] = round((float)$row['volume'], 4); $row['floating_profit'] = round((float)$row['floating_profit'], 2); $row['share_percent'] = round($share, 2);
            $concentration += ($share / 100) ** 2 * 100; $top = max($top, $share);
        }
        unset($row);
        uasort($rows, static fn(array $a,array $b): int => (float)$b['share_percent'] <=> (float)$a['share_percent']);
        return ['symbols'=>array_values($rows),'concentration_score'=>round($concentration,2),'top_symbol_share_percent'=>round($top,2)];
    }

    /** @param array<int,array<string,mixed>> $snapshots @param array<int,array<string,mixed>> $cashFlows @return array<int,array<string,mixed>> */
    private function dailyStats(array $snapshots, array $cashFlows): array
    {
        $days = [];
        foreach ($snapshots as $snapshot) {
            $day = substr((string)($snapshot['captured_at'] ?? ''), 0, 10); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) { continue; }
            if (!isset($days[$day])) { $days[$day] = ['date'=>$day,'first_balance'=>(float)($snapshot['balance']??0),'balance'=>(float)($snapshot['balance']??0),'equity'=>(float)($snapshot['equity']??0),'drawdown'=>(float)($snapshot['drawdown_percent']??0),'cash_flow'=>0.0]; }
            $days[$day]['balance'] = (float)($snapshot['balance'] ?? 0); $days[$day]['equity'] = (float)($snapshot['equity'] ?? 0); $days[$day]['drawdown'] = max((float)$days[$day]['drawdown'], (float)($snapshot['drawdown_percent'] ?? 0));
        }
        foreach ($cashFlows as $flow) { $day = substr((string)($flow['occurred_at'] ?? ''), 0, 10); if (isset($days[$day])) { $days[$day]['cash_flow'] += (float)($flow['amount'] ?? 0); } }
        foreach ($days as &$row) { $base=(float)$row['first_balance']; $row['return_percent']=$base>0?round(((float)$row['balance']-(float)$row['cash_flow']-$base)/$base*100,2):0.0; unset($row['first_balance']); }
        unset($row); ksort($days);
        return array_values($days);
    }

    /** @param array<int,array<string,mixed>> $snapshots @return array<int,array<string,mixed>> */
    private function chartSeries(array $snapshots): array
    {
        if (count($snapshots) > 240) { $snapshots = array_slice($snapshots, -240); }
        $series = [];
        foreach ($snapshots as $snapshot) {
            $series[] = [
                'captured_at'=>(string)($snapshot['captured_at']??''),
                'balance'=>round((float)($snapshot['balance']??0),2),
                'equity'=>round((float)($snapshot['equity']??0),2),
                'drawdown'=>round((float)($snapshot['drawdown_percent']??0),2),
                'margin_load'=>(float)($snapshot['equity']??0)>0?round((float)($snapshot['margin']??0)/(float)$snapshot['equity']*100,2):0.0,
            ];
        }
        return $series;
    }

    /** @param array<string,mixed> $curve @param array<string,mixed> $trades @param array<string,mixed> $riskDistribution */
    private function riskScore(array $curve, array $trades, array $riskDistribution = []): int
    {
        $score = 100;
        $score -= min(50, (int)round((float)($curve['max_drawdown'] ?? 0) * 2));
        $score -= min(25, (int)round((float)($curve['max_margin_load'] ?? 0) / 4));
        if ((float)($trades['profit_factor'] ?? 0) < 1.0 && (int)($trades['trades'] ?? 0) > 0) { $score -= 15; }
        $concentration = (float)($riskDistribution['concentration_score'] ?? 0);
        if ($concentration > 50) { $score -= min(15, (int)round(($concentration - 50) / 4)); }
        return max(0, min(100, $score));
    }

    /** @param array<int,array<string,mixed>> $cashFlows */
    private function cashFlowBetween(array $cashFlows, int $from, int $to): float
    {
        $sum = 0.0;
        foreach ($cashFlows as $flow) { $ts = strtotime((string)($flow['occurred_at'] ?? '')) ?: 0; if ($ts > $from && $ts <= $to) { $sum += (float)($flow['amount'] ?? 0); } }
        return $sum;
    }

    /** @param array<int,float> $returns */
    private function sharpe(array $returns): float
    {
        $count = count($returns); if ($count < 2) { return 0.0; }
        $mean = array_sum($returns) / $count; $variance = 0.0;
        foreach ($returns as $return) { $variance += ($return - $mean) ** 2; }
        $std = sqrt($variance / ($count - 1));
        return $std > 0 ? round(($mean / $std) * sqrt(252), 3) : 0.0;
    }

    /** @param array<string,mixed> $deal */
    private function dealResult(array $deal): float
    {
        return (float)($deal['profit'] ?? 0) + (float)($deal['commission'] ?? 0) + (float)($deal['swap'] ?? 0);
    }

    /** @param array<string,mixed> $analytics */
    private function persist(int $accountId, array $analytics): void
    {
        $now = date('Y-m-d H:i:s'); $json = json_encode($analytics, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $old = $this->safeFindOne('trading_account_analytics', ['account_id'=>$accountId]);
        if ($old) { $this->db->update('trading_account_analytics', ['analytics_json'=>$json,'updated_at'=>$now], ['id'=>(int)($old['id']??0)]); }
        else { $this->db->insert('trading_account_analytics', ['account_id'=>$accountId,'analytics_json'=>$json,'updated_at'=>$now,'created_at'=>$now]); }

        foreach (['trading_daily_stats','trading_monthly_stats','trading_symbol_stats'] as $table) { $this->db->delete($table, ['account_id'=>$accountId]); }
        foreach ((array)($analytics['daily'] ?? []) as $row) { $this->db->insert('trading_daily_stats', ['account_id'=>$accountId,'stat_date'=>(string)($row['date']??''),'stats_json'=>json_encode($row,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'created_at'=>$now]); }
        foreach ((array)($analytics['monthly'] ?? []) as $row) { $this->db->insert('trading_monthly_stats', ['account_id'=>$accountId,'stat_month'=>(string)($row['month']??''),'stats_json'=>json_encode($row,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'created_at'=>$now]); }
        foreach ((array)($analytics['symbols'] ?? []) as $row) { $this->db->insert('trading_symbol_stats', ['account_id'=>$accountId,'symbol'=>(string)($row['symbol']??''),'stats_json'=>json_encode($row,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'created_at'=>$now]); }
    }

    /** @return array<string,mixed> */
    private function emptyAnalytics(): array
    {
        return ['summary'=>['gain'=>0.0,'absolute_gain'=>0.0,'balance'=>0.0,'equity'=>0.0,'current_drawdown'=>0.0,'max_drawdown'=>0.0,'profit_factor'=>0.0,'win_rate'=>0.0,'trades'=>0,'open_positions'=>0,'risk_score'=>100,'exposure_concentration_score'=>0.0,'top_symbol_exposure_percent'=>0.0],'chart_series'=>[],'monthly'=>[],'daily'=>[],'symbols'=>[],'exposure'=>[],'currency_exposure'=>[],'risk_distribution'=>[],'asset_allocations'=>[],'generated_at'=>date('Y-m-d H:i:s')];
    }

    private function safeFindAll(string $table,array $conditions=[],array $options=[]): array { try { return $this->db->findAll($table,$conditions,$options); } catch (Throwable $e) { return []; } }
    private function safeFindOne(string $table,array $conditions=[]): ?array { try { return $this->db->findOne($table,$conditions); } catch (Throwable $e) { return null; } }
}
