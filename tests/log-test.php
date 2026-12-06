<?php
/**
 * Activity-log tests — mutations are recorded, reads never are.
 *
 * @package Saddle
 */

class Saddle_Log_Test extends WP_UnitTestCase {

	private function total() {
		return Saddle_Log::query( 100, 1 )['total'];
	}

	public function test_record_creates_a_queryable_entry() {
		$before = $this->total();
		Saddle_Log::record(
			array(
				'action'  => 'delete-post',
				'target'  => '7',
				'summary' => 'Deleted post #7',
			)
		);

		$result = Saddle_Log::query( 100, 1 );
		$this->assertSame( $before + 1, $result['total'] );

		$entry = $result['entries'][0];
		$this->assertSame( 'delete-post', $entry['action'] );
		$this->assertSame( '7', $entry['target'] );
		$this->assertSame( 'Deleted post #7', $entry['summary'] );
		$this->assertSame( 'executed', $entry['type'], 'A plain record defaults to the executed type.' );
	}

	/**
	 * Every connection shares the owner's WordPress user, so the activity log
	 * said "via admin" for changes Claude Code made. The entry now names the
	 * agent, and keeps the name after the key is revoked.
	 */
	public function test_record_names_the_app_that_made_the_change() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		list( , $item ) = WP_Application_Passwords::create_new_application_password( $admin, array( 'name' => Saddle_REST_Admin::CLIENT_PREFIX . 'Claude Code' ) );
		$GLOBALS['wp_rest_application_password_uuid'] = $item['uuid'];

		Saddle_Log::record_action( 'update-post', 1, 'Updated post #1' );
		WP_Application_Passwords::delete_application_password( $admin, $item['uuid'] );
		unset( $GLOBALS['wp_rest_application_password_uuid'] );

		$entry = Saddle_Log::query( 1, 1 )['entries'][0];
		$this->assertSame( 'Claude Code', $entry['app'] );
	}

	public function test_a_change_from_the_owners_browser_names_no_app() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		Saddle_Log::record_action( 'set-role', 'key:x', 'Set Claude Code to "Edit content"' );

		$this->assertSame( '', Saddle_Log::query( 1, 1 )['entries'][0]['app'] );
	}

	public function test_record_can_mark_an_entry_as_denied() {
		Saddle_Log::record(
			array(
				'action'  => 'denied-create-post',
				'summary' => 'Blocked: create-post',
				'type'    => 'denied',
			)
		);

		$this->assertSame( 'denied', Saddle_Log::query( 1, 1 )['entries'][0]['type'] );
	}

	public function test_record_ignores_empty_entries() {
		$before = $this->total();
		Saddle_Log::record( array( 'action' => '', 'summary' => '' ) );
		$this->assertSame( $before, $this->total(), 'An empty record must be a no-op.' );
	}

	public function test_gc_trims_to_the_bounded_maximum() {
		add_filter( 'saddle_log_max_entries', array( $this, 'cap_at_five' ) );

		for ( $i = 0; $i < 9; $i++ ) {
			Saddle_Log::record( array( 'action' => 'create-post', 'summary' => "entry {$i}" ) );
		}
		Saddle_Log::gc();

		remove_filter( 'saddle_log_max_entries', array( $this, 'cap_at_five' ) );
		$this->assertLessThanOrEqual( 5, $this->total(), 'GC must bound the log to the configured maximum.' );
	}

	public function cap_at_five() {
		return 5;
	}

	/**
	 * Denials and executed mutations are capped as separate buckets, so a
	 * flood of denial noise can never evict real change history.
	 */
	public function test_gc_caps_denials_and_mutations_independently() {
		add_filter( 'saddle_log_max_entries', array( $this, 'cap_at_five' ) );
		add_filter( 'saddle_log_max_denials', array( $this, 'cap_at_three' ) );

		for ( $i = 0; $i < 9; $i++ ) {
			Saddle_Log::record( array( 'action' => "mutation-{$i}", 'summary' => "mutation {$i}" ) );
			Saddle_Log::record( array( 'action' => "denied-{$i}", 'summary' => "denial {$i}", 'type' => 'denied' ) );
		}
		Saddle_Log::gc();

		remove_filter( 'saddle_log_max_entries', array( $this, 'cap_at_five' ) );
		remove_filter( 'saddle_log_max_denials', array( $this, 'cap_at_three' ) );

		$this->assertSame( 5, Saddle_Log::query( 100, 1, 'executed' )['total'], 'Executed history must keep its own cap.' );
		$this->assertSame( 3, Saddle_Log::query( 100, 1, 'denied' )['total'], 'Denials must be trimmed to their own, smaller cap.' );
	}

	public function cap_at_three() {
		return 3;
	}

	/**
	 * Record an entry, then move its stored date back `$days` days.
	 *
	 * @param string $type 'executed' or 'denied'.
	 * @param int    $days How many days ago it happened.
	 * @param string $app  The app that made it, '' for the owner's own step.
	 * @return int The entry's id.
	 */
	private function record_days_ago( $type, $days, $app = '' ) {
		global $wpdb;

		Saddle_Log::record(
			array(
				'action'  => "{$type}-{$days}",
				'summary' => "{$type} {$days} days ago",
				'type'    => $type,
			)
		);
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s ORDER BY ID DESC LIMIT 1", Saddle_Log::CPT ) );
		$at = time() - $days * DAY_IN_SECONDS;
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_date'     => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $at ) ),
				'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $at ),
			),
			array( 'ID' => $id )
		);
		if ( '' !== $app ) {
			update_post_meta( $id, '_saddle_app', $app );
		}
		clean_post_cache( $id );

		return $id;
	}

	/**
	 * Found in the 1.5.0 release QA: Home's "Changes" counted the owner's
	 * own approvals, rejections and role changes. `by=app` keeps only what an
	 * app made, and an entry names its person by display name.
	 */
	public function test_by_app_leaves_out_the_owners_own_steps() {
		$before = Saddle_Log::query( 1, 1, 'executed', 0, 'app' )['total'];

		Saddle_Log::record(
			array(
				'action'  => 'owner-approved',
				'summary' => 'Owner approved something',
			)
		);
		Saddle_Log::record(
			array(
				'action'  => 'update-post',
				'summary' => 'An agent changed a post',
			)
		);
		$newest = get_posts(
			array(
				'post_type'   => Saddle_Log::CPT,
				'post_status' => Saddle_Records::statuses(),
				'numberposts' => 1,
				'orderby'     => 'ID',
				'order'       => 'DESC',
				'fields'      => 'ids',
			)
		);
		update_post_meta( $newest[0], '_saddle_app', 'Claude Code' );

		$this->assertSame( $before + 1, Saddle_Log::query( 1, 1, 'executed', 0, 'app' )['total'] );
		$this->assertSame( 'Claude Code', Saddle_Log::query( 1, 1, 'executed', 0, 'app' )['entries'][0]['app'] );

		$latest = Saddle_Log::query( 1, 1 )['entries'][0];
		$this->assertArrayHasKey( 'user_name', $latest );
	}

	/**
	 * Home's "This week" reads `total` with `since`, so the count is exact:
	 * an entry from before the window must not be counted, of either type.
	 */
	public function test_since_excludes_older_entries() {
		$since  = time() - WEEK_IN_SECONDS;
		$before = array(
			'executed' => Saddle_Log::query( 1, 1, 'executed', $since )['total'],
			'denied'   => Saddle_Log::query( 1, 1, 'denied', $since )['total'],
			'all'      => $this->total(),
		);

		$this->record_days_ago( 'executed', 10 );
		$this->record_days_ago( 'executed', 2 );
		$this->record_days_ago( 'denied', 30 );
		$this->record_days_ago( 'denied', 1 );
		$this->record_days_ago( 'denied', 0 );

		$this->assertSame( $before['executed'] + 1, Saddle_Log::query( 1, 1, 'executed', $since )['total'], 'Only the change from two days ago is in the week.' );
		$this->assertSame( $before['denied'] + 2, Saddle_Log::query( 1, 1, 'denied', $since )['total'], 'The blocked attempt from 30 days ago is outside the week.' );
		$this->assertSame( $before['all'] + 5, $this->total(), 'Without since, every entry still counts.' );

		$recent = Saddle_Log::query( 100, 1, '', $since )['entries'];
		$this->assertNotContains( 'executed 10 days ago', wp_list_pluck( $recent, 'summary' ) );
		$this->assertContains( 'executed 2 days ago', wp_list_pluck( $recent, 'summary' ) );
	}

	/** The admin's GET /audit-log takes `since` and passes it through. */
	public function test_rest_audit_log_takes_since() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$since = time() - WEEK_IN_SECONDS;

		$count = static function ( $args ) {
			$request = new WP_REST_Request( 'GET', '/saddle/v1/audit-log' );
			$request->set_query_params( $args );
			$response = rest_do_request( $request );
			return $response->get_data()['total'];
		};

		$all    = $count( array( 'type' => 'executed' ) );
		$recent = $count(
			array(
				'type'     => 'executed',
				'per_page' => 1,
				'since'    => $since,
			)
		);

		$this->record_days_ago( 'executed', 10 );
		$this->record_days_ago( 'executed', 3 );

		$this->assertSame( $all + 2, $count( array( 'type' => 'executed' ) ) );
		$this->assertSame(
			$recent + 1,
			$count(
				array(
					'type'     => 'executed',
					'per_page' => 1,
					'since'    => $since,
				)
			),
			'The entry from ten days ago must not count for the week.'
		);
	}

	/**
	 * Home's chart of the week (#369) asks for `times`: when each of the
	 * week's changes by an app happened. Older changes, the owner's own steps
	 * and blocked attempts stay out, and without `times` the answer is as
	 * before.
	 */
	public function test_rest_audit_log_times_are_the_weeks_changes_by_apps() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$args  = array(
			'type'     => 'executed',
			'by'       => 'app',
			'per_page' => 1,
			'since'    => time() - WEEK_IN_SECONDS,
		);
		$fetch = static function ( $args ) {
			$request = new WP_REST_Request( 'GET', '/saddle/v1/audit-log' );
			$request->set_query_params( $args );
			return rest_do_request( $request )->get_data();
		};

		$before = $fetch( $args + array( 'times' => true ) )['times'];

		$this->record_days_ago( 'executed', 2, 'Claude Code' );
		$this->record_days_ago( 'executed', 10, 'Claude Code' );
		$this->record_days_ago( 'executed', 0 );
		$this->record_days_ago( 'denied', 1, 'Claude Code' );

		$data = $fetch( $args + array( 'times' => true ) );
		$this->assertCount( count( $before ) + 1, $data['times'] );
		$this->assertSame( $data['total'], count( $data['times'] ), 'The chart and the number above it count the same entries.' );
		$new = array_values( array_diff( $data['times'], $before ) );
		$this->assertCount( 1, $new );
		$this->assertEqualsWithDelta( time() - 2 * DAY_IN_SECONDS, $new[0], 5 );
		$this->assertCount( 1, $data['entries'], 'per_page still bounds the entries.' );

		$this->assertArrayNotHasKey( 'times', $fetch( $args ) );
	}

	/**
	 * The newest entry query() returns for the person looking now.
	 *
	 * @return array
	 */
	private function newest() {
		return Saddle_Log::query( 1, 1 )['entries'][0];
	}

	/**
	 * Logs names the post an entry changed by its title now (#485), so a row
	 * reads "Claude edited Spring & hours", never "post #12".
	 */
	public function test_query_names_the_post_an_entry_changed() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$post = self::factory()->post->create( array( 'post_title' => 'Spring &amp; hours' ) );

		Saddle_Log::record_action( 'update-post', $post, "Updated post #{$post}" );

		$entry = $this->newest();
		$this->assertSame( 'Spring & hours', $entry['target_title'] );
		$this->assertFalse( $entry['target_gone'] );
		$this->assertSame( (string) $post, $entry['target'], 'The stored target stays as it was.' );
	}

	/**
	 * The title is only for someone who may read the post: a private post
	 * stays unnamed for a user without read_post on it.
	 */
	public function test_title_is_empty_for_a_post_the_viewer_may_not_read() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$post  = self::factory()->post->create(
			array(
				'post_title'  => 'Salary review',
				'post_status' => 'private',
				'post_author' => $admin,
			)
		);
		wp_set_current_user( $admin );
		Saddle_Log::record_action( 'update-post', $post, "Updated post #{$post}" );
		$this->assertSame( 'Salary review', $this->newest()['target_title'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertFalse( current_user_can( 'read_post', $post ) );
		$entry = $this->newest();
		$this->assertSame( '', $entry['target_title'] );
		$this->assertFalse( $entry['target_gone'], 'An unreadable post is not called deleted.' );
	}

	public function test_a_deleted_post_is_marked_gone() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$post = self::factory()->post->create( array( 'post_title' => 'Old notice' ) );
		Saddle_Log::record_action( 'delete_post', $post, "Permanently deleted post #{$post} \"Old notice\"." );
		wp_delete_post( $post, true );

		$entry = $this->newest();
		$this->assertSame( '', $entry['target_title'] );
		$this->assertTrue( $entry['target_gone'] );
	}

	/**
	 * A number is not always a post: a category, a plugin, another log entry,
	 * or a post of another type than the action names gets no title.
	 */
	public function test_targets_that_are_not_that_post_get_no_title() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$post = self::factory()->post->create( array( 'post_title' => 'Not this one' ) );
		Saddle_Log::record_action( 'create-post', $post, 'x' );
		$log_entry = $this->newest()['id'];

		$cases = array(
			array( 'create-category', $post ),
			array( 'update-plugin', 'akismet/akismet.php' ),
			array( 'update-page', $post ),
			array( 'undo-changes', $post ),
			array( 'add-block', $log_entry ),
		);
		foreach ( $cases as $case ) {
			Saddle_Log::record_action( $case[0], $case[1], 'x' );
			$entry = $this->newest();
			$this->assertSame( '', $entry['target_title'], $case[0] );
			$this->assertFalse( $entry['target_gone'], $case[0] );
		}

		Saddle_Log::record_action( 'set-blocks', $post, 'x' );
		$this->assertSame( 'Not this one', $this->newest()['target_title'], 'A block tool names any post.' );
	}

	/**
	 * Titles cost the same for a page that names six posts as for one that
	 * names three: the posts are loaded together, never one per row.
	 */
	public function test_titles_are_looked_up_once_per_page() {
		global $wpdb;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$posts = self::factory()->post->create_many( 6 );

		$cost = static function () use ( $wpdb ) {
			wp_cache_flush();
			$before  = $wpdb->num_queries;
			$entries = Saddle_Log::query( 6, 1 )['entries'];
			return array( $wpdb->num_queries - $before, $entries );
		};

		foreach ( $posts as $i => $post ) {
			Saddle_Log::record_action( $i < 3 ? 'update-post' : 'update-plugin', $post, 'x' );
		}
		list( $three ) = $cost();

		foreach ( $posts as $post ) {
			Saddle_Log::record_action( 'update-post', $post, 'x' );
		}
		list( $six, $entries ) = $cost();

		$this->assertCount( 6, array_filter( array_column( $entries, 'target_title' ) ) );
		$this->assertSame( $three, $six );
	}
}
