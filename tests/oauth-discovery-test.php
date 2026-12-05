<?php
/**
 * Discovery documents — how a client that has never seen this site finds its
 * way to the authorization server.
 *
 * The properties pinned here are mostly about exactness. A conformant client
 * discards an authorization server metadata document whose `issuer` does not
 * byte-match the identifier it built the request from, so a subtly wrong value
 * fails as a silent "could not connect" rather than a visible error. Likewise
 * the root interception must claim the two paths it serves and nothing else —
 * `.well-known` is shared ground with ACME, `security.txt`, and others.
 *
 * @package Saddle
 */

class Saddle_OAuth_Discovery_Test extends WP_UnitTestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();

		// Register on the real hook, before the first REST server build. Doing
		// it here rather than per-test matters twice over: register_rest_route()
		// warns when called outside rest_api_init, and these hooks are installed
		// before WP_UnitTestCase snapshots the filter table, so every test in the
		// class starts from the same registered state.
		add_filter( 'saddle_oauth_enabled', '__return_true' );
		add_action( 'rest_api_init', array( 'Saddle_OAuth_Discovery', 'register_routes' ) );

		// Re-fire the action on the EXISTING server rather than rebuilding one.
		// Another suite may already have built it, in which case rest_api_init
		// has fired and our routes would never register — but discarding the
		// server would also discard the MCP route, which the adapter only
		// registers once per process (on mcp_adapter_init).
		do_action( 'rest_api_init', rest_get_server() );
	}

	public function set_up() {
		parent::set_up();
		update_option( 'permalink_structure', '/%postname%/' );

		// Re-added per test — see the note in set_up_before_class; the filter
		// table is restored to a process-wide snapshot after every test.
		add_filter( 'saddle_oauth_enabled', '__return_true' );
	}

	public function tear_down() {
		delete_option( 'permalink_structure' );
		unset( $_SERVER['REQUEST_URI'] );
		parent::tear_down();
	}

	/*
	------------------------------------------------------------------
	 * Protected resource metadata
	 * --------------------------------------------------------------- */

	public function test_protected_resource_names_the_mcp_endpoint_and_its_server() {
		$doc = Saddle_OAuth_Discovery::protected_resource_metadata();

		$this->assertSame( Saddle_OAuth::resource_id(), $doc['resource'] );
		$this->assertSame( array( Saddle_OAuth::issuer() ), $doc['authorization_servers'] );
		$this->assertSame( array( 'header' ), $doc['bearer_methods_supported'] );
		$this->assertNotEmpty( $doc['scopes_supported'] );
	}

	/**
	 * ChatGPT reads `scopes_supported` for `offline_access` before trusting
	 * refresh-token renewal; a server that never lists it may be treated as one
	 * that never renews, and the connector dies at the access-token TTL (#159).
	 * Both documents carry it — and the tier-clamp set does not.
	 */
	public function test_offline_access_is_advertised_without_becoming_a_tier() {
		$resource = Saddle_OAuth_Discovery::protected_resource_metadata();
		$server   = Saddle_OAuth_Discovery::authorization_server_metadata();

		$this->assertContains( 'offline_access', $resource['scopes_supported'] );
		$this->assertContains( 'offline_access', $server['scopes_supported'] );
		$this->assertContains( 'refresh_token', $server['grant_types_supported'], 'Advertising the scope only makes sense alongside the grant.' );

		$this->assertSame( array( 'saddle:read', 'saddle:write', 'saddle:admin' ), Saddle_OAuth::SCOPES, 'SCOPES is the tier clamp and must stay exactly three.' );
		$this->assertSame( 'read', Saddle_OAuth::scope_to_tier( 'offline_access' ), 'The refresh scope must never resolve above the least tier.' );
	}

	public function test_the_resource_id_has_no_trailing_slash() {
		// RFC 8707 canonical form. A client sends this back verbatim as
		// `resource=`, and the audience check is a string comparison.
		$this->assertStringEndsWith( '/saddle/v1/mcp', Saddle_OAuth::resource_id() );
	}

	/*
	------------------------------------------------------------------
	 * Authorization server metadata
	 * --------------------------------------------------------------- */

	public function test_issuer_matches_the_document_it_is_served_from() {
		$doc = Saddle_OAuth_Discovery::authorization_server_metadata();

		// A mismatch here makes every conformant client discard the document.
		$this->assertSame( Saddle_OAuth::issuer(), $doc['issuer'] );
	}

	public function test_the_issuer_carries_a_path_so_the_rest_fallback_is_legal() {
		$path = (string) wp_parse_url( Saddle_OAuth::issuer(), PHP_URL_PATH );

		// RFC 8414 only defines `<issuer>/.well-known/openid-configuration` as a
		// lookup form when the issuer has a path component. That fallback is what
		// keeps discovery working on a subdirectory install, so the path is
		// load-bearing rather than incidental.
		$this->assertNotEmpty( $path );
		$this->assertStringEndsWith( '/saddle/v1/oauth', Saddle_OAuth::issuer() );
	}

	public function test_only_s256_pkce_is_advertised() {
		$doc = Saddle_OAuth_Discovery::authorization_server_metadata();

		// Advertising `plain` would let a client downgrade itself into a flow
		// where an intercepted authorization code is enough.
		$this->assertSame( array( 'S256' ), $doc['code_challenge_methods_supported'] );
	}

	public function test_no_legacy_grants_are_advertised() {
		$doc = Saddle_OAuth_Discovery::authorization_server_metadata();

		$this->assertNotContains( 'implicit', $doc['grant_types_supported'] );
		$this->assertNotContains( 'password', $doc['grant_types_supported'] );
		$this->assertNotContains( 'token', $doc['response_types_supported'] );
	}

	public function test_the_modern_client_registration_signals_are_present() {
		$doc = Saddle_OAuth_Discovery::authorization_server_metadata();

		$this->assertTrue( $doc['client_id_metadata_document_supported'] );
		$this->assertTrue( $doc['authorization_response_iss_parameter_supported'] );
		$this->assertTrue( $doc['resource_indicators_supported'] );
	}

	public function test_registration_endpoint_is_omitted_when_self_registration_is_off() {
		update_option( Saddle_OAuth_Clients::DCR_OPTION, 0 );

		$doc = Saddle_OAuth_Discovery::authorization_server_metadata();

		// Omitted rather than left pointing at a 404, so a client falls through
		// to a mechanism that works instead of failing on one that doesn't.
		$this->assertArrayNotHasKey( 'registration_endpoint', $doc );

		delete_option( Saddle_OAuth_Clients::DCR_OPTION );
		$this->assertArrayHasKey( 'registration_endpoint', Saddle_OAuth_Discovery::authorization_server_metadata() );
	}

	/*
	------------------------------------------------------------------
	 * The REST mirrors
	 * --------------------------------------------------------------- */

	public function test_the_rest_fallback_serves_the_authorization_server_document() {
		$request  = new WP_REST_Request( 'GET', '/saddle/v1/oauth/.well-known/openid-configuration' );
		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( Saddle_OAuth::issuer(), $response->get_data()['issuer'] );
	}

	public function test_the_dot_free_aliases_serve_both_documents() {
		// Some hosts block any path segment starting with a dot at the web-server
		// layer, which would take out every `.well-known` form at once. These
		// aliases are what the 401 challenge actually points at.
		$as = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/saddle/v1/oauth/authorization-server' ) );
		$pr = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/saddle/v1/oauth/protected-resource' ) );

		$this->assertSame( 200, $as->get_status() );
		$this->assertSame( 200, $pr->get_status() );
		$this->assertSame( Saddle_OAuth::resource_id(), $pr->get_data()['resource'] );
	}

	public function test_the_mcp_appended_well_known_aliases_serve_both_documents() {
		// The path-APPENDED forms under the MCP route: an MCP client deriving
		// discovery from the endpoint URL probes these, and on a subdirectory
		// install they are the only forms that resolve at all.
		$pr   = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/saddle/v1/mcp/.well-known/oauth-protected-resource' ) );
		$as   = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/saddle/v1/mcp/.well-known/oauth-authorization-server' ) );
		$oidc = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/saddle/v1/mcp/.well-known/openid-configuration' ) );

		$this->assertSame( 200, $pr->get_status() );
		$this->assertSame( Saddle_OAuth::resource_id(), $pr->get_data()['resource'] );
		$this->assertSame( 200, $as->get_status() );
		$this->assertSame( Saddle_OAuth::issuer(), $as->get_data()['issuer'] );
		$this->assertSame( 200, $oidc->get_status() );
		$this->assertSame( Saddle_OAuth::issuer(), $oidc->get_data()['issuer'] );
	}

	public function test_discovery_documents_are_readable_cross_origin() {
		$response = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/saddle/v1/oauth/protected-resource' ) );

		// A browser-hosted MCP client has to be able to read these, and must
		// never fetch them with the visitor's ambient cookie authority.
		$this->assertSame( '*', $response->get_headers()['Access-Control-Allow-Origin'] );
	}

	public function test_the_challenge_points_at_a_reachable_url() {
		$url = Saddle_OAuth_Discovery::protected_resource_url();

		$this->assertStringContainsString( '/saddle/v1/oauth/protected-resource', $url );
		$this->assertStringNotContainsString( '/.well-known/', $url );
	}

	/*
	------------------------------------------------------------------
	 * Root interception
	 * --------------------------------------------------------------- */

	public function test_the_documented_well_known_paths_are_claimed() {
		// document_for() IS the interceptor's match table (maybe_serve() calls
		// it) — driving it directly tests the real code, not a re-implementation.
		$mcp = (string) wp_parse_url( Saddle_OAuth::resource_id(), PHP_URL_PATH );

		$this->assertSame( 'protected-resource', Saddle_OAuth_Discovery::document_for( '/.well-known/oauth-protected-resource' ) );
		$this->assertSame( 'protected-resource', Saddle_OAuth_Discovery::document_for( '/.well-known/oauth-protected-resource' . $mcp ) );
		$this->assertSame( 'authorization-server', Saddle_OAuth_Discovery::document_for( '/.well-known/oauth-authorization-server' ) );
		$this->assertSame( 'authorization-server', Saddle_OAuth_Discovery::document_for( '/.well-known/openid-configuration' ) );
	}

	public function test_the_resource_path_insertion_forms_are_claimed() {
		// An MCP client that never fetched PRM derives the AS base from the MCP
		// endpoint URL and inserts the RESOURCE path — ChatGPT's connector does
		// exactly this on a cold start. These two forms 404ing was why ChatGPT
		// reported "does not implement OAuth" against a fully-enabled server.
		$mcp    = (string) wp_parse_url( Saddle_OAuth::resource_id(), PHP_URL_PATH );
		$issuer = (string) wp_parse_url( Saddle_OAuth::issuer(), PHP_URL_PATH );

		$this->assertSame( 'authorization-server', Saddle_OAuth_Discovery::document_for( '/.well-known/oauth-authorization-server' . $mcp ) );
		$this->assertSame( 'authorization-server', Saddle_OAuth_Discovery::document_for( '/.well-known/openid-configuration' . $mcp ) );
		$this->assertSame( 'authorization-server', Saddle_OAuth_Discovery::document_for( '/.well-known/oauth-authorization-server' . $issuer ) );
		$this->assertSame( 'authorization-server', Saddle_OAuth_Discovery::document_for( '/.well-known/openid-configuration' . $issuer ) );
	}

	public function test_other_well_known_paths_are_left_alone() {
		// `.well-known` is shared ground. Claiming more than we serve would break
		// certificate renewal, of all things.
		$this->assertSame( '', Saddle_OAuth_Discovery::document_for( '/.well-known/acme-challenge/abc123' ) );
		$this->assertSame( '', Saddle_OAuth_Discovery::document_for( '/.well-known/security.txt' ) );
		$this->assertSame( '', Saddle_OAuth_Discovery::document_for( '/.well-known/oauth-protected-resource/some/other/thing' ) );
		$this->assertSame( '', Saddle_OAuth_Discovery::document_for( '/.well-known/oauth-authorization-server/wp-json/wp/v2' ) );
		$this->assertSame( '', Saddle_OAuth_Discovery::document_for( '/wp-json/wp/v2/posts' ) );
	}

	public function test_encoded_and_doubled_paths_normalize_to_the_same_decision() {
		$this->assertSame( 'authorization-server', Saddle_OAuth_Discovery::document_for( '//.well-known//oauth-authorization-server' ) );
		$this->assertSame( 'authorization-server', Saddle_OAuth_Discovery::document_for( '/.well-known/oauth-authorization-server/' ) );
		$this->assertSame( 'authorization-server', Saddle_OAuth_Discovery::document_for( '/.well-known/oauth-authorization-server?x=1' ) );
	}

	public function test_the_interceptor_stays_out_of_the_way_while_oauth_is_off() {
		remove_filter( 'saddle_oauth_enabled', '__return_true' );
		add_filter( 'saddle_oauth_enabled', '__return_false' );
		$_SERVER['REQUEST_URI'] = '/.well-known/oauth-authorization-server';

		// Returns rather than exits: with OAuth off there is nothing to publish,
		// and WordPress should 404 the path as it did before the plugin existed.
		$this->assertNull( Saddle_OAuth_Discovery::maybe_serve() );
	}

	/*
	------------------------------------------------------------------
	 * Readiness
	 * --------------------------------------------------------------- */

	/**
	 * Answer the loopback probe without leaving the test process.
	 *
	 * @param array $body  Decoded body to serve back.
	 * @param float $delay Seconds to burn before answering.
	 */
	private function stub_probe( $body, $delay = 0.0 ) {
		add_filter(
			'pre_http_request',
			function () use ( $body, $delay ) {
				if ( $delay > 0 ) {
					usleep( (int) ( $delay * 1000000 ) );
				}

				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode( $body ),
				);
			}
		);
	}

	public function test_probe_reports_ok_when_the_root_document_is_correct_and_prompt() {
		$this->stub_probe( array( 'issuer' => Saddle_OAuth::issuer() ) );

		$this->assertSame( 'ok', Saddle_OAuth_Discovery::probe_root() );
	}

	public function test_probe_reports_slow_when_the_document_is_right_but_late() {
		// Budget shrunk rather than the response slowed: the branch under test is
		// "took longer than a client will wait", not "took 3 real seconds".
		add_filter( 'saddle_oauth_discovery_probe_budget', fn() => 0.05 );
		$this->stub_probe( array( 'issuer' => Saddle_OAuth::issuer() ), 0.1 );

		// The distinction that matters: a client reports this site as not
		// supporting OAuth at all, so it must not be reported to the owner as
		// a subfolder or blocked-path problem.
		$this->assertSame( 'slow', Saddle_OAuth_Discovery::probe_root() );
	}

	public function test_probe_reports_unreachable_when_something_else_answers() {
		$this->stub_probe( array( 'issuer' => 'https://example.org/somewhere-else' ) );

		$this->assertSame( 'unreachable', Saddle_OAuth_Discovery::probe_root() );
	}

	public function test_a_fast_failure_stays_unknown_rather_than_slow() {
		add_filter( 'pre_http_request', fn() => new WP_Error( 'http_request_failed', 'Connection refused' ) );

		// Refused immediately is a different problem from timed out, and only
		// the latter tells the owner their site is too slow to connect.
		$this->assertSame( 'unknown', Saddle_OAuth_Discovery::probe_root() );
	}

	public function test_plain_permalinks_block_oauth() {
		delete_option( 'permalink_structure' );

		// Without pretty permalinks rest_url() returns `?rest_route=…`, which
		// cannot be a canonical resource identifier and leaves the issuer's
		// well-known fallback with no path to live at.
		$this->assertFalse( Saddle_OAuth::readiness()['permalinks'] );
		$this->assertFalse( Saddle_OAuth::readiness()['ready'] );
	}

	/**
	 * A plugin that closes the REST API to logged-out visitors must not hide
	 * the sign-in document. The same lock still applies to the rest of the API.
	 */
	public function test_a_rest_lock_still_serves_the_sign_in_document() {
		$lock = static function ( $result ) {
			if ( ! empty( $result ) || is_user_logged_in() ) {
				return $result;
			}
			return new WP_Error(
				'rest_unauthorized',
				'Only authenticated users can access the REST API.',
				array( 'status' => 401 )
			);
		};
		add_filter( 'rest_authentication_errors', $lock, 99 );

		try {
			wp_set_current_user( 0 );
			unset( $_SERVER['HTTP_AUTHORIZATION'], $_SERVER['PHP_AUTH_USER'] );

			// rest_do_request() skips authentication. serve_request() does not,
			// and that is the path a real visitor hits.
			$server = rest_get_server();

			$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/types';
			$blocked                = $server->check_authentication();
			$this->assertWPError( $blocked );
			$this->assertSame( 'rest_unauthorized', $blocked->get_error_code() );

			$_SERVER['REQUEST_URI'] = '/wp-json/saddle/v1/oauth/protected-resource';
			$this->assertTrue( $server->check_authentication() );
			$open = rest_do_request( new WP_REST_Request( 'GET', '/saddle/v1/oauth/protected-resource' ) );
			$this->assertSame( 200, $open->get_status() );
			$this->assertSame( Saddle_OAuth::resource_id(), $open->get_data()['resource'] );
		} finally {
			remove_filter( 'rest_authentication_errors', $lock, 99 );
		}
	}

	public function test_the_mcp_probe_passes_a_rest_lock_and_a_presented_key_does_not() {
		wp_set_current_user( 0 );
		$locked = new WP_Error(
			'rest_unauthorized',
			'Only authenticated users can access the REST API.',
			array( 'status' => 401 )
		);

		unset( $_SERVER['HTTP_AUTHORIZATION'], $_SERVER['PHP_AUTH_USER'] );
		$_SERVER['REQUEST_URI'] = '/wp-json/saddle/v1/mcp';
		$this->assertTrue( Saddle_OAuth::allow_public_sign_in( $locked ) );

		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer sent-token';
		$this->assertSame( 'rest_unauthorized', Saddle_OAuth::allow_public_sign_in( $locked )->get_error_code() );

		// A client authenticates to the token endpoint with its own header.
		// That must not leave the REST lock in place.
		$_SERVER['REQUEST_URI']        = '/wp-json/saddle/v1/oauth/token';
		$_SERVER['HTTP_AUTHORIZATION'] = 'Basic Y2xpZW50';
		$this->assertTrue( Saddle_OAuth::allow_public_sign_in( $locked ) );

		unset( $_SERVER['HTTP_AUTHORIZATION'] );
		$_SERVER['REQUEST_URI'] = '/index.php?rest_route=/saddle/v1/oauth/protected-resource';
		$this->assertTrue( Saddle_OAuth::allow_public_sign_in( $locked ) );
	}

	public function test_a_cookie_nonce_failure_is_not_cleared() {
		$_SERVER['REQUEST_URI'] = '/wp-json/saddle/v1/mcp';
		unset( $_SERVER['HTTP_AUTHORIZATION'], $_SERVER['PHP_AUTH_USER'] );
		$nonce = new WP_Error( 'rest_cookie_invalid_nonce', 'Cookie check failed', array( 'status' => 403 ) );

		$this->assertSame( 'rest_cookie_invalid_nonce', Saddle_OAuth::allow_public_sign_in( $nonce )->get_error_code() );
	}

	public function test_sign_in_routes_stay_locked_while_sign_in_is_off() {
		remove_filter( 'saddle_oauth_enabled', '__return_true' );
		delete_option( Saddle_OAuth::ENABLED_OPTION );

		$_SERVER['REQUEST_URI'] = '/index.php?rest_route=/saddle/v1/oauth/protected-resource';
		$locked                 = new WP_Error( 'rest_unauthorized', 'Only authenticated users can access the REST API.', array( 'status' => 401 ) );

		$this->assertSame( 'rest_unauthorized', Saddle_OAuth::allow_public_sign_in( $locked )->get_error_code() );
	}
}
