#!/usr/bin/env bash
set -euo pipefail

image=${1:?Usage: bash .github/scripts/smoke-production.sh IMAGE}
test "$(docker image inspect --format '{{.Os}}/{{.Architecture}}' "$image")" = linux/amd64

docker run --rm --interactive --network none --entrypoint php "$image" <<'PHP'
<?php

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, $message.PHP_EOL);
        exit(1);
    }
}

check(PHP_MAJOR_VERSION === 8 && PHP_MINOR_VERSION === 4, 'PHP 8.4 attendu.');
check(getenv('APP_ENV') === 'prod' && getenv('APP_DEBUG') === '0', 'Mode production attendu.');
foreach (['APP_SECRET', 'DATABASE_URL', 'POSTGRES_PASSWORD', 'DEMO_USER_PASSWORD'] as $name) {
    check(getenv($name) === false, "Variable runtime présente dans l’image ($name).");
}
check(is_file('.env') && filesize('.env') === 0, 'Le fichier .env doit être vide.');
check(glob('.env.*') === [], 'Fichier d’environnement local présent.');
foreach (['tests', 'src/DataFixtures', 'config/secrets', 'bin/phpunit', 'phpunit.dist.xml', '.git', '/usr/bin/composer'] as $path) {
    check(!file_exists($path), "Fichier de développement ou sensible présent ($path).");
}
foreach (['/usr/bin/gcc', '/usr/bin/g++', '/usr/bin/make', '/usr/bin/autoconf', '/usr/bin/git', '/usr/local/bin/phpize', '/usr/local/bin/pecl'] as $path) {
    check(!file_exists($path), "Outil de compilation ou de développement présent ($path).");
}
foreach (['pdo_pgsql', 'intl', 'zip', 'mbstring', 'Zend OPcache', 'dom', 'xml', 'xmlwriter', 'SimpleXML', 'curl'] as $module) {
    check(extension_loaded($module), "Extension PHP manquante ($module).");
}

$lock = json_decode(file_get_contents('composer.lock'), true, flags: JSON_THROW_ON_ERROR);
$installed = json_decode(file_get_contents('vendor/composer/installed.json'), true, flags: JSON_THROW_ON_ERROR);
$productionPackages = array_column($lock['packages'], 'version', 'name');
$installedPackages = array_column($installed['packages'], 'version', 'name');
ksort($productionPackages);
ksort($installedPackages);
check($installed['dev'] === false && $productionPackages === $installedPackages, 'Les dépendances installées doivent correspondre aux dépendances de production verrouillées.');
check(is_file('public/assets/manifest.json'), 'Le manifeste AssetMapper compilé est absent.');
echo "Image autonome, dépendances de production et manifeste vérifiés.\n";
PHP

temp_dir=$(mktemp -d)
project="opervia-ci-$(openssl rand -hex 6)"
export OPERVIA_IMAGE="$image" APP_SECRET="$(openssl rand -hex 32)" POSTGRES_PASSWORD="$(openssl rand -hex 32)"
export POSTGRES_DB=opervia_smoke POSTGRES_USER=opervia_smoke HTTP_BIND=127.0.0.1 HTTP_PORT=0 DEFAULT_URI=http://localhost
cp compose.prod.yaml "$temp_dir/compose.prod.yaml"
compose=(docker compose --env-file /dev/null --project-directory "$temp_dir" -p "$project" -f "$temp_dir/compose.prod.yaml")

cleanup() {
    local status=$?
    if (( status != 0 )); then
        "${compose[@]}" ps -a || true
        "${compose[@]}" logs --tail 100 app migrate database || true
    fi
    "${compose[@]}" down --volumes --remove-orphans || status=1
    rm -f "$temp_dir/compose.prod.yaml" "$temp_dir/home.html" || status=1
    rmdir "$temp_dir" || status=1
    exit "$status"
}
trap cleanup EXIT

"${compose[@]}" config --quiet
"${compose[@]}" up -d --no-build --wait --wait-timeout 120
app_id=$("${compose[@]}" ps -q app)
database_id=$("${compose[@]}" ps -q database)
migrate_id=$("${compose[@]}" ps -a -q migrate)
test "$(docker inspect --format '{{len .Mounts}}' "$app_id")" = 0
test "$(docker inspect --format '{{.State.Health.Status}}' "$app_id")" = healthy
test "$(docker inspect --format '{{.State.Health.Status}}' "$database_id")" = healthy
test "$(docker inspect --format '{{len .HostConfig.PortBindings}}' "$database_id")" = 0
test "$(docker inspect --format '{{.State.Status}}:{{.State.ExitCode}}' "$migrate_id")" = exited:0
"${compose[@]}" exec -T --user www-data app php bin/console doctrine:schema:validate

base_url="http://$("${compose[@]}" port app 80)"
curl --fail --silent --show-error --max-time 10 "$base_url/" -o "$temp_dir/home.html"
curl --fail --silent --show-error --max-time 10 "$base_url/login" -o /dev/null
curl --fail --silent --show-error --max-time 10 "$base_url/demande-de-prestation" -o /dev/null
test "$(curl --silent --show-error --max-time 10 -o /dev/null -w '%{http_code}' "$base_url/_profiler/")" = 404

python3 - "$base_url" "$temp_dir/home.html" <<'PY'
import re
import sys
from pathlib import Path
from urllib.request import urlopen

base_url, home = sys.argv[1:]
html = Path(home).read_text(encoding='utf-8')
for extension in ('css', 'js'):
    match = re.search(r'(/assets/[^\s"<>]+\.' + extension + r')(?=["\s])', html)
    if not match:
        sys.exit(f'Asset {extension} compilé absent de l’accueil.')
    with urlopen(base_url + match[1], timeout=10) as response:
        if response.status != 200 or not response.read(1):
            sys.exit(f'Asset {extension} indisponible.')
    print(f'Asset servi {match[1]}')
PY

echo 'PostgreSQL vierge migré, healthchecks et routes HTTP vérifiés.'
