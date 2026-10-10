from __future__ import annotations
import sys
from pathlib import Path
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from provider_adapters import AlpacaAdapter, BinanceAdapter, BybitAdapter, OkxAdapter, IbkrAdapter, build_adapter
from read_only_http import ReadOnlyHttpClient


class FakeTransport:
    def __init__(self, routes):
        self.routes = routes
        self.calls = []
    def get(self, path, *, params=None, headers=None):
        self.calls.append((path, dict(params or {}), dict(headers or {})))
        value = self.routes.get(path, {})
        return value() if callable(value) else value


class AdapterTests(unittest.TestCase):
    def test_alpaca_normalization(self):
        fake=FakeTransport({
            '/v2/account':{'equity':'1200','cash':'1000','buying_power':'500'},
            '/v2/positions':[{'symbol':'AAPL','qty':'2','market_value':'400','side':'long','avg_entry_price':'180','current_price':'200','unrealized_pl':'40'}],
            '/v2/orders':[{'id':'O1','symbol':'AAPL','side':'buy','qty':'1','limit_price':'190','status':'new'}],
            '/v2/account/activities/FILL':[{'id':'F1','symbol':'AAPL','side':'sell','qty':'1','price':'195','transaction_time':'2026-06-09T00:00:00Z'}],
        })
        out=AlpacaAdapter(fake,{'api_key':'k','api_secret':'s'},{'quote_currency':'USD'}).collect()
        self.assertEqual(out['platform'],'alpaca');self.assertEqual(out['snapshot']['equity'],1200.0);self.assertEqual(out['positions'][0]['symbol'],'AAPL');self.assertEqual(out['assets'][0]['allocation_percent'],100.0)
        self.assertTrue(all(call[0].startswith('/v2/') for call in fake.calls))

    def test_binance_signed_read_only(self):
        fake=FakeTransport({
            '/api/v3/account':{'balances':[{'asset':'USDT','free':'100','locked':'0'},{'asset':'BTC','free':'0.1','locked':'0'}]},
            '/api/v3/ticker/price':[{'symbol':'BTCUSDT','price':'50000'}],
            '/api/v3/openOrders':[{'orderId':1,'symbol':'BTCUSDT','side':'BUY','origQty':'0.01','price':'49000','status':'NEW'}],
            '/api/v3/myTrades':[{'id':2,'symbol':'BTCUSDT','isBuyer':True,'qty':'0.01','price':'48000','commission':'0.1','time':1000}],
        })
        out=BinanceAdapter(fake,{'api_key':'k','api_secret':'s'},{'quote_currency':'USDT','symbols':['BTCUSDT']}).collect()
        self.assertEqual(out['snapshot']['equity'],5100.0);self.assertEqual(len(out['assets']),2);self.assertEqual(out['deals'][0]['symbol'],'BTCUSDT')
        signed=[c for c in fake.calls if c[0] in {'/api/v3/account','/api/v3/openOrders','/api/v3/myTrades'}]
        self.assertTrue(all('signature' in c[1] and c[2].get('X-MBX-APIKEY')=='k' for c in signed))

    def test_bybit_normalization(self):
        fake=FakeTransport({
            '/v5/account/wallet-balance':{'result':{'list':[{'totalEquity':'1000','totalWalletBalance':'950','totalAvailableBalance':'800','totalPerpUPL':'50','coin':[{'coin':'USDT','walletBalance':'950','usdValue':'950'}]}]}},
            '/v5/position/list':{'result':{'list':[{'symbol':'BTCUSDT','positionIdx':0,'size':'0.1','side':'Buy','avgPrice':'50000','markPrice':'51000','unrealisedPnl':'100'}]}},
            '/v5/order/realtime':{'result':{'list':[]}},'/v5/execution/list':{'result':{'list':[]}},
        })
        out=BybitAdapter(fake,{'api_key':'k','api_secret':'s'},{'quote_currency':'USDT'}).collect()
        self.assertEqual(out['snapshot']['equity'],1000.0);self.assertEqual(out['positions'][0]['side'],'buy');self.assertTrue(all('X-BAPI-SIGN' in c[2] for c in fake.calls))

    def test_okx_normalization(self):
        fake=FakeTransport({
            '/api/v5/account/balance':{'data':[{'totalEq':'250','availEq':'200','details':[{'ccy':'USDT','cashBal':'250','eqUsd':'250'}]}]},
            '/api/v5/account/positions':{'data':[]},'/api/v5/trade/orders-pending':{'data':[]},'/api/v5/trade/fills-history':{'data':[]},
        })
        out=OkxAdapter(fake,{'api_key':'k','api_secret':'s','api_passphrase':'p'},{'quote_currency':'USD'}).collect()
        self.assertEqual(out['snapshot']['equity'],250.0);self.assertEqual(out['assets'][0]['asset'],'USDT');self.assertTrue(all('OK-ACCESS-SIGN' in c[2] for c in fake.calls))

    def test_ibkr_local_portfolio_gets(self):
        fake=FakeTransport({
            '/portfolio/accounts':[{'accountId':'U123'}],'/portfolio/U123/ledger':{'BASE':{'currency':'USD','netliquidationvalue':5000,'cashbalance':4000,'unrealizedpnl':100}},
            '/portfolio/U123/positions/0':[{'conid':265598,'ticker':'AAPL','position':2,'mktValue':400,'avgCost':180,'mktPrice':200,'unrealizedPnl':40}],
        })
        out=IbkrAdapter(fake,{},{}).collect();self.assertEqual(out['platform'],'ibkr');self.assertEqual(out['assets'][0]['asset'],'AAPL')
        self.assertEqual([c[0] for c in fake.calls],['/portfolio/accounts','/portfolio/U123/ledger','/portfolio/U123/positions/0'])

    def test_factory_and_transport_surface(self):
        fake=FakeTransport({});self.assertIsInstance(build_adapter('alpaca',fake,{},{}),AlpacaAdapter)
        self.assertFalse(hasattr(ReadOnlyHttpClient,'post'));self.assertFalse(hasattr(ReadOnlyHttpClient,'request'))
        with self.assertRaises(ValueError): ReadOnlyHttpClient('http://example.org')
        with self.assertRaises(ValueError): ReadOnlyHttpClient('https://example.org',allow_local_unverified_tls=True)

if __name__=='__main__': unittest.main()
