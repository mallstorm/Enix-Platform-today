#property strict
#property description "Enix Platform Signals MT4 read-only provider snapshot bridge 2.1.0"
#property description "Observation only. It does not change the trading account."

input string InpSnapshotFile = "enix-signals-provider-mt4-snapshot.json";
input bool   InpUseCommonFiles = true;
input int    InpIntervalSeconds = 2;

string JsonEscape(string value)
{
   StringReplace(value, "\\", "\\\\");
   StringReplace(value, "\"", "\\\"");
   StringReplace(value, "\r", "\\r");
   StringReplace(value, "\n", "\\n");
   return value;
}

string JsonNumber(double value)
{
   return DoubleToString(value, 8);
}

string BuildPositionsJson()
{
   string json = "[";
   bool first = true;
   int total = OrdersTotal();
   for(int i = 0; i < total; i++)
   {
      if(!OrderSelect(i, SELECT_BY_POS, MODE_TRADES))
         continue;
      int type = OrderType();
      if(type != OP_BUY && type != OP_SELL)
         continue;
      string symbol = OrderSymbol();
      double currentPrice = MarketInfo(symbol, type == OP_BUY ? MODE_BID : MODE_ASK);
      if(currentPrice <= 0)
         currentPrice = OrderOpenPrice();
      if(!first)
         json += ",";
      first = false;
      json += "{\"ticket\":" + IntegerToString(OrderTicket())
           +  ",\"symbol\":\"" + JsonEscape(symbol) + "\""
           +  ",\"side\":\"" + (type == OP_BUY ? "buy" : "sell") + "\""
           +  ",\"volume\":" + JsonNumber(OrderLots())
           +  ",\"price\":" + JsonNumber(currentPrice)
           +  ",\"stop_loss\":" + JsonNumber(OrderStopLoss())
           +  ",\"take_profit\":" + JsonNumber(OrderTakeProfit())
           +  "}";
   }
   return json + "]";
}

bool WriteSnapshot()
{
   int commonFlag = InpUseCommonFiles ? FILE_COMMON : 0;
   string tmp = InpSnapshotFile + ".tmp";
   string json = "{\"generated_at\":" + IntegerToString((int)TimeGMT())
              +  ",\"connected\":" + (IsConnected() ? "true" : "false")
              +  ",\"account_login\":" + IntegerToString(AccountNumber())
              +  ",\"account_server\":\"" + JsonEscape(AccountServer()) + "\""
              +  ",\"positions\":" + BuildPositionsJson()
              +  "}";
   int handle = FileOpen(tmp, FILE_WRITE | FILE_TXT | FILE_ANSI | commonFlag);
   if(handle == INVALID_HANDLE)
      return false;
   FileWriteString(handle, json);
   FileFlush(handle);
   FileClose(handle);
   FileDelete(InpSnapshotFile, commonFlag);
   return FileMove(tmp, commonFlag, InpSnapshotFile, FILE_REWRITE);
}

int OnInit()
{
   EventSetTimer(MathMax(1, InpIntervalSeconds));
   WriteSnapshot();
   return INIT_SUCCEEDED;
}

void OnDeinit(const int reason)
{
   EventKillTimer();
}

void OnTimer()
{
   WriteSnapshot();
}
