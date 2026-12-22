#!/usr/bin/env bash
# CI: installs the release zip into an installed Kimai and tests it end to end.
#
#   dev/ci.sh <kimai-dir> <AbrechnungBundle-x.y.z.zip>
#
#   zip ──► var/plugins/AbrechnungBundle ──► kimai:reload ──► lint:container / twig / xliff
#       ──► php -S: login, billing overview
#
# env: DATABASE_URL, e.g. mysql://kimai:kimai@127.0.0.1:3306/kimai?charset=utf8mb4&serverVersion=10.11.0-MariaDB
set -euo pipefail
trap 'echo "FAIL: unexpected error in line $LINENO" >&2' ERR

KIMAI="$(cd "$1" && pwd)"
ZIP="$(cd "$(dirname "$2")" && pwd)/$(basename "$2")"
PLUGIN="$KIMAI/var/plugins/AbrechnungBundle"
PORT="${CI_PORT:-8765}"
BASE="http://127.0.0.1:$PORT"
ADMIN_PASS="ci-admin-pass"
LOG="$(mktemp)"
: "${DATABASE_URL:?DATABASE_URL is required}"

# unlimited memory: warming up the Twig cache needs more than the usual 128 MB CLI limit
console() { php -d memory_limit=-1 "$KIMAI/bin/console" --no-interaction "$@"; }
fail() { echo "FAIL: $*" >&2; exit 1; }
step() { echo; echo "── $*"; }

step "Install zip"
test ! -e "$PLUGIN" || fail "$PLUGIN exists already"
mkdir -p "$KIMAI/var/plugins"
php -r '$z = new ZipArchive(); $z->open($argv[1]) === true || exit(1); $z->extractTo($argv[2]) || exit(1);' "$ZIP" "$KIMAI/var/plugins"
test -f "$PLUGIN/AbrechnungBundle.php" || fail "zip does not contain AbrechnungBundle/AbrechnungBundle.php"
test ! -e "$PLUGIN/dev" || fail "dev/ must not be part of the zip"
test ! -e "$PLUGIN/demo" || fail "demo/ must not be part of the zip"
console kimai:reload
console kimai:plugin | grep -q AbrechnungBundle || fail "plugin not loaded"

step "Lint"
console lint:container
console lint:twig "$PLUGIN/Resources/views"
console lint:xliff "$PLUGIN/Resources/translations"
test "$(console debug:router | grep -c 'abrechnung_')" -ge 3 || fail "routes missing"

step "HTTP"
console kimai:user:create admin admin@example.test ROLE_SUPER_ADMIN "$ADMIN_PASS"
# Onboarding done, as in dev/seed.php of the Farbfächer plugin: otherwise every page redirects to /wizard/intro
php -r '
    $url = parse_url(getenv("DATABASE_URL"));
    $dsn = sprintf("mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4", $url["host"], $url["port"] ?? 3306, ltrim($url["path"], "/"));
    $pdo = new PDO($dsn, urldecode($url["user"]), urldecode($url["pass"] ?? ""), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("INSERT INTO kimai2_user_preferences (user_id, name, value) SELECT id, \"__wizards__\", \"intro,profile\" FROM kimai2_users WHERE username = \"admin\"");
'
# EGPCS: the built-in server otherwise hides environment variables (DATABASE_URL) from Symfony
php -d memory_limit=-1 -d variables_order=EGPCS -S "127.0.0.1:$PORT" -t "$KIMAI/public" "$KIMAI/public/index.php" > "$LOG" 2>&1 &
SERVER=$!
trap 'kill $SERVER 2>/dev/null || true' EXIT
for _ in $(seq 1 30); do curl -sf -o /dev/null "$BASE/en/login" && break; sleep 1; done

JAR="$(mktemp)"
token="$(curl -sf -c "$JAR" -b "$JAR" "$BASE/en/login" | grep -oE 'name="_csrf_token" value="[^"]+"' | sed -E 's/.*value="([^"]+)"/\1/')"
test -n "$token" || fail "no login token"
curl -sf -o /dev/null -c "$JAR" -b "$JAR" --data-urlencode "_username=admin" --data-urlencode "_password=$ADMIN_PASS" --data-urlencode "_csrf_token=$token" "$BASE/en/login_check"

# check <url> <status> [text]: HTTP status after redirects, and the text in the body
check() {
    local url="$1" status="$2" expect="${3:-}" body code final
    body="$(mktemp)"
    read -r code final < <(curl -sL -o "$body" -w '%{http_code} %{url_effective}\n' -c "$JAR" -b "$JAR" -H 'Accept: text/html,application/json' "$BASE$url")
    test "$code" = "$status" || { tail -20 "$LOG" >&2; fail "$url: HTTP $code, expected $status"; }
    if [[ -n "$expect" ]] && ! grep -q "$expect" "$body"; then
        echo "landed on $final, title: $(grep -o '<title>[^<]*' "$body" | head -1)" >&2
        fail "$url: missing \"$expect\""
    fi
    echo "ok $url"
}
check "/en/abrechnung" 200 "Billing"

# Without JavaScript the answer to "bill" is a redirect to the list: it must carry the whole filter.
# No token: the plugin refuses, but redirects the same way, so this needs no entries.
filter="customers%5B0%5D=1&users%5B0%5D=2&searchTerm=abc&state=all&orderBy=duration&order=DESC&period=2025-05"
target="$(curl -s -o /dev/null -w '%{redirect_url}' -c "$JAR" -b "$JAR" -X POST "$BASE/en/abrechnung/mark?action=mark&$filter")"
test "$target" = "$BASE/en/abrechnung?$filter&performSearch=1" || fail "redirect after billing lost the filter: $target"
# performSearch also without a filter: otherwise Kimai loads the saved default filter instead
target="$(curl -s -o /dev/null -w '%{redirect_url}' -c "$JAR" -b "$JAR" -X POST "$BASE/en/abrechnung/mark?action=mark")"
test "$target" = "$BASE/en/abrechnung?performSearch=1" || fail "redirect after billing may load the saved filter: $target"
echo "ok redirect keeps the filter"

if grep -E 'CRITICAL|PHP (Fatal|Warning)' "$LOG"; then
    fail "errors in the server log"
fi

echo
echo "All checks passed."
