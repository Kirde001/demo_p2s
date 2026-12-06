FROM php:8.4.26-apache

# Магазин лежит в /var/www: public — это DocumentRoot, app — код витрины.
# Такой же DocumentRoot использует лабораторный стенд php2shell, поэтому
# штатный режим --mode webshell кладёт файл в настоящий веб-корень.
WORKDIR /var/www

COPY site/app/ /var/www/app/
COPY site/public/ /var/www/html/
COPY docker/storefront.conf /etc/apache2/sites-available/000-default.conf
COPY docker/server.conf /etc/apache2/conf-enabled/zz-forma-server.conf
COPY docker/storefront.ini /usr/local/etc/php/conf.d/zz-forma.ini
COPY docker/forma-apache /usr/local/bin/forma-apache

# www-data должен владеть DocumentRoot: эксплойт выполняется от имени
# пользователя Apache и пишет веб-шелл в веб-корень. Без этой строки
# php2shell сообщает "webroot read-only" и уходит в запасной вариант.
RUN chmod 0755 /usr/local/bin/forma-apache \
    && chown -R www-data:www-data /var/www/html \
    && chmod 0755 /var/www/html \
    && install -d -m 0700 -o www-data -g www-data /var/lib/forma-dnya \
    && php -r 'exit(in_array("sqlite", PDO::getAvailableDrivers(), true) ? 0 : 1);' \
    && apache2ctl configtest

ENV FORMA_DATA_DIR=/var/lib/forma-dnya
VOLUME ["/var/lib/forma-dnya"]
HEALTHCHECK --interval=10s --timeout=5s --start-period=5s --retries=5 CMD ["php","-r","$r=@file_get_contents('http://127.0.0.1/favicon.svg'); exit($r!==false && str_contains($r,'<svg') && in_array('sqlite',PDO::getAvailableDrivers(),true)?0:1);"]
CMD ["forma-apache"]
