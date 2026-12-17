# Saddle test suite

Real WordPress integration tests for the safety model (default-safe tiers,
the two-step approval gate and the log), the end-to-end ability path an MCP
client actually hits, and every tool. The admin app's logic has Jest tests in
`tests/js/`.

## Why integration (not mocked) tests

The approval gate's security properties depend on real WordPress behaviour:
`WP_Query`'s exact-title token lookup, post-meta storage, and capability
mapping. Mocking those would test the mocks, not the guarantee. So the suite
boots a genuine WordPress.

To stay runnable without a MySQL server, it drives core through the **SQLite
drop-in** against an **isolated, throwaway content directory** (`tests/.wp/`,
git-ignored). The SQLite database is deleted and reinstalled every run, so tests
never touch a real site's data.

## Requirements

- PHP 8.1+ with the `pdo_sqlite` extension. `npm run ci` uses Homebrew's
  `php@8.2`, the version every CI matrix shares (`SADDLE_PHP` overrides it).
- A local WordPress core checkout (6.9+) and the
  [`sqlite-database-integration`](https://wordpress.org/plugins/sqlite-database-integration/)
  plugin + its `db.php` drop-in to borrow. By default the bootstrap uses the
  Saddle Demo Studio site at `/Users/fahim/Workspace/wp/saddle-demo/`.
- Composer dev dependencies: `composer install`.

## Run

```bash
composer install
composer test            # or: vendor/bin/phpunit
npm run test:js          # the Jest tests in tests/js/
npm run ci               # everything, as before a pull request
```

## Point it at a different WordPress

Override via environment variables (see `tests/bootstrap.php`):

```bash
SADDLE_TEST_ABSPATH=/path/to/wordpress/ \
SADDLE_SQLITE_SRC=/path/to/wp-content \
vendor/bin/phpunit
```

- `SADDLE_TEST_ABSPATH` — a WordPress core checkout (has `wp-load.php`).
- `SADDLE_SQLITE_SRC` — a `wp-content` dir containing `db.php` and the
  `sqlite-database-integration` plugin (under `mu-plugins/` or `plugins/`).

## Coverage

Each test file's name says what it covers. These are the ones the safety
model rests on:

| File | What it locks in |
|---|---|
| `capabilities-test.php` | Fresh install defaults to `read` (in the DB); activation never downgrades; tier ordering; the `permission()` closure denies logged-out / uncapable / under-tier callers. |
| `approval-test.php` | Preview mutates nothing; a valid token executes exactly once; reused / unknown / expired / wrong-action / wrong-target tokens all fail cleanly; tokens are single-use even on mismatch; GC removes only expired tokens. |
| `log-test.php` | Mutations are recorded and queryable; empty records no-op; GC bounds the log. |
| `abilities-test.php` | Through the real `wp_get_ability()->execute()` path: a write ability is denied at the `read` tier; delete previews don't mutate; confirm trashes (recoverable) vs. `force` deletes permanently; confirmed deletes are logged, previews and reads are not. |
| `connect-test.php` | The connect URL targets core's Authorize screen with the `Saddle:`-prefixed name and a round-trip success/reject URL; the clients list shows only Saddle-prefixed credentials; **revoke actually invalidates** — a credential authenticates, then after revoke no longer does; revoke refuses non-Saddle credentials and 404s unknown UUIDs. |
| `nonce-fallback-test.php` | The core behaviour the dashboard's sign-in rests on, on the PHP side: `_wpnonce` in the query string authenticates a cookie session on its own; **no nonce at all silently signs the request out** (`wp_set_current_user( 0 )`, no error) so the capability gate answers 401, not 403; the query parameter *outranks* the header in both directions — which is why the client must read the live nonce rather than a cached copy. |
| `connection-test.php` | The Authorization-header recovery shim and the one-click `.htaccess` fix; the public auth probe reports **only** the documented booleans and never echoes a nonce, cookie, user id or login; `self_check()` tells a stripped `X-WP-Nonce` from a stripped `Authorization` header, prefers the louder problem when both are stripped, treats a missing key as *unknown* rather than *stripped*, and never offers the `.htaccess` button for the nonce case. |

**Not covered here (genuinely un-unit-testable):** the visual browser hop through WordPress core's own *Authorize Application* screen (click Connect → approve → redirect back). That's core's code, not Saddle's; verify it once by hand in a browser. Everything Saddle owns on either side of that hop is tested above.

**Also manual — the JS side of the nonce fallback.** To reproduce a header-stripping host (20i StackProtect and similar) on a dev site, drop this in `wp-content/mu-plugins/` and toggle it with flag files:

```php
<?php
// mu-plugins/saddle-simulate-waf.php — dev only, delete when done.
if ( file_exists( __DIR__ . '/.waf-strip-nonce-header' ) ) {
	unset( $_SERVER['HTTP_X_WP_NONCE'] );          // touch the flag file to arm
}
if ( file_exists( __DIR__ . '/.waf-strip-nonce-query' ) ) {
	unset( $_REQUEST['_wpnonce'], $_GET['_wpnonce'], $_POST['_wpnonce'] );
}
```

With only the header stripped the dashboard must still load (the `_wpnonce` parameter carries it) and `/self-check` must report `nonce_header_stripped`. With both stripped it must show the `AuthTrouble` screen naming the host, not a blank page.
