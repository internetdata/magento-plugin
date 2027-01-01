#!/bin/bash
# The module in real Magento Open Source, each release beside the others: installed by Composer, its unit tests and
# Adobe's coding standard run there, and orders placed as a storefront places them, by REST and by GraphQL.
#   bash scripts/e2e.sh [<magento version>...]
# The second release named lacks two features many stores turn off: multi-source inventory, so stock is taken before an
# order exists, and logging in as a customer.
# With KEEP=1 everything stays up and the addresses are printed, to look at the admin (admin / InternetData1).
set -euo pipefail

node="${NODE_IMAGE:-node:24-slim}"
versions=("$@")
[ "${#versions[@]}" -gt 0 ] || versions=(2.4.9 2.4.8-p5 2.4.7-p10)

here="$(cd "$(dirname "$0")/.." && pwd)"
network="internetdata-magento-$$"
work="$(mktemp -d)"
[ "${KEEP:-}" = 1 ] ||
    trap 'docker ps -aq --filter "network=$network" | xargs -r docker rm -fv > /dev/null; docker network rm "$network" > /dev/null; rm -rf "$work"' EXIT
for version in "${versions[@]}" ; do
    # 2.4.7 doesn't take the PHP 8.4 of Debian 13.
    old=()
    [[ "$version" != 2.4.7* ]] || old=(--build-arg PHP=8.2 --build-arg DEBIAN=bookworm-20261123-slim)
    docker build -q --build-arg "MAGENTO=$version" "${old[@]}" -t "internetdata-magento-test:$version" - \
        < "$here/scripts/Dockerfile" > /dev/null &
done
wait
docker network create "$network" > /dev/null
docker run --rm --detach --network "$network" --network-alias stand-in -v "$here/scripts/stand-in.mjs:/stand-in.mjs:ro" \
    "$node" node /stand-in.mjs > /dev/null
docker run --rm --detach --name "$network-db" --network "$network" --network-alias db -e MARIADB_ROOT_PASSWORD=root \
    --tmpfs /var/lib/mysql mariadb:11.4.14 --log-bin-trust-function-creators=1 > /dev/null
# Its indexes are a few megabytes, and it would make none on a disk that is nine tenths full.
docker run --rm --detach --network "$network" --network-alias search -e discovery.type=single-node \
    -e DISABLE_SECURITY_PLUGIN=true -e DISABLE_INSTALL_DEMO_CONFIG=true -e "OPENSEARCH_JAVA_OPTS=-Xms512m -Xmx512m" \
    -e cluster.routing.allocation.disk.threshold_enabled=false \
    opensearchproject/opensearch:2.19.9 > /dev/null
mkdir "$work/module" "$work/gateway"
cp -r "$here/scripts/gateway/." "$work/gateway/"
tar -C "$here" --exclude=./.git --exclude=./.github --exclude=./scripts -cf - . | tar -C "$work/module" -xf -
chmod -R a+rX "$work"

cat > "$work/install.sh" <<'INSTALL'
#!/bin/bash
# In the Magento container: <host> <with multi-source inventory and logging in as a customer, y or n>.
set -euo pipefail
composer config repositories.0 composer https://mirror.mage-os.org/
composer config repositories.internetdata '{"type": "path", "url": "/work/module", "options": {"symlink": false}}'
composer require --quiet --no-progress internetdata/module-order-check:@dev
mkdir -p app/code/InternetDataTest && cp -r /work/gateway app/code/InternetDataTest/Gateway
until php -r 'new PDO("mysql:host=db", "root", "root"); exit(@file_get_contents("http://search:9200") ? 0 : 1);' \
    2> /dev/null ; do sleep 1 ; done
database="magento_${1//[^a-z0-9]/_}"
php -r "(new PDO('mysql:host=db', 'root', 'root'))->exec('create database $database');"
php bin/magento setup:install --quiet --db-host=db --db-name="$database" --db-user=root --db-password=root \
    --search-engine=opensearch --opensearch-host=search --opensearch-port=9200 --opensearch-index-prefix="$database" \
    --base-url="http://$1/" --use-rewrites=1 --backend-frontname=admin --admin-user=admin \
    --admin-password=InternetData1 --admin-email=admin@example.com --admin-firstname=Ada --admin-lastname=Admin
# The admin's second factor takes a mail or a phone.
php bin/magento module:disable --quiet Magento_AdminAdobeImsTwoFactorAuth Magento_TwoFactorAuth
[ "$2" = y ] || php bin/magento module:disable --quiet --force \
    $(php bin/magento module:status --enabled | grep -E '^Magento_(Inventory|LoginAsCustomer)')
php -r '$file = "app/etc/env.php"; $env = require $file;
    $env["system"]["default"]["internetdata_order_check"]["general"]["api_url"] = "http://stand-in:9001/'"$1"'";
    file_put_contents($file, "<?php\nreturn " . var_export($env, true) . ";\n");'
php bin/magento setup:upgrade --quiet
php bin/magento config:set --quiet internetdata_order_check/general/api_key test-key
php bin/magento cache:flush --quiet
INSTALL

run() {
    local version="$1" host="$2" msi="$3" name="$network-$2"
    docker run --rm --detach --name "$name" --network "$network" --network-alias "$host" -e PHP_CLI_SERVER_WORKERS=6 \
        -v "$work:/work:ro" "internetdata-magento-test:$version" \
        php -S 0.0.0.0:80 -t pub/ phpserver/router.php > /dev/null
    magento() {
        docker exec "$name" php bin/magento "$@"
    }
    shop() {
        docker run --rm --network "$network" -v "$here/scripts/shop.mjs:/shop.mjs:ro" "$node" node /shop.mjs "http://$host" "$1"
    }
    # <path>=<value>... of the module's settings, then a fresh cache.
    settings() {
        local pair
        for pair in "$@" ; do
            magento config:set --quiet "internetdata_order_check/${pair%%=*}" "${pair#*=}" || return 1
        done
        magento cache:flush --quiet
    }
    docker exec "$name" bash /work/install.sh "$host" "$msi" || return 1
    docker exec "$name" vendor/bin/phpunit --no-configuration --bootstrap dev/tests/unit/framework/bootstrap.php \
        vendor/internetdata/module-order-check/Test/Unit || return 1
    docker exec "$name" vendor/bin/phpcs --standard=Magento2 --extensions=php,phtml,xml --error-severity=10 \
        --warning-severity=10 vendor/internetdata/module-order-check || return 1
    shop prepare && magento indexer:reindex --quiet || return 1
    shop off || return 1
    settings general/action=note && shop note || return 1
    settings general/action=hold && shop hold || return 1
    settings general/action=refuse && shop refuse || return 1
    settings rules/signals=resproxy,hosting rules/skip_carrier_proxies=1 && shop shared || return 1
    settings rules/signals=vpn rules/billing_country=1 rules/countries=SE,KP rules/allowlist='AS39351 # our office' \
        rules/fail_closed=1 rules/message='Ask us.' && shop rules || return 1
    if magento config:set internetdata_order_check/rules/allowlist 'our office' > /dev/null 2>&1; then
        echo 'an allowlist entry that never matches was saved'
        return 1
    fi
    # The texts a translation starts from are the code's.
    magento i18n:collect-phrases -o /tmp/en_US.csv /magento/vendor/internetdata/module-order-check > /dev/null || return 1
    docker exec "$name" bash -c 'diff <(sort /tmp/en_US.csv) <(sort "$0")' \
        vendor/internetdata/module-order-check/i18n/en_US.csv || return 1
    # What a production store runs before it goes live.
    magento setup:di:compile > /dev/null || return 1
}

runs=()
for version in "${versions[@]}" ; do
    host="m${version//[^0-9a-z]/}"
    msi=y
    [ "${#runs[@]}" != 1 ] || msi=n
    run "$version" "$host" "$msi" > "$work/$host.log" 2>&1 &
    runs+=("$host:$!")
    [ "${KEEP:-}" != 1 ] || echo "up: http://$host/admin on docker network $network"
done
failed=0
for i in "${!versions[@]}" ; do
    host="${runs[$i]%%:*}"
    if wait "${runs[$i]#*:}"; then
        echo "ok: Magento ${versions[$i]} notes, holds and refuses orders by where they come from"
        continue
    fi
    failed=1
    { echo "Magento ${versions[$i]}:"; tail -60 "$work/$host.log"
        docker exec "$network-$host" sh -c 'tail -n 12 var/log/exception.log var/log/system.log 2> /dev/null'; } >&2
done
exit "$failed"
