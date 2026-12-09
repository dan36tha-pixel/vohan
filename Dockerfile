# PHP 8.2 CLI, đủ extension cho proxy: curl, mbstring (+ CA bundle có sẵn trong image)
FROM php:8.2-cli

RUN apt-get update \
 && apt-get install -y --no-install-recommends libcurl4-openssl-dev libonig-dev ca-certificates \
 && docker-php-ext-install curl mbstring \
 && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY index.php /app/index.php
COPY filters.txt /app/filters.txt

ENV PORT=8080
EXPOSE 8080

# Render/Railway/Fly truyền biến PORT; shell form để biến được expand
# PHP_CLI_SERVER_WORKERS để tải song song tài nguyên của trang được proxy
CMD ["sh", "-c", "PHP_CLI_SERVER_WORKERS=${WEB_CONCURRENCY:-4} php -S 0.0.0.0:${PORT} -t /app"]
