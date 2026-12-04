@echo off
REM Double-click to open the ngrok tunnel to the Hub API (Windows).
REM Keep this window open together with start_api.bat.
ngrok http 8000
pause
