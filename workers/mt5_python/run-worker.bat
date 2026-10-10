@echo off
setlocal
cd /d %~dp0
python enix_mt5_collector.py --config config.json
endlocal
