<?php
/**
 * The count of changes waiting for the owner's OK (#476): WordPress's own
 * bubble on the SaddleWP menu and its Overview item, from a cached count that
 * equals what Needs your OK lists, cleared whenever that list can change and
 * never kept past the earliest request's expiry.
 *
 * @package Saddle
 */

class Saddle_Approval_Count_Test extends WP_UnitTestCase {

	private $admin;

	public static function set_up_before_class() {
		parent::set_up_before_class();
		rest_get_server();
	}

	public function set_up() {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
		add_filter( 'wp_is_application_passwords_available', '__return_true' );
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		$this->reset_menus();
	}

	public function tear_down() {
		remove_filter( 'wp_is_application_passwords_available', '__return_true' );
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
		delete_option( Saddle_Connections::OPTION );
		delete_option( Saddle_Access::KEY_ROLES_OPTION );
		$this->reset_menus();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function reset_menus() {
		foreach ( array( 'menu', 'submenu', 'admin_page_hooks', '_registered_pages', '_parent_pages' ) as $global ) {
			$GLOBALS[ $global ] = array();
		}
	}

	/**
	 * An agent's key, set to Edit content so its delete-post request is in
	 * reach.
	 *
	 * @param string $label Its name.
	 * @return string The key's uuid.
	 */
	private function key( $label = 'Claude' ) {
		list( , $item ) = WP_Application_Passwords::create_new_application_password( $this->admin, array( 'name' => Saddle_REST_Admin::CLIENT_PREFIX . $label ) );
		Saddle_Access::set_role( 'key:' . $item['uuid'], 'write' );

		return $item['uuid'];
	}

	private function as_key( $uuid ) {
		$GLOBALS['wp_rest_application_password_uuid'] = $uuid;
	}

	private function as_owner() {
		unset( $GLOBALS['wp_rest_application_password_uuid'] );
	}

	/**
	 * A delete-post preview for one target: a request that needs Edit
	 * content, so it can fall out of reach.
	 *
	 * @param string $target Post id.
	 * @param array  $input  The call's input (a confirm token).
	 * @return array Gate arguments.
	 */
	private function args( $target, array $input = array() ) {
		return array(
			'action'  => 'delete_post',
			'tool'    => 'delete-post',
			'target'  => (string) $target,
			'summary' => 'Move post #' . $target . ' to the trash',
			'input'   => $input,
			'execute' => static function () {
				return array( 'done' => true );
			},
		);
	}

	/**
	 * Ask as an agent; returns the confirm token.
	 *
	 * @param string $uuid   The agent's key.
	 * @param string $target Post id.
	 * @return string
	 */
	private function ask( $uuid, $target ) {
		$this->as_key( $uuid );
		$reply = Saddle_Approval::gate( $this->args( $target ) );
		$this->as_owner();

		return $reply['confirm_token'];
	}

	private function cached() {
		return get_transient( Saddle_Approval_Count::TRANSIENT );
	}

	/**
	 * Let time pass: move every stored moment back, as the clock moving on
	 * would. Straight to the database, so no hook sees it, as at a real
	 * expiry.
	 *
	 * @param int $seconds How far.
	 */
	private function travel( $seconds ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = meta_value - %d WHERE meta_key = '_saddle_expires'", $seconds ) );
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = option_value - %d WHERE option_name = %s", $seconds, '_transient_timeout_' . Saddle_Approval_Count::TRANSIENT ) );
		// phpcs:enable
		wp_cache_flush();
	}

	/* ------------------------------------------------------------ the count */

	public function test_the_count_is_what_needs_your_ok_lists_and_is_cached() {
		$uuid = $this->key();
		$this->assertSame( 0, Saddle_Approval_Count::get() );

		$this->ask( $uuid, '7' );
		$this->ask( $uuid, '8' );

		$this->assertFalse( $this->cached(), 'A new request cleared the count.' );
		$this->assertSame( 2, Saddle_Approval_Count::get() );
		$this->assertSame( count( Saddle_Approval::pending() ), Saddle_Approval_Count::get() );
		$this->assertSame( 2, (int) $this->cached(), 'Kept for the next page load.' );
	}

	public function test_it_clears_when_the_owner_decides() {
		$uuid = $this->key();
		$this->ask( $uuid, '7' );
		$this->ask( $uuid, '8' );
		$this->assertSame( 2, Saddle_Approval_Count::get() );
		$rows = Saddle_Approval::pending();

		Saddle_Approval::decide( $rows[0]['id'], 'approve' );
		$this->assertFalse( $this->cached() );
		$this->assertSame( 1, Saddle_Approval_Count::get(), 'An approved request no longer waits for the owner.' );

		Saddle_Approval::decide( $rows[1]['id'], 'reject' );
		$this->assertFalse( $this->cached() );
		$this->assertSame( 0, Saddle_Approval_Count::get() );
	}

	public function test_it_clears_when_the_agent_uses_its_token() {
		$uuid  = $this->key();
		$token = $this->ask( $uuid, '7' );
		$this->assertSame( 1, Saddle_Approval_Count::get() );

		$this->as_key( $uuid );
		$this->assertSame( array( 'done' => true ), Saddle_Approval::gate( $this->args( '7', array( 'confirm_token' => $token ) ) ) );
		$this->as_owner();

		$this->assertFalse( $this->cached() );
		$this->assertSame( 0, Saddle_Approval_Count::get() );
	}

	/**
	 * The count is never kept past the earliest waiting request's expiry,
	 * and at most MAX_LIFE when nothing is that close.
	 */
	public function test_it_ends_when_the_earliest_request_expires() {
		$uuid = $this->key();
		$this->ask( $uuid, '7' );
		$this->ask( $uuid, '8' );
		$rows = Saddle_Approval::pending();
		update_post_meta( $rows[1]['id'], '_saddle_expires', time() + 40 );

		$this->assertSame( 2, Saddle_Approval_Count::get() );
		$timeout = (int) get_option( '_transient_timeout_' . Saddle_Approval_Count::TRANSIENT );
		$this->assertEqualsWithDelta( time() + 40, $timeout, 1, 'Ends with the earliest request.' );

		// 41 seconds later, with no hook involved: the first has expired.
		$this->travel( 41 );
		$this->assertSame( 1, Saddle_Approval_Count::get() );
		$timeout = (int) get_option( '_transient_timeout_' . Saddle_Approval_Count::TRANSIENT );
		$this->assertEqualsWithDelta( time() + Saddle_Approval_Count::MAX_LIFE, $timeout, 1, 'The other is far off: the cap applies.' );
	}

	public function test_it_clears_when_the_hourly_clean_up_deletes_a_request() {
		$uuid = $this->key();
		$this->ask( $uuid, '7' );
		$id = Saddle_Approval::pending()[0]['id'];
		update_post_meta( $id, '_saddle_expires', time() - 5 );
		$this->assertSame( 0, Saddle_Approval_Count::get() );
		set_transient( Saddle_Approval_Count::TRANSIENT, 3, 300 ); // A stale value.

		Saddle_Approval::gc();

		$this->assertNull( get_post( $id ) );
		$this->assertFalse( $this->cached() );
	}

	/**
	 * A request whose agent lost the access it needs is left out of Needs
	 * your OK, and out of the count, as soon as the role changes.
	 */
	public function test_it_clears_when_an_agents_role_changes() {
		$uuid = $this->key();
		$conn = 'key:' . $uuid;
		Saddle_Access::set_role( $conn, 'write' );
		$this->ask( $uuid, '7' );
		$this->assertSame( 1, Saddle_Approval_Count::get() );

		Saddle_Access::set_role( $conn, 'read' );
		$this->assertFalse( $this->cached() );
		$this->assertSame( 0, Saddle_Approval_Count::get(), 'Out of reach: not counted.' );

		Saddle_Access::set_role( $conn, 'admin' );
		$this->assertSame( 1, Saddle_Approval_Count::get(), 'Back in reach.' );
	}

	public function test_it_clears_when_an_agent_is_disconnected() {
		$uuid = $this->key();
		$this->ask( $uuid, '7' );
		$this->assertSame( 1, Saddle_Approval_Count::get() );

		WP_Application_Passwords::delete_application_password( $this->admin, $uuid );

		$this->assertFalse( $this->cached() );
		$this->assertSame( 0, Saddle_Approval_Count::get(), 'A deleted key can no longer run it.' );
	}

	public function test_it_clears_when_an_oauth_grants_role_changes_or_it_is_revoked() {
		$grant = 'g' . wp_generate_password( 12, false );
		Saddle_OAuth_Store::save_grant(
			array(
				'grant_id'  => $grant,
				'client_id' => 'client-1',
				'user_id'   => $this->admin,
				'scope'     => Saddle_OAuth::tier_to_scope( 'write' ),
			)
		);
		Saddle_Approval_Count::get();
		$this->assertNotFalse( $this->cached() );

		Saddle_Access::set_role( 'oauth:' . $grant, 'read' );
		$this->assertFalse( $this->cached(), 'Its scope is its role.' );

		Saddle_Approval_Count::get();
		Saddle_OAuth_Store::revoke_grant( $grant );
		$this->assertFalse( $this->cached(), 'Revoked: disconnected.' );
	}

	public function test_other_posts_and_meta_leave_it_alone() {
		set_transient( Saddle_Approval_Count::TRANSIENT, 2, 300 );
		$post = self::factory()->post->create();
		update_post_meta( $post, '_saddle_summary', 'Not a request' );
		update_post_meta( $post, 'colour', 'green' );
		wp_delete_post( $post, true );

		$this->assertSame( 2, (int) $this->cached() );
	}

	public function test_its_life_is_the_earliest_expiry_capped_and_never_zero() {
		$this->assertSame( Saddle_Approval_Count::MAX_LIFE, Saddle_Approval_Count::life( array(), 1000 ) );
		$this->assertSame( 40, Saddle_Approval_Count::life( array( array( 'expires_at' => 1900 ), array( 'expires_at' => 1040 ) ), 1000 ) );
		$this->assertSame( Saddle_Approval_Count::MAX_LIFE, Saddle_Approval_Count::life( array( array( 'expires_at' => 1900 ) ), 1000 ) );
		$this->assertSame( 1, Saddle_Approval_Count::life( array( array( 'expires_at' => 1000 ) ), 1000 ) );
		$this->assertSame( 1, Saddle_Approval_Count::life( array( array( 'expires_at' => 900 ) ), 1000 ) );
	}

	/**
	 * The count is for the eye only. A wrong cached number changes nothing
	 * the owner or the agent can do.
	 */
	public function test_a_stale_count_decides_nothing() {
		$uuid  = $this->key();
		$token = $this->ask( $uuid, '7' );
		$id    = Saddle_Approval::pending()[0]['id'];

		set_transient( Saddle_Approval_Count::TRANSIENT, 0, 300 );
		$this->assertSame( array( 'id' => $id, 'decision' => 'approve' ), Saddle_Approval::decide( $id, 'approve' ) );

		set_transient( Saddle_Approval_Count::TRANSIENT, 9, 300 );
		$this->assertSame( 'saddle_approval_not_found', Saddle_Approval::decide( 999999, 'approve' )->get_error_code() );

		$this->as_key( $uuid );
		$this->assertSame( array( 'done' => true ), Saddle_Approval::gate( $this->args( '7', array( 'confirm_token' => $token ) ) ) );
	}

	/* ------------------------------------------------------------- the menu */

	private function saddle_menu_title() {
		foreach ( $GLOBALS['menu'] as $item ) {
			if ( 'saddle' === $item[2] ) {
				return $item[0];
			}
		}

		return null;
	}

	private function overview_title() {
		foreach ( $GLOBALS['submenu']['saddle'] as $item ) {
			if ( 'saddle' === $item[2] ) {
				return $item[0];
			}
		}

		return null;
	}

	public function test_the_menu_and_overview_carry_wordpress_bubble_while_requests_wait() {
		$uuid = $this->key();
		$this->ask( $uuid, '7' );
		$this->ask( $uuid, '8' );

		Saddle_Settings::register_menu();

		$bubble = ' <span class="awaiting-mod update-plugins count-2"><span class="saddle-waiting-count" aria-hidden="true">2</span><span class="screen-reader-text">2 changes are waiting for your OK.</span></span>';
		$this->assertSame( 'SaddleWP' . $bubble, $this->saddle_menu_title() );
		$this->assertSame( 'Overview' . $bubble, $this->overview_title() );
		foreach ( $GLOBALS['submenu']['saddle'] as $item ) {
			if ( 'saddle' !== $item[2] ) {
				$this->assertStringNotContainsString( 'awaiting-mod', $item[0], $item[2] );
			}
		}
	}

	public function test_nothing_is_printed_at_zero() {
		Saddle_Settings::register_menu();

		$this->assertSame( 'SaddleWP', $this->saddle_menu_title() );
		$this->assertSame( 'Overview', $this->overview_title() );
		$this->assertSame( '', Saddle_Settings::waiting_bubble( 0 ) );
	}

	/**
	 * WordPress names every SaddleWP page's hook and screen after the
	 * top-level menu's title (`$admin_page_hooks`). The bubble is added after
	 * the menu is registered, so those names are the same whether or not a
	 * request waits. Regression: with the bubble in add_menu_page()'s title,
	 * Agent setup's hook became "saddlewp-2-2-changes-are-…_page_saddle-connections".
	 */
	public function test_page_hook_names_do_not_change_while_requests_wait() {
		$names = function () {
			Saddle_Settings::register_menu();
			$names = array(
				'parent'      => $GLOBALS['admin_page_hooks']['saddle'],
				'connections' => get_plugin_page_hookname( 'saddle-connections', 'saddle' ),
				'settings'    => get_plugin_page_hookname( 'saddle-settings', 'saddle' ),
				'analytics'   => get_plugin_page_hookname( 'saddle-analytics', 'saddle' ),
			);
			$this->reset_menus();

			return $names;
		};

		$none = $names();
		$this->assertSame( 'saddlewp', $none['parent'] );
		$this->assertSame( 'saddlewp_page_saddle-connections', $none['connections'] );

		$uuid = $this->key();
		$this->ask( $uuid, '7' );
		$this->ask( $uuid, '8' );
		$this->assertSame( 2, Saddle_Approval_Count::get() );

		$this->assertSame( $none, $names() );
	}

	public function test_one_waiting_reads_in_the_singular() {
		$this->assertStringContainsString( '<span class="screen-reader-text">1 change is waiting for your OK.</span>', Saddle_Settings::waiting_bubble( 1 ) );
		$this->assertStringContainsString( 'count-1', Saddle_Settings::waiting_bubble( '1' ) );
		// Core's comment moderation rewrites every span.pending-count on the page.
		$this->assertStringNotContainsString( 'pending-count', Saddle_Settings::waiting_bubble( 3 ) );
	}

	/**
	 * Someone who cannot open SaddleWP's pages never sees its menu, so
	 * nothing is counted for them: no bubble and no query.
	 */
	public function test_no_count_for_someone_who_cannot_see_the_menu() {
		$uuid = $this->key();
		$this->ask( $uuid, '7' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		Saddle_Settings::register_menu();

		$this->assertStringNotContainsString( 'awaiting-mod', (string) $this->saddle_menu_title() );
		$this->assertFalse( $this->cached(), 'Not even counted.' );
	}

	/* ------------------------------------------------------- the REST reply */

	public function test_the_approvals_reply_carries_the_server_clock() {
		$uuid = $this->key();
		$this->ask( $uuid, '7' );

		$data = rest_do_request( new WP_REST_Request( 'GET', '/saddle/v1/approvals' ) )->get_data();

		$this->assertCount( 1, $data['approvals'] );
		$this->assertEqualsWithDelta( time(), $data['now'], 2 );
		$this->assertSame( $data['approvals'][0]['created_at'] + Saddle_Approval::TOKEN_TTL, $data['approvals'][0]['expires_at'] );
	}
}
