<?php
/**
 * How many changes wait for the owner's OK, for the count in the admin menu.
 *
 * @package Saddle
 */

defined( 'ABSPATH' ) || exit;

/**
 * The number of requests under Needs your OK, cached for the bubble on the
 * SaddleWP menu (#476).
 *
 * The count is exactly how many rows `Saddle_Approval::pending()` returns. It
 * is kept in a transient so an admin page load does not run that query each
 * time. The transient ends when the earliest waiting request expires, and
 * after MAX_LIFE at the latest. It is cleared whenever the list can change:
 * a request is made, decided, used or swept away by the hourly clean-up (a
 * field `pending()` reads is written or deleted, or the request is deleted),
 * an agent's role changes, or an agent is disconnected.
 *
 * A display number only. Nothing reads it to decide whether a request can be
 * approved or run: `Saddle_Approval` decides that, every time, from the
 * request itself.
 *
 * Its own class rather than part of `Saddle_Approval`, which is past its size
 * budget: one transient, its clean-up and one question, "how many wait?". It
 * watches the writes through hooks, so the gate's own code is unchanged.
 */
class Saddle_Approval_Count {

	/**
	 * The transient holding the count. Its `saddle_` prefix is what
	 * uninstall.php sweeps.
	 */
	const TRANSIENT = 'saddle_needs_ok_count';

	/**
	 * The longest the count is kept, in seconds, even when nothing waits. A
	 * change no hook saw (a direct database edit) shows within this time.
	 */
	const MAX_LIFE = 300;

	/**
	 * Wire the clean-up. Every callback only clears the transient.
	 */
	public static function register() {
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'meta_changed' ), 10, 3 );
		}
		add_action( 'deleted_post', array( __CLASS__, 'post_deleted' ), 10, 2 );

		// A key's role, and the browser's fallback tier for a request made
		// with no agent behind it.
		foreach ( array( Saddle_Access::KEY_ROLES_OPTION, Saddle_Capabilities::OPTION ) as $option ) {
			add_action( 'add_option_' . $option, array( __CLASS__, 'forget' ), 10, 0 );
			add_action( 'update_option_' . $option, array( __CLASS__, 'forget' ), 10, 0 );
			add_action( 'delete_option_' . $option, array( __CLASS__, 'forget' ), 10, 0 );
		}

		// A deleted key leaves its requests out of reach.
		add_action( 'wp_delete_application_password', array( __CLASS__, 'forget' ), 10, 0 );
	}

	/**
	 * How many requests wait for the owner now.
	 *
	 * @return int
	 */
	public static function get() {
		$cached = get_transient( self::TRANSIENT );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		$rows  = Saddle_Approval::pending();
		$count = count( $rows );
		set_transient( self::TRANSIENT, $count, self::life( $rows, time() ) );

		return $count;
	}

	/**
	 * Drop the cached count, so the next read counts again.
	 */
	public static function forget() {
		delete_transient( self::TRANSIENT );
	}

	/**
	 * How long a count stays true: until the earliest of the rows expires,
	 * and never longer than MAX_LIFE. Always at least one second, because a
	 * transient given 0 never expires.
	 *
	 * @param array[] $rows Rows from `Saddle_Approval::pending()`.
	 * @param int     $now  Unix seconds.
	 * @return int Seconds.
	 */
	public static function life( array $rows, $now ) {
		$life = self::MAX_LIFE;
		foreach ( $rows as $row ) {
			if ( isset( $row['expires_at'] ) ) {
				$life = min( $life, (int) $row['expires_at'] - (int) $now );
			}
		}

		return max( 1, $life );
	}

	/**
	 * Post meta was added, changed or deleted. Clears the count when it is a
	 * field `Saddle_Approval::pending()` reads on a request, or an OAuth
	 * grant's scope (that agent's role).
	 *
	 * @param int|int[] $meta_ids  Meta id(s), unused.
	 * @param int       $object_id Post id, 0 when deleted for every post.
	 * @param string    $meta_key  Meta key.
	 */
	public static function meta_changed( $meta_ids, $object_id, $meta_key ) {
		unset( $meta_ids );

		$object_id = (int) $object_id;
		if ( in_array( $meta_key, self::request_fields(), true ) ) {
			if ( 0 === $object_id || Saddle_Approval::CPT === get_post_type( $object_id ) ) {
				self::forget();
			}
			return;
		}

		if ( '_saddle_scope' === $meta_key && ( 0 === $object_id || self::is_grant( get_post( $object_id ) ) ) ) {
			self::forget();
		}
	}

	/**
	 * A post was deleted: a request (used, swept or removed) or an OAuth
	 * grant (an agent disconnected).
	 *
	 * @param int          $post_id Post id.
	 * @param WP_Post|null $post    The deleted post.
	 */
	public static function post_deleted( $post_id, $post = null ) {
		if ( ! $post instanceof WP_Post ) {
			$post = get_post( $post_id );
		}
		if ( $post instanceof WP_Post && ( Saddle_Approval::CPT === $post->post_type || self::is_grant( $post ) ) ) {
			self::forget();
		}
	}

	/**
	 * The fields of a request that decide whether `pending()` lists it.
	 *
	 * @return string[]
	 */
	private static function request_fields() {
		return array(
			'_saddle_expires',
			Saddle_Approval::META_SUMMARY,
			Saddle_Approval::META_DECISION,
			Saddle_Approval::META_TIER,
			Saddle_Approval::META_CONNECTION,
		);
	}

	/**
	 * Whether a post is an OAuth grant, the record an OAuth agent's role and
	 * connection live on.
	 *
	 * @param WP_Post|null $post A post.
	 * @return bool
	 */
	private static function is_grant( $post ) {
		return $post instanceof WP_Post
			&& class_exists( 'Saddle_OAuth_Store' )
			&& Saddle_OAuth_Store::CPT === $post->post_type
			&& 'grant' === $post->post_title;
	}
}
