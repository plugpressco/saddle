<?php
/**
 * Native block design abilities (Gutenberg structured editing).
 *
 * Eleven abilities giving agents structured, validated access to native
 * editor content — the free half of Saddle's design story (Saddle Pro adds
 * page-builder-native depth on the same engine). Same conventions as
 * core-content.php: dash-named `saddle/` ids, explicit tier + destructive
 * meta, Saddle_Capabilities permission callbacks, destructive ops through
 * Saddle_Approval::gate(), executed mutations logged via Saddle_Log.
 *
 * The write abilities work on NATIVE content only: posts built with a page
 * builder are refused (the builder-content guard's reasoning — a structural
 * write from the wrong toolset destroys the layout). Builder pages are
 * edited with builder tools (saddle/divi-* with Saddle Pro) or left alone.
 *
 * @package Saddle
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register the block design abilities. Hooked to `wp_abilities_api_init`.
 */
function saddle_register_block_abilities() {
	/*
	 * ---------------------------------------------------------------------
	 * Design vocabulary (read)
	 * ---------------------------------------------------------------------
	 */

	wp_register_ability(
		'saddle/list-block-types',
		array(
			'label'               => __( 'List block types', 'saddle' ),
			'description'         => __( 'Returns the catalog of editor block types registered on this site, each with its title, category, one-line purpose, and how it is authored: "content" (Saddle composes valid markup from your content/attrs), "attrs-only" (dynamic block, attributes only), or "raw-html" (you must supply exact markup — prefer the other kinds). Read-only. Supports search and category filters. Build pages from real blocks — never approximate a layout by dumping everything into one core/html block.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'default'    => (object) array(),
				'properties' => array(
					'search'   => array(
						'type'        => 'string',
						'description' => __( 'Optional keyword filter on name/title/purpose.', 'saddle' ),
					),
					'category' => array(
						'type'        => 'string',
						'description' => __( 'Optional block category filter, e.g. "text", "media", "design".', 'saddle' ),
					),
				),
			),
			'execute_callback'    => array( 'Saddle_Blocks_Abilities', 'list_block_types' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'list-block-types' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	wp_register_ability(
		'saddle/get-block-schema',
		array(
			'label'               => __( 'Get block schema', 'saddle' ),
			'description'         => __( 'Returns one block type\'s schema: its attributes (with defaults, enums, and which are markup-sourced), placement constraints (required parents/ancestors, allowed children), supports, whether it renders dynamically, and exactly how to author it — with a concrete example node for the common core blocks. Read this before composing a block you have not used yet.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'required'   => array( 'type' ),
				'properties' => array(
					'type' => array(
						'type'        => 'string',
						'description' => __( 'The block type, e.g. "core/heading".', 'saddle' ),
					),
				),
			),
			'execute_callback'    => array( 'Saddle_Blocks_Abilities', 'get_block_schema' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'get-block-schema' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	wp_register_ability(
		'saddle/get-design-tokens',
		array(
			'label'               => __( 'Get design tokens', 'saddle' ),
			'description'         => __( 'Returns the theme.json half of this site\'s design system: color palette, gradients, font sizes, font families, spacing scale, and layout widths as {slug, name, value} presets. Read-only. PREFER saddle/get-design-system, which returns the same values plus what a page builder contributes, in one shape that works on any site. Use this only when you specifically want the theme.json layer on its own.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'default'    => (object) array(),
				'properties' => array(),
			),
			'execute_callback'    => array( 'Saddle_Blocks_Abilities', 'get_design_tokens' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'get-design-tokens' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	wp_register_ability(
		'saddle/bootstrap-design-system',
		array(
			'label'               => __( 'Bootstrap a design system', 'saddle' ),
			'description'         => __( 'Seeds a coherent starter design system on a site that has none: a neutral palette with one accent, a type scale, and an 8px spacing scale, so an agent has real tokens to build against instead of inventing values. Admin-tier and confirmation-gated. It returns a preview of exactly what it will write, and only applies on a second call with the confirm_token. Refuses (unless "force" is true) when the site already has a substantial design system. On Divi it writes Divi Global Data; on a block theme it writes the site\'s global styles, so everything appears in Appearance → Editor → Styles and stays the owner\'s to edit. Existing tokens are never overwritten.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'default'    => (object) array(),
				'properties' => array(
					'accent'        => array(
						'type'        => 'string',
						'description' => __( 'Optional accent color as a hex value (e.g. "#2563eb"). Defaults to a neutral blue.', 'saddle' ),
					),
					'force'         => array(
						'type'        => 'boolean',
						'description' => __( 'Seed even if the site already has a design system. Off by default.', 'saddle' ),
					),
					'confirm_token' => array(
						'type'        => 'string',
						'description' => __( 'The token from the preview response; pass it to apply.', 'saddle' ),
					),
				),
			),
			'execute_callback'    => array( 'Saddle_Blocks_Abilities', 'bootstrap_design_system' ),
			'permission_callback' => Saddle_Capabilities::permission( 'admin', 'edit_theme_options', 'bootstrap-design-system' ),
			'meta'                => saddle_ability_meta( false, true, false, 'admin' ),
		)
	);

	wp_register_ability(
		'saddle/list-section-recipes',
		array(
			'label'               => __( 'List section recipes', 'saddle' ),
			'description'         => __( 'Lists Saddle\'s built-in section recipes — ready-to-insert blueprints for common page sections (hero, features, pricing, testimonials, call-to-action, FAQ) — as {name, title, description}. Read-only. Get one with get-section-recipe, then insert it and swap in real copy and design tokens. Building from a recipe beats composing a section from scratch.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'default'    => (object) array(),
				'properties' => array(),
			),
			'execute_callback'    => array( 'Saddle_Blocks_Abilities', 'list_section_recipes' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'list-section-recipes' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	wp_register_ability(
		'saddle/get-section-recipe',
		array(
			'label'               => __( 'Get a section recipe', 'saddle' ),
			'description'         => __( 'Returns one section recipe as a ready-to-insert node tree in Saddle\'s authoring format, matched to the site\'s builder: core blocks on a block theme, the builder\'s modules when a page builder is active. Read-only. Optional content (heading, text, buttons, items, plans, quotes, questions) is put in place of the placeholders, word for word, on a Divi 5 site; "content_applied" is true when the builder used all of it, and "content_ignored" lists what had no place (a key such as "items", or a list entry such as "buttons[2]"): put that copy in yourself. Pass the nodes to set-blocks / add-block, or to the builder\'s set-page / add-module. After inserting, apply colors and sizes from get-design-system.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'required'   => array( 'name' ),
				'properties' => array(
					'name'      => array(
						'type'        => 'string',
						'description' => __( 'Recipe name from list-section-recipes (e.g. "hero", "features", "pricing", "testimonials", "cta", "faq").', 'saddle' ),
					),
					'heading'   => array(
						'type'        => 'string',
						'description' => __( 'Optional: the section heading.', 'saddle' ),
					),
					'text'      => array(
						'type'        => 'string',
						'description' => __( 'Optional: the line under the heading (hero, cta, and an intro line elsewhere).', 'saddle' ),
					),
					'buttons'   => array(
						'type'        => 'array',
						'description' => __( 'Optional, hero and cta: up to 2 buttons, the main action first.', 'saddle' ),
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'text' => array( 'type' => 'string' ),
								'url'  => array( 'type' => 'string' ),
							),
						),
					),
					'items'     => array(
						'type'        => 'array',
						'description' => __( 'Optional, features: up to 12 cards. "icon" is the builder\'s icon value (on Divi the {unicode, type, weight} object divi-get-module-schema shows for a blurb).', 'saddle' ),
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'title' => array( 'type' => 'string' ),
								'text'  => array( 'type' => 'string' ),
								'icon'  => array( 'type' => array( 'string', 'object' ) ),
							),
						),
					),
					'plans'     => array(
						'type'        => 'array',
						'description' => __( 'Optional, pricing: up to 4 plans. "price" is the number ("29"; "$29" also works), "currency" the symbol, "period" e.g. "month". Mark one "featured", else the middle plan is.', 'saddle' ),
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'name'     => array( 'type' => 'string' ),
								'price'    => array( 'type' => array( 'string', 'number' ) ),
								'currency' => array( 'type' => 'string' ),
								'period'   => array( 'type' => 'string' ),
								'features' => array(
									'type'  => 'array',
									'items' => array( 'type' => 'string' ),
								),
								'button'   => array(
									'type'       => 'object',
									'properties' => array(
										'text' => array( 'type' => 'string' ),
										'url'  => array( 'type' => 'string' ),
									),
								),
								'featured' => array( 'type' => 'boolean' ),
							),
						),
					),
					'quotes'    => array(
						'type'        => 'array',
						'description' => __( 'Optional, testimonials: up to 6 quotes.', 'saddle' ),
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'text'    => array( 'type' => 'string' ),
								'name'    => array( 'type' => 'string' ),
								'role'    => array( 'type' => 'string' ),
								'company' => array( 'type' => 'string' ),
							),
						),
					),
					'questions' => array(
						'type'        => 'array',
						'description' => __( 'Optional, faq: up to 20 questions with their answers.', 'saddle' ),
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'question' => array( 'type' => 'string' ),
								'answer'   => array( 'type' => 'string' ),
							),
						),
					),
				),
			),
			'execute_callback'    => array( 'Saddle_Blocks_Abilities', 'get_section_recipe' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'get-section-recipe' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	wp_register_ability(
		'saddle/get-design-system',
		array(
			'label'               => __( 'Get design system', 'saddle' ),
			'description'         => __( 'Returns this site\'s design system in ONE builder-agnostic shape — colors, fonts, font sizes, spacing, layout widths, plus builder-native design variables and module presets when a page builder is active. On a block theme it reads theme.json; on Divi 5 it reads Divi\'s Global Data. Read this FIRST when designing a page, and use the returned slugs/ids instead of hardcoded values so everything you build inherits the real brand. Read-only.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'default'    => (object) array(),
				'properties' => array(),
			),
			'execute_callback'    => array( 'Saddle_Blocks_Abilities', 'get_design_system' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'get-design-system' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	wp_register_ability(
		'saddle/list-block-patterns',
		array(
			'label'               => __( 'List block patterns', 'saddle' ),
			'description'         => __( 'Lists the block patterns registered on this site — prebuilt, theme-styled sections (heroes, feature grids, CTAs, footers) — as summaries: name, title, description, categories. Read-only. Prefer inserting a pattern (saddle/insert-block-pattern) over hand-composing a common section: patterns already match the site\'s design.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'default'    => (object) array(),
				'properties' => array(
					'search' => array(
						'type'        => 'string',
						'description' => __( 'Optional keyword filter on name/title/description.', 'saddle' ),
					),
				),
			),
			'execute_callback'    => array( 'Saddle_Blocks_Abilities', 'list_block_patterns' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'list-block-patterns' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	/*
	 * ---------------------------------------------------------------------
	 * Block tree (read + write)
	 * ---------------------------------------------------------------------
	 */

	// The permission_callback below gates the TOOL. The TARGET is authorized by
	// Saddle_Abilities::require_readable_post(), called first in get_blocks() — the
	// shared read_post funnel documented at the top of core-content.php.
	wp_register_ability(
		'saddle/get-blocks',
		array(
			'label'               => __( 'Get page blocks', 'saddle' ),
			'description'         => __( 'Returns a post or page\'s block tree as a flat, addressable node list: each node has an address (dot-separated child indexes like "0.1.0"), its block type, attributes, child count, and a text excerpt. Addresses are positional — re-read after any edit before addressing further nodes. Read-only. Refuses page-builder-built posts (those are edited with builder tools, not native block tools); classic (non-block) content comes back as one freeform node.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'required'   => array( 'post_id' ),
				'properties' => array(
					'post_id' => array(
						'type'        => 'integer',
						'description' => __( 'The post or page ID whose blocks to read.', 'saddle' ),
					),
				),
			),
			'execute_callback'    => array( 'Saddle_Blocks_Abilities', 'get_blocks' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'get-blocks' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	wp_register_ability(
		'saddle/set-blocks',
		array(
			'label'               => __( 'Build page blocks', 'saddle' ),
			'description'         => __( 'Replaces a post or page\'s entire content with a new block tree — the bulk-build tool for "design this page". Each node is {"type","content","attrs","children"}: "content" carries the text/media payload and Saddle composes editor-valid markup (see saddle/get-block-schema per type); "attrs" are block attributes — use preset slugs from saddle/get-design-system for colors and sizes. The tree is validated against each block\'s placement rules and rejected with per-node errors if invalid — nothing partial is saved. If the response carries "warnings", those attributes will silently not render (unknown attribute, preset slug, or style group) — fix and re-edit. The previous content is kept as a WordPress revision. Refuses page-builder-built posts.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'required'   => array( 'post_id', 'nodes' ),
				'properties' => array(
					'post_id' => array(
						'type'        => 'integer',
						'description' => __( 'The post or page whose content to build.', 'saddle' ),
					),
					'nodes'   => array(
						'type'        => 'array',
						'description' => __( 'Top-level blocks (each {"type","content","attrs","children"}).', 'saddle' ),
						'items'       => array(
							'type'                 => 'object',
							'additionalProperties' => true,
						),
					),
				),
			),
			'execute_callback'    => array( 'Saddle_Blocks_Abilities', 'set_blocks' ),
			'permission_callback' => Saddle_Capabilities::permission( 'write', 'edit_posts', 'set-blocks' ),
			'meta'                => saddle_ability_meta( false, false, true, 'write' ),
		)
	);

	wp_register_ability(
		'saddle/add-block',
		array(
			'label'               => __( 'Add block', 'saddle' ),
			'description'         => __( 'Inserts one block (with optional children) into a post or page at an addressed position. parent_address is a container node from saddle/get-blocks ("" for the top level); position is the index among its children (omit to append). The node uses the same {"type","content","attrs","children"} format as saddle/set-blocks. Placement is validated — an insertion that breaks a block\'s parent/child rules is rejected and nothing is saved. Re-read the page afterwards: addresses shift.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'required'   => array( 'post_id', 'node' ),
				'properties' => array(
					'post_id'        => array( 'type' => 'integer' ),
					'parent_address' => array(
						'type'        => 'string',
						'description' => __( 'Container address from saddle/get-blocks; "" for the top level.', 'saddle' ),
					),
					'position'       => array(
						'type'        => 'integer',
						'description' => __( 'Index among the parent\'s children; omit or -1 to append.', 'saddle' ),
					),
					'node'           => array(
						'type'                 => 'object',
						'additionalProperties' => true,
					),
				),
			),
			'execute_callback'    => array( 'Saddle_Blocks_Abilities', 'add_block' ),
			'permission_callback' => Saddle_Capabilities::permission( 'write', 'edit_posts', 'add-block' ),
			'meta'                => saddle_ability_meta( false, false, false, 'write' ),
		)
	);

	wp_register_ability(
		'saddle/edit-block',
		array(
			'label'               => __( 'Edit block', 'saddle' ),
			'description'         => __( 'Rewrites one addressed block on a post or page. Provide "content" and/or "attrs" — the block is recomposed from its existing values with yours applied (same authoring semantics as saddle/set-blocks), children are kept untouched. The exception is a block whose content IS its children: a core/list "content" array replaces all of its items, and a core/quote "content" string replaces its paragraphs. The result is validated before saving, and the previous state is kept as a revision. Response "warnings" flag attributes that will silently not render.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'required'   => array( 'post_id', 'address' ),
				'properties' => array(
					'post_id' => array( 'type' => 'integer' ),
					'address' => array(
						'type'        => 'string',
						'description' => __( 'Node address from saddle/get-blocks, e.g. "2.0".', 'saddle' ),
					),
					'content' => array(
						'type'        => array( 'string', 'object', 'array' ),
						'description' => __( 'New content payload for the block (string, or the object/array forms its schema documents).', 'saddle' ),
					),
					'attrs'   => array(
						'type'                 => 'object',
						'additionalProperties' => true,
						'description'          => __( 'Attributes merged over the block\'s existing ones.', 'saddle' ),
					),
				),
			),
			'execute_callback'    => array( 'Saddle_Blocks_Abilities', 'edit_block' ),
			'permission_callback' => Saddle_Capabilities::permission( 'write', 'edit_posts', 'edit-block' ),
			'meta'                => saddle_ability_meta( false, false, false, 'write' ),
		)
	);

	wp_register_ability(
		'saddle/move-block',
		array(
			'label'               => __( 'Move block', 'saddle' ),
			'description'         => __( 'Moves an addressed block (with its subtree) to a new parent and position on the same post or page. Both addresses come from the same saddle/get-blocks read. Moving a block into its own subtree is refused; the result is validated before saving. A position past the end puts the block last, and the reply says where it went. A move that would leave the block where it is changes nothing and is refused. Re-read the page afterwards: addresses shift.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'required'   => array( 'post_id', 'from_address' ),
				'properties' => array(
					'post_id'           => array( 'type' => 'integer' ),
					'from_address'      => array( 'type' => 'string' ),
					'to_parent_address' => array(
						'type'        => 'string',
						'description' => __( 'Destination container; "" for the top level.', 'saddle' ),
					),
					'position'          => array(
						'type'        => 'integer',
						'description' => __( 'Index among the destination\'s children; omit or -1 to append.', 'saddle' ),
					),
				),
			),
			'execute_callback'    => array( 'Saddle_Blocks_Abilities', 'move_block' ),
			'permission_callback' => Saddle_Capabilities::permission( 'write', 'edit_posts', 'move-block' ),
			'meta'                => saddle_ability_meta( false, false, false, 'write' ),
		)
	);

	wp_register_ability(
		'saddle/remove-block',
		array(
			'label'               => __( 'Remove block', 'saddle' ),
			'description'         => __( 'Removes an addressed block from a post or page. Removing a childless block happens immediately (recoverable from revisions). Removing a container WITH children previews first: the call returns a summary and a confirm_token — repeat the call with that token to execute. Re-read the page afterwards: addresses shift.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'required'   => array( 'post_id', 'address' ),
				'properties' => array(
					'post_id'       => array( 'type' => 'integer' ),
					'address'       => array( 'type' => 'string' ),
					'confirm_token' => array(
						'type'        => 'string',
						'description' => __( 'Token from the preview step, required to remove a block that has children.', 'saddle' ),
					),
				),
			),
			'execute_callback'    => array( 'Saddle_Blocks_Abilities', 'remove_block' ),
			'permission_callback' => Saddle_Capabilities::permission( 'write', 'edit_posts', 'remove-block' ),
			'meta'                => saddle_ability_meta( false, true, false, 'write' ),
		)
	);

	wp_register_ability(
		'saddle/insert-block-pattern',
		array(
			'label'               => __( 'Insert block pattern', 'saddle' ),
			'description'         => __( 'Inserts a registered block pattern (see saddle/list-block-patterns) into a post or page at an addressed position — the fastest way to add a professional, theme-styled section. parent_address is a container from saddle/get-blocks ("" for the top level). The resulting tree is validated before saving; the previous content is kept as a revision. Re-read the page afterwards: addresses shift.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'required'   => array( 'post_id', 'pattern' ),
				'properties' => array(
					'post_id'        => array( 'type' => 'integer' ),
					'pattern'        => array(
						'type'        => 'string',
						'description' => __( 'The pattern name from saddle/list-block-patterns.', 'saddle' ),
					),
					'parent_address' => array(
						'type'        => 'string',
						'description' => __( 'Container address; "" for the top level.', 'saddle' ),
					),
					'position'       => array(
						'type'        => 'integer',
						'description' => __( 'Index among the parent\'s children; omit or -1 to append.', 'saddle' ),
					),
				),
			),
			'execute_callback'    => array( 'Saddle_Blocks_Abilities', 'insert_block_pattern' ),
			'permission_callback' => Saddle_Capabilities::permission( 'write', 'edit_posts', 'insert-block-pattern' ),
			'meta'                => saddle_ability_meta( false, false, false, 'write' ),
		)
	);
}

/**
 * Execute callbacks for the block design abilities.
 *
 * Permission (tier + capability + pause + per-ability toggle) has already
 * passed by the time these run — same contract as Saddle_Abilities.
 */
class Saddle_Blocks_Abilities {

	/**
	 * saddle/list-block-types.
	 *
	 * @param array $input Ability input.
	 * @return array
	 */
	public static function list_block_types( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$types = Saddle_Blocks_Schema::catalog(
			isset( $input['search'] ) ? (string) $input['search'] : '',
			isset( $input['category'] ) ? (string) $input['category'] : ''
		);

		return array(
			'block_types' => $types,
			'note'        => __( 'Compose real blocks ("content" ones are easiest — saddle/get-block-schema shows each type\'s exact syntax). Prefer saddle/insert-block-pattern for common sections, and preset slugs from saddle/get-design-system for colors and sizes.', 'saddle' ),
		);
	}

	/**
	 * saddle/get-block-schema.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function get_block_schema( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$type  = isset( $input['type'] ) ? trim( (string) $input['type'] ) : '';
		if ( '' === $type ) {
			return new WP_Error( 'saddle_missing_type', __( 'Provide a block "type", e.g. "core/heading".', 'saddle' ) );
		}
		return Saddle_Blocks_Schema::describe( $type );
	}

	/**
	 * saddle/get-design-tokens.
	 *
	 * @return array
	 */
	public static function get_design_tokens() {
		return Saddle_Blocks_Schema::design_tokens();
	}

	/**
	 * saddle/get-design-system — one builder-agnostic design-system shape.
	 *
	 * @return array
	 */
	public static function get_design_system() {
		return Saddle_Blocks_Schema::design_system();
	}

	/**
	 * saddle/list-section-recipes.
	 *
	 * @return array
	 */
	public static function list_section_recipes() {
		$out = array();
		foreach ( Saddle_Recipes::catalog() as $name => $meta ) {
			$out[] = array(
				'name'        => $name,
				'title'       => $meta['title'],
				'description' => $meta['description'],
			);
		}
		return array(
			'recipes' => $out,
			'usage'   => __( 'Get one with get-section-recipe, substitute real copy, insert with set-blocks/add-block (or the builder\'s set-page), then apply colors and sizes from get-design-system.', 'saddle' ),
		);
	}

	/**
	 * saddle/get-section-recipe.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function get_section_recipe( $input = null ) {
		$name    = is_array( $input ) && isset( $input['name'] ) ? sanitize_key( (string) $input['name'] ) : '';
		$catalog = Saddle_Recipes::catalog();
		if ( '' === $name || ! isset( $catalog[ $name ] ) ) {
			return new WP_Error(
				'saddle_unknown_recipe',
				sprintf(
					/* translators: %s: comma-separated recipe names. */
					__( 'Unknown recipe. Available: %s.', 'saddle' ),
					implode( ', ', array_keys( $catalog ) )
				),
				array( 'status' => 400 )
			);
		}

		$nodes   = Saddle_Recipes::gutenberg( $name );
		$builder = 'block-theme';
		$content = Saddle_Recipe_Content::clean( is_array( $input ) ? $input : array() );
		$applied = false;

		/**
		 * Let a page-builder addon supply its own node tree for a recipe name,
		 * so the recipe vocabulary is shared across builders. Return
		 * array( 'builder' => '<slug>', 'nodes' => array(...) ) to override,
		 * plus 'content_applied' => true when the nodes carry all of
		 * $content, or false with 'content_ignored' => string[] naming what
		 * had no place (a key such as "items", or an entry such as
		 * "buttons[1]").
		 *
		 * @param array|null $override Builder-specific recipe, or null.
		 * @param string     $name     Recipe name.
		 * @param array|null $nodes    The default (Gutenberg) node tree.
		 * @param array      $content  The cleaned optional content (heading,
		 *                             text, buttons, items, plans, quotes,
		 *                             questions); empty when none was passed.
		 */
		$override = apply_filters( 'saddle_section_recipe', null, $name, $nodes, $content );
		$ignored  = array();
		if ( is_array( $override ) && ! empty( $override['nodes'] ) ) {
			$nodes   = $override['nodes'];
			$builder = isset( $override['builder'] ) ? (string) $override['builder'] : 'custom';
			$applied = ! empty( $override['content_applied'] );
			if ( isset( $override['content_ignored'] ) && is_array( $override['content_ignored'] ) ) {
				$ignored = array_values( array_filter( $override['content_ignored'], 'is_string' ) );
			}
		}
		if ( empty( $nodes ) ) {
			return new WP_Error(
				'saddle_unknown_recipe',
				__( 'This recipe is not available for the builder this site runs. Pick another from list-section-recipes.', 'saddle' ),
				array( 'status' => 400 )
			);
		}

		$out = array(
			'name'    => $name,
			'title'   => $catalog[ $name ]['title'],
			'builder' => $builder,
			'nodes'   => $nodes,
			'usage'   => __( 'Insert these nodes via set-blocks/add-block on a block theme, or the builder\'s set-page/add-module. Replace any placeholder copy that is left, then apply colors and sizes from get-design-system.', 'saddle' ),
		);
		if ( $content ) {
			// List entries past a list's limit never reach the recipe.
			if ( $applied || $ignored ) {
				$ignored = array_values( array_unique( array_merge( $ignored, Saddle_Recipe_Content::over_limit( (array) $input ) ) ) );
			}
			$out['content_applied'] = $applied && ! $ignored;
			if ( $ignored ) {
				$out['content_ignored'] = $ignored;
			}
		}
		return $out;
	}

	/**
	 * saddle/bootstrap-design-system — seed a starter design system (gated).
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function bootstrap_design_system( $input = null ) {
		$input = is_array( $input ) ? $input : array();

		// Refuse on a site that already has a real design system, unless forced —
		// this is a fresh-site tool, not a re-theming one.
		if ( empty( $input['force'] ) ) {
			$existing = Saddle_Blocks_Schema::design_system();
			if ( ! empty( $existing['colors'] ) && count( $existing['colors'] ) >= 4 ) {
				return new WP_Error(
					'saddle_design_system_exists',
					__( 'This site already has a design system (read it with get-design-system). Pass "force": true to seed a starter set anyway.', 'saddle' ),
					array( 'status' => 409 )
				);
			}
		}

		$accent = isset( $input['accent'] ) && is_string( $input['accent'] ) && preg_match( '/^#[0-9a-fA-F]{6}$/', trim( $input['accent'] ) )
			? strtolower( trim( $input['accent'] ) )
			: '#2563eb';

		// The starter spec: a neutral palette + one accent, a type scale, and an
		// 8px spacing scale. Builder-agnostic; the builder maps it to its store.
		$spec = array(
			'colors'  => array(
				array(
					'slug'  => 'brand-accent',
					'name'  => 'Accent',
					'value' => $accent,
				),
				array(
					'slug'  => 'brand-ink',
					'name'  => 'Ink',
					'value' => '#1a1a1a',
				),
				array(
					'slug'  => 'brand-body',
					'name'  => 'Body',
					'value' => '#4b5563',
				),
				array(
					'slug'  => 'brand-muted',
					'name'  => 'Muted',
					'value' => '#9ca3af',
				),
				array(
					'slug'  => 'brand-line',
					'name'  => 'Line',
					'value' => '#e5e7eb',
				),
				array(
					'slug'  => 'brand-surface',
					'name'  => 'Surface',
					'value' => '#ffffff',
				),
			),
			'type'    => array( 16, 20, 24, 32, 44, 60 ),
			'spacing' => array( 8, 16, 24, 32, 48, 64, 96 ),
		);

		// Work out WHERE this will land before taking the owner through a
		// confirmation. Previously the gate ran unconditionally and the block-
		// theme case then reported applied:false — the owner spent a single-use
		// token to be told to go do it by hand. Refuse up front instead.
		$has_builder = (bool) has_filter( 'saddle_bootstrap_design_system' );
		$store       = $has_builder ? 'builder' : ( wp_is_block_theme() ? 'global-styles' : null );

		if ( null === $store ) {
			return new WP_Error(
				'saddle_no_design_store',
				__( 'This site has nowhere to put a design system: it is not a block theme, and no page builder Saddle understands is active. On a classic theme the palette lives in the theme\'s own options or CSS, which Saddle does not edit.', 'saddle' ),
				array( 'status' => 409 )
			);
		}

		return Saddle_Approval::gate(
			array(
				'action'  => 'bootstrap-design-system',
				'target'  => 'site',
				// The bind covers WHERE as well as WHAT. The same spec can now
				// land in two different stores, and a confirmation approved for
				// one must not execute against the other.
				'bind'    => substr( hash( 'sha256', $store . '|' . wp_json_encode( $spec ) ), 0, 16 ),
				'summary' => 'global-styles' === $store
					? __( 'Seed a starter design system into this site\'s global styles: 6 brand colors (one accent), a 6-step type scale, and a 7-step 8px spacing scale. Existing tokens are not removed, and it will appear in Appearance → Editor → Styles.', 'saddle' )
					: __( 'Seed a starter design system: 6 brand colors (one accent), a 6-step type scale, and a 7-step 8px spacing scale. Existing tokens are not removed.', 'saddle' ),
				'done'    => 'global-styles' === $store
					? __( 'Added a starter design system to this site\'s global styles: 6 brand colors, a type scale and a spacing scale. Existing tokens were kept.', 'saddle' )
					: __( 'Added a starter design system: 6 brand colors, a type scale and a spacing scale. Existing tokens were kept.', 'saddle' ),
				'preview' => array(
					'store' => $store,
					'spec'  => $spec,
				),
				'input'   => $input,
				'execute' => static function () use ( $spec ) {
					/**
					 * Let a page-builder addon apply the starter spec to its own
					 * design store (Saddle Pro seeds Divi Global Data). Return an
					 * array to report what was written; null means "not handled".
					 *
					 * @param array|null $result Applied result, or null if unhandled.
					 * @param array      $spec   The starter design spec.
					 */
					$result = apply_filters( 'saddle_bootstrap_design_system', null, $spec );
					if ( is_array( $result ) ) {
						return $result;
					}

					// No builder claimed it, so this is a block theme: write the
					// spec into the owner's global styles, which is exactly where
					// the Site Editor reads from.
					return Saddle_Blocks_Abilities::seed_global_styles( $spec );
				},
			)
		);
	}

	/**
	 * Merge a starter design spec into the site's user global styles.
	 *
	 * MERGES, never replaces: the gate's own summary promises "Existing tokens
	 * are not removed", so overwriting the owner's palette would make the
	 * preview a lie. Anything already present under the same slug wins.
	 *
	 * @param array $spec The starter design spec.
	 * @return array|WP_Error
	 */
	public static function seed_global_styles( array $spec ) {
		if ( ! class_exists( 'WP_Theme_JSON_Resolver' ) ) {
			return new WP_Error( 'saddle_no_theme_json', __( 'This WordPress does not expose theme.json data.', 'saddle' ), array( 'status' => 409 ) );
		}

		// A site that has never been customised has NO wp_global_styles post at
		// all — which is exactly the fresh-site case this ability exists for.
		// The second argument creates it; without that we would merge into a
		// post id of 0 and silently write nothing.
		$post_id = 0;
		if ( method_exists( 'WP_Theme_JSON_Resolver', 'get_user_data_from_wp_global_styles' ) ) {
			$record  = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), true );
			$post_id = isset( $record['ID'] ) ? (int) $record['ID'] : 0;
		}
		if ( ! $post_id ) {
			return new WP_Error( 'saddle_no_global_styles', __( 'Could not open this site\'s global styles record.', 'saddle' ), array( 'status' => 500 ) );
		}

		$data = self::read_global_styles( $post_id );
		if ( null === $data ) {
			return new WP_Error(
				'saddle_global_styles_unreadable',
				__( 'WordPress can\'t read the styles saved on this site, so nothing was changed. If an earlier change through Saddle broke them, saddle/recall-changes lists it and saddle/undo-changes puts the styles back. Otherwise the owner can save them again in Appearance → Editor → Styles.', 'saddle' ),
				array( 'status' => 409 )
			);
		}
		$data['version'] = isset( $data['version'] ) ? $data['version'] : 2;
		$settings        = isset( $data['settings'] ) && is_array( $data['settings'] ) ? $data['settings'] : array();

		$added = array(
			'colors'  => 0,
			'sizes'   => 0,
			'spacing' => 0,
		);

		// Colors.
		$palette = isset( $settings['color']['palette']['custom'] ) && is_array( $settings['color']['palette']['custom'] )
			? $settings['color']['palette']['custom']
			: array();
		$taken   = wp_list_pluck( $palette, 'slug' );
		foreach ( $spec['colors'] as $color ) {
			if ( in_array( $color['slug'], $taken, true ) ) {
				continue;
			}
			$palette[] = array(
				'slug'  => $color['slug'],
				'name'  => $color['name'],
				'color' => $color['value'],
			);
			++$added['colors'];
		}
		$settings['color']['palette']['custom'] = array_values( $palette );

		// Font sizes.
		$sizes = isset( $settings['typography']['fontSizes']['custom'] ) && is_array( $settings['typography']['fontSizes']['custom'] )
			? $settings['typography']['fontSizes']['custom']
			: array();
		$taken = wp_list_pluck( $sizes, 'slug' );
		foreach ( $spec['type'] as $i => $px ) {
			$slug = 'brand-' . ( $i + 1 );
			if ( in_array( $slug, $taken, true ) ) {
				continue;
			}
			$sizes[] = array(
				'slug' => $slug,
				/* translators: %d: the font size in pixels. */
				'name' => sprintf( _x( 'Brand %dpx', 'font size preset name', 'saddle' ), $px ),
				'size' => $px . 'px',
			);
			++$added['sizes'];
		}
		$settings['typography']['fontSizes']['custom'] = array_values( $sizes );

		// Spacing.
		$steps = isset( $settings['spacing']['spacingSizes']['custom'] ) && is_array( $settings['spacing']['spacingSizes']['custom'] )
			? $settings['spacing']['spacingSizes']['custom']
			: array();
		$taken = wp_list_pluck( $steps, 'slug' );
		foreach ( $spec['spacing'] as $i => $px ) {
			$slug = 'brand-' . ( $i + 1 );
			if ( in_array( $slug, $taken, true ) ) {
				continue;
			}
			$steps[] = array(
				'slug' => $slug,
				/* translators: %d: the spacing step in pixels. */
				'name' => sprintf( _x( 'Brand %dpx', 'spacing preset name', 'saddle' ), $px ),
				'size' => $px . 'px',
			);
			++$added['spacing'];
		}
		$settings['spacing']['spacingSizes']['custom'] = array_values( $steps );

		$data['settings'] = $settings;

		$saved = wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => wp_slash( wp_json_encode( $data ) ),
			),
			true
		);
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		// The resolver caches user data per request; a stale read straight after
		// writing would make get-design-system disagree with what just landed.
		if ( method_exists( 'WP_Theme_JSON_Resolver', 'clean_cached_data' ) ) {
			WP_Theme_JSON_Resolver::clean_cached_data();
		}

		if ( null === self::read_global_styles( $post_id ) ) {
			return new WP_Error(
				'saddle_global_styles_unreadable',
				__( 'WordPress can\'t read the styles back after saving them, so the site shows the theme\'s own styles now. saddle/recall-changes lists this change and saddle/undo-changes puts the earlier styles back.', 'saddle' ),
				array( 'status' => 500 )
			);
		}

		return array(
			'applied' => true,
			'store'   => 'global-styles',
			'added'   => $added,
			'spec'    => $spec,
			'note'    => __( 'Written to this site\'s global styles. The owner can see and edit every value in Appearance → Editor → Styles, and pages built with these slugs will follow any change they make there.', 'saddle' ),
		);
	}

	/**
	 * The site's own global styles, or null when WordPress would not read them:
	 * text that is not JSON, or JSON without the mark core gives styles it has
	 * checked. The mark is core's to give, so Saddle never adds it.
	 *
	 * @param int $post_id Global styles post.
	 * @return array|null
	 */
	private static function read_global_styles( $post_id ) {
		$data = json_decode( (string) get_post_field( 'post_content', $post_id, 'raw' ), true );
		return is_array( $data ) && ! empty( $data['isGlobalStylesUserThemeJSON'] ) ? $data : null;
	}

	/**
	 * saddle/list-block-patterns.
	 *
	 * @param array $input Ability input.
	 * @return array
	 */
	public static function list_block_patterns( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		return array(
			'patterns' => Saddle_Blocks_Schema::patterns( isset( $input['search'] ) ? (string) $input['search'] : '' ),
			'note'     => __( 'Insert with saddle/insert-block-pattern. Patterns arrive already styled for this theme — prefer them over hand-composing common sections.', 'saddle' ),
		);
	}

	/**
	 * saddle/get-blocks.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function get_blocks( $input = null ) {
		$post = Saddle_Abilities::require_readable_post( is_array( $input ) ? $input : array() );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$guarded = self::guard_native( $post );
		if ( is_wp_error( $guarded ) ) {
			return $guarded;
		}

		$tree  = Saddle_Blocks_Tree::parse( $post->post_content );
		$valid = Saddle_Blocks_Tree::validate( $tree );

		return array(
			'id'         => $post->ID,
			'title'      => $post->post_title,
			'tree_valid' => ! is_wp_error( $valid ),
			'nodes'      => Saddle_Blocks_Tree::flatten( $tree ),
		);
	}

	/**
	 * saddle/set-blocks.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function set_blocks( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$post  = self::edit_guard( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$nodes = isset( $input['nodes'] ) && is_array( $input['nodes'] ) ? $input['nodes'] : array();
		if ( ! $nodes ) {
			return new WP_Error( 'saddle_empty', __( 'Provide at least one block node.', 'saddle' ) );
		}

		$tree = Saddle_Blocks_Author::expand( $nodes );
		if ( is_wp_error( $tree ) ) {
			return $tree;
		}

		$count = self::persist_tree( $post, $tree );
		if ( is_wp_error( $count ) ) {
			return $count;
		}

		Saddle_Log::record_action(
			'set-blocks',
			$post->ID,
			sprintf(
				/* translators: 1: post ID, 2: block count. */
				__( 'Built block content for post #%1$d (%2$d blocks). Previous content kept as a revision.', 'saddle' ),
				$post->ID,
				$count
			)
		);

		return self::with_warnings(
			array(
				'id'     => $post->ID,
				'blocks' => $count,
				'link'   => get_permalink( $post ),
				'note'   => __( 'The previous content is recoverable from the post\'s revisions.', 'saddle' ),
			),
			Saddle_Blocks_Echo::check_nodes( $nodes )
		);
	}

	/**
	 * saddle/add-block.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function add_block( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$post  = self::edit_guard( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$node = isset( $input['node'] ) && is_array( $input['node'] ) ? $input['node'] : null;
		if ( ! $node ) {
			return new WP_Error( 'saddle_empty', __( 'Provide the block to add as "node".', 'saddle' ) );
		}

		$block = Saddle_Blocks_Author::expand_node( $node );
		if ( is_wp_error( $block ) ) {
			return $block;
		}

		$tree     = Saddle_Blocks_Tree::parse( $post->post_content );
		$parent   = isset( $input['parent_address'] ) ? trim( (string) $input['parent_address'] ) : '';
		$position = isset( $input['position'] ) ? (int) $input['position'] : -1;

		$at = self::resolve_position( $tree, $parent, $position );
		if ( is_wp_error( $at ) ) {
			return $at;
		}

		$next = Saddle_Blocks_Tree::insert( $tree, $parent, $at, $block );
		if ( is_wp_error( $next ) ) {
			return $next;
		}

		$count = self::persist_tree( $post, $next );
		if ( is_wp_error( $count ) ) {
			return $count;
		}

		$address = '' === $parent ? (string) $at : $parent . '.' . $at;
		Saddle_Log::record_action(
			'add-block',
			$post->ID,
			sprintf(
				/* translators: 1: block type, 2: post ID, 3: address. */
				__( 'Added %1$s to post #%2$d at %3$s.', 'saddle' ),
				(string) $node['type'],
				$post->ID,
				$address
			)
		);

		return self::with_warnings(
			array(
				'id'     => $post->ID,
				'added'  => $address,
				'blocks' => $count,
				'note'   => __( 'Addresses shift after edits — re-read the page before addressing other nodes.', 'saddle' ),
			),
			Saddle_Blocks_Echo::check_node( $node, $address )
		);
	}

	/**
	 * saddle/edit-block.
	 *
	 * The block is recomposed through the authoring layer from its existing
	 * attrs with the patch applied, so markup-sourced values stay consistent
	 * with the attribute JSON; existing children are reattached untouched,
	 * unless the content itself built new ones (a list's items, a quote's
	 * paragraph), which then replace them (#250).
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function edit_block( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$post  = self::edit_guard( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$address = isset( $input['address'] ) ? trim( (string) $input['address'] ) : '';
		$tree    = Saddle_Blocks_Tree::parse( $post->post_content );
		$node    = '' !== $address ? Saddle_Blocks_Tree::get( $tree, $address ) : null;
		if ( ! $node ) {
			/* translators: %s: block address, such as 0.1. */
			return new WP_Error( 'saddle_bad_address', sprintf( __( 'No block at address %s.', 'saddle' ), $address ) );
		}

		$has_content = array_key_exists( 'content', $input );
		$attrs_patch = isset( $input['attrs'] ) && is_array( $input['attrs'] ) ? $input['attrs'] : array();
		if ( ! $has_content && ! $attrs_patch ) {
			return new WP_Error( 'saddle_empty', __( 'Provide "content" and/or "attrs" to change.', 'saddle' ) );
		}

		$authored = array(
			'type'  => (string) $node['blockName'],
			'attrs' => array_replace_recursive( is_array( $node['attrs'] ) ? $node['attrs'] : array(), $attrs_patch ),
		);

		// The editor keeps an anchor in the markup's id, not the comment, so
		// recomposing would drop one made there.
		$saved_open = is_array( $node['innerContent'] ) && isset( $node['innerContent'][0] ) && is_string( $node['innerContent'][0] )
			? $node['innerContent'][0]
			: (string) $node['innerHTML'];
		$saved_id   = Saddle_Blocks_Author::markup_anchor( $saved_open );
		if ( '' !== $saved_id && ! array_key_exists( 'anchor', $authored['attrs'] ) ) {
			$authored['attrs']['anchor'] = $saved_id;
		}

		if ( $has_content ) {
			$authored['content'] = $input['content'];
		} elseif ( ! $node['innerBlocks'] ) {
			// Only attrs change: a text leaf is recomposed from its current
			// text, so the new classes reach the page (#344). Anything else
			// keeps its saved markup.
			$text = Saddle_Blocks_Author::leaf_text( $authored['type'], (string) $node['innerHTML'] );
			if ( null !== $text ) {
				$authored['content'] = $text;
			} else {
				$authored['html'] = (string) $node['innerHTML'];
			}
		}

		$fresh = Saddle_Blocks_Author::expand_node( $authored, $address );
		if ( is_wp_error( $fresh ) ) {
			return $fresh;
		}

		// Reattach existing children, unless the content shorthand already
		// composed the block's children: for a list or a quote the content IS
		// the children, and reattaching the old ones would orphan them
		// outside a wrapper built to hold the new ones (#250).
		if ( $node['innerBlocks'] && ! $fresh['innerBlocks'] ) {
			$open  = (string) $fresh['innerHTML'];
			$close = '';
			// Split the recomposed wrapper back into open/close halves.
			if ( '' !== $open && is_array( $fresh['innerContent'] ) && 1 === count( $fresh['innerContent'] ) ) {
				$tag_end = strrpos( $open, '</' );
				if ( false !== $tag_end ) {
					$close = substr( $open, $tag_end );
					$open  = substr( $open, 0, $tag_end );
				}
			}
			$fresh['innerBlocks']  = $node['innerBlocks'];
			$fresh['innerHTML']    = $open . $close;
			$fresh['innerContent'] = array_merge(
				'' !== $open ? array( $open ) : array(),
				array_fill( 0, count( $node['innerBlocks'] ), null ),
				'' !== $close ? array( $close ) : array()
			);
		}

		$next = Saddle_Blocks_Tree::replace( $tree, $address, $fresh );
		if ( is_wp_error( $next ) ) {
			return $next;
		}

		$count = self::persist_tree( $post, $next );
		if ( is_wp_error( $count ) ) {
			return $count;
		}

		Saddle_Log::record_action(
			'edit-block',
			$post->ID,
			sprintf(
				/* translators: 1: block type, 2: address, 3: post ID. */
				__( 'Edited %1$s at %2$s on post #%3$d.', 'saddle' ),
				(string) $node['blockName'],
				$address,
				$post->ID
			)
		);

		return self::with_warnings(
			array(
				'id'     => $post->ID,
				'edited' => $address,
				'blocks' => $count,
			),
			Saddle_Blocks_Echo::check_attrs( (string) $node['blockName'], $attrs_patch, $address )
		);
	}

	/**
	 * saddle/move-block.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function move_block( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$post  = self::edit_guard( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$from      = isset( $input['from_address'] ) ? trim( (string) $input['from_address'] ) : '';
		$to_parent = isset( $input['to_parent_address'] ) ? trim( (string) $input['to_parent_address'] ) : '';
		$position  = isset( $input['position'] ) ? (int) $input['position'] : -1;

		if ( '' === $from ) {
			return new WP_Error( 'saddle_empty', __( 'Provide "from_address".', 'saddle' ) );
		}
		if ( $to_parent === $from || 0 === strpos( $to_parent . '.', $from . '.' ) ) {
			return new WP_Error( 'saddle_bad_move', __( 'A block cannot be moved into its own subtree.', 'saddle' ) );
		}

		$tree = Saddle_Blocks_Tree::parse( $post->post_content );
		$node = Saddle_Blocks_Tree::get( $tree, $from );
		if ( ! $node ) {
			/* translators: %s: block address, such as 0.1. */
			return new WP_Error( 'saddle_bad_address', sprintf( __( 'No block at address %s.', 'saddle' ), $from ) );
		}

		$without = Saddle_Blocks_Tree::remove( $tree, $from );
		if ( is_wp_error( $without ) ) {
			return $without;
		}

		// Removing shifts later sibling indexes at the removal level — adjust
		// the destination if it was addressed in the same snapshot.
		$dest = self::adjust_after_removal( $from, $to_parent );

		$at = self::resolve_position( $without, $dest, $position );
		if ( is_wp_error( $at ) ) {
			/* translators: %s: block address, such as 0.1. */
			return new WP_Error( 'saddle_bad_address', sprintf( __( 'No block at address %s.', 'saddle' ), $to_parent ) );
		}

		// A position past the end is clamped to the end. Where the block lands
		// is its address in the saved tree, which is what the reply and the log
		// say. Landing where it started changes nothing, so it is refused
		// rather than saved and logged as "moved from 1 to 1".
		$new_address = '' === $dest ? (string) $at : $dest . '.' . $at;
		$clamped     = $position > $at;
		if ( $new_address === $from ) {
			return new WP_Error(
				'saddle_move_noop',
				$clamped
					? sprintf(
						/* translators: 1: requested position, 2: block address, such as 0.1. */
						__( 'Nothing moved. Position %1$d is past the end of that container, so the block would go last, and the block at %2$s is already last there.', 'saddle' ),
						$position,
						$from
					)
					: sprintf(
						/* translators: %s: block address, such as 0.1. */
						__( 'Nothing moved. The block at %s is already in that place.', 'saddle' ),
						$from
					),
				array( 'status' => 400 )
			);
		}

		$next = Saddle_Blocks_Tree::insert( $without, $dest, $at, $node );
		if ( is_wp_error( $next ) ) {
			return $next;
		}

		$count = self::persist_tree( $post, $next );
		if ( is_wp_error( $count ) ) {
			return $count;
		}

		Saddle_Log::record_action(
			'move-block',
			$post->ID,
			sprintf(
				/* translators: 1: block type, 2: old address, 3: new address, 4: post ID. */
				__( 'Moved %1$s from %2$s to %3$s on post #%4$d.', 'saddle' ),
				(string) $node['blockName'],
				$from,
				$new_address,
				$post->ID
			)
		);

		$note = __( 'Addresses shift after edits — re-read the page before addressing other nodes.', 'saddle' );
		if ( $clamped ) {
			$note = sprintf(
				/* translators: 1: requested position, 2: block address it went to, 3: the note about addresses shifting. */
				__( 'Position %1$d is past the end of that container, so the block went last, to %2$s. %3$s', 'saddle' ),
				$position,
				$new_address,
				$note
			);
		}

		return array(
			'id'     => $post->ID,
			'moved'  => $new_address,
			'blocks' => $count,
			'note'   => $note,
		);
	}

	/**
	 * saddle/remove-block.
	 *
	 * Childless blocks are removed immediately (revisions recover them). A
	 * container with children routes through the approval gate: first call
	 * returns a preview + confirm_token, the second call (with the token)
	 * executes.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function remove_block( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$post  = self::edit_guard( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$address = isset( $input['address'] ) ? trim( (string) $input['address'] ) : '';
		$tree    = Saddle_Blocks_Tree::parse( $post->post_content );
		$node    = '' !== $address ? Saddle_Blocks_Tree::get( $tree, $address ) : null;
		if ( ! $node ) {
			/* translators: %s: block address, such as 0.1. */
			return new WP_Error( 'saddle_bad_address', sprintf( __( 'No block at address %s.', 'saddle' ), $address ) );
		}

		$execute = static function () use ( $post, $tree, $address ) {
			$next = Saddle_Blocks_Tree::remove( $tree, $address );
			if ( is_wp_error( $next ) ) {
				return $next;
			}
			$count = self::persist_tree( $post, $next );
			if ( is_wp_error( $count ) ) {
				return $count;
			}
			return array(
				'id'      => $post->ID,
				'removed' => $address,
				'blocks'  => $count,
				'note'    => __( 'Recoverable from the post\'s revisions. Addresses shift — re-read the page.', 'saddle' ),
			);
		};

		$child_count = count( $node['innerBlocks'] );
		$token       = isset( $input['confirm_token'] ) && is_string( $input['confirm_token'] ) ? trim( $input['confirm_token'] ) : '';

		// Leaf: immediate, revision-recoverable, logged. A call that carries a
		// confirm_token always goes through the gate below, so a retried or
		// reused confirm is refused instead of removing whatever block has
		// shifted into the address since.
		if ( 0 === $child_count && '' === $token ) {
			$result = $execute();
			if ( ! is_wp_error( $result ) ) {
				Saddle_Log::record_action(
					'remove-block',
					$post->ID,
					sprintf(
						/* translators: 1: block type, 2: address, 3: post ID. */
						__( 'Removed %1$s at %2$s from post #%3$d.', 'saddle' ),
						(string) $node['blockName'],
						$address,
						$post->ID
					)
				);
			}
			return $result;
		}

		// The bind stamps the page's content and the block's identity. Addresses
		// are positional, so a token previewed before another edit is refused
		// rather than removing whatever now sits at the address.
		return Saddle_Approval::gate(
			array(
				'action'  => 'remove-block',
				'target'  => $post->ID . ':' . $address,
				'bind'    => md5( (string) $post->post_content ) . '|' . md5( (string) wp_json_encode( array( $address, (string) $node['blockName'], $child_count ) ) ),
				'summary' => sprintf(
					/* translators: 1: block type, 2: number of blocks inside it, 3: address, 4: post ID. */
					_n(
						'Remove %1$s and the %2$d block inside it at %3$s on post #%4$d. Recoverable from revisions.',
						'Remove %1$s and the %2$d blocks inside it at %3$s on post #%4$d. Recoverable from revisions.',
						$child_count,
						'saddle'
					),
					(string) $node['blockName'],
					$child_count,
					$address,
					$post->ID
				),
				'done'    => sprintf(
					/* translators: 1: block type, 2: number of blocks inside it, 3: address, 4: post ID. */
					_n(
						'Removed %1$s and the %2$d block inside it at %3$s from post #%4$d.',
						'Removed %1$s and the %2$d blocks inside it at %3$s from post #%4$d.',
						$child_count,
						'saddle'
					),
					(string) $node['blockName'],
					$child_count,
					$address,
					$post->ID
				),
				'preview' => array(
					'address'  => $address,
					'type'     => (string) $node['blockName'],
					'children' => $child_count,
				),
				'input'   => $input,
				'execute' => $execute,
			)
		);
	}

	/**
	 * saddle/insert-block-pattern.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function insert_block_pattern( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$post  = self::edit_guard( $input );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$pattern = isset( $input['pattern'] ) ? trim( (string) $input['pattern'] ) : '';
		$blocks  = Saddle_Blocks_Schema::pattern_tree( $pattern );
		if ( is_wp_error( $blocks ) ) {
			return $blocks;
		}

		$tree     = Saddle_Blocks_Tree::parse( $post->post_content );
		$parent   = isset( $input['parent_address'] ) ? trim( (string) $input['parent_address'] ) : '';
		$position = isset( $input['position'] ) ? (int) $input['position'] : -1;

		$at = self::resolve_position( $tree, $parent, $position );
		if ( is_wp_error( $at ) ) {
			return $at;
		}

		$next = $tree;
		foreach ( $blocks as $offset => $block ) {
			$next = Saddle_Blocks_Tree::insert( $next, $parent, $at + $offset, $block );
			if ( is_wp_error( $next ) ) {
				return $next;
			}
		}

		$count = self::persist_tree( $post, $next );
		if ( is_wp_error( $count ) ) {
			return $count;
		}

		$address = '' === $parent ? (string) $at : $parent . '.' . $at;
		Saddle_Log::record_action(
			'insert-block-pattern',
			$post->ID,
			sprintf(
				/* translators: 1: pattern name, 2: post ID, 3: address. */
				__( 'Inserted pattern "%1$s" into post #%2$d at %3$s.', 'saddle' ),
				$pattern,
				$post->ID,
				$address
			)
		);

		return array(
			'id'       => $post->ID,
			'inserted' => $address,
			'blocks'   => $count,
			'note'     => __( 'Addresses shift after edits — re-read the page before addressing other nodes.', 'saddle' ),
		);
	}

	/*
	---------------------------------------------------------------------
	 * Shared plumbing
	 * -------------------------------------------------------------------
	 */

	/**
	 * Attach applied-vs-ignored echo warnings to a successful write response.
	 * The write already landed — warnings tell the agent which of its style
	 * intentions did NOT take effect, so it can correct instead of assuming.
	 *
	 * @param array    $result   Ability response.
	 * @param string[] $warnings Echo warnings (possibly empty).
	 * @return array
	 */
	private static function with_warnings( array $result, array $warnings ) {
		if ( $warnings ) {
			$result['warnings'] = array_values( $warnings );
		}
		return $result;
	}

	/**
	 * Refuse builder-built posts: their layout belongs to the builder's own
	 * tools, and a native-block write would destroy it.
	 *
	 * @param WP_Post $post Target post.
	 * @return true|WP_Error
	 */
	private static function guard_native( $post ) {
		$builder = Saddle_Abilities::builder_signature( $post );
		if ( null === $builder ) {
			return true;
		}

		// Same rule as the content guard: name the Divi tools only when this
		// agent can call them, and say why when Divi isn't detected.
		$hint = __( 'Its layout is edited with the builder\'s own editor — tell the site owner instead of forcing the edit.', 'saddle' );
		if ( 'Divi 5' === $builder ) {
			if ( Saddle_Capabilities::is_callable_now( 'saddle/divi-get-page' ) ) {
				$hint = __( 'Use the saddle/divi-* tools for this page instead.', 'saddle' );
			} elseif ( ! Saddle_Divi::is_active() ) {
				$hint = Saddle_Divi::not_detected_hint();
			}
		}

		return new WP_Error(
			'saddle_builder_content',
			sprintf(
				/* translators: 1: post ID, 2: builder name. */
				__( 'Post #%1$d is built with %2$s, so the native block tools do not apply to it. ', 'saddle' ),
				$post->ID,
				$builder
			) . $hint,
			array( 'status' => 409 )
		);
	}

	/**
	 * Shared guard for the write abilities: a real post/page the user may
	 * edit, and content that is native (not builder-owned).
	 *
	 * @param array $input Ability input.
	 * @return WP_Post|WP_Error
	 */
	private static function edit_guard( array $input ) {
		$post = get_post( isset( $input['post_id'] ) ? (int) $input['post_id'] : 0 );
		if ( ! $post || ! in_array( $post->post_type, Saddle_Post_Types::content_types(), true ) ) {
			return new WP_Error( 'saddle_not_found', __( 'No post or page with that ID.', 'saddle' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'saddle_forbidden', __( 'You cannot edit this post.', 'saddle' ), array( 'status' => 403 ) );
		}

		$guarded = self::guard_native( $post );
		if ( is_wp_error( $guarded ) ) {
			return $guarded;
		}

		return $post;
	}

	/**
	 * Resolve an append/insert position against a parent's child count.
	 *
	 * @param array[] $tree     Block tree.
	 * @param string  $parent_address Parent address ('' = top level).
	 * @param int     $position Requested index (-1 = append).
	 * @return int|WP_Error
	 */
	private static function resolve_position( array $tree, $parent_address, $position ) {
		if ( '' === $parent_address ) {
			$sibling_count = count( $tree );
		} else {
			$parent_node = Saddle_Blocks_Tree::get( $tree, $parent_address );
			if ( ! $parent_node ) {
				/* translators: %s: block address, such as 0.1. */
				return new WP_Error( 'saddle_bad_address', sprintf( __( 'No block at address %s.', 'saddle' ), $parent_address ) );
			}
			$sibling_count = count( $parent_node['innerBlocks'] );
		}
		return ( $position < 0 ) ? $sibling_count : min( (int) $position, $sibling_count );
	}

	/**
	 * Adjust an address for the index shift caused by removing a node.
	 *
	 * @param string $removed Address that was removed.
	 * @param string $target  Address captured from the same snapshot.
	 * @return string Adjusted target.
	 */
	private static function adjust_after_removal( $removed, $target ) {
		if ( '' === $target ) {
			return $target;
		}
		$r     = explode( '.', $removed );
		$t     = explode( '.', $target );
		$level = count( $r ) - 1;

		if ( count( $t ) > $level
			&& array_slice( $t, 0, $level ) === array_slice( $r, 0, $level )
			&& (int) $t[ $level ] > (int) $r[ $level ] ) {
			$t[ $level ] = (string) ( (int) $t[ $level ] - 1 );
		}
		return implode( '.', $t );
	}

	/**
	 * Validate a tree and persist it — the single save path every write uses.
	 * An invalid tree never reaches the database.
	 *
	 * @param WP_Post $post Target post.
	 * @param array   $tree Block tree.
	 * @return int|WP_Error Total block count on success.
	 */
	private static function persist_tree( WP_Post $post, array $tree ) {
		$valid = Saddle_Blocks_Tree::validate( $tree );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$result = wp_update_post(
			array(
				'ID'           => $post->ID,
				// wp_update_post unslashes; serialized block JSON contains
				// backslash escapes that must survive the round trip.
				'post_content' => wp_slash( Saddle_Blocks_Tree::serialize( $tree ) ),
			),
			true
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return count( Saddle_Blocks_Tree::flatten( $tree ) );
	}
}
