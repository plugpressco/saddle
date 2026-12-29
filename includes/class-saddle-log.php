<?php
/**
 * Activity log — a record of every mutation an agent executed.
 *
 * @package Saddle
 */

defined( 'ABSPATH' ) || exit;

/**
 * Records executed write/delete actions to a private `saddle_log` CPT (the same
 * schema-free pattern as the approval token store). Reads are never logged —
 * only actions that changed something. Surfaced in the admin Logs view.
 */
class Saddle_Log {

	/**
	 * Private CPT used to persist log entries.
	 */
	const CPT = 'saddle_log';

	/**
	 * Entry types that record an attempt, not a change: a refusal, or a write
	 * answered in rehearsal mode. They share the smaller retention cap and
	 * never appear as changes, to the owner or to the agent.
	 */
	const NOT_CHANGES = array( 'denied', 'rehearsed' );

	/**
	 * Register the log CPT. Hidden from every UI and export.
	 */
	public static function register_cpt() {
		register_post_type(
			self::CPT,
			array(
				'label'               => 'Saddle Activity',
				'public'              => false,
				'publicly_queryable'  => false,
				'show_ui'             => false,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'rewrite'             => false,
				'query_var'           => false,
				'can_export'          => false,
				'supports'            => array( 'title', 'author' ),
			)
		);
	}

	/**
	 * Record a log entry. Silently no-ops on failure — logging must never break
	 * the action it is recording.
	 *
	 * @param array $args {
	 *     Log entry fields.
	 *
	 *     @type string $action  Short action key, e.g. 'create-post', 'delete-post'.
	 *     @type string $summary Human-readable one-line description.
	 *     @type string $target  Target identifier (e.g. post id). Optional.
	 *     @type string $type    'executed' (a mutation that happened), 'rehearsed'
	 *                           (a write answered in rehearsal mode, nothing
	 *                           saved) or 'denied'
	 *                           (an attempt that was refused). Default 'executed'.
	 *     @type string $connection The connection to name (`key:…`, `oauth:…`).
	 *                           Optional. Default: this request's own.
	 *     @type bool   $target_is_post Given for an add-on's tool only: whether
	 *                           its target is a post (named post_id or page_id).
	 * }
	 */
	public static function record( array $args ) {
		$summary = isset( $args['summary'] ) ? (string) $args['summary'] : '';
		$action  = isset( $args['action'] ) ? (string) $args['action'] : '';
		$target  = isset( $args['target'] ) ? (string) $args['target'] : '';
		$type    = ( isset( $args['type'] ) && in_array( $args['type'], self::NOT_CHANGES, true ) ) ? $args['type'] : 'executed';

		if ( '' === $summary && '' === $action ) {
			return;
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => self::CPT,
				'post_status' => Saddle_Records::STATUS,
				'post_title'  => wp_slash( $summary ),
				'post_author' => get_current_user_id(),
			),
			true
		);

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return;
		}

		update_post_meta( $post_id, '_saddle_action', $action );
		update_post_meta( $post_id, '_saddle_target', wp_slash( $target ) );
		update_post_meta( $post_id, '_saddle_type', $type );
		if ( isset( $args['target_is_post'] ) ) {
			update_post_meta( $post_id, '_saddle_target_post', $args['target_is_post'] ? '1' : '0' );
		}

		// Which agent it was, by the name the owner knows it by, so the activity
		// log says "via Claude Code" rather than the WordPress user every
		// connection shares. Stored, not looked up later, so the entry keeps
		// the name after the key is revoked.
		// An upload link's file arrives outside the agent's own request, so that
		// caller names the connection the link was made for.
		if ( isset( $args['connection'] ) ) {
			$connection = (string) $args['connection'];
		} else {
			$connection = class_exists( 'Saddle_Access' ) ? Saddle_Access::current_connection() : '';
		}
		if ( '' !== $connection ) {
			update_post_meta( $post_id, '_saddle_connection', $connection );
			$app = Saddle_Connections::label( $connection, get_current_user_id() );
			if ( '' !== $app ) {
				update_post_meta( $post_id, '_saddle_app', $app );
			}
		}

		// What this change replaced, so saddle/undo-changes can put it back.
		// Only an executed change carries a journal; a denial changed nothing.
		$journal = 'executed' === $type && class_exists( 'Saddle_Journal' ) ? Saddle_Journal::take() : null;
		if ( $journal ) {
			$json = wp_json_encode( $journal );
			if ( $json ) {
				update_post_meta( $post_id, Saddle_Journal::META, wp_slash( $json ) );
			}
		}
	}

	/**
	 * Record a successful mutation from an ability, in the shape ability classes
	 * use. Thin convenience over record() so the four ability groups don't each
	 * repeat the same array-building wrapper. Reads never call this.
	 *
	 * @param string     $action  Short action key, e.g. 'create-post'.
	 * @param int|string $target  Target id.
	 * @param string     $summary Human-readable description.
	 */
	public static function record_action( $action, $target, $summary ) {
		self::record(
			array(
				'action'  => $action,
				'target'  => (string) $target,
				'summary' => $summary,
			)
		);
	}

	/**
	 * Recent log entries, newest first.
	 *
	 * @param int    $per_page Entries per page (1–100).
	 * @param int    $page     Page number.
	 * @param string $type     Optional filter: 'executed' | 'denied' | 'rehearsed' | '' (all).
	 * @param int    $since    Optional Unix timestamp (UTC): only entries at or
	 *                         after it. 0 means no limit. Home's "This week"
	 *                         reads `total` with it, so the count is exact.
	 * @param string $by       Optional: 'app' keeps only entries an app made,
	 *                         leaving out the owner's own steps (approvals,
	 *                         rejections, new roles).
	 * @return array{entries:array[],total:int,total_pages:int,page:int}
	 */
	public static function query( $per_page = 20, $page = 1, $type = '', $since = 0, $by = '' ) {
		$per_page = max( 1, min( 100, (int) $per_page ) );
		$page     = max( 1, (int) $page );

		$args = self::filter_args( $type, $since, $by );

		$args['posts_per_page'] = $per_page;
		$args['paged']          = $page;

		$q = new WP_Query( $args );

		$entries = array();
		foreach ( $q->posts as $post ) {
			$user      = $post->post_author ? get_userdata( $post->post_author ) : null;
			$type      = (string) get_post_meta( $post->ID, '_saddle_type', true );
			$entries[] = array(
				'id'        => (int) $post->ID,
				// Whether the owner's Undo can offer this entry (Activity feed).
				'undo'      => ! in_array( $type, self::NOT_CHANGES, true ) && class_exists( 'Saddle_Undo' ) ? Saddle_Undo::availability( $post->ID ) : '',
				'date'      => $post->post_date_gmt,
				'action'    => (string) get_post_meta( $post->ID, '_saddle_action', true ),
				'target'    => (string) get_post_meta( $post->ID, '_saddle_target', true ),
				'summary'   => $post->post_title,
				'user'      => $user ? $user->user_login : '',
				'user_name' => $user ? $user->display_name : '',
				'app'       => (string) get_post_meta( $post->ID, '_saddle_app', true ),
				// Entries predating the type field are executed mutations.
				'type'      => in_array( $type, self::NOT_CHANGES, true ) ? $type : 'executed',
			);
		}

		return array(
			'entries'     => self::with_target_titles( $entries ),
			'total'       => (int) $q->found_posts,
			'total_pages' => (int) $q->max_num_pages,
			'page'        => $page,
		);
	}

	/**
	 * Name the post each entry changed, so Logs says "Claude edited About",
	 * not "post #12": `target_title` is its title now ('' when the entry
	 * names no post or the person looking may not read it), `target_gone`
	 * whether it no longer exists. One query loads every post on the page.
	 *
	 * @param array[] $entries Entries assembled by query().
	 * @return array[] The entries with both fields.
	 */
	private static function with_target_titles( array $entries ) {
		$types = array();
		foreach ( $entries as $i => $entry ) {
			$type = self::target_type( $entry['action'] );
			if ( null !== $type && ctype_digit( $entry['target'] ) ) {
				$types[ $i ] = $type;
			}
		}
		$ids = array_unique( array_map( 'intval', array_intersect_key( array_column( $entries, 'target' ), $types ) ) );
		if ( $ids ) {
			_prime_post_caches( $ids, false, false );
			// read_post judges an attachment by its parent.
			update_post_parent_caches( array_filter( array_map( 'get_post', $ids ) ) );
		}

		foreach ( $entries as $i => $entry ) {
			$type = isset( $types[ $i ] ) ? $types[ $i ] : null;
			$post = null !== $type ? get_post( (int) $entry['target'] ) : null;
			// A typed action names that type; the others name content, never
			// one of Saddle's own records.
			$fits = $post && ( '' === $type ? 0 !== strpos( $post->post_type, 'saddle_' ) : $type === $post->post_type );

			$entries[ $i ]['target_title'] = $fits && current_user_can( 'read_post', $post->ID ) ? html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ) : '';
			$entries[ $i ]['target_gone']  = null !== $type && ! $post;
		}

		return $entries;
	}

	/**
	 * Which post type an action's target is: the type it names
	 * ("update-page", "delete_media"), '' for any post (block, Divi and SEO
	 * tools), or null when the target is not a post at all.
	 *
	 * @param string $action The entry's action.
	 * @return string|null
	 */
	private static function target_type( $action ) {
		if ( preg_match( '/^(?:create|update|delete|publish|upload)[-_](.+)$/', (string) $action, $m ) ) {
			$type = 'media' === $m[1] ? 'attachment' : $m[1];

			return post_type_exists( $type ) ? $type : null;
		}

		return preg_match( '/^(?:set-blocks|(?:add|edit|move|remove)-block|insert-block-pattern|divi-(?:set-page|(?:add|edit|move|remove)-module|add-interaction)|[a-z-]+-edit-post-(?:seo|schema)|rank-update-seo-meta)$/', (string) $action ) ? '' : null;
	}

	/**
	 * When each matching entry happened, newest first, for Home's chart of the
	 * week (#369). One query for the dates alone: no meta, no undo check, no
	 * author lookup, so a busy week costs what a quiet one does.
	 *
	 * @param string $type  As query().
	 * @param int    $since As query().
	 * @param string $by    As query().
	 * @return int[] Unix seconds (UTC), at most 1000 (the log's own cap).
	 */
	public static function times( $type = '', $since = 0, $by = '' ) {
		$args = self::filter_args( $type, $since, $by );

		$args['posts_per_page']         = 1000; // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Bounded private CPT, GC'd at 1000 changes.
		$args['no_found_rows']          = true;
		$args['update_post_meta_cache'] = false;
		$args['update_post_term_cache'] = false;

		$times = array();
		foreach ( ( new WP_Query( $args ) )->posts as $post ) {
			$time = strtotime( $post->post_date_gmt . ' UTC' );
			if ( false !== $time ) {
				$times[] = $time;
			}
		}

		return $times;
	}

	/**
	 * The WP_Query arguments query() and times() share: the log's posts, newest
	 * first, narrowed by type, start and who made them.
	 *
	 * @param string $type  'executed' | 'denied' | 'rehearsed' | '' (all).
	 * @param int    $since Unix timestamp (UTC), 0 for no limit.
	 * @param string $by    'agent' for entries an agent made, '' for all.
	 * @return array WP_Query arguments.
	 */
	private static function filter_args( $type, $since, $by ) {
		$since = max( 0, (int) $since );

		$args = array(
			'post_type'   => self::CPT,
			'post_status' => Saddle_Records::statuses(),
			'orderby'     => 'date',
			'order'       => 'DESC',
		);

		// The stored GMT date against a UTC "Y-m-d H:i:s" string, which
		// WP_Date_Query passes through unchanged (a bare timestamp would be
		// shifted into the site's timezone).
		if ( $since > 0 ) {
			$args['date_query'] = array(
				array(
					'column'    => 'post_date_gmt',
					'after'     => gmdate( 'Y-m-d H:i:s', $since ),
					'inclusive' => true,
				),
			);
		}

		// Optional type filter. Entries predating the type meta are executed
		// mutations, so "executed" must also match rows with no meta at all.
		if ( in_array( $type, self::NOT_CHANGES, true ) ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded private CPT (GC'd at 1000 rows).
				array(
					'key'   => '_saddle_type',
					'value' => $type,
				),
			);
		} elseif ( 'executed' === $type ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded private CPT (GC'd at 1000 rows).
				'relation' => 'OR',
				array(
					'key'     => '_saddle_type',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_saddle_type',
					'value'   => self::NOT_CHANGES,
					'compare' => 'NOT IN',
				),
			);
		}

		if ( 'app' === $by ) {
			$made_by_app        = array(
				'key'     => '_saddle_app',
				'value'   => '',
				'compare' => '!=',
			);
			$args['meta_query'] = isset( $args['meta_query'] ) // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded private CPT (GC'd at 1000 rows).
				? array(
					'relation' => 'AND',
					$args['meta_query'],
					$made_by_app,
				)
				: array( $made_by_app );
		}

		return $args;
	}

	/**
	 * Recent EXECUTED changes for agent context ("recent changes recall").
	 *
	 * Only executed mutations, never denials — blocked attempts are owner-facing
	 * noise, not orientation an agent needs. Recency-bounded so a dormant site
	 * serves nothing stale.
	 *
	 * Rows are filtered against the caller — see entry_is_visible(). Both
	 * consumers are read tier, so the filter belongs here rather than in either
	 * of them.
	 *
	 * @param int $limit Maximum entries (1–50).
	 * @param int $days  Recency window in days.
	 * @return array[] Entries: id, date, action, target, summary, undo. Newest first.
	 */
	public static function recent_executed( $limit = 15, $days = 30 ) {
		$limit = max( 1, min( 50, (int) $limit ) );

		$q = new WP_Query(
			array(
				'post_type'      => self::CPT,
				'post_status'    => Saddle_Records::statuses(),
				'posts_per_page' => $limit,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'date_query'     => array(
					array( 'after' => max( 1, (int) $days ) . ' days ago' ),
				),
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded private CPT (GC'd at 1000 rows).
					'relation' => 'OR',
					array(
						'key'     => '_saddle_type',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_saddle_type',
						'value'   => self::NOT_CHANGES,
						'compare' => 'NOT IN',
					),
				),
				'no_found_rows'  => true,
			)
		);

		$entries = array();
		$targets = array();
		foreach ( $q->posts as $post ) {
			$target    = (string) get_post_meta( $post->ID, '_saddle_target', true );
			$entries[] = array(
				'id'      => $post->ID,
				'date'    => $post->post_date_gmt,
				'action'  => (string) get_post_meta( $post->ID, '_saddle_action', true ),
				'target'  => $target,
				'summary' => $post->post_title,
				'undo'    => class_exists( 'Saddle_Undo' ) ? Saddle_Undo::availability( $post->ID ) : 'not-recorded',
			);
			if ( is_numeric( $target ) ) {
				$targets[ (int) $target ] = true;
			}
		}

		// Prime every post the log names in one query, so the per-row check
		// below is not a query in a loop. read_post resolves an attachment's
		// status through post_parent, so those get primed too.
		if ( $targets ) {
			$ids = array_keys( $targets );
			_prime_post_caches( $ids, false, false );
			$primed = array_filter( array_map( 'get_post', $ids ) );
			if ( $primed ) {
				update_post_parent_caches( $primed );
			}
		}

		return array_values( array_filter( $entries, array( __CLASS__, 'entry_is_visible' ) ) );
	}

	/**
	 * Whether one log row may be shown to the current user.
	 *
	 * `summary` carries the title of the thing that changed, so a row about a
	 * post discloses that post. Both consumers are read tier, and the read
	 * tier's capability is `read` — which every logged-in user holds, a
	 * Subscriber included. So each row is judged against its own object, the
	 * same way a listing is judged in Saddle_Abilities::collection().
	 *
	 * Two edges, both deliberate:
	 *
	 * - A row naming no post — a settings change, a plugin activation, a cache
	 *   flush — has no object to authorize against, and the action itself is
	 *   admin tier. It stays. Term ids are numeric and are judged as post ids;
	 *   the worst that costs is hiding a public taxonomy row from a
	 *   low-privilege connection, never disclosing anything.
	 * - A row whose post no longer exists is the record of a deletion, which is
	 *   the thing this log exists for. Dropping it would erase deletion history
	 *   from the owner's own record, so it survives for an account that could
	 *   have deleted content and is withheld from one that could not.
	 *
	 * @param array $entry One entry assembled by recent_executed().
	 * @return bool
	 */
	public static function entry_is_visible( array $entry ) {
		$target = isset( $entry['target'] ) ? $entry['target'] : '';
		if ( ! is_numeric( $target ) ) {
			return true;
		}

		$id = (int) $target;
		if ( ! get_post( $id ) ) {
			return current_user_can( 'delete_posts' );
		}

		return current_user_can( 'read_post', $id );
	}

	/**
	 * Trim the log to a bounded number of entries (keeps it from growing without
	 * limit). Wired to the same hourly cron as the approval-token GC.
	 *
	 * Denials and executed mutations are capped SEPARATELY: they share one
	 * CPT, and under a single cap a burst of denial noise (many tools × many
	 * reasons) could evict the security-relevant "what did the agent actually
	 * change" history.
	 */
	public static function gc() {
		/**
		 * Filter the maximum number of executed-mutation log entries to retain.
		 *
		 * @param int $max Maximum entries. Default 1000.
		 */
		self::trim( (int) apply_filters( 'saddle_log_max_entries', 1000 ), false );

		/**
		 * Filter the maximum number of denial log entries to retain.
		 *
		 * @param int $max Maximum denial entries. Default 300.
		 */
		self::trim( (int) apply_filters( 'saddle_log_max_denials', 300 ), true );
	}

	/**
	 * Delete one bucket's entries beyond its cap, oldest first.
	 *
	 * @param int  $max    Entries to retain; below 1 the bucket is left alone.
	 * @param bool $denied True to trim attempts (denied and rehearsed entries),
	 *                     false for executed ones.
	 */
	private static function trim( $max, $denied ) {
		if ( $max < 1 ) {
			return;
		}

		$q = new WP_Query(
			array(
				'post_type'      => self::CPT,
				'post_status'    => Saddle_Records::statuses(),
				'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Bounded GC batch trimming a private log CPT to its cap.
				'offset'         => $max,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => $denied // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded private CPT; the type filter is the point of the split caps.
					? array(
						array(
							'key'     => '_saddle_type',
							'value'   => self::NOT_CHANGES,
							'compare' => 'IN',
						),
					)
					: array(
						'relation' => 'OR',
						array(
							'key'     => '_saddle_type',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => '_saddle_type',
							'value'   => self::NOT_CHANGES,
							'compare' => 'NOT IN',
						),
					),
			)
		);

		foreach ( $q->posts as $post_id ) {
			wp_delete_post( (int) $post_id, true );
		}
	}
}
