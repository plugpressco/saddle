<?php
/**
 * A key pasted to connect a service is used once and never kept.
 *
 * Mailpuff's connect-postshiba (and its coming connect-provider) takes an API
 * key through SaddleWP. Before this fix the integration preview put the whole
 * call, key included, in the agent's answer and in the token post's meta,
 * and Ask first and rehearsal echoed it the same way. What must hold now:
 *
 * - secret fields (by name, or `writeOnly` in the schema, at any depth) are
 *   hidden in the preview, in Needs your OK and in a rehearsal answer;
 * - no secret reaches the database: not the token post, not the activity
 *   log, not the change journal;
 * - non-secret fields still show;
 * - the confirm call carries the full call again and runs with the real key;
 * - a confirm with a changed secret, or with the hidden placeholder, is
 *   refused.
 *
 * @package Saddle
 */

class Saddle_Secrets_Test extends WP_UnitTestCase {

	/** An API key: long, so its last four show. */
	const KEY = 'pk_live_4f9a8b7c6d5e4f3a2b1c0d9e8f7a6b5c';

	/** A field the schema marks writeOnly; its name says nothing. */
	const SETUP = 'ps-setup-91c3e5a7b9d1f3e5';

	/** A short password: none of it shows. */
	const PASSWORD = 'Pw-zq81-hush';

	/** A writeOnly field two objects deep. */
	const PIN = 'pin-0x5513';

	/** A secret inside a list item. */
	const SERVER_TOKEN = 'srv_tok_0a1b2c3d4e5f6a7b8c9d';

	const TOOL = 'waggle-connect-provider';

	private $admin;

	/**
	 * What the partner tool last ran with.
	 *
	 * @var array|null
	 */
	public static $received = null;

	public static function set_up_before_class() {
		parent::set_up_before_class();
		rest_get_server();
	}

	/**
	 * Run $fn as if inside wp_abilities_api_init, where core lets abilities
	 * register.
	 *
	 * @param callable $fn Registration work.
	 */
	private function within_abilities_init( callable $fn ) {
		global $wp_current_filter;
		$wp_current_filter[] = 'wp_abilities_api_init';
		try {
			$fn();
		} finally {
			array_pop( $wp_current_filter );
		}
	}

	public function set_up() {
		parent::set_up();
		self::$received = null;
		$this->admin    = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
		Saddle_Capabilities::set_tier( 'write' );
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		unset( $GLOBALS['wp_rest_application_password_uuid'] );

		$this->within_abilities_init(
			static function () {
				wp_register_ability(
					'waggle/connect-provider',
					array(
						'label'               => 'Connect provider',
						'description'         => 'Connects a sending service with its API key.',
						'category'            => 'saddle',
						'input_schema'        => array(
							'type'       => 'object',
							'properties' => array(
								'provider'   => array( 'type' => 'string' ),
								'api_key'    => array( 'type' => 'string' ),
								'setup_code' => array(
									'type'      => 'string',
									'writeOnly' => true,
								),
								'account'    => array(
									'type'       => 'object',
									'properties' => array(
										'region'   => array( 'type' => 'string' ),
										'password' => array( 'type' => 'string' ),
										'nested'   => array(
											'type'       => 'object',
											'properties' => array(
												'pin' => array(
													'type' => 'string',
													'writeOnly' => true,
												),
											),
										),
									),
								),
								'servers'    => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => array(
											'host'       => array( 'type' => 'string' ),
											'auth_token' => array( 'type' => 'string' ),
										),
									),
								),
							),
						),
						'execute_callback'    => static function ( $input ) {
							Saddle_Secrets_Test::$received = $input;
							return array( 'connected' => (string) $input['provider'] );
						},
						'permission_callback' => '__return_true',
						'meta'                => array(
							'annotations' => array(
								'readonly'    => false,
								'destructive' => true,
							),
						),
					)
				);
				Saddle_Integrations::register_wrappers();
			}
		);
	}

	public function tear_down() {
		$this->within_abilities_init(
			static function () {
				foreach ( array( 'waggle/connect-provider', 'saddle/' . self::TOOL ) as $name ) {
					if ( wp_has_ability( $name ) ) {
						wp_unregister_ability( $name );
					}
				}
			}
		);
		remove_filter( 'wp_is_application_passwords_available', '__return_true' );
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		delete_option( Saddle_Connections::OPTION );
		delete_option( Saddle_Tool_Modes::ASK_OPTION );
		Saddle_Capabilities::set_rehearsal( false );
		Saddle_Capabilities::set_tier( 'read' );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/* -------- helpers -------- */

	/**
	 * The full call, as an agent sends it.
	 *
	 * @return array
	 */
	private function input() {
		return array(
			'provider'   => 'postshiba',
			'api_key'    => self::KEY,
			'setup_code' => self::SETUP,
			'account'    => array(
				'region'   => 'eu',
				'password' => self::PASSWORD,
				'nested'   => array( 'pin' => self::PIN ),
			),
			'servers'    => array(
				array(
					'host'       => 'smtp.example.test',
					'auth_token' => self::SERVER_TOKEN,
				),
			),
		);
	}

	private function secrets() {
		return array( self::KEY, self::SETUP, self::PASSWORD, self::PIN, self::SERVER_TOKEN );
	}

	private function call( array $input ) {
		return wp_get_ability( 'saddle/' . self::TOOL )->execute( $input );
	}

	/**
	 * How many rows in posts, post meta and options hold a value.
	 *
	 * @param string $value The value.
	 * @return int
	 */
	private function rows_holding( $value ) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $value ) . '%';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_value LIKE %s", $like ) )
			+ (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_title LIKE %s OR post_content LIKE %s OR post_excerpt LIKE %s", $like, $like, $like ) )
			+ (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE %s", $like ) );
		// phpcs:enable
	}

	private function assert_not_stored( $when ) {
		foreach ( $this->secrets() as $secret ) {
			$this->assertSame( 0, $this->rows_holding( $secret ), "A secret was stored {$when}." );
		}
	}

	private function assert_not_said( $answer, $where ) {
		$text = (string) wp_json_encode( $answer );
		foreach ( $this->secrets() as $secret ) {
			$this->assertStringNotContainsString( $secret, $text, "A secret was echoed in {$where}." );
		}
	}

	/**
	 * A connected agent: a SaddleWP key with a role.
	 *
	 * @param string $role Role.
	 * @return string The key's uuid.
	 */
	private function app( $role = 'write' ) {
		list( , $item ) = WP_Application_Passwords::create_new_application_password( $this->admin, array( 'name' => Saddle_REST_Admin::CLIENT_PREFIX . 'Claude Code' ) );
		Saddle_Access::set_role( 'key:' . $item['uuid'], $role );
		$GLOBALS['wp_rest_application_password_uuid'] = $item['uuid'];

		return $item['uuid'];
	}

	/* -------- which fields are secrets, and how they are shown -------- */

	public function test_secret_names() {
		foreach ( array( 'api_key', 'key', 'token', 'secret', 'password', 'stripe_key', 'access_token', 'client_secret', 'db_password', 'apiKey', 'API_KEY', 'api-key', 'refreshToken' ) as $name ) {
			$this->assertTrue( Saddle_Secrets::is_secret_name( $name ), $name . ' is a secret.' );
		}
		foreach ( array( 'title', 'team_id', 'provider', 'keys', 'monkey', 'tokens', 'meta_key', 'post_meta_key', 'metaKey', '_key', '', 0 ) as $name ) {
			$this->assertFalse( Saddle_Secrets::is_secret_name( $name ), '"' . $name . '" is not a secret.' );
		}
	}

	public function test_a_long_value_keeps_its_last_four_a_short_one_none() {
		$this->assertSame( '••••6b5c (hidden)', Saddle_Secrets::mask( self::KEY ) );
		$this->assertSame( '•••• (hidden)', Saddle_Secrets::mask( self::PASSWORD ) );
		$this->assertSame( '•••• (hidden)', Saddle_Secrets::mask( 123456 ) );
		$this->assertSame( '•••• (hidden)', Saddle_Secrets::mask( array( 'a' => self::KEY ) ) );
		foreach ( array( null, '', true, false, array() ) as $nothing ) {
			$this->assertSame( $nothing, Saddle_Secrets::mask( $nothing ), 'Nothing to hide is kept as it is.' );
		}
	}

	public function test_hide_reaches_every_depth_and_keeps_the_rest() {
		$schema = wp_get_ability( 'waggle/connect-provider' )->get_input_schema();
		$shown  = Saddle_Secrets::hide( $this->input(), $schema );

		$this->assertSame( 'postshiba', $shown['provider'] );
		$this->assertSame( '••••6b5c (hidden)', $shown['api_key'] );
		$this->assertSame( '••••f3e5 (hidden)', $shown['setup_code'], 'A writeOnly field is hidden whatever its name.' );
		$this->assertSame( 'eu', $shown['account']['region'] );
		$this->assertSame( '•••• (hidden)', $shown['account']['password'] );
		$this->assertSame( '•••• (hidden)', $shown['account']['nested']['pin'], 'A writeOnly field two objects deep.' );
		$this->assertSame( 'smtp.example.test', $shown['servers'][0]['host'] );
		$this->assertSame( '••••8c9d (hidden)', $shown['servers'][0]['auth_token'], 'A secret inside a list item.' );

		$this->assertSame(
			array( 'api_key', 'setup_code', 'account.password', 'account.nested.pin', 'servers.0.auth_token' ),
			Saddle_Secrets::hidden_fields( $this->input(), $schema )
		);

		// Without the schema, names still decide.
		$plain = Saddle_Secrets::hide( $this->input() );
		$this->assertSame( self::SETUP, $plain['setup_code'] );
		$this->assertSame( '••••6b5c (hidden)', $plain['api_key'] );
	}

	public function test_write_only_in_a_branch_or_an_object_schema_counts() {
		$schema = (object) array(
			'type'       => 'object',
			'properties' => (object) array(
				'code'  => array(
					'anyOf' => array(
						array(
							'type'      => 'string',
							'writeOnly' => true,
						),
						array( 'type' => 'null' ),
					),
				),
				'extra' => array(
					'type'                 => 'object',
					'additionalProperties' => array(
						'type'      => 'string',
						'writeOnly' => true,
					),
				),
			),
		);
		$shown  = Saddle_Secrets::hide(
			array(
				'code'  => self::SETUP,
				'extra' => array( 'anything' => self::PIN ),
			),
			$schema
		);

		$this->assertSame( '••••f3e5 (hidden)', $shown['code'] );
		$this->assertSame( '•••• (hidden)', $shown['extra']['anything'] );
	}

	public function test_bind_covers_the_full_call_in_any_key_order_and_is_keyed() {
		$input               = $this->input();
		$reversed            = array_reverse( $input, true );
		$reversed['account'] = array_reverse( $reversed['account'], true );

		$this->assertSame( Saddle_Secrets::bind( $input ), Saddle_Secrets::bind( $reversed ), 'Key order does not matter.' );

		$other            = $input;
		$other['api_key'] = 'pk_live_another_key_000000000000000000';
		$this->assertNotSame( Saddle_Secrets::bind( $input ), Saddle_Secrets::bind( $other ), 'A different secret binds differently.' );

		$this->assertNotSame(
			hash( 'sha256', (string) wp_json_encode( $input ) ),
			Saddle_Secrets::bind( $input ),
			'Not a plain hash of the call, which would let a short secret be guessed from the stored digest.'
		);
		$this->assertSame( '', Saddle_Secrets::bind( array() ) );
	}

	/* -------- the integration preview -------- */

	public function test_the_scan_finds_a_stored_secret() {
		// The scan the tests below rely on must see a value where it is kept.
		$post = self::factory()->post->create();
		add_post_meta( $post, 'planted', 'x' . self::KEY . 'x' );
		$this->assertSame( 1, $this->rows_holding( self::KEY ) );
	}

	public function test_the_preview_hides_secrets_and_shows_the_rest() {
		$preview = $this->call( $this->input() );

		$this->assertNotWPError( $preview );
		$this->assertTrue( $preview['requires_confirmation'] );
		$this->assertNull( self::$received, 'The preview runs nothing.' );

		$shown = $preview['preview']['input'];
		$this->assertSame( 'waggle/connect-provider', $preview['preview']['tool'] );
		$this->assertSame( 'postshiba', $shown['provider'] );
		$this->assertSame( 'eu', $shown['account']['region'] );
		$this->assertSame( 'smtp.example.test', $shown['servers'][0]['host'] );
		$this->assertSame( '••••6b5c (hidden)', $shown['api_key'] );
		$this->assertSame( '••••f3e5 (hidden)', $shown['setup_code'] );

		$this->assertSame( array( 'api_key', 'setup_code', 'account.password', 'account.nested.pin', 'servers.0.auth_token' ), $preview['hidden_fields'] );
		$this->assertStringContainsString( 'were not kept', $preview['instructions'] );
		$this->assert_not_said( $preview, 'the preview answer' );
		$this->assert_not_stored( 'by the preview' );
	}

	public function test_confirm_with_the_full_call_runs_with_the_real_key_and_stores_none() {
		$preview = $this->call( $this->input() );
		$done    = $this->call( array_merge( $this->input(), array( 'confirm_token' => $preview['confirm_token'] ) ) );

		$this->assertNotWPError( $done );
		$this->assertSame( array( 'connected' => 'postshiba' ), $done );
		$this->assertSame( self::KEY, self::$received['api_key'], 'The partner tool gets the real key.' );
		$this->assertSame( self::PIN, self::$received['account']['nested']['pin'] );
		$this->assertArrayNotHasKey( 'confirm_token', self::$received );

		$this->assert_not_stored( 'after the confirm (token post, log, journal)' );

		$changes = wp_get_ability( 'saddle/recall-changes' )->execute( array() );
		$this->assertNotWPError( $changes );
		$this->assertNotEmpty( $changes['changes'], 'The confirmed call is in the log.' );
		$this->assert_not_said( $changes, 'recall-changes' );
		$this->assert_not_said( Saddle_Log::query( 50, 1, '' ), 'the activity log' );
	}

	public function test_a_confirm_with_a_changed_secret_is_refused() {
		$preview = $this->call( $this->input() );

		$changed            = $this->input();
		$changed['api_key'] = 'pk_live_swapped_key_11111111111111111';
		$refused            = $this->call( array_merge( $changed, array( 'confirm_token' => $preview['confirm_token'] ) ) );

		$this->assertWPError( $refused );
		$this->assertSame( 'saddle_token_bind_mismatch', $refused->get_error_code() );
		$this->assertNull( self::$received, 'Nothing ran.' );
	}

	public function test_a_confirm_that_sends_the_hidden_placeholder_is_refused() {
		// An agent that copies the preview's input instead of its own call.
		$preview = $this->call( $this->input() );
		$refused = $this->call( array_merge( $preview['preview']['input'], array( 'confirm_token' => $preview['confirm_token'] ) ) );

		$this->assertWPError( $refused );
		$this->assertSame( 'saddle_token_bind_mismatch', $refused->get_error_code() );
		$this->assertNull( self::$received, 'The placeholder never reaches the partner tool.' );
	}

	public function test_a_call_with_no_secret_previews_as_before() {
		$preview = $this->call( array( 'provider' => 'postshiba' ) );

		$this->assertSame( array( 'provider' => 'postshiba' ), $preview['preview']['input'] );
		$this->assertArrayNotHasKey( 'hidden_fields', $preview );
		$this->assertStringNotContainsString( 'were not kept', $preview['instructions'] );

		$done = $this->call(
			array(
				'provider'      => 'postshiba',
				'confirm_token' => $preview['confirm_token'],
			)
		);
		$this->assertSame( array( 'connected' => 'postshiba' ), $done );
	}

	/* -------- Ask first and rehearsal echo a call too -------- */

	public function test_ask_first_keeps_the_request_without_its_secrets() {
		Saddle_Tool_Modes::set_mode( self::TOOL, Saddle_Tool_Modes::ASK );
		$uuid = $this->app( 'write' );

		$asked = $this->call( $this->input() );
		$this->assertTrue( $asked['needs_owner_approval'] );
		$this->assertSame( '••••6b5c (hidden)', $asked['preview']['api_key'] );
		$this->assertSame( 'postshiba', $asked['preview']['provider'] );
		$this->assertContains( 'account.nested.pin', $asked['hidden_fields'] );
		$this->assert_not_said( $asked, 'the Ask-first answer' );
		$this->assert_not_stored( 'by an Ask-first request' );

		// The owner reads it under Needs your OK, in the browser.
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		$pending = Saddle_Approval::pending();
		$this->assertCount( 1, $pending );
		$this->assertSame( '••••6b5c (hidden)', $pending[0]['preview']['api_key'] );
		$this->assertSame( 'eu', $pending[0]['preview']['account']['region'] );
		$this->assert_not_said( $pending, 'Needs your OK' );

		$request = new WP_REST_Request( 'POST', '/saddle/v1/approvals/' . $pending[0]['id'] );
		$request->set_param( 'decision', 'approve' );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$GLOBALS['wp_rest_application_password_uuid'] = $uuid;

		$done = $this->call( array_merge( $this->input(), array( 'confirm_token' => $asked['confirm_token'] ) ) );
		$this->assertSame( array( 'connected' => 'postshiba' ), $done );
		$this->assertSame( self::KEY, self::$received['api_key'], 'The approved call runs with the real key.' );
		$this->assert_not_stored( 'after the approved call' );
	}

	public function test_ask_first_refuses_a_changed_secret_after_approval() {
		Saddle_Tool_Modes::set_mode( self::TOOL, Saddle_Tool_Modes::ASK );
		$uuid  = $this->app( 'write' );
		$asked = $this->call( $this->input() );

		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		$pending = Saddle_Approval::pending();
		$request = new WP_REST_Request( 'POST', '/saddle/v1/approvals/' . $pending[0]['id'] );
		$request->set_param( 'decision', 'approve' );
		rest_do_request( $request );
		$GLOBALS['wp_rest_application_password_uuid'] = $uuid;

		$changed                        = $this->input();
		$changed['account']['password'] = 'Pw-other-one';
		$refused                        = $this->call( array_merge( $changed, array( 'confirm_token' => $asked['confirm_token'] ) ) );

		$this->assertWPError( $refused );
		$this->assertSame( 'saddle_token_bind_mismatch', $refused->get_error_code() );
		$this->assertNull( self::$received );
	}

	public function test_rehearsal_hides_secrets_in_what_it_would_do() {
		Saddle_Capabilities::set_rehearsal( true );

		$answer = $this->call( $this->input() );

		$this->assertTrue( $answer['rehearsal'] );
		$this->assertSame( 'postshiba', $answer['would']['provider'] );
		$this->assertSame( '••••6b5c (hidden)', $answer['would']['api_key'] );
		$this->assertSame( '••••f3e5 (hidden)', $answer['would']['setup_code'] );
		$this->assertSame( 'smtp.example.test', $answer['would']['servers'][0]['host'] );
		$this->assertNull( self::$received );
		$this->assert_not_said( $answer, 'the rehearsal answer' );
		$this->assert_not_stored( 'by a rehearsal' );
	}
}
