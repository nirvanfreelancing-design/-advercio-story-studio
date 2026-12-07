#!/usr/bin/env bash
#
# WordPress integration smoke test with Docker.
#
# Creates a throwaway WordPress + MariaDB, installs the packaged release ZIP
# (dist/advercio-story-studio-<version>.zip, built by `npm run package`),
# activates it, runs tests/integration/smoke.php and checks the PHP error log.
# Containers are removed afterwards unless KEEP=1.
#
#   bin/wp-smoke.sh            # uses the newest dist/*.zip
#   KEEP=1 bin/wp-smoke.sh     # leave the site running on http://127.0.0.1:8088
#
# Images used: mariadb:11, wordpress:<WP_IMAGE_TAG>, wordpress:cli-php8.2.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WP_IMAGE_TAG="${WP_IMAGE_TAG:-6.8-php8.2-apache}"
PORT="${PORT:-8088}"
NET=ass-smoke
DB=ass-smoke-db
WEB=ass-smoke-web
WORK="$(mktemp -d)"

ZIP="${1:-$(ls -t "$ROOT"/dist/advercio-story-studio-*.zip 2>/dev/null | head -n1 || true)}"
if [[ -z "$ZIP" || ! -f "$ZIP" ]]; then
	echo "No release ZIP found. Run: npm run package" >&2
	exit 1
fi

cleanup() {
	if [[ "${KEEP:-0}" != "1" ]]; then
		docker rm -f "$WEB" "$DB" >/dev/null 2>&1 || true
		docker network rm "$NET" >/dev/null 2>&1 || true
		rm -rf "$WORK"
	else
		echo "KEEP=1: site left running; plugin files stay in $WORK (bind-mounted)."
	fi
}
trap cleanup EXIT

docker rm -f "$WEB" "$DB" >/dev/null 2>&1 || true
docker network create "$NET" >/dev/null 2>&1 || true
unzip -q "$ZIP" -d "$WORK"

echo "Starting MariaDB…"
docker run -d --name "$DB" --network "$NET" \
	-e MARIADB_ROOT_PASSWORD=smoke -e MARIADB_DATABASE=wp -e MARIADB_USER=wp -e MARIADB_PASSWORD=wp \
	mariadb:11 >/dev/null
for _ in $(seq 1 60); do
	docker exec "$DB" healthcheck.sh --connect >/dev/null 2>&1 && break
	sleep 1
done

echo "Starting WordPress ($WP_IMAGE_TAG) with $(basename "$ZIP")…"
docker run -d --name "$WEB" --network "$NET" -p "$PORT:80" \
	-e WORDPRESS_DB_HOST="$DB" -e WORDPRESS_DB_USER=wp -e WORDPRESS_DB_PASSWORD=wp -e WORDPRESS_DB_NAME=wp \
	-e WORDPRESS_DEBUG=1 \
	-e WORDPRESS_CONFIG_EXTRA="define( 'WP_DEBUG_LOG', true ); define( 'WP_DEBUG_DISPLAY', false );" \
	-v "$WORK/advercio-story-studio:/var/www/html/wp-content/plugins/advercio-story-studio:ro" \
	"wordpress:$WP_IMAGE_TAG" >/dev/null
for _ in $(seq 1 60); do
	curl -s -o /dev/null "http://127.0.0.1:$PORT/" && break
	sleep 1
done

wp() {
	docker run --rm -i --network "$NET" --volumes-from "$WEB" -v "$ROOT:/repo:ro" --user 33:33 \
		-e HOME=/tmp -e ASS_SMOKE_BASE_URL="http://$WEB" \
		-e WORDPRESS_DB_HOST="$DB" -e WORDPRESS_DB_USER=wp -e WORDPRESS_DB_PASSWORD=wp -e WORDPRESS_DB_NAME=wp \
		wordpress:cli-php8.2 wp "$@"
}

wp core install --url="http://127.0.0.1:$PORT" --title="Story Studio smoke test" \
	--admin_user=admin --admin_password="smoke-$RANDOM-$RANDOM" --admin_email=admin@example.invalid --skip-email >/dev/null
wp plugin activate advercio-story-studio

status=0
wp eval-file /repo/tests/integration/smoke.php || status=$?

echo
echo "PHP notices, warnings and errors from the plugin:"
log="$(docker exec "$WEB" sh -c 'cat /var/www/html/wp-content/debug.log 2>/dev/null' | grep -i 'advercio-story-studio' || true)"
if [[ -n "$log" ]]; then
	echo "$log"
	status=1
else
	echo "(none)"
fi

if [[ "${KEEP:-0}" == "1" ]]; then
	echo "Site left running at http://127.0.0.1:$PORT (KEEP=1)."
fi
exit "$status"
