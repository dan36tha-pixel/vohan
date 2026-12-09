@echo off
cd /d "%~dp0"
if not exist "bin\cloudflared.exe" (
  echo Dang tai cloudflared...
  powershell -NoProfile -Command "New-Item -ItemType Directory -Force bin | Out-Null; Invoke-WebRequest 'https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-windows-amd64.exe' -OutFile 'bin\cloudflared.exe' -UseBasicParsing"
)
echo.
echo ==== Link cong khai se hien o dong https://....trycloudflare.com ben duoi ====
echo (Can chay start-web.bat truoc de web o cong 8000)
echo.
bin\cloudflared.exe tunnel --url http://localhost:8000 --no-autoupdate
pause
