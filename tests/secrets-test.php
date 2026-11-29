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
 * - fields that only look like keys (`key` of delete-field or forget) stay
 *   visible, so the owner never approves blind;
 * - no secret reaches the database: not the token post, not the activity
 *   log, not the change journal;
 * - the confirm call carries the full call again and runs with the real key;
 * - a confirm with a changed secret is refused, and so is one that sends the
 *   hidden value back, without spending the token;
 * - requests saved with a raw call before the update are deleted.
 *
 * @package Saddle
 */

class Saddle_Secrets_Test extends WP_UnitTestCase {

	/** An API key: long, so its last four show. */
	const KEY = 'pk_live_4f9a8b7c6d5e4f3a2b1c0d9e8f7a6b5c';

	/** A field the schema marks writeOnly; its name says nothing. Never a tail. */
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

	/**
	 * The post the stand-in writes to, so its change has a journal.
	 *
	 * @var int
	 */
	public static $post = 0;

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
		self::$post     = self::factory()->post->create( array( 'post_title' => 'Sending settings' ) );
		update_post_meta( self::$post, '_standin_provider', 'old-provider' );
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
							// Like Mailpuff: the key is used, never stored. What is
							// stored is the provider's name.
							update_post_meta( Saddle_Secrets_Test::$post, '_standin_provider', (string) $input['provider'] );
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
				// Mailpuff's delete-field shape: a `key` that names a field.
				wp_register_ability(
					'waggle/delete-field',
					array(
						'label'               => 'Delete field',
						'description'         => 'Deletes a custom field by its key.',
						'category'            => 'saddle',
						'input_schema'        => array(
							'type'       => 'object',
							'properties' => array( 'key' => array( 'type' => 'string' ) ),
						),
						'execute_callback'    => static function ( $input ) {
							return array( 'deleted' => (string) $input['key'] );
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
				foreach ( array( 'waggle/connect-provider', 'saddle/' . self::TOOL, 'waggle/delete-field', 'saddle/waggle-delete-field' ) as $name ) {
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

	private function call( array $input, $tool = self::TOOL ) {
		return wp_get_ability( 'saddle/' . $tool )->execute( $input );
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

	/**
	 * The owner approves the one waiting request, in the browser.
	 *
	 * @param string $uuid The agent's key, set again afterwards.
	 */
	private function owner_approves( $uuid ) {
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		$pending = Saddle_Approval::pending();
		$request = new WP_REST_Request( 'POST', '/saddle/v1/approvals/' . $pending[0]['id'] );
		$request->set_param( 'decision', 'approve' );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$GLOBALS['wp_rest_application_password_uuid'] = $uuid;
	}

	/**
	 * The stored target of the newest waiting token.
	 *
	 * @return string
	 */
	private function newest_target() {
		$ids = get_posts(
			array(
				'post_type'   => Saddle_Approval::CPT,
				'post_status' => Saddle_Records::statuses(),
				'numberposts' => 1,
				'orderby'     => 'ID',
				'order'       => 'DESC',
				'fields'      => 'ids',
			)
		);
		return (string) get_post_meta( (int) $ids[0], '_saddle_target', true );
	}

	/* -------- which fields are secrets, and how they are shown -------- */

	public function test_secret_names() {
		$secrets = array(
			'api_key',
			'apikey',
			'token',
			'secret',
			'password',
			'passwd',
			'passphrase',
			'pass',
			'pwd',
			'auth',
			'authorization',
			'bearer',
			'credentials',
			'cookie',
			'stripe_key',
			'access_token',
			'client_secret',
			'db_password',
			'smtp_pass',
			'db_pwd',
			'basic_auth',
			'aws_credentials',
			'api_keys',
			'access_tokens',
			'password_confirmation',
			'api_key_2',
			'apiKey2',
			'apiKey',
			'API_KEY',
			'api-key',
			'refreshToken',
			'APIToken',
			'SMTPPassword',
		);
		foreach ( $secrets as $name ) {
			$this->assertTrue( Saddle_Secrets::is_secret_name( $name ), $name . ' is a secret.' );
		}
		$visible = array( 'key', 'key_2', 'keys', 'tokens', 'title', 'team_id', 'provider', 'monkey', 'meta_key', 'meta_keys', 'post_meta_key', 'metaKey', '_key', 'author_id', 'oauth', 'auth_url', 'bypass', '', 0 );
		foreach ( $visible as $name ) {
			$this->assertFalse( Saddle_Secrets::is_secret_name( $name ), '"' . $name . '" is not a secret.' );
		}
	}

	public function test_only_key_and_token_names_keep_their_last_four() {
		$long  = 'abcdefghijklmnopqrstuvwxyz0123';
		$shown = Saddle_Secrets::hide(
			array(
				'api_key'       => $long,
				'access_tokens' => $long,
				'password'      => $long,
				'client_secret' => $long,
				'bearer'        => $long,
				'code'          => $long,
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'code' => array(
						'type'      => 'string',
						'writeOnly' => true,
					),
				),
			)
		);

		$this->assertSame( '••••0123 (hidden)', $shown['api_key'] );
		$this->assertSame( '••••0123 (hidden)', $shown['access_tokens'] );
		$this->assertSame( '•••• (hidden)', $shown['password'], 'A password never shows a tail.' );
		$this->assertSame( '•••• (hidden)', $shown['client_secret'] );
		$this->assertSame( '•••• (hidden)', $shown['bearer'] );
		$this->assertSame( '•••• (hidden)', $shown['code'], 'A writeOnly field never shows a tail.' );
	}

	public function test_the_tail_starts_at_sixteen_characters() {
		$this->assertSame( '•••• (hidden)', Saddle_Secrets::hide( array( 'api_key' => 'abcdefghijk1234' ) )['api_key'], '15 characters: no tail.' );
		$this->assertSame( '••••2345 (hidden)', Saddle_Secrets::hide( array( 'api_key' => 'abcdefghijk12345' ) )['api_key'], '16 characters: the last four.' );
	}

	public function test_nothing_to_hide_is_kept_and_other_values_are_masked() {
		$this->assertSame( '••••6b5c (hidden)', Saddle_Secrets::mask( self::KEY ) );
		$this->assertSame( '•••• (hidden)', Saddle_Secrets::mask( self::KEY, false ) );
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
		$this->assertSame( '•••• (hidden)', $shown['setup_code'], 'A writeOnly field is hidden whatever its name.' );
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

	public function test_write_only_in_every_kind_of_schema_counts() {
		$write_only = array(
			'type'      => 'string',
			'writeOnly' => true,
		);
		$schema     = (object) array(
			'type'       => 'object',
			'properties' => (object) array(
				'any_of'   => array( 'anyOf' => array( $write_only, array( 'type' => 'null' ) ) ),
				'all_of'   => array( 'allOf' => array( array( 'type' => 'string' ), array( 'writeOnly' => true ) ) ),
				'one_of'   => array( 'oneOf' => array( $write_only, array( 'type' => 'integer' ) ) ),
				'list'     => array(
					'type'  => 'array',
					'items' => $write_only,
				),
				'extra'    => array(
					'type'                 => 'object',
					'additionalProperties' => $write_only,
				),
				'in_any'   => array(
					'anyOf' => array(
						array(
							'type'                 => 'object',
							'additionalProperties' => $write_only,
						),
					),
				),
				'one_list' => array(
					'oneOf' => array(
						array(
							'type'  => 'array',
							'items' => $write_only,
						),
					),
				),
			),
		);
		$shown      = Saddle_Secrets::hide(
			array(
				'any_of'   => self::SETUP,
				'all_of'   => self::SETUP,
				'one_of'   => self::SETUP,
				'list'     => array( self::PIN, self::SETUP ),
				'extra'    => array( 'anything' => self::PIN ),
				'in_any'   => array( 'anything' => self::PIN ),
				'one_list' => array( self::PIN ),
			),
			$schema
		);

		$this->assertSame( '•••• (hidden)', $shown['any_of'] );
		$this->assertSame( '•••• (hidden)', $shown['all_of'] );
		$this->assertSame( '•••• (hidden)', $shown['one_of'] );
		$this->assertSame( array( '•••• (hidden)', '•••• (hidden)' ), $shown['list'], 'items: writeOnly hides each item.' );
		$this->assertSame( '•••• (hidden)', $shown['extra']['anything'] );
		$this->assertSame( '•••• (hidden)', $shown['in_any']['anything'], 'additionalProperties inside a branch.' );
		$this->assertSame( array( '•••• (hidden)' ), $shown['one_list'], 'items inside a branch.' );
	}

	public function test_write_only_false_keeps_a_secret_looking_name_visible() {
		$shown = Saddle_Secrets::hide(
			array(
				'api_key' => 'public-site-key-1234567890',
				'token'   => self::SERVER_TOKEN,
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'api_key' => array(
						'type'      => 'string',
						'writeOnly' => false,
					),
				),
			)
		);

		$this->assertSame( 'public-site-key-1234567890', $shown['api_key'] );
		$this->assertSame( '••••8c9d (hidden)', $shown['token'] );
	}

	public function test_bind_covers_the_full_call_in_any_key_order_and_is_keyed() {
		$input               = $this->input();
		$reversed            = array_reverse( $input, true );
		$reversed['account'] = array_reverse( $reversed['account'], true );

		$this->assertSame( Saddle_Secrets::bind( $input ), Saddle_Secrets::bind( $reversed ), 'Key order does not matter.' );

		$other            = $input;
		$other['api_key'] = 'pk_live_another_key_000000000000000000';
		$this->assertNotSame( Saddle_Secrets::bind( $input ), Saddle_Secrets::bind( $other ), 'A different secret binds differently.' );

		$this->assertNotSame( hash( 'sha256', (string) wp_json_encode( $input ) ), Saddle_Secrets::bind( $input ), 'Not a plain hash of the call.' );
		$this->assertSame(
			hash_hmac( 'sha256', 'saddle-bind|{"a":1,"b":"x"}', wp_salt( 'auth' ) ),
			Saddle_Secrets::bind(
				array(
					'b' => 'x',
					'a' => 1,
				)
			),
			'Keyed with the auth salt, over a prefixed, key-sorted call.'
		);
		$this->assertSame( '', Saddle_Secrets::bind( array() ) );
	}

	public function test_the_fallback_target_ignores_key_order_and_secret_values() {
		$input               = $this->input();
		$reversed            = array_reverse( $input, true );
		$reversed['account'] = array_reverse( $reversed['account'], true );
		$other               = $input;
		$other['api_key']    = 'pk_live_another_key_000000000000000000';
		$moved               = $input;
		$moved['provider']   = 'postmark';

		$this->assertSame( Saddle_Secrets::target( $input ), Saddle_Secrets::target( $reversed ) );
		$this->assertSame( Saddle_Secrets::target( $input ), Saddle_Secrets::target( $other ) );
		$this->assertNotSame( Saddle_Secrets::target( $input ), Saddle_Secrets::target( $moved ) );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{12}$/', Saddle_Secrets::target( $input ) );

		// Through the engine: the same call in another key order names the same item.
		$this->call( $input );
		$first = $this->newest_target();
		$this->call( $reversed );
		$this->assertSame( $first, $this->newest_target() );
	}

	/* -------- fields that only look like keys stay visible -------- */

	public function test_delete_field_shows_its_key_and_each_key_names_its_own_item() {
		$color   = $this->call( array( 'key' => 'favourite_color' ), 'waggle-delete-field' );
		$color_t = $this->newest_target();
		$company = $this->call( array( 'key' => 'company' ), 'waggle-delete-field' );

		$this->assertSame( array( 'key' => 'favourite_color' ), $color['preview']['input'], 'The owner sees which field goes.' );
		$this->assertArrayNotHasKey( 'hidden_fields', $color );
		$this->assertNotSame( $color_t, $this->newest_target(), 'Two fields, two targets.' );
		$this->assertNotSame( $color['summary'], $company['summary'] );
	}

	public function test_ask_first_on_forget_shows_the_memory_key() {
		Saddle_Tool_Modes::set_mode( 'forget', Saddle_Tool_Modes::ASK );
		$this->app( 'write' );

		$asked = $this->call( array( 'key' => 'brand-voice' ), 'forget' );

		$this->assertTrue( $asked['needs_owner_approval'] );
		$this->assertSame( array( 'key' => 'brand-voice' ), $asked['preview'] );
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		$this->assertSame( 'brand-voice', Saddle_Approval::pending()[0]['preview']['key'] );
	}

	public function test_ask_first_on_a_core_tool_hides_a_secret_setting() {
		$unsplash = 'unsplash_live_abcdefghijklmnopqrstuvwxyz0123';
		Saddle_Tool_Modes::set_mode( 'update-module-settings', Saddle_Tool_Modes::ASK );
		$this->app( 'admin' );

		$asked = $this->call(
			array(
				'module' => 'saddle',
				'values' => array( 'unsplash_key' => $unsplash ),
			),
			'update-module-settings'
		);

		$this->assertTrue( $asked['needs_owner_approval'] );
		$this->assertSame( 'saddle', $asked['preview']['module'] );
		$this->assertSame( '••••0123 (hidden)', $asked['preview']['values']['unsplash_key'] );
		$this->assertSame( array( 'values.unsplash_key' ), $asked['hidden_fields'] );
		$this->assertStringNotContainsString( $unsplash, (string) wp_json_encode( $asked ) );
		$this->assertSame( 0, $this->rows_holding( $unsplash ) );
	}

	/* -------- the integration preview and confirm -------- */

	public function test_the_scan_finds_a_stored_secret() {
		// The scan the tests below rely on must see a value where it is kept.
		add_post_meta( self::$post, 'planted', 'x' . self::KEY . 'x' );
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
		$this->assertSame( '•••• (hidden)', $shown['setup_code'] );

		$this->assertSame( array( 'api_key', 'setup_code', 'account.password', 'account.nested.pin', 'servers.0.auth_token' ), $preview['hidden_fields'] );
		$this->assertStringContainsString( 'were not kept', $preview['instructions'] );
		$this->assert_not_said( $preview, 'the preview answer' );
		$this->assert_not_stored( 'by the preview' );
	}

	public function test_confirm_runs_with_the_real_key_and_the_journal_holds_no_secret() {
		$preview = $this->call( $this->input() );
		$done    = $this->call( array_merge( $this->input(), array( 'confirm_token' => $preview['confirm_token'] ) ) );

		$this->assertNotWPError( $done );
		$this->assertSame( array( 'connected' => 'postshiba' ), $done );
		$this->assertSame( self::KEY, self::$received['api_key'], 'The partner tool gets the real key.' );
		$this->assertSame( self::PIN, self::$received['account']['nested']['pin'] );
		$this->assertArrayNotHasKey( 'confirm_token', self::$received );

		$changes = wp_get_ability( 'saddle/recall-changes' )->execute( array() );
		$this->assertNotWPError( $changes );
		$this->assertSame( 'available', $changes['changes'][0]['undo'], 'The change has a journal to undo it with.' );
		$journal = (string) get_post_meta( (int) $changes['changes'][0]['id'], Saddle_Journal::META, true );
		$this->assertStringContainsString( 'old-provider', $journal, 'The journal holds what the change replaced.' );

		$this->assert_not_stored( 'after the confirm (token post, log, journal)' );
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

	public function test_sending_the_hidden_value_back_is_refused_and_keeps_the_token() {
		// An agent that copies the preview's input instead of its own call.
		$preview           = $this->call( $this->input() );
		$copied            = $this->input();
		$copied['api_key'] = $preview['preview']['input']['api_key'];
		$refused           = $this->call( array_merge( $copied, array( 'confirm_token' => $preview['confirm_token'] ) ) );

		$this->assertWPError( $refused );
		$this->assertSame( 'saddle_hidden_value_sent', $refused->get_error_code() );
		$this->assertSame( 'Send the real value, not the hidden one from the preview.', $refused->get_error_message() );
		$this->assertSame( array( 'api_key' ), $refused->get_error_data()['fields'] );
		$this->assertNull( self::$received, 'The hidden value never reaches the partner tool.' );

		$done = $this->call( array_merge( $this->input(), array( 'confirm_token' => $preview['confirm_token'] ) ) );
		$this->assertSame( array( 'connected' => 'postshiba' ), $done, 'The token was not spent.' );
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

		$this->owner_approves( $uuid );

		$done = $this->call( array_merge( $this->input(), array( 'confirm_token' => $asked['confirm_token'] ) ) );
		$this->assertSame( array( 'connected' => 'postshiba' ), $done );
		$this->assertSame( self::KEY, self::$received['api_key'], 'The approved call runs with the real key.' );
		$this->assert_not_stored( 'after the approved call' );
	}

	public function test_ask_first_refuses_a_changed_secret_after_approval() {
		Saddle_Tool_Modes::set_mode( self::TOOL, Saddle_Tool_Modes::ASK );
		$uuid  = $this->app( 'write' );
		$asked = $this->call( $this->input() );
		$this->owner_approves( $uuid );

		$changed                        = $this->input();
		$changed['account']['password'] = 'Pw-other-one';
		$refused                        = $this->call( array_merge( $changed, array( 'confirm_token' => $asked['confirm_token'] ) ) );

		$this->assertWPError( $refused );
		$this->assertSame( 'saddle_token_bind_mismatch', $refused->get_error_code() );
		$this->assertNull( self::$received );
	}

	public function test_ask_first_refuses_a_hidden_value_before_its_gate() {
		Saddle_Tool_Modes::set_mode( self::TOOL, Saddle_Tool_Modes::ASK );
		$uuid  = $this->app( 'write' );
		$asked = $this->call( $this->input() );
		$this->owner_approves( $uuid );

		$copied                        = $this->input();
		$copied['account']['password'] = $asked['preview']['account']['password'];
		$refused                       = $this->call( array_merge( $copied, array( 'confirm_token' => $asked['confirm_token'] ) ) );

		$this->assertWPError( $refused );
		$this->assertSame( 'saddle_hidden_value_sent', $refused->get_error_code() );
		$this->assertSame( array( 'account.password' ), $refused->get_error_data()['fields'] );
		$this->assertNull( self::$received );

		$done = $this->call( array_merge( $this->input(), array( 'confirm_token' => $asked['confirm_token'] ) ) );
		$this->assertSame( array( 'connected' => 'postshiba' ), $done, 'The approved token still works with the real value.' );
	}

	public function test_rehearsal_hides_secrets_in_what_it_would_do() {
		Saddle_Capabilities::set_rehearsal( true );

		$answer = $this->call( $this->input() );

		$this->assertTrue( $answer['rehearsal'] );
		$this->assertSame( 'postshiba', $answer['would']['provider'] );
		$this->assertSame( '••••6b5c (hidden)', $answer['would']['api_key'] );
		$this->assertSame( '•••• (hidden)', $answer['would']['setup_code'] );
		$this->assertSame( 'smtp.example.test', $answer['would']['servers'][0]['host'] );
		$this->assertNull( self::$received );
		$this->assert_not_said( $answer, 'the rehearsal answer' );
		$this->assert_not_stored( 'by a rehearsal' );
	}

	/* -------- requests saved before the update -------- */

	public function test_the_update_deletes_requests_saved_with_a_raw_call() {
		$noop = static function () {
			return true;
		};
		// As the previous version saved them: the call as it came.
		$partner = Saddle_Approval::gate(
			array(
				'action'  => self::TOOL,
				'target'  => 'abc',
				'preview' => array(
					'tool'  => 'waggle/connect-provider',
					'input' => array( 'api_key' => self::KEY ),
				),
				'execute' => $noop,
			)
		);
		$asked   = Saddle_Approval::gate(
			array(
				'action'  => Saddle_Tool_Modes::ACTION_PREFIX . 'create-post',
				'tool'    => 'create-post',
				'preview' => array(
					'title'    => 'Members',
					'password' => self::PASSWORD,
				),
				'execute' => $noop,
			)
		);
		$native  = Saddle_Approval::gate(
			array(
				'action'  => 'delete_post',
				'target'  => (string) self::$post,
				'preview' => array(
					'id'    => self::$post,
					'title' => 'Sending settings',
				),
				'execute' => $noop,
			)
		);
		foreach ( array( $partner, $asked, $native ) as $preview ) {
			$this->assertTrue( $preview['requires_confirmation'] );
		}
		$this->assertSame( 1, $this->rows_holding( self::KEY ), 'The old shape kept the key.' );
		$this->assertSame( 1, $this->rows_holding( self::PASSWORD ) );

		update_option( Saddle_Records::VERSION_OPTION, 1 );
		Saddle_Records::maybe_migrate();

		$this->assertSame( 0, $this->rows_holding( self::KEY ) );
		$this->assertSame( 0, $this->rows_holding( self::PASSWORD ) );
		$this->assertSame( 'delete_post', Saddle_Approval::token_action( $native['confirm_token'] ), 'A request without a raw call stays.' );
		$this->assertSame( '', Saddle_Approval::token_action( $partner['confirm_token'] ) );
		$this->assertSame( '', Saddle_Approval::token_action( $asked['confirm_token'] ) );
		$this->assertSame( Saddle_Records::VERSION, (int) get_option( Saddle_Records::VERSION_OPTION ) );
	}
}
