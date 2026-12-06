<?php
/**
 * The consent screen has to be reachable.
 *
 * This exists because of a real failure: the screen was first registered under
 * Saddle's own menu and then hidden with `remove_submenu_page()`, which looks
 * correct and is not. WordPress derives an admin page's registration key from
 * its parent, and removing the submenu entry destroys the only thing
 * `get_admin_page_parent()` uses to rediscover that parent — so the page ends up
 * registered under `saddle_page_saddle-authorize` and looked up under
 * `admin_page_saddle-authorize`, and an administrator arriving mid-OAuth-flow is
 * told "Sorry, you are not allowed to access this page."
 *
 * The whole OAuth flow is worthless if the one screen with a human in it 403s,
 * and nothing else in the suite would have caught it.
 *
 * @package Saddle
 */

class Saddle_OAuth_Consent_Test extends WP_UnitTestCase {

	private $admin;

	public function set_up() {
		parent::set_up();

		// plugin.php only. Including menu.php would execute WordPress's own
		// menu-assembly at require time, which needs a full admin bootstrap;
		// every function under test lives here.
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );

		add_filter( 'saddle_oauth_enabled', '__return_true' );

		$GLOBALS['menu']              = array();
		$GLOBALS['submenu']           = array();
		$GLOBALS['_registered_pages'] = array();
		$GLOBALS['admin_page_hooks']  = array();

		Saddle_Settings::register_menu();
		Saddle_OAuth_Consent::register_page();
	}

	public function tear_down() {
		unset(
			$GLOBALS['menu'],
			$GLOBALS['submenu'],
			$GLOBALS['_registered_pages'],
			$GLOBALS['admin_page_hooks'],
			$GLOBALS['plugin_page'],
			$GLOBALS['parent_file']
		);

		parent::tear_down();
	}

	/**
	 * Ask WordPress the same question `admin.php` asks before rendering.
	 *
	 * @return bool
	 */
	private function admin_can_reach_consent_screen() {
		$GLOBALS['plugin_page'] = Saddle_OAuth::AUTHORIZE_PAGE;
		$GLOBALS['pagenow']     = 'admin.php';
		$GLOBALS['parent_file'] = '';

		return user_can_access_admin_page();
	}

	public function test_an_administrator_can_open_the_consent_screen() {
		$this->assertTrue(
			$this->admin_can_reach_consent_screen(),
			'An administrator arriving from an OAuth redirect must be able to see the consent screen.'
		);
	}

	public function test_the_page_is_registered_under_the_name_it_is_looked_up_by() {
		// The exact mismatch that produced the original bug: registration key
		// and lookup key have to agree, and they only do when the parent stays
		// discoverable in $submenu.
		$hookname = get_plugin_page_hookname( Saddle_OAuth::AUTHORIZE_PAGE, get_admin_page_parent() );

		$this->assertArrayHasKey(
			$hookname,
			$GLOBALS['_registered_pages'],
			'The consent screen must be registered under the same hookname WordPress derives when resolving it.'
		);
	}

	public function test_the_consent_screen_is_not_in_saddles_visible_menu() {
		$slugs = array();
		foreach ( (array) ( isset( $GLOBALS['submenu'][ Saddle_Settings::PAGE_SLUG ] ) ? $GLOBALS['submenu'][ Saddle_Settings::PAGE_SLUG ] : array() ) as $item ) {
			$slugs[] = $item[2];
		}

		// Reachable by URL, absent from the sidebar — a screen that only makes
		// sense mid-flow shouldn't sit in the menu permanently.
		$this->assertNotContains( Saddle_OAuth::AUTHORIZE_PAGE, $slugs );
	}

	/**
	 * The screen as a browser opens it, for one stored request.
	 *
	 * @param string $request_id Request id.
	 * @param array  $record     What differs from a plain Claude request.
	 * @return string
	 */
	private function render_request( $request_id, array $record = array() ) {
		Saddle_OAuth_Store::save_request(
			$request_id,
			array_merge(
				array(
					'client_id'      => 'client-words-test',
					'client_name'    => 'Claude',
					'client_source'  => 'dcr',
					'logo_uri'       => '',
					'redirect_uri'   => 'https://claude.ai/api/mcp/auth_callback',
					'state'          => 'abc',
					'scope'          => 'saddle:read',
					'code_challenge' => str_repeat( 'a', 43 ),
					'resource'       => Saddle_OAuth::resource_id(),
				),
				$record
			)
		);

		// The nonce field's referer reads the request's own address.
		$uri                    = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : null;
		$_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?page=' . Saddle_OAuth::AUTHORIZE_PAGE . '&saddle_req=' . $request_id;
		$_GET['saddle_req']     = $request_id;
		ob_start();
		Saddle_OAuth_Consent::render();
		$html = ob_get_clean();
		unset( $_GET['saddle_req'] );
		if ( null === $uri ) {
			unset( $_SERVER['REQUEST_URI'] );
		} else {
			$_SERVER['REQUEST_URI'] = $uri;
		}

		return $html;
	}

	public function test_the_consent_screen_describes_each_level_as_agent_setup_does() {
		$html = $this->render_request( 'consent-words-test' );

		// A plain form: it works with JavaScript off.
		$this->assertStringContainsString( 'action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"', $html );
		$this->assertStringContainsString( 'name="_wpnonce"', $html );
		$this->assertMatchesRegularExpression( '/value="read" checked=\'checked\'/', $html, 'Read only stays the answer a new agent starts with.' );

		// Each level's name and hint are Saddle_Access's, the words Agent
		// setup's access list shows; the old summaries are gone.
		$labels = Saddle_Access::labels();
		foreach ( Saddle_Access::hints() as $role => $hint ) {
			$this->assertStringContainsString(
				sprintf( 'value="%s"', $role ),
				$html
			);
			$this->assertMatchesRegularExpression(
				'#<strong>' . preg_quote( esc_html( $labels[ $role ] ), '#' ) . '</strong><br><span[^>]*>' . preg_quote( esc_html( $hint ), '#' ) . '</span>#',
				$html
			);
		}
		$this->assertStringNotContainsString( 'Reads posts, pages, media, and site information', $html );
	}

	public function test_the_consent_screen_says_only_true_things() {
		$html = $this->render_request( 'consent-true-words' );

		$this->assertStringContainsString( 'Connect Claude to ' . esc_html( get_bloginfo( 'name' ) ) . '?', $html );
		$this->assertStringContainsString( 'could not verify who it is', $html, 'A self-registered agent is still named as unverified.' );
		$this->assertStringContainsString(
			'It acts as ' . esc_html( wp_get_current_user()->display_name ) . ' and can never do more than that account.',
			$html
		);

		// Run without asking skips the preview, so "every time" was untrue.
		$this->assertStringContainsString( 'Deletes and overwrites ask first, unless you turn on Run without asking for this agent.', $html );
		$this->assertStringNotContainsString( 'every time', $html );

		$this->assertStringContainsString( 'You can change it later on SaddleWP → Agent setup.', $html );
		$this->assertStringContainsString( 'you will be sent back to https://claude.ai/api/mcp/auth_callback', $html );

		// Another agent is not the account.
		$this->assertStringNotContainsString( 'through your Saddle account', $html );
	}

	public function test_a_request_from_the_saddle_account_says_every_agent_behind_it_gets_the_access() {
		$html = $this->render_request(
			'consent-account',
			array(
				'client_id'     => 'https://cloud.saddle.to/oauth/client-metadata.json',
				'client_name'   => 'SaddleWP account',
				'client_source' => 'cimd',
				'redirect_uri'  => 'https://cloud.saddle.to/api/sites/callback',
			)
		);

		$this->assertStringContainsString( 'Every agent you connect through your Saddle account gets this access.', $html );
		$this->assertStringContainsString( 'SaddleWP confirmed that address vouches for it', $html );
	}

	public function test_the_consent_screen_prints_no_styles_of_its_own() {
		foreach ( array( 'consent-styles', 'consent-gone' ) as $request_id ) {
			$html = 'consent-gone' === $request_id
				? $this->render_expired( $request_id )
				: $this->render_request( $request_id );

			// WordPress.org asks for enqueued styles: no printed tag, no inline attribute.
			$this->assertStringNotContainsString( '<style', $html );
			$this->assertStringNotContainsString( '<link', $html );
			$this->assertStringNotContainsString( ' style=', $html );
			$this->assertStringContainsString( 'class="saddle-consent"', $html );
		}
	}

	public function test_the_stylesheet_loads_on_the_consent_screen_only() {
		$hook = get_plugin_page_hookname( Saddle_OAuth::AUTHORIZE_PAGE, 'options.php' );

		Saddle_OAuth_Consent::enqueue_assets( 'toplevel_page_saddle' );
		$this->assertFalse( wp_style_is( 'saddle-consent', 'enqueued' ), 'Another screen must not load it.' );

		Saddle_OAuth_Consent::enqueue_assets( $hook );
		$this->assertTrue( wp_style_is( 'saddle-consent', 'enqueued' ) );
		$this->assertFileExists( SADDLE_DIR . 'assets/css/consent.css' );

		wp_dequeue_style( 'saddle-consent' );
		wp_deregister_style( 'saddle-consent' );
	}

	/**
	 * The screen for a request that is not there.
	 *
	 * @param string $request_id Request id.
	 * @return string
	 */
	private function render_expired( $request_id ) {
		$_GET['saddle_req'] = $request_id;
		ob_start();
		Saddle_OAuth_Consent::render();
		$html = ob_get_clean();
		unset( $_GET['saddle_req'] );

		$this->assertStringContainsString( 'This authorization request has expired', $html );

		return $html;
	}

	public function test_the_consent_screen_requires_the_authorize_capability() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertFalse(
			$this->admin_can_reach_consent_screen(),
			'Someone without the authorize capability must not be able to approve an agent.'
		);
	}
}
