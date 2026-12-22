#!/usr/bin/env bash
# CI: installs the release zip into an installed Kimai and tests it end to end.
#
#   dev/ci.sh <kimai-dir> <AbrechnungBundle-x.y.z.zip>
#
#   zip ──► var/plugins/AbrechnungBundle ──► kimai:reload ──► lint:container / twig / xliff
#       ──► php -S: dev/e2e/billing.php bills, undoes, reopens entries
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
# stands for another plugin that fails while an entry is saved
cp -r "$(dirname "$0")/e2e/FailingBundle" "$KIMAI/var/plugins/"
console kimai:reload
console kimai:plugin | grep -q AbrechnungBundle || fail "plugin not loaded"

step "Lint"
console lint:container
console lint:twig "$PLUGIN/Resources/views"
console lint:xliff "$PLUGIN/Resources/translations"
test "$(console debug:router | grep -c 'abrechnung_')" -ge 3 || fail "routes missing"

step "HTTP"
console kimai:user:create admin admin@example.test ROLE_SUPER_ADMIN "$ADMIN_PASS"
# EGPCS: the built-in server otherwise hides environment variables (DATABASE_URL) from Symfony
# no JIT: the CI's PHP turns it on, and the server crashes with it
php -d memory_limit=-1 -d variables_order=EGPCS -d opcache.jit=disable -S "127.0.0.1:$PORT" -t "$KIMAI/public" "$KIMAI/public/index.php" > "$LOG" 2>&1 &
SERVER=$!
trap 'kill $SERVER 2>/dev/null || true' EXIT
for _ in $(seq 1 30); do curl -sf -o /dev/null "$BASE/en/login" && break; sleep 1; done

step "Bill, undo, reopen"
KIMAI="$KIMAI" php "$(dirname "$0")/e2e/billing.php" "$BASE" "$ADMIN_PASS" || { tail -20 "$LOG" >&2; fail "billing"; }

if grep -E 'CRITICAL|PHP (Fatal|Warning)' "$LOG" | grep -v 'e2e: failed'; then
    fail "errors in the server log"
fi

echo
echo "All checks passed."
