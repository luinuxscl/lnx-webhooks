#!/usr/bin/env bash
# El módulo no corre solo: se instala en un checkout del kit lnx y ahí se
# ejecutan Pint, Larastan y Pest. Uso: composer test [-- argumentos de pest]
set -euo pipefail

pkg=$(cd "$(dirname "$0")/.." && pwd)
host=${WEBHOOKS_HOST_DIR:-$HOME/.cache/lnx-webhooks-host}
ref=${LNX_REF:-v2.1.1}

if [ ! -f "$host/.ready" ]; then
    rm -rf "$host"
    git clone --quiet --depth 1 --branch "$ref" https://github.com/luinuxscl/lnx.git "$host"
    (
        cd "$host"
        composer install --no-interaction --no-progress
        cp .env.example .env
        php artisan key:generate
        npm ci
        npm run build
    )
    touch "$host/.ready"
fi

cd "$host"

if [ "$(readlink -f vendor/luinuxscl/lnx-webhooks 2>/dev/null || true)" != "$pkg" ]; then
    rm -rf vendor/luinuxscl/lnx-webhooks
    git checkout --quiet composer.json composer.lock
    composer config repositories.lnx-webhooks path "$pkg"
    composer require "luinuxscl/lnx-webhooks:@dev" --no-interaction --no-progress --no-scripts
    php artisan package:discover --quiet
fi

composer dump-autoload --quiet

rm -rf tests/Feature/LnxWebhooks
cp -r "$pkg/tests/Feature" tests/Feature/LnxWebhooks

cat > phpstan-lnx-webhooks.neon <<NEON
includes:
    - vendor/larastan/larastan/extension.neon
    - vendor/nesbot/carbon/extension.neon

parameters:
    level: 7
    paths:
        - $pkg/src
NEON

vendor/bin/pint --test --config "$pkg/pint.json" "$pkg"
vendor/bin/phpstan analyse -c phpstan-lnx-webhooks.neon --memory-limit=1G --no-progress
php artisan config:clear --quiet
php artisan test tests/Feature/LnxWebhooks "$@"
