<?php
/**
 * Connection health: make Application Password auth work on hosts that mangle
 * the Authorization header, and let the owner diagnose/fix it in one click.
 *
 * @package Saddle
 */

defined( 'ABSPATH' ) || exit;

/**
 * The single most common failure for any self-hosted MCP/REST product is the
 * web server stripping the `Authorization` header before PHP sees it — so the
 * user's Application Password never reaches WordPress and every call 401s.
 *
 * Saddle handles this without abandoning core Application Passwords (unlike
 * competitors that ship their own token auth to sidestep it):
 *
 *   1. {@see self::recover_auth_header()} — runs early and, if the server hid
 *      the Basic credentials from `$_SERVER['PHP_AUTH_*']` but the raw header is
 *      still reachable (getallheaders / REDIRECT_HTTP_AUTHORIZATION), recovers
 *      it and hands it to CORE's authenticator. No custom auth, no user action.
 *   2. {@see self::self_check()} — a loopback probe that tells the owner whether
 *      the header is arriving, in plain language.
 *   3. {@see self::apply_htaccess_fix()} — a one-click Apache/LiteSpeed fix that
 *      writes the standard forwarding rule the same way WordPress writes its own
 *      permalink block. nginx / non-writable hosts get the exact snippet instead.
 */
class Saddle_Connection {

	/**
	 * Marker used for Saddle's managed block in `.htaccess`.
	 */
	const HTACCESS_MARKER = 'Saddle Authorization Header';

	/**
	 * User-meta key recording the UUIDs of application passwords Saddle issued.
	 *
	 * The immutable identity credential scoping keys on: the display name
	 * ("Saddle: …") is user-editable in wp-admin, and scoping that silently
	 * stops applying after a rename would hand the key full wp/v2 access.
	 */
	const ISSUED_META = 'saddle_issued_credentials';

	/**
	 * The request a tool is dispatching in-process right now, if any.
	 *
	 * @var WP_REST_Request|null
	 */
	private static $internal_request = null;

	/**
	 * Dispatch a REST request that a tool built itself, as the current user.
	 *
	 * A Saddle-issued key is confined to the MCP route, so a tool that saves
	 * through one of core's routes (the templates controller, say) would be
	 * refused by scope_credentials() although the agent never named that
	 * route. Only this exact request object passes, only while this call
	 * runs: not a request it triggers, and not one the agent sends. The
	 * route's own permission_callback still runs as the current user, after
	 * the tool's tier and gate. The route must be fixed in code; never build
	 * it from agent input beyond an id that was already looked up.
	 *
	 * @param WP_REST_Request $request A request the calling tool built.
	 * @return WP_REST_Response
	 */
	public static function dispatch_internal( WP_REST_Request $request ) {
		$previous               = self::$internal_request;
		self::$internal_request = $request;
		try {
			return rest_do_request( $request );
		} finally {
			self::$internal_request = $previous;
		}
	}

	/**
	 * Delete every key Saddle issued, for every user.
	 *
	 * While Saddle runs, scope_credentials() confines its keys to the MCP
	 * route. Once Saddle is deactivated or deleted nothing does, and each key
	 * is a full Application Password for its user across the whole REST API,
	 * with no access level, pause, gate or log (#319). So the keys go with
	 * Saddle: on deactivation and on uninstall. A key the owner made by hand
	 * is not Saddle's and stays. Runs without the rest of Saddle loaded, from
	 * uninstall.php.
	 *
	 * @return int How many keys were deleted.
	 */
	public static function revoke_issued_keys() {
		if ( ! class_exists( 'WP_Application_Passwords' ) ) {
			return 0;
		}

		$users = get_users(
			array(
				'meta_key' => WP_Application_Passwords::USERMETA_KEY_APPLICATION_PASSWORDS, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Once, on deactivation or uninstall.
				'fields'   => 'ID',
			)
		);

		$deleted = 0;
		foreach ( $users as $user_id ) {
			foreach ( WP_Application_Passwords::get_user_application_passwords( (int) $user_id ) as $item ) {
				if ( self::is_saddle_issued( (int) $user_id, (string) $item['uuid'] )
					&& true === WP_Application_Passwords::delete_application_password( (int) $user_id, (string) $item['uuid'] ) ) {
					++$deleted;
				}
			}
			delete_user_meta( (int) $user_id, self::ISSUED_META );
		}

		return $deleted;
	}

	/**
	 * Scope Saddle-issued credentials to Saddle's own REST surface.
	 *
	 * A core Application Password authenticates the ENTIRE REST API as its
	 * user — so without this, an agent holding a Saddle key could sidestep
	 * every Saddle safety layer (tier, pause, per-tool toggles, approval
	 * gate, audit log) by calling wp/v2 or wp-abilities/v1 directly with the
	 * same Basic auth. Requests authenticated with a `Saddle: `-prefixed
	 * Application Password are therefore confined to the MCP endpoint alone —
	 * NOT the whole saddle/v1 namespace, because that namespace also carries
	 * Saddle's own control plane (settings/tier, per-tool toggles, skills,
	 * client issuance), and a key that can raise its own tier or mint fresh
	 * credentials would undo the entire safety model. Control-plane routes
	 * require a cookie session; the key Saddle issues only opens the tools
	 * door.
	 *
	 * Hooked to `rest_request_before_callbacks` (after auth, before any
	 * handler runs). Cookie sessions and non-Saddle app passwords are
	 * untouched.
	 *
	 * @param mixed           $response Current response (null unless already decided).
	 * @param array           $handler  Matched route handler.
	 * @param WP_REST_Request $request  The request.
	 * @return mixed WP_Error to refuse, otherwise $response unchanged.
	 */
	public static function scope_credentials( $response, $handler, $request ) {
		if ( null !== $response ) {
			return $response; // Another callback already decided this request.
		}

		// The one request a tool is dispatching itself (see dispatch_internal()).
		if ( null !== self::$internal_request && $request === self::$internal_request ) {
			return $response;
		}

		/**
		 * Filter whether Saddle-issued credentials are confined to saddle/v1.
		 *
		 * @param bool $scope Default true.
		 */
		if ( ! apply_filters( 'saddle_scope_credentials', true ) ) {
			return $response;
		}

		$uuid = function_exists( 'rest_get_authenticated_app_password' )
			? rest_get_authenticated_app_password()
			: null;
		if ( ! $uuid || ! self::is_saddle_issued( get_current_user_id(), $uuid ) ) {
			return $response;
		}

		$route = $request->get_route();

		/**
		 * Filter the route prefixes a Saddle-issued credential may access.
		 *
		 * Defaults to the MCP endpoint only. Widening this to all of
		 * `/saddle/v1` would let a connected agent drive Saddle's own
		 * control plane (raise its tier, re-enable tools, mint credentials)
		 * with plain Basic auth — widen deliberately, and never to a prefix
		 * that carries admin routes.
		 *
		 * @param string[] $allowed Route prefixes (leading slash).
		 */
		$allowed = (array) apply_filters(
			'saddle_credential_allowed_routes',
			array( '/' . Saddle_MCP::REST_NAMESPACE . Saddle_MCP::ROUTE )
		);
		foreach ( $allowed as $prefix ) {
			if ( '' !== (string) $prefix && 0 === strpos( $route, (string) $prefix ) ) {
				return $response;
			}
		}

		return new WP_Error(
			'saddle_credential_scope',
			__( 'This sign-in key was issued by Saddle and works only with Saddle’s endpoint — the rest of the WordPress REST API is off limits to it by design. Use the Saddle tools instead.', 'saddle' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Refuse Saddle-issued credentials over XML-RPC — the other API surface
	 * Application Passwords authenticate, with none of Saddle's safety model.
	 *
	 * Hooked to `wp_authenticate_application_password_errors`; adding an
	 * error makes core reject the authentication attempt itself.
	 *
	 * @param WP_Error $error Error accumulator core checks after this action.
	 * @param WP_User  $user  User being authenticated.
	 * @param array    $item  The matched application password item.
	 */
	public static function block_xmlrpc_credentials( $error, $user, $item ) {
		/**
		 * Filter whether the current request counts as XML-RPC (overridable
		 * for tests and unusual gateway setups).
		 *
		 * @param bool $is_xmlrpc Default: the XMLRPC_REQUEST constant.
		 */
		$is_xmlrpc = apply_filters( 'saddle_is_xmlrpc_request', defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST );
		if ( ! $is_xmlrpc ) {
			return;
		}
		if ( ! apply_filters( 'saddle_scope_credentials', true ) ) {
			return;
		}
		$is_saddle = isset( $item['uuid'] ) && $user instanceof WP_User
			? self::is_saddle_issued( $user->ID, (string) $item['uuid'] )
			: ( isset( $item['name'] ) && 0 === strpos( (string) $item['name'], class_exists( 'Saddle_REST_Admin' ) ? Saddle_REST_Admin::CLIENT_PREFIX : 'Saddle: ' ) );
		if ( $is_saddle ) {
			$error->add(
				'saddle_credential_scope',
				__( 'Saddle sign-in keys cannot be used over XML-RPC.', 'saddle' )
			);
		}
	}

	/**
	 * Record an app-password UUID as Saddle-issued for a user.
	 *
	 * @param int    $user_id User the credential belongs to.
	 * @param string $uuid    Application password UUID.
	 */
	public static function mark_issued( $user_id, $uuid ) {
		$uuids = get_user_meta( (int) $user_id, self::ISSUED_META, true );
		$uuids = is_array( $uuids ) ? $uuids : array();
		if ( ! in_array( (string) $uuid, $uuids, true ) ) {
			$uuids[] = (string) $uuid;
			update_user_meta( (int) $user_id, self::ISSUED_META, $uuids );
		}
	}

	/**
	 * Forget a revoked credential's UUID.
	 *
	 * @param int    $user_id User the credential belonged to.
	 * @param string $uuid    Application password UUID.
	 */
	public static function unmark_issued( $user_id, $uuid ) {
		$uuids = get_user_meta( (int) $user_id, self::ISSUED_META, true );
		if ( ! is_array( $uuids ) || ! in_array( (string) $uuid, $uuids, true ) ) {
			return;
		}
		$uuids = array_values( array_diff( $uuids, array( (string) $uuid ) ) );
		if ( $uuids ) {
			update_user_meta( (int) $user_id, self::ISSUED_META, $uuids );
		} else {
			delete_user_meta( (int) $user_id, self::ISSUED_META );
		}
	}

	/**
	 * Whether the given application password UUID is one Saddle issued for
	 * this user.
	 *
	 * Keyed on the stored UUID marker, which survives a rename in wp-admin →
	 * Application Passwords. Keys issued before the marker existed are only
	 * recognizable by their `Saddle: ` name prefix — those migrate into the
	 * marker on first sight, so a later rename can no longer un-scope them.
	 *
	 * @param int    $user_id User the request authenticated as.
	 * @param string $uuid    Application password UUID.
	 * @return bool
	 */
	public static function is_saddle_issued( $user_id, $uuid ) {
		if ( ! $user_id || '' === (string) $uuid || ! class_exists( 'WP_Application_Passwords' ) ) {
			return false;
		}

		$uuids = get_user_meta( (int) $user_id, self::ISSUED_META, true );
		if ( is_array( $uuids ) && in_array( (string) $uuid, $uuids, true ) ) {
			return true;
		}

		$item = WP_Application_Passwords::get_user_application_password( (int) $user_id, (string) $uuid );
		if ( ! $item || empty( $item['name'] ) ) {
			return false;
		}
		$prefix = class_exists( 'Saddle_REST_Admin' ) ? Saddle_REST_Admin::CLIENT_PREFIX : 'Saddle: ';
		if ( 0 === strpos( (string) $item['name'], $prefix ) ) {
			self::mark_issued( (int) $user_id, (string) $uuid );
			return true;
		}

		return false;
	}

	/**
	 * Recover a stripped Basic Authorization header into the variables core's
	 * Application Password authenticator reads. Hooked very early (before REST
	 * auth). Idempotent and side-effect-free when the server already did its job.
	 */
	public static function recover_auth_header() {
		// Only bother for REST/API traffic — never touch normal browser requests.
		$uri     = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '';
		$prefix  = rest_get_url_prefix();
		$is_rest = ( '' !== $prefix && false !== strpos( $uri, $prefix ) ) || false !== strpos( $uri, 'rest_route' );
		if ( ! $is_rest ) {
			return;
		}

		// If the server already surfaced Basic credentials, there is nothing to do.
		if ( ! empty( $_SERVER['PHP_AUTH_USER'] ) ) {
			return;
		}

		$header = self::authorization_header();
		if ( '' === $header || 0 !== stripos( $header, 'basic ' ) ) {
			return;
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decoding a standard RFC 7617 Basic credential, not obfuscated code.
		$decoded = base64_decode( trim( substr( $header, 6 ) ), true );
		if ( false === $decoded || false === strpos( $decoded, ':' ) ) {
			return;
		}

		list( $user, $pass )      = explode( ':', $decoded, 2 );
		$_SERVER['PHP_AUTH_USER'] = $user;
		$_SERVER['PHP_AUTH_PW']   = $pass;
	}

	/**
	 * Best-effort read of the raw Authorization header across server quirks.
	 *
	 * @return string The header value, or '' if none can be found.
	 */
	public static function authorization_header() {
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				return trim( sanitize_text_field( wp_unslash( (string) $_SERVER[ $key ] ) ) );
			}
		}

		foreach ( array( 'getallheaders', 'apache_request_headers' ) as $fn ) {
			if ( function_exists( $fn ) ) {
				$headers = call_user_func( $fn );
				if ( is_array( $headers ) ) {
					foreach ( $headers as $name => $value ) {
						if ( 0 === strcasecmp( (string) $name, 'Authorization' ) && '' !== trim( (string) $value ) ) {
							return trim( (string) $value );
						}
					}
				}
			}
		}

		return '';
	}

	/**
	 * Which credential scheme the current request carried, if any.
	 *
	 * Distinguishing the two matters for the 401 message: a rejected `Basic`
	 * credential means a revoked Application Password (reconnect the app), while a
	 * rejected `Bearer` means an expired or revoked OAuth token (the client should
	 * refresh or re-authorize). Advising "your host is stripping the Authorization
	 * header" — the no-credential case — would be actively wrong for either.
	 *
	 * @return string 'basic' | 'bearer' | '' when no credential reached PHP.
	 */
	public static function credential_scheme() {
		if ( ! empty( $_SERVER['PHP_AUTH_USER'] ) ) {
			return 'basic';
		}

		$header = self::authorization_header();
		if ( '' === $header ) {
			return '';
		}
		if ( 0 === stripos( $header, 'basic ' ) ) {
			return 'basic';
		}
		if ( 0 === stripos( $header, 'bearer ' ) ) {
			return 'bearer';
		}

		return '';
	}

	/**
	 * Whether the request carried a credential PHP could see, of either scheme.
	 *
	 * True when core surfaced Basic credentials (`PHP_AUTH_USER`), when
	 * {@see self::recover_auth_header()} recovered them, or when a raw `Basic` or
	 * `Bearer` Authorization header is still readable. A 401 with credentials
	 * present means they were rejected; a 401 with none present means they never
	 * arrived (stripped header).
	 *
	 * @return bool
	 */
	public static function request_carried_credentials() {
		return '' !== self::credential_scheme();
	}

	/**
	 * Whether the current request is aimed at Saddle's MCP endpoint.
	 *
	 * Read from the request URI because this runs at `rest_authentication_errors`,
	 * before the REST route is resolved. {@see Saddle_OAuth_Bearer::resolve()}
	 * needs it even earlier, on `determine_current_user`, which is why it is
	 * shared rather than duplicated — a security-relevant string match belongs
	 * in exactly one place.
	 *
	 * @return bool
	 */
	public static function targets_mcp_endpoint() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '';
		if ( '' === $uri ) {
			return false;
		}
		$path = Saddle_MCP::REST_NAMESPACE . Saddle_MCP::ROUTE; // e.g. saddle/v1/mcp.
		return false !== strpos( $uri, $path ) || false !== strpos( rawurldecode( $uri ), $path );
	}

	/**
	 * Relabel core's generic application-password 401 into a legible one when the
	 * request targets Saddle's MCP endpoint and credentials were actually present.
	 *
	 * Core rejects a revoked/invalid Application Password at
	 * `rest_authentication_errors` — before the route's permission_callback runs —
	 * so {@see Saddle_MCP::authenticated()} never sees it. Without this, the owner
	 * gets an opaque "invalid username/password" and can't tell a revoked key from
	 * a header problem. Scoped to Saddle's own endpoint so no other REST auth error
	 * is touched.
	 *
	 * Core decides a key on `determine_current_user` but only returns the
	 * rejection from this filter at priority 90
	 * (`rest_application_password_check_errors`). This runs at 20, so a
	 * rejected key arrives here as null. Reading core's pending result from
	 * `$wp_rest_application_password_status` is what lets the relabel happen
	 * at all; it never did before, with or without WooCommerce, whose own
	 * callbacks at 10, 15 and 20 hand the value on for routes outside `wc/`.
	 *
	 * @param WP_Error|null|true $errors Current authentication result.
	 * @return WP_Error|null|true
	 */
	public static function explain_auth_error( $errors ) {
		$rejected = $errors;
		$status   = 0;
		if ( null === $errors && isset( $GLOBALS['wp_rest_application_password_status'] ) && is_wp_error( $GLOBALS['wp_rest_application_password_status'] ) ) {
			// Core's own check turns this into a 401 at priority 90.
			$rejected = $GLOBALS['wp_rest_application_password_status'];
			$status   = 401;
		}

		if ( ! is_wp_error( $rejected ) ) {
			return $errors;
		}
		// Only Basic reaches this hook as a core error — core's authenticator owns
		// Application Passwords and knows nothing about Bearer, so an OAuth token
		// never produces the 401 being relabelled here.
		if ( ! self::targets_mcp_endpoint() || 'basic' !== self::credential_scheme() ) {
			return $errors;
		}

		if ( ! $status ) {
			$data   = $rejected->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : (int) $data;
		}
		if ( 401 !== $status && 403 !== $status ) {
			return $errors;
		}

		return new WP_Error(
			'saddle_credential_rejected',
			__( 'Your sign-in key was rejected — it was most likely revoked or removed. Reconnect the agent from Saddle to issue a fresh key.', 'saddle' ),
			array(
				'status' => 401,
				'reason' => 'credential_rejected',
			)
		);
	}

	/**
	 * Register the connection-health REST routes (admin diagnostics + a tiny
	 * public probe used only by the loopback self-check).
	 */
	public static function register_routes() {
		register_rest_route(
			Saddle_REST_Admin::REST_NAMESPACE,
			'/self-check',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_self_check' ),
				'permission_callback' => array( 'Saddle_REST_Admin', 'can_manage' ),
			)
		);

		register_rest_route(
			Saddle_REST_Admin::REST_NAMESPACE,
			'/fix-auth-header',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_fix_auth_header' ),
				'permission_callback' => array( 'Saddle_REST_Admin', 'can_manage' ),
			)
		);

		// Unauthenticated: reports only whether an Authorization header arrived.
		// Used exclusively by self_check()'s loopback request to itself.
		register_rest_route(
			Saddle_REST_Admin::REST_NAMESPACE,
			'/auth-probe',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_auth_probe' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * GET /auth-probe — echoes, as booleans, which credentials the caller's own
	 * request managed to get as far as PHP. No credential is read, validated, or
	 * returned; the caller learns only what it already knew it sent.
	 *
	 * Two consumers:
	 *
	 * - {@see self::probe_headers()}'s loopback, which asks the server about
	 *   itself. `received` is its original contract and has not changed.
	 * - The dashboard, when an admin REST call comes back 401 — to tell a stripped
	 *   `X-WP-Nonce` header apart from a stripped login cookie. Those look
	 *   identical from the browser and need opposite fixes, and this is the only
	 *   Saddle route still reachable while that failure is happening (every other
	 *   one is `manage_options`-gated, so they all 401 together).
	 *
	 * Deliberately does not report whether a nonce *verified*. That would turn a
	 * public route into a nonce oracle.
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_auth_probe() {
		nocache_headers();

		return new WP_REST_Response(
			array(
				'received'      => ( '' !== self::authorization_header() ),
				// WHICH scheme survived, not merely whether one did. Basic is
				// the scheme that gets through when others do not — Apache and
				// LiteSpeed consume it natively into PHP_AUTH_USER, so it is
				// visible to PHP even where the raw header is never forwarded,
				// and a WAF rule can match `Bearer` specifically. A probe that
				// only ever sent Basic could therefore report a healthy site
				// while every OAuth client was being refused. Safe to return:
				// it is the shape of what the caller itself just sent.
				'scheme'        => self::credential_scheme(),
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reports only whether a nonce arrived; the value is never read, verified, or returned.
				'nonce_header'  => isset( $_SERVER['HTTP_X_WP_NONCE'] ),
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- as above.
				'nonce_query'   => isset( $_REQUEST['_wpnonce'] ),
				'cookie'        => self::has_login_cookie(),
				// The ground truth behind a 401: did WordPress end up with a user?
				'identified'    => is_user_logged_in(),
				// Tells "X-WP-Nonce specifically" apart from "every custom header",
				// which is a different — and larger — thing to ask the host about.
				'custom_header' => isset( $_SERVER['HTTP_X_SADDLE_PROBE'] ),
			),
			200
		);
	}

	/**
	 * Whether any WordPress login cookie reached PHP on this request.
	 *
	 * Cookie *names* only. No value is read, compared, or returned — this runs on
	 * a public route, and the caller learns nothing about its own request that it
	 * did not already know.
	 *
	 * @return bool
	 */
	public static function has_login_cookie() {
		if ( defined( 'LOGGED_IN_COOKIE' ) && isset( $_COOKIE[ LOGGED_IN_COOKIE ] ) ) {
			return true;
		}

		foreach ( array_keys( (array) $_COOKIE ) as $name ) {
			if ( 0 === strpos( (string) $name, 'wordpress_logged_in' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * GET /self-check — connection diagnostics for the admin UI.
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_self_check() {
		return new WP_REST_Response( self::self_check(), 200 );
	}

	/**
	 * POST /fix-auth-header — attempt the one-click Apache/LiteSpeed fix.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_fix_auth_header() {
		$result = self::apply_htaccess_fix();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Assemble the connection health report.
	 *
	 * @return array
	 */
	public static function self_check() {
		$probe         = self::probe_headers();
		$auth_header   = $probe['auth'];
		$bearer_header = $probe['bearer'];
		$nonce_header  = $probe['nonce'];

		$report = array(
			'app_passwords_available' => function_exists( 'wp_is_application_passwords_available' ) ? (bool) wp_is_application_passwords_available() : false,
			'is_ssl'                  => is_ssl(),
			'server'                  => self::server_software(),
			'endpoint'                => rest_url( ltrim( Saddle_MCP::REST_NAMESPACE . Saddle_MCP::ROUTE, '/' ) ),
			'auth_header'             => $auth_header, // One of: ok, stripped, unknown.
			// The same question asked with a Bearer token, because the two
			// schemes fail independently and Saddle has clients on each: pasted
			// Application Passwords send Basic, and an agent that signs in through
			// Saddle's OAuth server — ChatGPT, which has no field for a custom
			// header — can only ever send Bearer.
			'bearer_header'           => $bearer_header, // One of: ok, stripped, unknown.
			'nonce_header'            => $nonce_header, // One of: ok, stripped, unknown.
			// Bound to the Authorization cases on purpose. The .htaccess rule
			// forwards that one header whatever scheme it carries, so it is the
			// fix for both; there is no equivalent for a nonce — an edge-level
			// strip happens upstream of Apache entirely.
			'htaccess_fixable'        => ( 'stripped' === $auth_header || 'stripped' === $bearer_header ) && self::htaccess_fixable(),
			'fix_snippet'             => self::fix_snippet(),
		);

		// Most severe first. A stripped Authorization header breaks every external
		// agent outright; a stripped nonce only costs the dashboard a workaround it
		// already applies, so it must not mask the bigger problem.
		if ( ! $report['app_passwords_available'] ) {
			$report['status'] = 'app_passwords_off';
		} elseif ( 'stripped' === $auth_header ) {
			$report['status'] = 'auth_header_stripped';
		} elseif ( 'stripped' === $bearer_header ) {
			// Below auth_header_stripped, above the nonce: it breaks every agent
			// that signs in through Saddle rather than with a pasted key, while
			// leaving the pasted-key agents working — which is the reason it can
			// go unnoticed for weeks. "Claude works, so the header is fine" is
			// the wrong inference, and this status exists to refuse it.
			$report['status'] = 'bearer_header_stripped';
		} elseif ( 'stripped' === $nonce_header ) {
			$report['status'] = 'nonce_header_stripped';
		} elseif ( 'ok' === $auth_header ) {
			$report['status'] = 'ok';
		} else {
			$report['status'] = 'unknown';
		}

		return $report;
	}

	/**
	 * Loopback probe: which credential-bearing headers survive the trip to our
	 * own REST endpoint on this server?
	 *
	 * The loopback leaves and re-enters through the same edge a browser does,
	 * so it meets the same stripping rules. No header carries a real
	 * credential — the probe reports only whether each arrived.
	 *
	 * Three requests: Basic, Bearer, and the nonce on its own (see
	 * {@see self::nonce_verdict()} for why the nonce cannot ride along).
	 * Basic and Bearer are separate because **the schemes fail independently** and
	 * Saddle has a client population on each. Basic is the scheme that survives
	 * where others do not: Apache and LiteSpeed consume an RFC 7617 header
	 * natively into `PHP_AUTH_USER`, so it reaches PHP even on setups that never
	 * forward the raw `Authorization` header, and a WAF rule can be written
	 * against `Bearer` alone. Probing Basic only therefore returns `ok` on a site
	 * where every OAuth client is being refused — which is exactly the shape of
	 * "my pasted-key apps work and ChatGPT gets 401", and exactly the report this
	 * function gave while that was happening.
	 *
	 * @return array{auth:string,bearer:string,nonce:string} Each 'ok' | 'stripped' | 'unknown'.
	 */
	private static function probe_headers() {
		$unknown = array(
			'auth'   => 'unknown',
			'bearer' => 'unknown',
			'nonce'  => 'unknown',
		);

		// Each header travels on its own request. The Authorization probes carry
		// no nonce: core verifies ANY X-WP-Nonce on an anonymous REST request and
		// refuses a fake one with 403 before the route runs, which made both of
		// these read "unknown" on every real site from 2026-08-02 until #237.
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- building a standard RFC 7617 Basic header for the loopback probe.
		$basic = self::probe_once( array( 'Authorization' => 'Basic ' . base64_encode( 'saddle-probe:x' ) ) );
		if ( null === $basic ) {
			return $unknown;
		}

		// Neither value is a credential. Nothing on the other end reads them —
		// the probe route reports only that a header arrived and of what shape.
		$bearer = self::probe_once( array( 'Authorization' => 'Bearer saddle-probe' ) );

		// Not a real nonce and never verified by Saddle; core is what reads it.
		$nonce = self::probe_once( array( 'X-WP-Nonce' => 'saddle-probe' ) );

		return array(
			'auth'   => array_key_exists( 'received', $basic ) ? ( ! empty( $basic['received'] ) ? 'ok' : 'stripped' ) : 'unknown',
			'nonce'  => self::nonce_verdict( $nonce ),
			// Judged on the SCHEME that arrived, not merely on arrival. A host
			// that rewrites an unrecognised Authorization header into something
			// else would otherwise pass a test it should fail.
			'bearer' => ( is_array( $bearer ) && array_key_exists( 'scheme', $bearer ) )
				? ( 'bearer' === $bearer['scheme'] ? 'ok' : 'stripped' )
				: 'unknown',
		);
	}

	/**
	 * Read the nonce probe's reply.
	 *
	 * Core's own refusal is the answer: rest_cookie_check_errors() verifies
	 * any X-WP-Nonce that reaches PHP on an anonymous request, and a fake one
	 * comes back as `rest_cookie_invalid_nonce`, which proves the header
	 * arrived. When the route runs instead, core saw no nonce, and the route
	 * says so with `nonce_header`.
	 *
	 * @param array|null $body Decoded probe reply.
	 * @return string 'ok' | 'stripped' | 'unknown'
	 */
	private static function nonce_verdict( $body ) {
		if ( ! is_array( $body ) ) {
			return 'unknown';
		}
		if ( isset( $body['code'] ) && 'rest_cookie_invalid_nonce' === $body['code'] ) {
			return 'ok';
		}
		if ( array_key_exists( 'nonce_header', $body ) ) {
			return ! empty( $body['nonce_header'] ) ? 'ok' : 'stripped';
		}
		return 'unknown';
	}

	/**
	 * One loopback request to the probe route, carrying the headers under test.
	 *
	 * @param array $headers Headers to send. Never a real credential.
	 * @return array|null Decoded probe response, or null when the loopback failed.
	 */
	private static function probe_once( array $headers ) {
		$resp = wp_remote_get(
			rest_url( Saddle_REST_Admin::REST_NAMESPACE . '/auth-probe' ),
			array(
				'timeout'     => 5,
				// Loopback to our own rest_url with throwaway credentials —
				// local dev/staging often serves a self-signed cert, and the
				// probe reads only booleans, never trusting the response body.
				'sslverify'   => false,
				'redirection' => 0,
				'cookies'     => array(),
				'headers'     => $headers,
			)
		);

		if ( is_wp_error( $resp ) ) {
			return null;
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $resp ), true );

		return is_array( $body ) ? $body : null;
	}

	/**
	 * Whether an Authorization header survives the loopback.
	 *
	 * Kept as its own name because {@see self::apply_htaccess_fix()} and the
	 * Authorization-forwarding path only ever care about this one answer.
	 *
	 * @return string 'ok' | 'stripped' | 'unknown'
	 */
	private static function probe_auth_header() {
		$probe = self::probe_headers();
		return $probe['auth'];
	}

	/**
	 * Whether Saddle can write the fix to `.htaccess` itself (Apache/LiteSpeed
	 * with a writable file).
	 *
	 * @return bool
	 */
	public static function htaccess_fixable() {
		$server = strtolower( self::server_software() );
		$apache = ( false !== strpos( $server, 'apache' ) ) || ( false !== strpos( $server, 'litespeed' ) );
		if ( ! $apache ) {
			return false;
		}

		$path = self::htaccess_path();
		if ( '' === $path ) {
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- read-only capability probe; the actual write goes through core's insert_with_markers().
		return file_exists( $path ) ? is_writable( $path ) : is_writable( dirname( $path ) );
	}

	/**
	 * Write the Authorization-forwarding rule into `.htaccess`, the same managed-
	 * block way core writes its permalink rules (idempotent, removable).
	 *
	 * @return array|WP_Error
	 */
	public static function apply_htaccess_fix() {
		if ( ! self::htaccess_fixable() ) {
			return new WP_Error(
				'saddle_htaccess_not_fixable',
				__( 'Saddle can’t edit this server’s configuration automatically. Add the rule shown below by hand or send it to your host.', 'saddle' ),
				array( 'status' => 409 )
			);
		}

		require_once ABSPATH . 'wp-admin/includes/misc.php';

		$path  = self::htaccess_path();
		$rules = array(
			'<IfModule mod_rewrite.c>',
			'RewriteEngine On',
			'RewriteCond %{HTTP:Authorization} .',
			'RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]',
			'</IfModule>',
			'SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1',
		);

		if ( ! insert_with_markers( $path, self::HTACCESS_MARKER, $rules ) ) {
			return new WP_Error(
				'saddle_htaccess_write_failed',
				__( 'Saddle could not write to .htaccess. Check file permissions, or add the rule by hand.', 'saddle' ),
				array( 'status' => 500 )
			);
		}

		return array(
			'applied'     => true,
			'auth_header' => self::probe_auth_header(),
		);
	}

	/**
	 * Remove Saddle's managed `.htaccess` block, if present. Called on uninstall
	 * so the plugin leaves no server-config residue behind. Best-effort and
	 * silent: a missing file or an unwritable path is simply a no-op.
	 */
	public static function remove_htaccess_fix() {
		$path = self::htaccess_path();
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- read-only capability probe; the actual write goes through core's insert_with_markers().
		if ( '' === $path || ! file_exists( $path ) || ! is_writable( $path ) ) {
			return;
		}

		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}

		// An empty rule set removes the marked block entirely.
		insert_with_markers( $path, self::HTACCESS_MARKER, array() );
	}

	/**
	 * The plain-text fix, shown for hosts we can't fix automatically.
	 *
	 * @return array{apache:string,nginx:string}
	 */
	public static function fix_snippet() {
		return array(
			'apache' => "<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteCond %{HTTP:Authorization} .\nRewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]\n</IfModule>\nSetEnvIf Authorization \"(.*)\" HTTP_AUTHORIZATION=\$1",
			'nginx'  => 'fastcgi_param HTTP_AUTHORIZATION $http_authorization;',
		);
	}

	/**
	 * Absolute path to the site's `.htaccess`. Filterable for tests.
	 *
	 * @return string
	 */
	public static function htaccess_path() {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$home = function_exists( 'get_home_path' ) ? get_home_path() : ABSPATH;
		$path = rtrim( (string) $home, '/\\' ) . '/.htaccess';

		/**
		 * Filter the `.htaccess` path Saddle reads/writes for the auth-header fix.
		 *
		 * @param string $path Absolute path to .htaccess.
		 */
		return (string) apply_filters( 'saddle_htaccess_path', $path );
	}

	/**
	 * The reported web-server software string.
	 *
	 * @return string
	 */
	public static function server_software() {
		return isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['SERVER_SOFTWARE'] ) ) : '';
	}
}
