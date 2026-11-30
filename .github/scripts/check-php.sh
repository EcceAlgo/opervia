#!/usr/bin/env bash
set -euo pipefail

if [[ ${APP_ENV:-} != test || ${DATABASE_URL:-} != */opervia_ci\?* || -n ${TEST_TOKEN:-} ]]; then
    echo 'Le pipeline exige APP_ENV=test et la base isolée opervia_ci_test.' >&2
    exit 1
fi

composer validate --strict --no-check-publish
composer install --no-interaction --no-progress --prefer-dist --no-scripts
composer check-platform-reqs
php bin/console importmap:install --no-interaction

find src config migrations public tests translations -type f -name '*.php' -exec php -l {} +
php -l bin/console
php -l bin/phpunit
php -l importmap.php
php bin/console lint:yaml config translations --parse-tags
php bin/console lint:twig templates
php bin/console lint:container

php bin/console doctrine:migrations:migrate --no-interaction
php bin/console doctrine:schema:validate
vendor/bin/phpunit
