# PHP AdBlock Browser + Video Finder

Proxy duyệt web 1 file: chặn quảng cáo/theo dõi, tìm link video trực tiếp (.mp4, .m3u8...).

Yêu cầu: PHP 8.0+ với `curl`, `mbstring`, `dom`, `openssl`.

## Chạy trên máy (Windows)

Nhấp đúp `start-web.bat`, hoặc:

```
php -c php.ini -S localhost:8000 -t .
```

(`php.ini` + `cacert.pem` trong repo này là bản cấu hình riêng cho máy local, không được commit.)

## Chạy bằng Docker

```
docker build -t vohan .
docker run -p 8080:80 vohan
```

Mở http://localhost:8080

## Deploy lên Render (miễn phí, tự build từ repo này)

1. Vào https://render.com → **New +** → **Blueprint**
2. Chọn repo `dan36tha-pixel/vohan` (cấp quyền GitHub nếu cần)
3. Render đọc `render.yaml` → chọn region **Singapore**, instance **Free** → **Apply**
4. Chờ 2–5 phút, link dạng `https://vohan.onrender.com`

Hướng dẫn đầy đủ (từng màn hình, xử lý lỗi, giới hạn free): xem [DEPLOY-RENDER.md](DEPLOY-RENDER.md).

## Lưu ý

GitHub Pages **không chạy được PHP** (chỉ phục vụ file tĩnh) nên không thể chạy trực tiếp tại
`github.com/dan36tha-pixel/vohan`. Repo này chỉ chứa mã nguồn; muốn có web chạy thật thì dùng
Render, Railway, Fly.io, VPS hoặc hosting PHP bất kỳ (chỉ cần copy `index.php` vào thư mục web).

## Link công khai tạm thời (không cần tài khoản)

Chạy `start-web.bat` trước, rồi chạy `start-public.bat` — script tự tải `cloudflared`
và in ra link `https://<tên-ngẫu-nhiên>.trycloudflare.com`. Link sống chừng nào máy + 2 cửa sổ
lệnh còn mở; tắt là mất.

Các nền tảng khác:
- Railway / Fly.io: chọn deploy from repo, có sẵn `Dockerfile`
- Shared hosting / cPanel: upload `index.php` vào `public_html`
- Demo nhanh từ máy: `cloudflared tunnel --url http://localhost:8000`

`filters.txt` (tùy chọn): mỗi dòng 1 domain cần chặn thêm, dòng bắt đầu bằng `#` là ghi chú.
