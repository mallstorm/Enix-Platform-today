// Enix Platform MT4 Bridge Snapshot 2.1.0
// Read-only MQL4 bridge: writes an atomic account snapshot to MQL4/Files.
// No OrderSend, no OrderClose, no OrderModify.
#property strict

input int TimerSeconds = 15;
input string SnapshotFile = "enix-platform-mt4-snapshot.json";
input string TempFile = "enix-platform-mt4-snapshot.tmp";

int OnInit()
{
   EventSetTimer(MathMax(5, TimerSeconds));
   WriteSnapshot();
   return(INIT_SUCCEEDED);
}

void OnDeinit(const int reason)
{
   EventKillTimer();
}

void OnTimer()
{
   WriteSnapshot();
}

string Esc(string value)
{
   StringReplace(value, "\\", "\\\\");
   StringReplace(value, "\"", "\\\"");
   StringReplace(value, "\r", "\\r");
   StringReplace(value, "\n", "\\n");
   return value;
}

string TimeText(datetime value)
{
   if(value <= 0) return "";
   return TimeToString(value, TIME_DATE|TIME_SECONDS);
}

string SideText(int type)
{
   if(type == OP_SELL || type == OP_SELLLIMIT || type == OP_SELLSTOP) return "sell";
   return "buy";
}

bool IsMarketOrder(int type)
{
   return type == OP_BUY || type == OP_SELL;
}

bool IsPendingOrder(int type)
{
   return type == OP_BUYLIMIT || type == OP_SELLLIMIT || type == OP_BUYSTOP || type == OP_SELLSTOP;
}

void WritePositions(int handle)
{
   FileWriteString(handle, "\"positions\":[");
   bool first = true;
   for(int index = 0; index < OrdersTotal(); index++)
   {
      if(!OrderSelect(index, SELECT_BY_POS, MODE_TRADES)) continue;
      int type = OrderType();
      if(!IsMarketOrder(type)) continue;
      if(!first) FileWriteString(handle, ",");
      first = false;
      double currentPrice = type == OP_BUY ? MarketInfo(OrderSymbol(), MODE_BID) : MarketInfo(OrderSymbol(), MODE_ASK);
      int symbolDigits = (int)MarketInfo(OrderSymbol(), MODE_DIGITS);
      FileWriteString(handle,
         "{\"ticket\":\"" + IntegerToString(OrderTicket()) + "\"," +
         "\"symbol\":\"" + Esc(OrderSymbol()) + "\"," +
         "\"side\":\"" + SideText(type) + "\"," +
         "\"volume\":" + DoubleToString(OrderLots(), 4) + "," +
         "\"open_price\":" + DoubleToString(OrderOpenPrice(), symbolDigits) + "," +
         "\"current_price\":" + DoubleToString(currentPrice, symbolDigits) + "," +
         "\"profit\":" + DoubleToString(OrderProfit() + OrderSwap() + OrderCommission(), 2) + "," +
         "\"opened_at\":\"" + Esc(TimeText(OrderOpenTime())) + "\"," +
         "\"magic\":" + IntegerToString(OrderMagicNumber()) + "}"
      );
   }
   FileWriteString(handle, "],\n");
}

void WriteOrders(int handle)
{
   FileWriteString(handle, "\"orders\":[");
   bool first = true;
   for(int index = 0; index < OrdersTotal(); index++)
   {
      if(!OrderSelect(index, SELECT_BY_POS, MODE_TRADES)) continue;
      int type = OrderType();
      if(!IsPendingOrder(type)) continue;
      if(!first) FileWriteString(handle, ",");
      first = false;
      int symbolDigits = (int)MarketInfo(OrderSymbol(), MODE_DIGITS);
      FileWriteString(handle,
         "{\"ticket\":\"" + IntegerToString(OrderTicket()) + "\"," +
         "\"symbol\":\"" + Esc(OrderSymbol()) + "\"," +
         "\"side\":\"" + SideText(type) + "\"," +
         "\"volume\":" + DoubleToString(OrderLots(), 4) + "," +
         "\"price\":" + DoubleToString(OrderOpenPrice(), symbolDigits) + "," +
         "\"status\":\"pending\"," +
         "\"magic\":" + IntegerToString(OrderMagicNumber()) + "}"
      );
   }
   FileWriteString(handle, "],\n");
}

void WriteDeals(int handle)
{
   FileWriteString(handle, "\"deals\":[");
   bool first = true;
   for(int index = 0; index < OrdersHistoryTotal(); index++)
   {
      if(!OrderSelect(index, SELECT_BY_POS, MODE_HISTORY)) continue;
      int type = OrderType();
      if(!IsMarketOrder(type) || OrderCloseTime() <= 0) continue;
      if(!first) FileWriteString(handle, ",");
      first = false;
      int symbolDigits = (int)MarketInfo(OrderSymbol(), MODE_DIGITS);
      FileWriteString(handle,
         "{\"ticket\":\"" + IntegerToString(OrderTicket()) + "\"," +
         "\"symbol\":\"" + Esc(OrderSymbol()) + "\"," +
         "\"side\":\"" + SideText(type) + "\"," +
         "\"volume\":" + DoubleToString(OrderLots(), 4) + "," +
         "\"open_price\":" + DoubleToString(OrderOpenPrice(), symbolDigits) + "," +
         "\"close_price\":" + DoubleToString(OrderClosePrice(), symbolDigits) + "," +
         "\"commission\":" + DoubleToString(OrderCommission(), 2) + "," +
         "\"swap\":" + DoubleToString(OrderSwap(), 2) + "," +
         "\"profit\":" + DoubleToString(OrderProfit(), 2) + "," +
         "\"opened_at\":\"" + Esc(TimeText(OrderOpenTime())) + "\"," +
         "\"closed_at\":\"" + Esc(TimeText(OrderCloseTime())) + "\"," +
         "\"magic\":" + IntegerToString(OrderMagicNumber()) + "}"
      );
   }
   FileWriteString(handle, "],\n");
}

void WriteCashFlows(int handle)
{
   FileWriteString(handle, "\"cash_flows\":[");
   bool first = true;
   for(int index = 0; index < OrdersHistoryTotal(); index++)
   {
      if(!OrderSelect(index, SELECT_BY_POS, MODE_HISTORY)) continue;
      int type = OrderType();
      if(type != OP_BALANCE && type != OP_CREDIT) continue;
      double amount = OrderProfit();
      if(!first) FileWriteString(handle, ",");
      first = false;
      FileWriteString(handle,
         "{\"external_id\":\"" + IntegerToString(OrderTicket()) + "\"," +
         "\"flow_type\":\"" + (amount >= 0 ? "deposit" : "withdrawal") + "\"," +
         "\"amount\":" + DoubleToString(amount, 2) + "," +
         "\"occurred_at\":\"" + Esc(TimeText(OrderCloseTime() > 0 ? OrderCloseTime() : OrderOpenTime())) + "\"}"
      );
   }
   FileWriteString(handle, "]\n");
}

void WriteSnapshot()
{
   int handle = FileOpen(TempFile, FILE_WRITE|FILE_TXT|FILE_UTF8);
   if(handle == INVALID_HANDLE) return;
   double balance = AccountBalance();
   double equity = AccountEquity();
   double drawdown = balance > 0 ? MathMax(0, (balance - equity) / balance * 100) : 0;
   string capturedAt = TimeText(TimeGMT());

   FileWriteString(handle, "{\n");
   FileWriteString(handle, "\"platform\":\"mt4\",\n");
   FileWriteString(handle, "\"captured_at\":\"" + Esc(capturedAt) + "\",\n");
   FileWriteString(handle, "\"read_only_verified\":" + (AccountInfoInteger(ACCOUNT_TRADE_ALLOWED) ? "false" : "true") + ",\n");
   FileWriteString(handle,
      "\"account\":{\"login\":\"" + IntegerToString(AccountNumber()) + "\"," +
      "\"server\":\"" + Esc(AccountServer()) + "\"," +
      "\"currency\":\"" + Esc(AccountCurrency()) + "\"," +
      "\"leverage\":\"1:" + IntegerToString(AccountLeverage()) + "\"," +
      "\"type\":\"" + (IsDemo() ? "demo" : "real") + "\"},\n"
   );
   FileWriteString(handle,
      "\"snapshot\":{\"captured_at\":\"" + Esc(capturedAt) + "\"," +
      "\"balance\":" + DoubleToString(balance, 2) + "," +
      "\"equity\":" + DoubleToString(equity, 2) + "," +
      "\"margin\":" + DoubleToString(AccountMargin(), 2) + "," +
      "\"free_margin\":" + DoubleToString(AccountFreeMargin(), 2) + "," +
      "\"floating_profit\":" + DoubleToString(AccountProfit(), 2) + "," +
      "\"drawdown_percent\":" + DoubleToString(drawdown, 4) + "},\n"
   );
   WritePositions(handle);
   WriteOrders(handle);
   WriteDeals(handle);
   WriteCashFlows(handle);
   FileWriteString(handle, "}\n");
   FileFlush(handle);
   FileClose(handle);

   if(!FileMove(TempFile, 0, SnapshotFile, FILE_REWRITE))
   {
      FileDelete(SnapshotFile);
      FileMove(TempFile, 0, SnapshotFile, FILE_REWRITE);
   }
}
