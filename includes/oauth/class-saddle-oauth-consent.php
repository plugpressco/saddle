<?php
/**
 * The OAuth consent screen.
 *
 * @package Saddle
 */

defined( 'ABSPATH' ) || exit;

/**
 * The one place a person decides to let an app in.
 *
 * Everything else in the OAuth subsystem is protocol plumbing. This is the only
 * step with a human in it, and it is the only thing standing between "an app
 * registered itself" and "an app can act on this site" — so it does not get
 * skipped, remembered, or auto-approved. There is no "don't ask again".
 *
 * It lives in wp-admin rather than on the front end, and that is a security
 * decision rather than a convenience one. `admin.php` runs `auth_redirect()`,
 * which sends a logged-out visitor to `wp-login.php` and back — so the login
 * form is WordPress's own, with whatever two-factor or SSO plugin the site
 * runs already hooked into it. Re-implementing a login prompt on an
 * authorization endpoint is how you accidentally build a phishing surface.
 * wp-admin also sends `nocache_headers()`, and page caches and CDNs universally
 * bypass `/wp-admin/`, which matters because an authorization response landing
 * in a shared cache is a credential leak.
 */
class Saddle_OAuth_Consent {

	/**
	 * `admin-post.php` action name for the decision form.
	 */
	const ACTION = 'saddle_oauth_consent';

	/**
	 * The screen's hook suffix, as WordPress named it on registration.
	 *
	 * @var string
	 */
	private static $hook_suffix = '';

	/**
	 * Register the consent screen as a hidden admin page.
	 *
	 * Parented to `options.php` deliberately, and this is worth explaining
	 * because the obvious approaches both break.
	 *
	 * `options.php` is not a menu file, so nothing is ever drawn for it — the
	 * page exists and is reachable by URL, but appears in no sidebar. That is
	 * what we want for a screen only ever arrived at mid-OAuth-flow.
	 *
	 * The approach that looks right and is not: registering under Saddle's own
	 * menu and then calling `remove_submenu_page()`. WordPress derives the
	 * registration key from the parent — `add_submenu_page( 'saddle', … )`
	 * records `$_registered_pages['saddle_page_saddle-authorize']` — but
	 * `remove_submenu_page()` deletes the `$submenu` entry that
	 * `get_admin_page_parent()` needs to rediscover that parent. On the next
	 * request the parent resolves to `''`, `get_plugin_page_hookname()` derives
	 * `admin_page_saddle-authorize` instead, that key is absent, and
	 * `user_can_access_admin_page()` refuses with "Sorry, you are not allowed to
	 * access this page" — to an administrator. Registered under one name,
	 * looked up under another.
	 *
	 * Passing `null` as the parent is the historical idiom for a hidden page and
	 * is also out: PHP 8.1 deprecates null for a non-nullable string parameter,
	 * and Saddle supports PHP 8.x.
	 */
	public static function register_page() {
		$hook = add_submenu_page(
			'options.php',
			__( 'Authorize agent', 'saddle' ),
			__( 'Authorize agent', 'saddle' ),
			Saddle_OAuth::authorize_capability(),
			Saddle_OAuth::AUTHORIZE_PAGE,
			array( __CLASS__, 'render' )
		);

		if ( is_string( $hook ) && '' !== $hook ) {
			self::$hook_suffix = $hook;
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		}
	}

	/**
	 * The screen's stylesheet, on this screen only.
	 *
	 * A file rather than a printed `<style>` or inline `style=""`: the screen
	 * stays plain PHP and works with JavaScript off, and WordPress.org asks
	 * for enqueued styles.
	 *
	 * @param string $hook_suffix The current admin screen's hook suffix.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( '' === self::$hook_suffix || self::$hook_suffix !== $hook_suffix ) {
			return;
		}

		$file = SADDLE_DIR . 'assets/css/consent.css';
		if ( ! file_exists( $file ) ) {
			return;
		}

		wp_enqueue_style(
			'saddle-consent',
			SADDLE_URL . 'assets/css/consent.css',
			array(),
			SADDLE_VERSION . '.' . filemtime( $file )
		);
	}

	/**
	 * Render the consent screen.
	 */
	public static function render() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the opaque request id to display the request; the decision itself is nonce-checked in handle().
		$request_id = isset( $_GET['saddle_req'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['saddle_req'] ) ) : '';
		$pending    = '' === $request_id ? null : Saddle_OAuth_Store::get_request( $request_id );

		// The marker keeps the notices WordPress moves under a page's first
		// heading outside the block.
		echo '<div class="wrap saddle-oauth-consent"><hr class="wp-header-end"><div class="saddle-consent">';

		if ( ! $pending ) {
			echo '<h1>' . esc_html__( 'This authorization request has expired', 'saddle' ) . '</h1>';
			echo '<p>' . esc_html__( 'Authorization requests are only good for a few minutes. Start the connection again from the agent, and approve it when this screen appears.', 'saddle' ) . '</p>';
			echo '</div></div>';
			return;
		}

		$user     = wp_get_current_user();
		$verified = 'cimd' === ( isset( $pending['client_source'] ) ? $pending['client_source'] : '' );
		$name     = '' !== (string) $pending['client_name']
			? (string) $pending['client_name']
			: (string) wp_parse_url( (string) $pending['redirect_uri'], PHP_URL_HOST );

		printf(
			'<h1>%s</h1>',
			esc_html(
				sprintf(
					/* translators: 1: connecting agent name, 2: site name. */
					__( 'Connect %1$s to %2$s?', 'saddle' ),
					$name,
					get_bloginfo( 'name' )
				)
			)
		);

		// Provenance, stated plainly in both directions. A self-registered agent is
		// not necessarily hostile, but the person approving it deserves to know
		// that nothing about its identity was checked.
		echo '<p class="saddle-consent__source">';
		if ( $verified ) {
			printf(
				/* translators: %s: URL the agent's identity document was fetched from. */
				esc_html__( 'This agent identified itself at %s, and SaddleWP confirmed that address vouches for it.', 'saddle' ),
				'<code>' . esc_html( (string) $pending['client_id'] ) . '</code>'
			);
		} else {
			esc_html_e( 'This agent registered itself with your site, and SaddleWP could not verify who it is. Connect it only if you started this yourself just now.', 'saddle' );
		}
		echo '</p>';

		// A new agent starts read-only. The owner raises it here, per agent; no
		// site-wide level caps the choice any more.
		$asked_tier = 'read';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION . '_' . $request_id );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="saddle_req" value="' . esc_attr( $request_id ) . '">';

		// The choice is the owner's, not the agent's. Most agents ask for a level;
		// some — ChatGPT among them — ask for nothing at all. Either way this
		// screen decides, and read is the pre-selected answer.
		echo '<fieldset class="saddle-consent__levels">';
		echo '<legend>' . esc_html__( 'What it will be able to do', 'saddle' ) . '</legend>';
		echo '<p class="saddle-consent__note">' . esc_html__( 'This is the most this agent can do. You can change it later on SaddleWP → Agent setup.', 'saddle' ) . '</p>';

		echo '<ul class="saddle-consent__list">';
		foreach ( self::level_choices() as $tier => $choice ) {
			printf(
				'<li class="saddle-consent__level"><label><input type="radio" name="saddle_level" value="%1$s"%2$s> <strong>%3$s</strong><br><span class="saddle-consent__hint">%4$s</span></label></li>',
				esc_attr( $tier ),
				checked( $tier, $asked_tier, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- checked() returns its own fixed markup.
				esc_html( $choice['title'] ),
				esc_html( $choice['summary'] )
			);
		}
		echo '</ul>';
		echo '</fieldset>';

		echo '<p>' . esc_html(
			sprintf(
				/* translators: %s: WordPress user display name. */
				__( 'It acts as %s and can never do more than that account.', 'saddle' ),
				$user->display_name
			)
		) . '</p>';

		echo '<p>' . esc_html__( 'Deletes and overwrites ask first, unless you turn on Run without asking for this agent.', 'saddle' ) . '</p>';

		// The account brings every agent behind it in on this one grant, so
		// the owner hears that before choosing its level.
		if ( self::from_account( $pending ) ) {
			echo '<p>' . esc_html__( 'Every agent you connect through your Saddle account gets this access.', 'saddle' ) . '</p>';
		}

		echo '<p class="saddle-consent__note">' . esc_html(
			sprintf(
				/* translators: %s: redirect address. */
				__( 'When you decide, you will be sent back to %s', 'saddle' ),
				(string) $pending['redirect_uri']
			)
		) . '</p>';

		echo '<p class="saddle-consent__actions">';
		echo '<button type="submit" name="decision" value="allow" class="button button-primary">' . esc_html__( 'Allow', 'saddle' ) . '</button> ';
		echo '<button type="submit" name="decision" value="deny" class="button">' . esc_html__( 'Deny', 'saddle' ) . '</button>';
		echo '</p>';
		echo '</form>';

		echo '</div></div>';
	}

	/**
	 * Whether the request comes from the Saddle account.
	 *
	 * The same evidence Agent setup names the account by: its client id or
	 * its redirect address. It only adds a line of text, never access.
	 *
	 * @param array $pending Pending request record.
	 * @return bool
	 */
	private static function from_account( array $pending ) {
		return 'saddle-cloud' === Saddle_Connection_Apps::detect(
			array(
				'urls' => array( (string) $pending['client_id'], (string) $pending['redirect_uri'] ),
			)
		);
	}

	/**
	 * The access levels an agent can be given, most limited first.
	 *
	 * All three are offered: access is per agent now, so no site-wide level caps
	 * the choice. The names and hints come from Saddle_Access, the same source
	 * as Agent setup's access list: the same three levels described two
	 * different ways is how an owner ends up unsure which one they picked.
	 *
	 * @return array<string,array{title:string,summary:string}>
	 */
	private static function level_choices() {
		$labels = Saddle_Access::labels();
		$hints  = Saddle_Access::hints();
		$all    = array();

		foreach ( Saddle_Access::ROLES as $role ) {
			$all[ $role ] = array(
				'title'   => $labels[ $role ],
				'summary' => $hints[ $role ],
			);
		}

		return $all;
	}

	/**
	 * Handle the decision.
	 */
	public static function handle() {
		$request_id = isset( $_POST['saddle_req'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['saddle_req'] ) ) : '';

		// Nonce is scoped to this specific request id, so one harvested from a
		// pending authorization cannot be used to approve a different one.
		check_admin_referer( self::ACTION . '_' . $request_id );

		if ( ! current_user_can( Saddle_OAuth::authorize_capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to connect agents to this site.', 'saddle' ), 403 );
		}

		$pending = Saddle_OAuth_Store::consume_request( $request_id );
		if ( ! $pending ) {
			wp_die( esc_html__( 'This authorization request has expired or was already answered. Start the connection again from the agent.', 'saddle' ), 400 );
		}

		$decision = isset( $_POST['decision'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['decision'] ) ) : 'deny';

		if ( 'allow' !== $decision ) {
			self::log(
				$pending,
				'oauth-denied',
				sprintf(
					/* translators: %s: the agent's name. */
					__( 'Declined to connect %s', 'saddle' ),
					self::app_name( $pending )
				)
			);
			self::bounce_back(
				$pending,
				array(
					'error'             => 'access_denied',
					'error_description' => __( 'The site owner declined the connection.', 'saddle' ),
				)
			);
		}

		// The level the owner picked, never trusted as it arrives. An unknown
		// name means read: the safe answer, not what the client asked for.
		$level = isset( $_POST['saddle_level'] ) ? sanitize_key( wp_unslash( (string) $_POST['saddle_level'] ) ) : '';

		if ( ! in_array( $level, Saddle_Access::ROLES, true ) ) {
			$level = 'read';
		}

		$scope = Saddle_OAuth::tier_to_scope( $level );

		$grant_id = Saddle_OAuth::random_secret( 16 );
		$code     = Saddle_OAuth::random_secret( 32 );

		if ( is_wp_error( $grant_id ) || is_wp_error( $code ) ) {
			self::bounce_back(
				$pending,
				array(
					'error'             => 'server_error',
					'error_description' => __( 'Could not generate a secure token on this server.', 'saddle' ),
				)
			);
		}

		Saddle_OAuth_Store::save_grant(
			array(
				'grant_id'    => $grant_id,
				'client_id'   => (string) $pending['client_id'],
				'client_name' => (string) $pending['client_name'],
				'user_id'     => get_current_user_id(),
				'scope'       => $scope,
				'resource'    => (string) $pending['resource'],
			)
		);

		Saddle_OAuth_Store::save_code(
			$code,
			array(
				'grant_id'       => $grant_id,
				'client_id'      => (string) $pending['client_id'],
				'redirect_uri'   => (string) $pending['redirect_uri'],
				'scope'          => $scope,
				'resource'       => (string) $pending['resource'],
				'code_challenge' => (string) $pending['code_challenge'],
				'user_id'        => get_current_user_id(),
			)
		);

		self::log(
			$pending,
			'oauth-authorized',
			sprintf(
				/* translators: 1: the agent's name, 2: the access it was given, e.g. "Read only". */
				__( 'Connected %1$s (%2$s)', 'saddle' ),
				self::app_name( $pending ),
				Saddle_Access::labels()[ $level ]
			)
		);

		self::bounce_back( $pending, array( 'code' => $code ) );
	}

	/**
	 * Send the person back to the app with the outcome.
	 *
	 * Uses `wp_redirect()` rather than `wp_safe_redirect()`, because the
	 * destination is external by definition — that is the entire mechanic of an
	 * OAuth redirect. This is safe for exactly one reason, and it is worth
	 * stating explicitly because it is the highest-risk line in the feature:
	 * `$pending['redirect_uri']` is read from a server-side record, and that
	 * record is only ever written by
	 * {@see Saddle_OAuth_Endpoints::authorize()} after the value matched — by
	 * exact string comparison — one of the redirect URIs the client registered.
	 * No caller-supplied URL reaches this function. If that invariant is ever
	 * relaxed, this becomes an open redirector.
	 *
	 * @param array $pending Pending request record.
	 * @param array $args    Response parameters to append.
	 */
	private static function bounce_back( array $pending, array $args ) {
		if ( '' !== (string) $pending['state'] ) {
			$args['state'] = (string) $pending['state'];
		}

		// RFC 9207: naming ourselves lets the client detect a mix-up attack,
		// where a response from one authorization server is replayed at another.
		$args['iss'] = Saddle_OAuth::issuer();

		$url = add_query_arg( array_map( 'rawurlencode', $args ), (string) $pending['redirect_uri'] );

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- External by protocol design; the destination came from a registered, exactly-matched redirect URI. See docblock.
		wp_redirect( $url );
		exit;
	}

	/**
	 * Record the decision in Saddle's activity log.
	 *
	 * Connections are exactly the kind of thing an owner should be able to find
	 * later — including the ones they turned down, which is how you notice an
	 * app trying repeatedly.
	 *
	 * @param array  $pending Pending request record.
	 * @param string $action  Log action key.
	 * @param string $summary One-line description, naming the app.
	 */
	private static function log( array $pending, $action, $summary ) {
		if ( ! class_exists( 'Saddle_Log' ) ) {
			return;
		}

		Saddle_Log::record(
			array(
				'action'  => $action,
				'target'  => (string) $pending['client_id'],
				'summary' => $summary,
			)
		);
	}

	/**
	 * The agent's name as it introduced itself, or its client id.
	 *
	 * @param array $pending Pending request record.
	 * @return string
	 */
	private static function app_name( array $pending ) {
		return '' !== (string) $pending['client_name'] ? (string) $pending['client_name'] : (string) $pending['client_id'];
	}
}
