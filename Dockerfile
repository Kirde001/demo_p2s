FROM php:8.4.28-apache@sha256:a49818480993ee826118f0f55e65c2fbcd5185a21ccf7b3b4e7c148eaee2a526

WORKDIR /srv/forma
COPY site/app/ app/
COPY site/public/ public/
COPY docker/storefront.conf /etc/apache2/sites-available/000-default.conf
COPY docker/server.conf /etc/apache2/conf-enabled/zz-forma-server.conf
COPY docker/storefront.ini /usr/local/etc/php/conf.d/zz-forma.ini
COPY docker/forma-apache /usr/local/bin/forma-apache
RUN chmod 0755 /usr/local/bin/forma-apache \
    && ln -s php.ini-production /usr/local/etc/php/php.ini \
    && install -d -m 0700 -o www-data -g www-data /var/lib/forma-dnya \
    && php -r 'exit(in_array("sqlite", PDO::getAvailableDrivers(), true) ? 0 : 1);' \
    && apache2ctl configtest && apache2ctl -t -D FORMA_WAF_ORIGIN

ENV FORMA_DATA_DIR=/var/lib/forma-dnya
VOLUME ["/var/lib/forma-dnya"]
HEALTHCHECK --interval=10s --timeout=5s --start-period=5s --retries=5 CMD ["php","-r","$r=@file_get_contents('http://127.0.0.1/favicon.svg'); exit($r!==false && str_contains($r,'<svg') && in_array('sqlite',PDO::getAvailableDrivers(),true)?0:1);"]
CMD ["forma-apache"]
