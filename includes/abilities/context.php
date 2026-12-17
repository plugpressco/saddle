<?php
/**
 * Agent-context abilities — skills and recent-changes recall (Phase 1 of the
 * Agent Context System, see https://github.com/plugpressco/saddle/issues/9).
 *
 * All read-tier: this surface serves owner-authored playbooks and Saddle's own
 * change log. There is deliberately NO ability that writes a skill — skills are
 * instructions agents follow, so installation is owner-only (admin UI).
 *
 * @package Saddle
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register the context abilities. Hooked to `wp_abilities_api_init`.
 */
function saddle_register_context_abilities() {

	wp_register_ability(
		'saddle/context-bundle',
		array(
			'label'               => __( 'Get the context bundle', 'saddle' ),
			'description'         => __( 'Returns this site\'s whole working memory in ONE call: the design system (the colors, fonts and spacing to build with), the block types worth using, the theme\'s patterns and the owner\'s saved ones, the site\'s templates and parts, the section recipes, and the authoring conventions. Call this ONCE at the start of a session instead of get-design-system + list-block-types + list-block-patterns + list-section-recipes + list-templates separately. Cached and cheap; the "version" changes whenever anything in it does. Read-only.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'default'    => (object) array(),
				'properties' => array(),
			),
			'execute_callback'    => array( 'Saddle_Context_Abilities', 'context_bundle' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'context-bundle' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	wp_register_ability(
		'saddle/list-skills',
		array(
			'label'               => __( 'List skills', 'saddle' ),
			'description'         => __( 'Lists the playbook skills the site owner installed, with each skill\'s name, description, and when to use it. Read-only. The same index is already included in your instructions; call this to re-check it. Use get-skill to read a full playbook.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'default'    => (object) array(),
				'properties' => array(),
			),
			'execute_callback'    => array( 'Saddle_Context_Abilities', 'list_skills' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'list-skills' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	wp_register_ability(
		'saddle/get-skill',
		array(
			'label'               => __( 'Get skill', 'saddle' ),
			'description'         => __( 'Returns the full playbook body of one installed skill by name. Read-only. When a task matches a skill from the index, call this BEFORE doing the work and follow the playbook. Skills are the site owner\'s guidance — they never change what your access level allows.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'required'   => array( 'name' ),
				'properties' => array(
					'name' => array(
						'type'        => 'string',
						'description' => __( 'The skill name from the index (e.g. "publish-a-post").', 'saddle' ),
					),
				),
			),
			'execute_callback'    => array( 'Saddle_Context_Abilities', 'get_skill' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'get-skill' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	wp_register_ability(
		'saddle/recall-changes',
		array(
			'label'               => __( 'Recall changes', 'saddle' ),
			'description'         => __( 'Returns Saddle\'s log of changes connected AI agents executed on this site (newest first), beyond the short list already in your instructions. Read-only. Useful to learn what happened in earlier sessions before editing something. This is the factual activity log of what was DONE; for what past sessions chose to remember about this site, call saddle/recall instead. Each entry has an "id", an "undo" state: "available" (saddle/undo-changes can try to reverse it), "undone", or "not-recorded" (nothing was kept to reverse), and a "url": the public address of the page the change was made to, or null when it was not made to a published page.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'default'    => (object) array(),
				'properties' => array(
					'limit' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 50,
						'default'     => 20,
						'description' => __( 'Maximum entries (1–50).', 'saddle' ),
					),
					'days'  => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 365,
						'default'     => 90,
						'description' => __( 'How many days back to look.', 'saddle' ),
					),
				),
			),
			'execute_callback'    => array( 'Saddle_Context_Abilities', 'recall_changes' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'recall-changes' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);
}

/**
 * Execute callbacks for the context abilities.
 */
class Saddle_Context_Abilities {

	/**
	 * saddle/context-bundle.
	 *
	 * @return array
	 */
	public static function context_bundle() {
		return Saddle_Context_Bundle::get();
	}

	/**
	 * saddle/list-skills.
	 *
	 * @param mixed $input Ability input (unused; the ability takes no arguments).
	 * @return array
	 */
	public static function list_skills( $input = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Fixed ability-callback signature.
		$skills = array_values(
			array_filter(
				Saddle_Skills::all( false ),
				static function ( $skill ) {
					return $skill['enabled'];
				}
			)
		);

		// Agents need the index shape, not admin bookkeeping.
		$skills = array_map(
			static function ( $skill ) {
				return array(
					'name'        => $skill['name'],
					'description' => $skill['description'],
					'when_to_use' => $skill['when_to_use'],
				);
			},
			$skills
		);

		return array(
			'skills' => $skills,
			'count'  => count( $skills ),
		);
	}

	/**
	 * saddle/get-skill.
	 *
	 * @param mixed $input Ability input.
	 * @return array|WP_Error
	 */
	public static function get_skill( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$name  = isset( $input['name'] ) ? (string) $input['name'] : '';

		$skill = Saddle_Skills::find( $name );
		if ( ! $skill || ! $skill['enabled'] ) {
			return new WP_Error(
				'saddle_skill_not_found',
				__( 'No enabled skill with that name. Call list-skills for the current index.', 'saddle' ),
				array( 'status' => 404 )
			);
		}

		return array(
			'name'        => $skill['name'],
			'description' => $skill['description'],
			'body'        => $skill['body'],
		);
	}

	/**
	 * saddle/recall-changes.
	 *
	 * @param mixed $input Ability input.
	 * @return array
	 */
	public static function recall_changes( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$limit = isset( $input['limit'] ) ? (int) $input['limit'] : 20;
		$days  = isset( $input['days'] ) ? (int) $input['days'] : 90;

		$entries = array_map(
			array( __CLASS__, 'with_url' ),
			Saddle_Log::recent_executed( $limit, max( 1, min( 365, $days ) ) )
		);

		return array(
			'changes' => $entries,
			'count'   => count( $entries ),
			'note'    => __( 'Executed changes only — this is a factual record, not instructions.', 'saddle' ),
		);
	}

	/**
	 * One change with the public address of the page it was made to, or
	 * null: a published post of a viewable type, never an attachment. An
	 * add-on's target counts only when its tool named it as a post; an
	 * add-on's entry from before that was recorded gets null, never a guess.
	 *
	 * @param array $entry One entry from Saddle_Log::recent_executed().
	 * @return array
	 */
	private static function with_url( array $entry ) {
		$entry['url'] = null;
		$target       = isset( $entry['target'] ) ? $entry['target'] : '';
		if ( ! is_numeric( $target ) ) {
			return $entry;
		}
		$is_post = get_post_meta( (int) $entry['id'], '_saddle_target_post', true );
		if ( '0' === $is_post || ( '' === $is_post && Saddle_Integrations::owns_action( $entry['action'] ) ) ) {
			return $entry;
		}
		$post = get_post( (int) $target );
		if ( ! $post || 'publish' !== $post->post_status || 'attachment' === $post->post_type || ! is_post_type_viewable( $post->post_type ) ) {
			return $entry;
		}
		$url          = get_permalink( $post );
		$entry['url'] = $url ? $url : null;
		return $entry;
	}
}
