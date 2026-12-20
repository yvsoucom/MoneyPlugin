FROM php:8.3-cli-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /opt/plugin
COPY runtime/router.php /opt/plugin/runtime/router.php
EXPOSE 8082
CMD ["php", "-S", "0.0.0.0:8082", "-t", "/opt/plugin/runtime", "/opt/plugin/runtime/router.php"]
