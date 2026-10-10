@echo off
setlocal
cd /d "%~dp0"
python enix_mt4_bridge_collector.py --config config.json
endlocal
