@echo off
cd /d "%~dp0"
echo Dang chay web tai http://localhost:8000
echo Nhan Ctrl+C de dung.
start "" http://localhost:8000
php -c "%~dp0php.ini" -S localhost:8000
pause
