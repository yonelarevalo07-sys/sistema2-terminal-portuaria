FROM php:8.3-cli-trixie

RUN apt-get update && apt-get install -y --no-install-recommends libsqlcipher-dev \
    && docker-php-source extract \
    && cd /usr/src/php \
    && SQLITE_CFLAGS="$(pkg-config --cflags sqlcipher)" SQLITE_LIBS="$(pkg-config --libs sqlcipher)" \
       ./configure --disable-all --enable-cli --disable-cgi --disable-phpdbg --enable-pdo --with-pdo-sqlite \
    && make -j2 sapi/cli/php \
    && install sapi/cli/php /usr/local/bin/php-sqlcipher \
    && ldd /usr/local/bin/php-sqlcipher | grep libsqlcipher \
    && docker-php-source delete \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /proyecto
ENTRYPOINT ["/usr/local/bin/php-sqlcipher", "herramientas/probar_sqlcipher.php"]
