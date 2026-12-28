#!/bin/sh
# Runs all checks of the module without Magento: PHP syntax, PHPUnit and the JavaScript tests.
# Usage: sh Test/run.sh
# PHP, PHPUNIT and NODE may name other programs, for example PHPUNIT=/path/to/vendor/bin/phpunit.
set -u
cd "$(dirname "$0")/.." || exit 1
PHP=${PHP:-php}
NODE=${NODE:-node}
PHPUNIT=${PHPUNIT:-$(command -v phpunit || true)}
[ -n "$PHPUNIT" ] || { echo "PHPUnit 10 or newer not found; set PHPUNIT to its path."; exit 1; }
FAILED=0

# A PHP script or phar runs with the chosen PHP; anything else (a wrapper) runs by itself.
phpunit_run() {
    if head -c 200 "$PHPUNIT" | grep -aqE '^#!.*php|<\?php'; then "$PHP" "$PHPUNIT" "$@"; else "$PHPUNIT" "$@"; fi
}

LINT=$(find . -path ./vendor -prune -o \( -name '*.php' -o -name '*.phtml' \) -exec "$PHP" -l {} \; 2>&1 | grep -v '^No syntax errors')
if [ -n "$LINT" ]; then echo "$LINT"; FAILED=1; else echo "PHP syntax: ok"; fi

phpunit_run --no-configuration --do-not-cache-result --bootstrap Test/bootstrap-local.php Test/Unit || FAILED=1
"$NODE" --test Test/js/*.test.js || FAILED=1

[ "$FAILED" = 0 ] && echo "ALL CHECKS PASSED" || echo "SOME CHECKS FAILED"
exit "$FAILED"
