# Builds lexiploy/client (PHP) and runs its tests fully offline:
#   docker build -f .oss-scanner/Dockerfile -t oss-client-php .
#   docker run --rm --network none oss-client-php
# No Composer dependencies; the tests need only the PHP CLI and its built-in web server as the CDN stub.
FROM php:8.4-cli
WORKDIR /src
COPY . .
CMD ["sh", "-c", "php -l src/Client.php && (php -S 127.0.0.1:8765 -t tests/cdn >/dev/null 2>&1 &) && sleep 1 && php tests/run.php"]
