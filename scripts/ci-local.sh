#!/usr/bin/env bash
# Local CI: the checks to run before every PR (Fahim, 2026-12-06). GitHub's
# CI workflow runs only by hand now. Usage: npm run ci
#
# In order: phpcs, JS lint, JS tests, the build reproduces admin/build,
# PHPUnit. Exits non-zero if any fails. No network: it uses what
# `composer install` and `npm install` already put in vendor/ and node_modules/.
#
# Env:
#   SADDLE_TEST_ABSPATH  WordPress for PHPUnit (default: ~/Workspace/wp/saddle-demo/)
#   SADDLE_PHP           PHP binary (default: Homebrew php@8.2, the version every CI matrix shares)
#   SADDLE_NODE_BIN      Node for lint and Jest (default: Homebrew node@22's bin).
#                        The build uses the node on PATH.
set -uo pipefail
cd "$(dirname "$0")/.."

PHP="${SADDLE_PHP:-/opt/homebrew/opt/php@8.2/bin/php}"
NODE_BIN="${SADDLE_NODE_BIN:-/opt/homebrew/opt/node@22/bin}"
export SADDLE_TEST_ABSPATH="${SADDLE_TEST_ABSPATH:-$HOME/Workspace/wp/saddle-demo/}"

fail=0
step() { printf '\n== %s\n' "$1"; }
ok()   { printf 'ok   %s\n' "$1"; }
bad()  { printf 'FAIL %s\n' "$1"; fail=1; }
node22() { PATH="$NODE_BIN:$PATH" "$@"; }
# quiet NAME SUMMARY CMD...: on success print the lines matching SUMMARY,
# on failure the last 60 lines of output.
quiet() {
	local name=$1 summary=$2 out
	shift 2
	if out=$("$@" 2>&1); then
		[ -n "$summary" ] && printf '%s\n' "$out" | grep -E "$summary"
		ok "$name"
	else
		printf '%s\n' "$out" | tail -n 60
		bad "$name"
	fi
}
bundle() { find admin/build -type f -exec shasum {} + | sort -k2; }

step "PHPCS (WPCS, PHP 7.4+ compatibility)"
quiet phpcs 'A TOTAL OF' "$PHP" vendor/bin/phpcs -q --report=summary

step "JS lint"
quiet lint:js '' node22 npm run -s lint:js

step "JS unit tests"
quiet test:js '^(Test Suites|Tests):' node22 npm run -s test:js -- --silent

step "Build reproduces admin/build"
before=$(bundle)
quiet build '' npm run -s build
if [ "$(bundle)" = "$before" ]; then
	ok "admin/build matches admin/src"
else
	git status --short -- admin/build
	bad "admin/build was out of date; it is rebuilt now, commit it"
fi
[ -z "$(git status --porcelain -- admin/build)" ] || echo "note: admin/build has changes that are not committed yet"

step "PHPUnit (PHP $("$PHP" -r 'echo PHP_VERSION;'), WordPress at $SADDLE_TEST_ABSPATH)"
quiet phpunit '^(OK|Tests:)' "$PHP" vendor/bin/phpunit --colors=never

printf '\n'
if [ "$fail" -eq 0 ]; then echo "Local CI passed."; else echo "Local CI FAILED."; fi
exit "$fail"
