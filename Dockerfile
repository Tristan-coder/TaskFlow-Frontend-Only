FROM debian:trixie-slim AS php-build
ARG PHP_SHA256=5f84beaa3d763aee1e4feed99bf54ec692c383b322e25626807b589238c3a087
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates curl xz-utils build-essential pkg-config libxml2-dev libssl-dev libcurl4-openssl-dev libpq-dev zlib1g-dev
RUN cd /tmp && curl -fsSLO https://www.php.net/distributions/php-8.6.0.tar.xz && \
    echo "$PHP_SHA256  php-8.6.0.tar.xz" | sha256sum -c - && tar xf php-8.6.0.tar.xz && cd php-8.6.0 && \
    ./configure --prefix=/opt/php --disable-all --enable-cli --enable-fpm --enable-ctype --enable-filter \
    --enable-tokenizer --enable-session --enable-fileinfo --enable-posix --enable-mbstring --disable-mbregex \
    --enable-pdo --with-pdo-pgsql --with-openssl --with-curl --with-zlib --with-libxml --enable-dom \
    --enable-simplexml --enable-xml --enable-xmlreader --enable-xmlwriter --enable-phar --enable-pcntl --with-iconv && \
    make -j"$(nproc)" && make install && /opt/php/bin/php -v

FROM composer:2 AS composer
FROM debian:trixie-slim AS runtime
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates git unzip libpq5 libxml2 libcurl4t64 libssl3t64 zlib1g && rm -rf /var/lib/apt/lists/*
COPY --from=php-build /opt/php /opt/php
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
ENV PATH="/opt/php/bin:/opt/php/sbin:$PATH" COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /app
