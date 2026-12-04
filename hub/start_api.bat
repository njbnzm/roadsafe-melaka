@echo off
REM Double-click to start the group Hub API (Windows).
cd /d "%~dp0"
call venv\Scripts\activate
echo Starting Hub API on http://127.0.0.1:8000  (test page: http://127.0.0.1:8000/docs)
python -m uvicorn main:app --host 127.0.0.1 --port 8000
pause
