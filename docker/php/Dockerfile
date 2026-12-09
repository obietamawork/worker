FROM php:8.4-cli-bookworm

RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip libzip-dev libicu-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" zip intl gd pcntl bcmath opcache \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh
COPY docker/php/serve.sh /usr/local/bin/serve.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh /usr/local/bin/serve.sh \
 && chmod +x /usr/local/bin/entrypoint.sh /usr/local/bin/serve.sh

RUN groupadd --gid 1000 app \
 && useradd --uid 1000 --gid app --create-home app \
 && mkdir -p /var/www/html /var/www/data \
 && chown -R app:app /var/www

USER app
WORKDIR /var/www/html
ENV COMPOSER_HOME=/home/app/.composer
EXPOSE 8000
ENTRYPOINT ["entrypoint.sh"]
# Server web cepat untuk kode yang di-mount (lihat penjelasan di docker/php/serve.sh).
CMD ["serve.sh"]
