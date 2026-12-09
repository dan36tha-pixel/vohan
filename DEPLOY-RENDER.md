# Deploy lên Render — hướng dẫn chi tiết

Repo đã có sẵn `Dockerfile` + `render.yaml`, nên Render chỉ cần build và chạy, không phải cấu hình gì thêm.

- Repo: https://github.com/dan36tha-pixel/vohan
- Kết quả: link dạng `https://vohan.onrender.com` (hoặc `https://vohan-xxxx.onrender.com` nếu tên đã bị dùng)

---

## Cách 1 — Blueprint (nhanh nhất, dùng render.yaml)

1. Mở https://dashboard.render.com → đăng nhập bằng **GitHub**.
2. Bấm **New +** (góc trên phải) → chọn **Blueprint**.
3. Màn hình **Connect a repository**:
   - Nếu chưa thấy repo: bấm **Configure account** / **GitHub** → cấp quyền cho Render truy cập
     `dan36tha-pixel/vohan` (chọn *Only select repositories* → chọn `vohan` → **Install**).
   - Quay lại, chọn `dan36tha-pixel/vohan` → **Connect**.
4. Render đọc `render.yaml`, hiện service **vohan**:
   - **Region**: `Singapore (Southeast Asia)` — gần Việt Nam nhất
   - **Instance Type**: `Free`
   - **Branch**: `main`
5. Bấm **Apply** / **Deploy Blueprint**.
6. Chờ ~2–5 phút. Theo dõi ở tab **Logs** — build xong sẽ thấy
   `Starting service...` và `Listening on 0.0.0.0:10000`.
7. Link web nằm ở đầu trang service (dưới tên **vohan**), bấm vào là mở.

## Cách 2 — Web Service thủ công (không dùng render.yaml)

1. https://dashboard.render.com → **New +** → **Web Service**.
2. Chọn **Public Git repository** → dán `https://github.com/dan36tha-pixel/vohan` → **Continue**.
3. Điền:
   - **Name**: `vohan`
   - **Region**: `Singapore`
   - **Branch**: `main`
   - **Runtime**: **Docker** (Render tự thấy `Dockerfile`)
   - **Instance Type**: **Free**
4. **Create Web Service** → chờ build.

---

## Sau khi deploy

| Việc | Cách làm |
| --- | --- |
| Xem log build/chạy | Tab **Logs** của service |
| Cập nhật code | `git push` lên `main` → Render tự build lại (autoDeploy) |
| Deploy lại tay | Nút **Manual Deploy** → *Deploy latest commit* |
| Đổi biến môi trường | Tab **Environment** → thêm/sửa → Save (tự restart) |
| Gắn tên miền riêng | Tab **Settings** → **Custom Domains** → thêm domain → trỏ CNAME về `*.onrender.com` |

Biến môi trường có sẵn trong image: `PORT` (Render tự truyền, mặc định `10000`),
`WEB_CONCURRENCY` (số worker của PHP built-in server, mặc định `4` — tăng nếu tải nhiều).

## Giới hạn gói Free

- Service **ngủ sau ~15 phút** không có truy cập; request đầu tiên sau đó mất **30–60 giây** để đánh thức.
- 750 giờ chạy/tháng cho cả tài khoản.
- 512 MB RAM, CPU chia sẻ.
- Băng thông 100 GB/tháng.
- Không dùng được cron/background worker ở gói free (không cần cho app này).

## Lỗi thường gặp

**Build fail ở bước `docker-php-ext-install`**
→ Mở Logs xem package nào thiếu. Dockerfile hiện cài `libcurl4-openssl-dev`, `libonig-dev`, `ca-certificates`;
nếu Render đổi base image Debian, thêm gói tương ứng.

**Build xong nhưng mở link bị 502 / "no open ports detected"**
→ Service phải lắng nghe trên `$PORT` của Render. Dockerfile đã dùng
`php -S 0.0.0.0:${PORT}`, nên kiểm tra tab Environment xem `PORT` có bị sửa thành giá trị khác không.

**Trang mở được nhưng proxy báo "Không kết nối được tới trang: SSL certificate..."**
→ Thiếu CA bundle. Image `php:8.2-cli` đã có `ca-certificates`; nếu tự đổi base image, cài `ca-certificates`
hoặc trỏ `curl.cainfo` tới `cacert.pem`.

**Proxy báo "Không phân giải được tên miền hoặc địa chỉ nội bộ bị chặn"**
→ Host đích trỏ về IP nội bộ (127.x, 10.x, 192.168.x) — app chặn có chủ đích (SSRF). Với trang thật thì không gặp.

**Tên `vohan` bị chiếm**
→ Render tự thêm hậu tố, link thành `https://vohan-ab12.onrender.com`. Vẫn dùng bình thường.

## Chạy thử bằng Docker ở máy (nếu có Docker Desktop)

```
docker build -t vohan .
docker run -p 8080:8080 -e PORT=8080 vohan
```

Mở http://localhost:8080 — giống hệt môi trường Render.
