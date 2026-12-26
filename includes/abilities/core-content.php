<?php
/**
 * Post, page, and media abilities (Saddle v0.1 content scope).
 *
 * Twenty-three abilities, all namespaced `saddle/` with DASH-separated ids (e.g.
 * `saddle/list-posts`) — core rejects underscores in ability names. The MCP
 * Adapter further exposes them to agents with the slash sanitized to a dash
 * (tool name `saddle-list-posts`). Each ability declares an explicit access
 * tier (via its permission_callback) and an explicit destructive flag (via
 * meta.annotations + the approval gate). Do not infer either from the callback
 * body — see CLAUDE.md.
 *
 * AUTHORIZATION IS TWO LAYERS, AND ONLY THE FIRST IS IN THE permission_callback.
 *
 * `Saddle_Capabilities::permission( $tier, $cap, $tool )` answers "may this
 * caller use this tool at all": an authenticated user, the site's access tier,
 * the generic WordPress capability, the per-tool switch and the global pause.
 * It deliberately does NOT answer "may this caller read THIS object", because
 * the read tier's capability is `read` — which every logged-in user holds,
 * a Subscriber included.
 *
 * That second question is `Saddle_Abilities::require_readable_post()` (below),
 * the single funnel every id-taking read calls FIRST, before touching the row:
 * `read_post` on the resolved object, plus a refusal for password-protected
 * content because Saddle returns raw `post_content`, which core only ever hands
 * out behind `edit_post`. Listings use `Saddle_Abilities::collection()`, which
 * drops rows the caller cannot `read_post`. Anything that reaches a specific
 * post another way is a bug.
 *
 * It lives on the execute path rather than in the gate on purpose. Core does
 * pass `$input` to `WP_Ability::check_permissions()` and accepts a `WP_Error`
 * back, but `Saddle_Capabilities::denial_reason()` and `is_callable_now()` —
 * which build `tools/list` and every refusal message an agent reads — are
 * input-free by construction, and a gate that answered "no" without naming
 * which of the two layers said so is what puts an agent into a retry loop.
 *
 * @package Saddle
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register the Saddle ability category. Hooked to
 * `wp_abilities_api_categories_init` (must run before abilities register).
 */
function saddle_register_ability_category() {
	wp_register_ability_category(
		'saddle',
		array(
			'label'       => __( 'Saddle', 'saddle' ),
			'description' => __( 'Approval-gated content operations exposed to AI agents by Saddle.', 'saddle' ),
		)
	);
}

/**
 * Register all content abilities. Hooked to `wp_abilities_api_init`.
 */
function saddle_register_abilities() {
	/*
	 * ---------------------------------------------------------------------
	 * General (read)
	 * ---------------------------------------------------------------------
	 */

	wp_register_ability(
		'saddle/get-site-info',
		array(
			'label'               => __( 'Get site info', 'saddle' ),
			'description'         => __( 'Returns orientation data about this WordPress site: name, tagline, URL, WordPress version, language, content counts (posts, pages, media), the current Saddle access tier, and the connected user. Read-only. Call this first to understand what the site contains before other operations.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'default'    => (object) array(),
				'properties' => array(),
			),
			'execute_callback'    => array( 'Saddle_Abilities', 'get_site_info' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'get-site-info' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	wp_register_ability(
		'saddle/self-check',
		array(
			'label'               => __( 'Check the connection', 'saddle' ),
			'description'         => __( 'Diagnoses this connection and the site setup around it. Returns how this agent signed in (application password or OAuth), the site\'s access level and the one in force for this agent, how many tools are withheld and why, the MCP transport, and a "problems" list where each entry says what is wrong and how to fix it, in words you can pass to the user. For an account that can manage the site it also checks whether the web server strips sign-in headers, which breaks OAuth agents like ChatGPT while pasted-key agents keep working; that check sends a test request to the site itself and can take a few seconds. Read-only. Call it when tools you expect are missing, or when the user says another agent cannot connect.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'default'    => (object) array(),
				'properties' => array(),
			),
			'execute_callback'    => array( 'Saddle_MCP_Diagnostics', 'agent_self_check' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'self-check' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	wp_register_ability(
		'saddle/get-instructions',
		array(
			'label'               => __( 'Get instructions', 'saddle' ),
			'description'         => __( 'Returns important context about this site and the site owner\'s instructions for AI agents. Call this first, before other actions, and follow the guidance it returns. The installed-plugin inventory is included only for admin-level credentials. Read-only.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'default'    => (object) array(),
				'properties' => array(),
			),
			'execute_callback'    => array( 'Saddle_Abilities', 'get_instructions' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'get-instructions' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	// Listings are authorized in two places, both in Saddle_Abilities: the
	// requested status is gated on the post type's edit_posts, and collection()
	// then drops every row the caller cannot read_post. See the two-layer note
	// at the top of this file.
	wp_register_ability(
		'saddle/search-content',
		array(
			'label'               => __( 'Search content', 'saddle' ),
			'description'         => __( 'Full-text search across posts, pages and the custom content types Saddle manages, by keyword. Returns matching items as summaries (id, type, title, slug, status, link, excerpt; pages also carry parent and menu order). Read-only. Use post_type to restrict to "post", "page", a type from saddle/list-post-types, or "any".', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'default'    => (object) array(),
				'required'   => array( 'query' ),
				'properties' => array(
					'query'     => array(
						'type'        => 'string',
						'description' => __( 'Search keywords.', 'saddle' ),
					),
					'post_type' => array(
						'type'        => 'string',
						'default'     => 'any',
						'description' => __( 'Restrict results to this type: "post", "page", a type from saddle/list-post-types, or "any".', 'saddle' ),
					),
					'per_page'  => saddle_per_page_schema(),
					'page'      => saddle_page_schema(),
				),
			),
			'execute_callback'    => array( 'Saddle_Abilities', 'search_content' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'search-content' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	wp_register_ability(
		'saddle/list-post-types',
		array(
			'label'               => __( 'List content types', 'saddle' ),
			'description'         => __( 'Lists the content types Saddle can read and write on this site: posts, pages, and custom types such as products, events or docs. For each: its name, labels, whether it is hierarchical and uses the block editor, what it supports, its taxonomies, how many are published, and which tools reach it. Custom types are handled by the post tools with a post_type argument. Read-only.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'default'    => (object) array(),
				'properties' => array(),
			),
			'execute_callback'    => array( 'Saddle_Abilities', 'list_post_types' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'list-post-types' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	/*
	 * ---------------------------------------------------------------------
	 * Posts
	 * ---------------------------------------------------------------------
	 */

	// Listings are authorized in two places, both in Saddle_Abilities: the
	// requested status is gated on the post type's edit_posts, and collection()
	// then drops every row the caller cannot read_post. See the two-layer note
	// at the top of this file.
	wp_register_ability(
		'saddle/list-posts',
		array(
			'label'               => __( 'List posts', 'saddle' ),
			'description'         => __( 'Lists posts as summaries (id, title, slug, status, author, date, link, excerpt). Read-only. Supports filtering by status, author, category, and search term, plus pagination via per_page/page. Pass post_type to list a custom content type from saddle/list-post-types instead.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'default'    => (object) array(),
				'properties' => array(
					'status'      => saddle_status_schema(),
					'search'      => array(
						'type'        => 'string',
						'description' => __( 'Optional keyword filter.', 'saddle' ),
					),
					'author'      => array(
						'type'        => 'integer',
						'description' => __( 'Filter by author user ID.', 'saddle' ),
					),
					'category_id' => array(
						'type'        => 'integer',
						'description' => __( 'Filter by category term ID.', 'saddle' ),
					),
					'parent'      => array(
						'type'        => 'integer',
						'description' => __( 'Filter by parent ID (hierarchical custom types only).', 'saddle' ),
					),
					'post_type'   => saddle_post_type_schema(),
					'orderby'     => array(
						'type'    => 'string',
						'enum'    => array( 'date', 'modified', 'title', 'ID' ),
						'default' => 'date',
					),
					'order'       => array(
						'type'    => 'string',
						'enum'    => array( 'ASC', 'DESC' ),
						'default' => 'DESC',
					),
					'per_page'    => saddle_per_page_schema(),
					'page'        => saddle_page_schema(),
				),
			),
			'execute_callback'    => array( 'Saddle_Abilities', 'list_posts' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'list-posts' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	// The permission_callback below gates the TOOL. The TARGET is authorized by
	// require_readable_post(), called first in get_post(). See the two-layer
	// note at the top of this file.
	wp_register_ability(
		'saddle/get-post',
		array(
			'label'               => __( 'Get post', 'saddle' ),
			'description'         => __( 'Returns a single post in full: title, content, excerpt, status, slug, author, dates, categories, tags, featured image, discussion settings, and custom fields (meta). Read-only. For an item of a custom content type, pass its post_type.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => saddle_with_post_type( saddle_id_schema( __( 'The post ID.', 'saddle' ) ) ),
			'execute_callback'    => array( 'Saddle_Abilities', 'get_post' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'get-post' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	wp_register_ability(
		'saddle/create-post',
		array(
			'label'               => __( 'Create post', 'saddle' ),
			'description'         => __( 'Creates a new post and returns its id and summary. Additive (non-destructive). Accepts title, content, excerpt, status (draft/publish/pending/private), slug, author, date, category_ids, tags, featured_media, discussion settings, and custom fields via "meta". Defaults to draft status. Pass post_type to create an item of a custom content type from saddle/list-post-types; its own taxonomies go in "terms".', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => saddle_with_post_type( saddle_writable_schema( 'post', false ) ),
			'execute_callback'    => array( 'Saddle_Abilities', 'create_post' ),
			'permission_callback' => Saddle_Capabilities::permission( 'write', 'edit_posts', 'create-post' ),
			'meta'                => saddle_ability_meta( false, false, false, 'write' ),
		)
	);

	wp_register_ability(
		'saddle/update-post',
		array(
			'label'               => __( 'Update post', 'saddle' ),
			'description'         => __( 'Updates an existing post by id. Only the fields you pass are changed; omitted fields are left untouched. Accepts the same fields as create-post, including slug, author, and custom fields via "meta" (null deletes a key). WordPress stores a revision, so changes are recoverable (non-destructive). Returns the updated summary. For an item of a custom content type, pass its post_type.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => saddle_with_post_type( saddle_writable_schema( 'post', true ) ),
			'execute_callback'    => array( 'Saddle_Abilities', 'update_post' ),
			'permission_callback' => Saddle_Capabilities::permission( 'write', 'edit_posts', 'update-post' ),
			'meta'                => saddle_ability_meta( false, false, true, 'write' ),
		)
	);

	wp_register_ability(
		'saddle/delete-post',
		array(
			'label'               => __( 'Delete post', 'saddle' ),
			'description'         => __( 'Deletes a post. DESTRUCTIVE: it runs through a two-step confirmation. The first call returns a preview and a confirm_token without changing anything; call again with confirm_token to execute. Without "force" the post is trashed (recoverable); with force=true it is permanently deleted (not recoverable). A post already in the trash answers at once, with no preview; pass force=true to delete it for good. For an item of a custom content type, pass its post_type.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => saddle_with_post_type( saddle_delete_schema( __( 'The post ID to delete.', 'saddle' ), true ) ),
			'execute_callback'    => array( 'Saddle_Abilities', 'delete_post' ),
			'permission_callback' => Saddle_Capabilities::permission( 'write', 'delete_posts', 'delete-post' ),
			'meta'                => saddle_ability_meta( false, true, false, 'write' ),
		)
	);

	// The permission_callback below gates the TOOL. The TARGET is authorized by
	// require_readable_post(), called first in list_post_revisions(), which then
	// additionally requires edit_post — revisions are the edit history, not the
	// published artifact. See the two-layer note at the top of this file.
	wp_register_ability(
		'saddle/list-post-revisions',
		array(
			'label'               => __( 'List post revisions', 'saddle' ),
			'description'         => __( 'Lists the stored revisions of a post or page (id, author, date, title). Read-only. Restoring a revision is not available in this version.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => saddle_id_schema( __( 'The post or page ID.', 'saddle' ) ),
			'execute_callback'    => array( 'Saddle_Abilities', 'list_post_revisions' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'list-post-revisions' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	/*
	 * ---------------------------------------------------------------------
	 * Pages
	 * ---------------------------------------------------------------------
	 */

	// Listings are authorized in two places, both in Saddle_Abilities: the
	// requested status is gated on the post type's edit_posts, and collection()
	// then drops every row the caller cannot read_post. See the two-layer note
	// at the top of this file.
	wp_register_ability(
		'saddle/list-pages',
		array(
			'label'               => __( 'List pages', 'saddle' ),
			'description'         => __( 'Lists pages as summaries (id, title, slug, status, parent, menu order, author, date, link, excerpt). Read-only. Supports status filtering and pagination. A parent of 0 means a top-level page; a draft may have an empty slug until it is published.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'default'    => (object) array(),
				'properties' => array(
					'status'   => saddle_status_schema(),
					'search'   => array(
						'type'        => 'string',
						'description' => __( 'Optional keyword filter.', 'saddle' ),
					),
					'parent'   => array(
						'type'        => 'integer',
						'description' => __( 'Filter by parent page ID.', 'saddle' ),
					),
					'per_page' => saddle_per_page_schema(),
					'page'     => saddle_page_schema(),
				),
			),
			'execute_callback'    => array( 'Saddle_Abilities', 'list_pages' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'list-pages' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	// The permission_callback below gates the TOOL. The TARGET is authorized by
	// require_readable_post(), called first in get_page(). See the two-layer
	// note at the top of this file.
	wp_register_ability(
		'saddle/get-page',
		array(
			'label'               => __( 'Get page', 'saddle' ),
			'description'         => __( 'Returns a single page in full: title, content, excerpt, status, slug, author, dates, page template, parent, menu order, featured image, discussion settings, and custom fields (meta). Read-only.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => saddle_id_schema( __( 'The page ID.', 'saddle' ) ),
			'execute_callback'    => array( 'Saddle_Abilities', 'get_page' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'get-page' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	wp_register_ability(
		'saddle/create-page',
		array(
			'label'               => __( 'Create page', 'saddle' ),
			'description'         => __( 'Creates a new page and returns its id and summary. Additive (non-destructive). Accepts title, content, excerpt, status, slug, author, date, page template, parent, menu_order, featured_media, discussion settings, and custom fields via "meta". Defaults to draft status.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => saddle_writable_schema( 'page', false ),
			'execute_callback'    => array( 'Saddle_Abilities', 'create_page' ),
			'permission_callback' => Saddle_Capabilities::permission( 'write', 'edit_pages', 'create-page' ),
			'meta'                => saddle_ability_meta( false, false, false, 'write' ),
		)
	);

	wp_register_ability(
		'saddle/update-page',
		array(
			'label'               => __( 'Update page', 'saddle' ),
			'description'         => __( 'Updates an existing page by id. Only the fields you pass are changed. Accepts the same fields as create-page, including slug, author, and custom fields via "meta" (null deletes a key). WordPress stores a revision, so changes are recoverable (non-destructive). Returns the updated summary.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => saddle_writable_schema( 'page', true ),
			'execute_callback'    => array( 'Saddle_Abilities', 'update_page' ),
			'permission_callback' => Saddle_Capabilities::permission( 'write', 'edit_pages', 'update-page' ),
			'meta'                => saddle_ability_meta( false, false, true, 'write' ),
		)
	);

	wp_register_ability(
		'saddle/delete-page',
		array(
			'label'               => __( 'Delete page', 'saddle' ),
			'description'         => __( 'Deletes a page. DESTRUCTIVE: it needs a two-step confirmation (preview + confirm_token). Without "force" the page is trashed (recoverable); with force=true it is permanently deleted. A page already in the trash answers at once, with no preview; pass force=true to delete it for good.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => saddle_delete_schema( __( 'The page ID to delete.', 'saddle' ), true ),
			'execute_callback'    => array( 'Saddle_Abilities', 'delete_page' ),
			'permission_callback' => Saddle_Capabilities::permission( 'write', 'delete_pages', 'delete-page' ),
			'meta'                => saddle_ability_meta( false, true, false, 'write' ),
		)
	);

	/*
	 * ---------------------------------------------------------------------
	 * Media
	 * ---------------------------------------------------------------------
	 */

	// Listings are authorized in two places, both in Saddle_Abilities: the
	// requested status is gated on the post type's edit_posts, and collection()
	// then drops every row the caller cannot read_post. See the two-layer note
	// at the top of this file.
	wp_register_ability(
		'saddle/list-media',
		array(
			'label'               => __( 'List media', 'saddle' ),
			'description'         => __( 'Lists media library items as summaries (id, title, mime type, URL, date, attached post, and media tags when assigned). Read-only. Supports filtering by mime type, parent, source ("unsplash" lists everything imported from Unsplash, with the total count), and tag (a media-tag name — Unsplash imports are auto-tagged), plus pagination.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'default'    => (object) array(),
				'properties' => array(
					'search'    => array(
						'type'        => 'string',
						'description' => __( 'Optional keyword filter.', 'saddle' ),
					),
					'mime_type' => array(
						'type'        => 'string',
						'description' => __( 'Filter by MIME type or prefix, e.g. "image" or "image/png".', 'saddle' ),
					),
					'parent'    => array(
						'type'        => 'integer',
						'description' => __( 'Filter by the post the media is attached to.', 'saddle' ),
					),
					'source'    => array(
						'type'        => 'string',
						'enum'        => array( 'unsplash' ),
						'description' => __( 'Only media imported from this source. "unsplash" answers what was downloaded from Unsplash and how many.', 'saddle' ),
					),
					'tag'       => array(
						'type'        => 'string',
						'description' => __( 'Only media assigned this media tag (matched case-insensitively). Unsplash imports are auto-tagged with the photo\'s Unsplash tags plus any tags passed at import.', 'saddle' ),
					),
					'per_page'  => saddle_per_page_schema(),
					'page'      => saddle_page_schema(),
				),
			),
			'execute_callback'    => array( 'Saddle_Abilities', 'list_media' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'list-media' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	// The permission_callback below gates the TOOL. The TARGET is authorized by
	// require_readable_post(), called first in get_media() — read_post against
	// the attachment, which resolves an `inherit` status through post_parent, so
	// an upload on a draft or private post is refused. See the two-layer note at
	// the top of this file.
	wp_register_ability(
		'saddle/get-media',
		array(
			'label'               => __( 'Get media', 'saddle' ),
			'description'         => __( 'Returns a single media item in full: URL, MIME type, alt text, caption, description, available image sizes, and the post it is attached to. Read-only.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => saddle_id_schema( __( 'The attachment ID.', 'saddle' ) ),
			'execute_callback'    => array( 'Saddle_Abilities', 'get_media' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'get-media' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	wp_register_ability(
		'saddle/upload-media',
		array(
			'label'               => __( 'Upload media', 'saddle' ),
			'description'         => __( 'Adds a file to the media library and returns the new attachment id and URL. Pass EITHER source_url (the site downloads that one URL, nothing else) OR data: the file itself, base64-encoded, with a filename. Use data when the file has no public URL, such as an image you generated or one on the user\'s computer. For a local file larger than a few kilobytes, an agent that can run a shell command should use create-upload-link instead, because data has to be written out in full. WordPress checks that the file\'s content matches its extension and that the type is allowed on this site. Additive (non-destructive). Optionally set title, alt text, caption, description, and the post to attach it to.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'source_url'  => array(
						'type'        => 'string',
						'format'      => 'uri',
						'description' => __( 'Publicly reachable URL of the file to download. Use this or data, not both.', 'saddle' ),
					),
					'data'        => array(
						'type'        => 'string',
						'description' => __( 'The file itself, base64-encoded. A "data:<type>;base64," prefix is accepted. Requires filename. Use this or source_url, not both.', 'saddle' ),
					),
					'filename'    => array(
						'type'        => 'string',
						'description' => __( 'The stored filename, with extension. Required with data; with source_url it overrides the name taken from the URL.', 'saddle' ),
					),
					'title'       => array( 'type' => 'string' ),
					'alt'         => array( 'type' => 'string' ),
					'caption'     => array( 'type' => 'string' ),
					'description' => array( 'type' => 'string' ),
					'post_id'     => array(
						'type'        => 'integer',
						'description' => __( 'Attach the media to this post/page ID.', 'saddle' ),
					),
				),
			),
			'execute_callback'    => array( 'Saddle_Abilities', 'upload_media' ),
			'permission_callback' => Saddle_Capabilities::permission( 'write', 'upload_files', 'upload-media' ),
			'meta'                => saddle_ability_meta( false, false, false, 'write', true ),
		)
	);

	wp_register_ability(
		'saddle/create-upload-link',
		array(
			'label'               => __( 'Create upload link', 'saddle' ),
			'description'         => __( 'Returns a single-use address for sending one local file straight to the media library. For an agent that can run a shell command: use it instead of upload-media "data" for any file on the user\'s computer larger than a few kilobytes. Pass the filename and its exact size in bytes, then run the returned command, an HTTP PUT of the raw file with no extra headers. The answer to that PUT is the new media item (id and URL). The address works once and expires in 10 minutes; if the upload fails, ask for a new one. WordPress checks that the file\'s content matches its extension and that the type is allowed on this site. Additive (non-destructive). Optionally set title, alt text, caption, description, and the post to attach it to. If you cannot run commands, use upload-media.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'required'   => array( 'filename', 'size' ),
				'properties' => array(
					'filename'    => array(
						'type'        => 'string',
						'description' => __( 'The stored filename, with extension, e.g. "hero.png".', 'saddle' ),
					),
					'size'        => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'The file\'s exact size in bytes. The upload is refused if the size sent differs.', 'saddle' ),
					),
					'title'       => array( 'type' => 'string' ),
					'alt'         => array( 'type' => 'string' ),
					'caption'     => array( 'type' => 'string' ),
					'description' => array( 'type' => 'string' ),
					'post_id'     => array(
						'type'        => 'integer',
						'description' => __( 'Attach the media to this post/page ID.', 'saddle' ),
					),
				),
			),
			'execute_callback'    => array( 'Saddle_Upload_Link', 'create' ),
			'permission_callback' => Saddle_Capabilities::permission( 'write', 'upload_files', 'create-upload-link' ),
			'meta'                => saddle_ability_meta( false, false, false, 'write' ),
		)
	);

	wp_register_ability(
		'saddle/update-media',
		array(
			'label'               => __( 'Update media metadata', 'saddle' ),
			'description'         => __( 'Updates a media item\'s metadata (title, alt text, caption, description) by id. Does not replace the file. Non-destructive. Returns the updated summary.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => array(
				'type'       => 'object',
				'required'   => array( 'id' ),
				'properties' => array(
					'id'          => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'The attachment ID.', 'saddle' ),
					),
					'title'       => array( 'type' => 'string' ),
					'alt'         => array( 'type' => 'string' ),
					'caption'     => array( 'type' => 'string' ),
					'description' => array( 'type' => 'string' ),
				),
			),
			'execute_callback'    => array( 'Saddle_Abilities', 'update_media' ),
			'permission_callback' => Saddle_Capabilities::permission( 'write', 'upload_files', 'update-media' ),
			'meta'                => saddle_ability_meta( false, false, true, 'write' ),
		)
	);

	wp_register_ability(
		'saddle/delete-media',
		array(
			'label'               => __( 'Delete media', 'saddle' ),
			'description'         => __( 'Deletes a media item and its files. DESTRUCTIVE and NOT RECOVERABLE — attachments have no trash state in WordPress, so deletion is permanent. Two-step confirmation required (preview + confirm_token).', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => saddle_delete_schema( __( 'The attachment ID to delete.', 'saddle' ), false ),
			'execute_callback'    => array( 'Saddle_Abilities', 'delete_media' ),
			'permission_callback' => Saddle_Capabilities::permission( 'write', 'delete_posts', 'delete-media' ),
			'meta'                => saddle_ability_meta( false, true, false, 'write' ),
		)
	);

	/*
	 * ---------------------------------------------------------------------
	 * Taxonomies (categories & tags)
	 * ---------------------------------------------------------------------
	 */

	wp_register_ability(
		'saddle/list-categories',
		array(
			'label'               => __( 'List categories', 'saddle' ),
			'description'         => __( 'Lists post categories as summaries (id, name, slug, parent, post count, description). Read-only. Supports search and pagination.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => saddle_list_terms_schema(),
			'execute_callback'    => array( 'Saddle_Abilities', 'list_categories' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'list-categories' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	wp_register_ability(
		'saddle/create-category',
		array(
			'label'               => __( 'Create category', 'saddle' ),
			'description'         => __( 'Creates a post category and returns it. Additive (non-destructive). Accepts name (required), slug, parent category id, and description.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => saddle_create_term_schema( true ),
			'execute_callback'    => array( 'Saddle_Abilities', 'create_category' ),
			'permission_callback' => Saddle_Capabilities::permission( 'write', 'manage_categories', 'create-category' ),
			'meta'                => saddle_ability_meta( false, false, false, 'write' ),
		)
	);

	wp_register_ability(
		'saddle/list-tags',
		array(
			'label'               => __( 'List tags', 'saddle' ),
			'description'         => __( 'Lists post tags as summaries (id, name, slug, post count, description). Read-only. Supports search and pagination.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => saddle_list_terms_schema(),
			'execute_callback'    => array( 'Saddle_Abilities', 'list_tags' ),
			'permission_callback' => Saddle_Capabilities::permission( 'read', 'read', 'list-tags' ),
			'meta'                => saddle_ability_meta( true, false, true, 'read' ),
		)
	);

	wp_register_ability(
		'saddle/create-tag',
		array(
			'label'               => __( 'Create tag', 'saddle' ),
			'description'         => __( 'Creates a post tag and returns it. Additive (non-destructive). Accepts name (required), slug, and description.', 'saddle' ),
			'category'            => 'saddle',
			'input_schema'        => saddle_create_term_schema( false ),
			'execute_callback'    => array( 'Saddle_Abilities', 'create_tag' ),
			'permission_callback' => Saddle_Capabilities::permission( 'write', 'manage_categories', 'create-tag' ),
			'meta'                => saddle_ability_meta( false, false, false, 'write' ),
		)
	);
}

/*
=========================================================================
 * Schema helpers
 * =========================================================================
 */

/**
 * Build the `meta` array for an ability with explicit annotations.
 *
 * The tier is stored explicitly under meta.saddle.tier so the capability
 * catalog (and the admin UI's Capability Map) can introspect it without parsing
 * the permission_callback closure. Per CLAUDE.md, tier is declared, not inferred.
 *
 * @param bool   $is_readonly Whether the ability only reads.
 * @param bool   $destructive Whether the ability may destroy data.
 * @param bool   $idempotent  Whether repeated identical calls are no-ops.
 * @param string $tier        Minimum access tier ('read'|'write'|'admin').
 * @param bool   $open_world  Whether the ability reaches outside the site
 *                            (an external API, a remote URL). Default false.
 * @return array
 */
function saddle_ability_meta( $is_readonly, $destructive, $idempotent, $tier = 'read', $open_world = false ) {
	return array(
		'show_in_rest' => true,
		// Not public: `mcp.public` only means "serve this on the MCP Adapter's
		// shared default server", which has no transport gate. Saddle's own
		// server lists its tools by name (#86, #219).
		'mcp'          => array( 'public' => false ),
		'saddle'       => array( 'tier' => $tier ),
		'annotations'  => array(
			'readonly'      => (bool) $is_readonly,
			'destructive'   => (bool) $destructive,
			'idempotent'    => (bool) $idempotent,
			// MCP's openWorldHint, under its MCP name (core has no equivalent
			// key; the adapter passes this one through as-is). False for tools
			// that act on the owner's own site only; true for the few that
			// reach outside it (#267).
			'openWorldHint' => (bool) $open_world,
		),
	);
}

/**
 * Register an ability unless one of the same name already exists.
 *
 * For the integration and builder tools that an older add-on may still
 * register under the same `saddle/` name (tool names are a public API and
 * never change). Callers hook at `wp_abilities_api_init` priority 30, after
 * the add-on's priority 20, so the existing copy wins without a duplicate
 * registration notice and the tool list stays identical either way.
 *
 * @param string $name Ability name.
 * @param array  $args Arguments for wp_register_ability().
 * @return WP_Ability|null The registered ability, or null when skipped.
 */
function saddle_register_ability_once( $name, array $args ) {
	$exists = function_exists( 'wp_has_ability' )
		? wp_has_ability( $name )
		: WP_Abilities_Registry::get_instance()->is_registered( $name );

	if ( $exists ) {
		return null;
	}

	return wp_register_ability( $name, $args );
}

/**
 * Schema for a term-listing ability (categories/tags).
 *
 * @return array
 */
function saddle_list_terms_schema() {
	return array(
		'type'       => 'object',
		'default'    => (object) array(),
		'properties' => array(
			'search'     => array(
				'type'        => 'string',
				'description' => __( 'Optional keyword filter.', 'saddle' ),
			),
			'hide_empty' => array(
				'type'        => 'boolean',
				'default'     => false,
				'description' => __( 'Exclude terms that have no posts.', 'saddle' ),
			),
			'per_page'   => saddle_per_page_schema(),
			'page'       => saddle_page_schema(),
		),
	);
}

/**
 * Schema for a term-creation ability.
 *
 * @param bool $with_parent Whether a parent term id applies (categories).
 * @return array
 */
function saddle_create_term_schema( $with_parent ) {
	$props = array(
		'name'        => array(
			'type'        => 'string',
			'description' => __( 'The term name (required).', 'saddle' ),
		),
		'slug'        => array( 'type' => 'string' ),
		'description' => array( 'type' => 'string' ),
	);

	if ( $with_parent ) {
		$props['parent'] = array(
			'type'        => 'integer',
			'description' => __( 'Parent category term ID.', 'saddle' ),
		);
	}

	return array(
		'type'       => 'object',
		'required'   => array( 'name' ),
		'properties' => $props,
	);
}

/**
 * Reusable per_page schema fragment.
 *
 * @return array
 */
function saddle_per_page_schema() {
	return array(
		'type'        => 'integer',
		'minimum'     => 1,
		'maximum'     => 100,
		'default'     => 20,
		'description' => __( 'Results per page (1–100).', 'saddle' ),
	);
}

/**
 * Reusable page schema fragment.
 *
 * @return array
 */
function saddle_page_schema() {
	return array(
		'type'        => 'integer',
		'minimum'     => 1,
		'default'     => 1,
		'description' => __( 'Page number of results.', 'saddle' ),
	);
}

/**
 * Reusable status-filter schema fragment.
 *
 * @return array
 */
function saddle_status_schema() {
	return array(
		'type'        => 'string',
		'enum'        => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash', 'any' ),
		'default'     => 'any',
		'description' => __( 'Filter by post status.', 'saddle' ),
	);
}

/**
 * The optional post_type property of the post tools (#137).
 *
 * @return array
 */
function saddle_post_type_schema() {
	return array(
		'type'        => 'string',
		'default'     => 'post',
		'description' => __( 'Optional. A custom content type from saddle/list-post-types (e.g. "product"). Omit for ordinary posts.', 'saddle' ),
	);
}

/**
 * Add the optional post_type property to a post tool's schema.
 *
 * @param array $schema Input schema.
 * @return array
 */
function saddle_with_post_type( array $schema ) {
	$schema['properties']['post_type'] = saddle_post_type_schema();
	return $schema;
}

/**
 * Schema for an ability that needs only a required integer `id`.
 *
 * @param string $description Description for the id field.
 * @return array
 */
function saddle_id_schema( $description ) {
	return array(
		'type'       => 'object',
		'required'   => array( 'id' ),
		'properties' => array(
			'id' => array(
				'type'        => 'integer',
				'minimum'     => 1,
				'description' => $description,
			),
		),
	);
}

/**
 * Schema for a destructive delete ability (id + confirm_token, optional force).
 *
 * @param string $id_description Description for the id field.
 * @param bool   $supports_force Whether a `force` (permanent) flag applies.
 * @return array
 */
function saddle_delete_schema( $id_description, $supports_force ) {
	$props = array(
		'id'            => array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => $id_description,
		),
		'confirm_token' => array(
			'type'        => 'string',
			'description' => __( 'The single-use token returned by the preview call. Omit on the first call to receive a preview.', 'saddle' ),
		),
	);

	if ( $supports_force ) {
		$props['force'] = array(
			'type'        => 'boolean',
			'default'     => false,
			'description' => __( 'If true, permanently delete instead of moving to trash.', 'saddle' ),
		);
	}

	return array(
		'type'       => 'object',
		'required'   => array( 'id' ),
		'properties' => $props,
	);
}

/**
 * Schema for create/update abilities on posts or pages.
 *
 * @param string $type      'post' or 'page'.
 * @param bool   $is_update Whether this is an update (id required) vs create.
 * @return array
 */
function saddle_writable_schema( $type, $is_update ) {
	$props = array(
		'title'          => array(
			'type'        => 'string',
			'description' => __( 'The title.', 'saddle' ),
		),
		'content'        => array(
			'type'        => 'string',
			'description' => __( 'The body content (HTML or blocks).', 'saddle' ),
		),
		'excerpt'        => array( 'type' => 'string' ),
		'status'         => array(
			'type'        => 'string',
			'enum'        => array( 'draft', 'publish', 'pending', 'private', 'future' ),
			'description' => __( 'Publication status. Defaults to draft on create.', 'saddle' ),
		),
		'slug'           => array( 'type' => 'string' ),
		'author'         => array(
			'type'        => 'integer',
			'description' => __( 'Author user ID.', 'saddle' ),
		),
		'date'           => array(
			'type'        => 'string',
			'description' => __( 'Publish date in site time, "YYYY-MM-DD HH:MM:SS".', 'saddle' ),
		),
		'comment_status' => array(
			'type' => 'string',
			'enum' => array( 'open', 'closed' ),
		),
		'ping_status'    => array(
			'type' => 'string',
			'enum' => array( 'open', 'closed' ),
		),
		'featured_media' => array(
			'type'        => 'integer',
			'description' => __( 'Attachment ID to set as the featured image.', 'saddle' ),
		),
		'meta'           => array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'description'          => __( 'Custom fields (post meta) as key/value pairs. Values may be strings, numbers, booleans, or arrays; pass null as a value to delete that key. Keys starting with an underscore are protected — writable only when the owning plugin registered them as editable. Denied keys are skipped and reported back in "meta_denied"; the rest of the request still applies.', 'saddle' ),
		),
		'terms'          => array(
			'type'                 => 'object',
			'additionalProperties' => array(
				'type'  => 'array',
				'items' => array( 'type' => array( 'integer', 'string' ) ),
			),
			'description'          => __( 'Terms by taxonomy, for taxonomies other than categories and tags, e.g. {"product_cat": [12, 15]}. Each list replaces the item\'s terms in that taxonomy; term IDs, or names for non-hierarchical taxonomies (created if missing). saddle/list-post-types lists each type\'s taxonomies. Taxonomies the item\'s type doesn\'t use, or this account may not assign, are skipped and reported in "terms_denied".', 'saddle' ),
		),
	);

	if ( 'post' === $type ) {
		$props['category_ids'] = array(
			'type'        => 'array',
			'items'       => array( 'type' => 'integer' ),
			'description' => __( 'Category term IDs to assign.', 'saddle' ),
		);
		$props['tags']         = array(
			'type'        => 'array',
			'items'       => array( 'type' => 'string' ),
			'description' => __( 'Tag names to assign (created if missing).', 'saddle' ),
		);
		$props['parent']       = array(
			'type'        => 'integer',
			'description' => __( 'Parent item ID (hierarchical custom types only; ignored for posts).', 'saddle' ),
		);
		$props['menu_order']   = array(
			'type'        => 'integer',
			'description' => __( 'Ordering value among siblings (hierarchical custom types only).', 'saddle' ),
		);
	} else {
		$props['template']   = array(
			'type'        => 'string',
			'description' => __( 'Page template filename, e.g. "template-full.php".', 'saddle' ),
		);
		$props['parent']     = array(
			'type'        => 'integer',
			'description' => __( 'Parent page ID.', 'saddle' ),
		);
		$props['menu_order'] = array(
			'type'        => 'integer',
			'description' => __( 'Ordering value among sibling pages.', 'saddle' ),
		);
	}

	$schema = array(
		'type'       => 'object',
		'properties' => $props,
	);

	if ( $is_update ) {
		$props['id']            = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => __( 'The ID to update.', 'saddle' ),
		);
		$props['confirm_token'] = array(
			'type'        => 'string',
			'description' => __( 'Single-use token returned by a publishing preview. Repeat the same arguments with this token to confirm.', 'saddle' ),
		);
		$schema['properties']   = $props;
		$schema['required']     = array( 'id' );
	}

	return $schema;
}

/*
=========================================================================
 * Execute callbacks
 *
 * Tier and capability enforcement happen in each ability's permission_callback
 * (see Saddle_Capabilities). Destructive callbacks route their mutation through
 * Saddle_Approval::gate(). These methods assume permission has already passed.
 * =========================================================================
 */

/**
 * Implementations for the content abilities.
 */
class Saddle_Abilities {

	/**
	 * Normalize ability input to an array.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	private static function args( $input ) {
		return is_array( $input ) ? $input : array();
	}

	/**
	 * Validate and extract a required positive integer ID.
	 *
	 * @param array  $input Input array.
	 * @param string $key   Key to read.
	 * @return int|WP_Error
	 */
	private static function require_id( array $input, $key = 'id' ) {
		if ( ! isset( $input[ $key ] ) || ! is_numeric( $input[ $key ] ) ) {
			return new WP_Error(
				'saddle_missing_' . $key,
				sprintf(
					/* translators: %s: field name. */
					__( 'A numeric "%s" is required.', 'saddle' ),
					$key
				),
				array( 'status' => 400 )
			);
		}
		$id = (int) $input[ $key ];
		if ( $id < 1 ) {
			return new WP_Error(
				'saddle_invalid_' . $key,
				sprintf(
					/* translators: %s: field name. */
					__( 'The "%s" must be a positive integer.', 'saddle' ),
					$key
				),
				array( 'status' => 400 )
			);
		}
		return $id;
	}

	/**
	 * Standard 403 for per-object authorization failures.
	 *
	 * @param string|null $msg Optional message.
	 * @return WP_Error
	 */
	private static function forbidden( $msg = null ) {
		return new WP_Error(
			'saddle_forbidden',
			$msg ? $msg : __( 'You do not have permission to do that with this item.', 'saddle' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Enforce the meta capabilities that wp_insert_post()/wp_update_post() do
	 * not check themselves: editing a specific object, publishing, and assigning
	 * content to another author. The tier + generic-cap check in the
	 * permission_callback is necessary but not sufficient.
	 *
	 * @param string $type          Post type (post, page or a managed custom type).
	 * @param array  $input         Writable input.
	 * @param int    $current_owner Author compared against (existing author on
	 *                              update; current user on create).
	 * @param int    $id            Post id being edited, or 0 on create.
	 * @return true|WP_Error
	 */
	private static function authorize_write( $type, array $input, $current_owner, $id ) {
		// The type's own capabilities: publish_pages for pages, publish_posts
		// for posts, and whatever a custom type maps them to (#137). The tool's
		// permission_callback only proved the generic edit_posts.
		$caps = get_post_type_object( $type )->cap;

		if ( $id > 0 && ! current_user_can( 'edit_post', $id ) ) {
			return self::forbidden( __( 'You do not have permission to edit this item.', 'saddle' ) );
		}

		if ( 0 === $id && ! current_user_can( $caps->create_posts ) ) {
			return self::forbidden( __( 'You do not have permission to create this kind of content.', 'saddle' ) );
		}

		if ( isset( $input['status'] ) && in_array( sanitize_key( (string) $input['status'] ), array( 'publish', 'future' ), true ) ) {
			if ( ! current_user_can( $caps->publish_posts ) ) {
				return self::forbidden( __( 'You do not have permission to publish content.', 'saddle' ) );
			}
		}

		if ( isset( $input['author'] ) && (int) $input['author'] !== (int) $current_owner ) {
			if ( ! current_user_can( $caps->edit_others_posts ) ) {
				return self::forbidden( __( 'You do not have permission to assign content to another user.', 'saddle' ) );
			}
		}

		return true;
	}

	/**
	 * Refuse a create or update that names an author, term, featured image or
	 * parent this site does not have, before anything is saved (#533).
	 *
	 * Core says nothing about any of them: it saves an unknown author or parent
	 * as given, and skips an unknown term id, which on an update also takes the
	 * item's other terms away, as a file that is not an image takes away its
	 * featured image. Runs after authorize_write(), so an account that may not
	 * set the author is told that and not which accounts exist.
	 *
	 * Term names are not checked here: "tags" and "terms" create or report them.
	 *
	 * @param string $type  Post type.
	 * @param array  $input Writable input.
	 * @return true|WP_Error
	 */
	private static function refuse_unknown( $type, array $input ) {
		if ( ! empty( $input['author'] ) && ! get_userdata( (int) $input['author'] ) ) {
			return self::unknown(
				'author',
				/* translators: %d: user ID. */
				sprintf( __( 'No user with ID %d.', 'saddle' ), $input['author'] ),
				Saddle_Capabilities::is_callable_now( 'saddle/list-users' )
					? __( 'saddle/list-users lists the accounts.', 'saddle' )
					: __( 'Ask the site owner for the right ID, or leave "author" out.', 'saddle' )
			);
		}

		$ids = array();
		if ( 'post' === $type && isset( $input['category_ids'] ) && is_array( $input['category_ids'] ) ) {
			$ids['category'] = $input['category_ids'];
		}
		if ( isset( $input['terms'] ) && is_array( $input['terms'] ) ) {
			foreach ( $input['terms'] as $taxonomy => $terms ) {
				$taxonomy = sanitize_key( (string) $taxonomy );
				// A taxonomy that can't be set is reported in "terms_denied".
				if ( is_array( $terms ) && self::can_assign_terms( $type, $taxonomy ) ) {
					$ids[ $taxonomy ] = array_merge( isset( $ids[ $taxonomy ] ) ? $ids[ $taxonomy ] : array(), array_filter( $terms, 'is_numeric' ) );
				}
			}
		}
		$lists = array(
			'category' => __( 'saddle/list-categories lists them.', 'saddle' ),
			'post_tag' => __( 'saddle/list-tags lists them.', 'saddle' ),
		);
		foreach ( $ids as $taxonomy => $terms ) {
			$missing = array();
			foreach ( array_unique( array_map( 'intval', $terms ) ) as $term ) {
				if ( ! term_exists( $term, $taxonomy ) ) {
					$missing[] = $term;
				}
			}
			if ( $missing ) {
				return self::unknown(
					'term',
					/* translators: 1: taxonomy, such as category, 2: one or more term IDs. */
					sprintf( __( 'No %1$s term with ID %2$s.', 'saddle' ), $taxonomy, implode( ', ', $missing ) ),
					isset( $lists[ $taxonomy ] ) ? $lists[ $taxonomy ] : __( 'Pass the term\'s name instead.', 'saddle' )
				);
			}
		}

		// The same test set_post_thumbnail() makes before it saves one.
		if ( ! empty( $input['featured_media'] ) && ! wp_get_attachment_image( (int) $input['featured_media'], 'thumbnail' ) ) {
			return self::unknown(
				'featured_media',
				/* translators: %d: attachment ID. */
				sprintf( __( 'No image with ID %d in the media library, so it can\'t be the featured image.', 'saddle' ), $input['featured_media'] ),
				__( 'saddle/list-media lists the images.', 'saddle' )
			);
		}

		if ( ! empty( $input['parent'] ) && is_post_type_hierarchical( $type ) && ! get_post( (int) $input['parent'] ) ) {
			return self::unknown(
				'parent',
				/* translators: %d: post ID. */
				sprintf( __( 'No item with ID %d to be the parent.', 'saddle' ), $input['parent'] ),
				'page' === $type
					? __( 'saddle/list-pages lists the pages.', 'saddle' )
					/* translators: %s: post type. */
					: sprintf( __( 'saddle/list-posts with post_type "%s" lists them.', 'saddle' ), $type )
			);
		}

		return true;
	}

	/**
	 * The refusal for a field that names something this site does not have.
	 *
	 * @param string $what The field, for the error code.
	 * @param string $msg  What is unknown.
	 * @param string $hint How to find the right one.
	 * @return WP_Error
	 */
	private static function unknown( $what, $msg, $hint ) {
		return new WP_Error(
			'saddle_unknown_' . $what,
			$msg . ' ' . __( 'Nothing was saved.', 'saddle' ) . ' ' . $hint,
			array( 'status' => 400 )
		);
	}

	/**
	 * Drafts-only policy for a brand-new post/page (see
	 * Saddle_Capabilities::DRAFTS_ONLY_OPTION). There is no existing object to
	 * protect on create, so an explicit publish or future status is rewritten to draft
	 * before insert rather than gated — nothing public exists yet either way.
	 *
	 * @param array $input Create input, mutated in place.
	 * @return bool Whether the requested status was overridden.
	 */
	private static function apply_drafts_only_to_create( array &$input ) {
		if ( ! Saddle_Capabilities::is_drafts_only() ) {
			return false;
		}
		if ( ! isset( $input['status'] ) || ! in_array( sanitize_key( (string) $input['status'] ), array( 'publish', 'future' ), true ) ) {
			return false;
		}
		$input['status'] = 'draft';
		return true;
	}

	/**
	 * Drafts-only policy for an update that would flip an EXISTING post/page
	 * to publish: unlike create, something real is already sitting at its
	 * current status, so this is gated the same way delete_of_type() gates a
	 * deletion — a preview + confirm_token round trip — rather than silently
	 * downgraded. Scheduling also requires confirmation. An already-published resave
	 * without a token proceeds normally; a supplied token is always validated.
	 *
	 * @param string  $type     'post'|'page'.
	 * @param int     $id       Post id being updated.
	 * @param WP_Post $existing The post before this update.
	 * @param array   $input    Update input (read for status + confirm_token).
	 * @return array|WP_Error|null Gate result to return immediately, or null
	 *                             when the update should proceed unguarded.
	 */
	private static function guard_publish_transition( $type, $id, $existing, array $input ) {
		// A supplied token must always be validated, even after publication or
		// after the owner disables the policy. Otherwise a retry can execute
		// again through the ordinary update path without consuming the token.
		$has_token = isset( $input['confirm_token'] ) && '' !== trim( (string) $input['confirm_token'] );
		$status    = isset( $input['status'] ) ? sanitize_key( (string) $input['status'] ) : '';
		if ( ! $has_token && ( ! Saddle_Capabilities::is_drafts_only()
			|| ! in_array( $status, array( 'publish', 'future' ), true )
			|| ( 'publish' === $status && 'publish' === $existing->post_status ) ) ) {
			return null;
		}

		$changes = array_diff_key(
			$input,
			array(
				'id'            => true,
				'confirm_token' => true,
			)
		);
		$payload = $changes;
		ksort( $payload );
		$bind = hash( 'sha256', (string) wp_json_encode( $payload ) );

		return Saddle_Approval::gate(
			array(
				'action'  => 'publish_' . $type,
				'tool'    => 'page' === $type ? 'update-page' : 'update-post',
				// Drafts only is the owner's rule, so an agent set to Run without
				// asking still previews a publish.
				'policy'  => true,
				'target'  => (string) $id,
				'bind'    => $bind,
				// Says what the agent asks to do, so the owner's decision reads
				// "You approved Claude Code's request: Publish post #18 …".
				'summary' => 'future' === $status
					? sprintf(
						/* translators: 1: the type's name, such as post, page or Event, 2: id, 3: title. */
						__( 'Schedule %1$s #%2$d "%3$s" to publish later, with any other edits in the same request.', 'saddle' ),
						self::type_label( $type ),
						$id,
						$existing->post_title
					)
					: sprintf(
						/* translators: 1: the type's name, such as post, page or Event, 2: id, 3: title. */
						__( 'Publish %1$s #%2$d "%3$s", with any other edits in the same request.', 'saddle' ),
						self::type_label( $type ),
						$id,
						$existing->post_title
					),
				'preview' => array(
					'id'             => $id,
					'type'           => $type,
					'title'          => $existing->post_title,
					'current_status' => $existing->post_status,
					'new_status'     => $status,
					'changes'        => $changes,
				),
				'done'    => static function () use ( $type, $id ) {
					return self::published_line( $type, $id );
				},
				'input'   => $input,
				'execute' => function () use ( $type, $id, $input ) {
					return self::execute_update( $type, $id, $input, false );
				},
			)
		);
	}

	/**
	 * What a confirmed publish did, for the activity log: published, scheduled,
	 * or (when the request set another status) updated.
	 *
	 * @param string $type Post type.
	 * @param int    $id   Post id.
	 * @return string
	 */
	private static function published_line( $type, $id ) {
		$post = get_post( $id );
		if ( ! $post ) {
			return '';
		}

		if ( 'future' === $post->post_status ) {
			return sprintf(
				/* translators: 1: the type's name, such as post, page or Event, 2: id, 3: title, 4: date and time it goes live. */
				__( 'Scheduled %1$s #%2$d "%3$s" to publish on %4$s.', 'saddle' ),
				self::type_label( $type ),
				$id,
				$post->post_title,
				mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $post->post_date )
			);
		}

		if ( 'publish' === $post->post_status ) {
			return sprintf(
				/* translators: 1: the type's name, such as post, page or Event, 2: id, 3: title. */
				__( 'Published %1$s #%2$d "%3$s".', 'saddle' ),
				self::type_label( $type ),
				$id,
				$post->post_title
			);
		}

		return sprintf(
			/* translators: 1: the type's name, such as post, page or Event, 2: id, 3: title. */
			__( 'Updated %1$s #%2$d "%3$s"', 'saddle' ),
			self::type_label( $type ),
			$id,
			$post->post_title
		);
	}

	/**
	 * SSRF guard for upload_media: reject a source URL that resolves to a
	 * private or reserved IP range.
	 *
	 * wp_http_validate_url() blocks most private ranges but NOT link-local
	 * 169.254.0.0/16 — the cloud-metadata range (169.254.169.254). We resolve
	 * the host and reject any private or reserved address (NO_PRIV_RANGE covers
	 * RFC1918 + fc00::/7; NO_RES_RANGE covers link-local, loopback, 0.0.0.0/8,
	 * documentation ranges, etc.). A resolve failure is treated as unsafe.
	 *
	 * Note: this is a resolve-time check; a DNS-rebinding attacker could still
	 * change the record between validation and download_url()'s own fetch. That
	 * residual TOCTOU is acknowledged; blocking the common metadata SSRF is the
	 * priority here.
	 *
	 * The check itself now lives in {@see Saddle_HTTP::url_is_safe()}, so the
	 * media path and OAuth client-metadata fetching share one implementation
	 * instead of two drifting copies. This wrapper stays because the media
	 * escape hatch is its own documented filter, and widening media sideloading
	 * should not silently widen what an OAuth client may point Saddle at.
	 *
	 * @param string $url Candidate URL.
	 * @return bool True if safe to fetch.
	 */
	private static function source_url_is_safe( $url ) {
		$ips  = array();
		$safe = Saddle_HTTP::url_is_safe( $url );

		/**
		 * Filter whether a media source URL is safe to fetch.
		 *
		 * Lets a trusted environment override the private/reserved-IP block —
		 * e.g. a NAT'd or proxied host where legitimate external names resolve to
		 * private ranges. Only override if you understand the SSRF implications.
		 *
		 * @param bool     $safe Whether the URL passed the internal-address check.
		 * @param string   $url  The candidate URL.
		 * @param string[] $ips  The resolved IPs that were checked.
		 */
		return (bool) apply_filters( 'saddle_source_url_is_safe', $safe, $url, $ips );
	}

	/*
	---------------------------------------------------------------------
	*/

	/*
	General
	*/
	/* --------------------------------------------------------------------- */

	/**
	 * Return basic site identity, content counts, access tier, and the connected user.
	 *
	 * @return array Site orientation data.
	 */
	public static function get_site_info() {
		$user = wp_get_current_user();
		return array(
			'name'         => get_bloginfo( 'name' ),
			'description'  => get_bloginfo( 'description' ),
			'url'          => home_url(),
			'wp_version'   => get_bloginfo( 'version' ),
			'language'     => get_bloginfo( 'language' ),
			'timezone'     => wp_timezone_string(),
			'counts'       => array(
				'posts' => (int) wp_count_posts( 'post' )->publish,
				'pages' => (int) wp_count_posts( 'page' )->publish,
				'media' => array_sum( (array) wp_count_attachments() ),
			),
			'access_tier'  => Saddle_Capabilities::get_tier(),
			// The tool list is filtered to what this credential can call, so
			// say what isn't in it. Without this an agent cannot tell "the site
			// can't do that" from "this connection isn't allowed to", and those
			// have very different answers for the person asking.
			'tools'        => Saddle_Capabilities::hidden_tool_counts(),
			'connected_as' => array(
				'id'    => $user->ID,
				'login' => $user->user_login,
				'name'  => $user->display_name,
			),
		);
	}

	/**
	 * Return the auto-generated site context and the owner's instructions for agents.
	 *
	 * @return array Site context and the owner's instructions for agents.
	 */
	public static function get_instructions() {
		return array(
			'site_context'       => Saddle_Context::system_context(),
			'owner_instructions' => Saddle_Context::user(),
		);
	}

	/**
	 * Search posts and pages by keyword.
	 *
	 * @param mixed $input { query, post_type, per_page, page }.
	 * @return array|WP_Error
	 */
	public static function search_content( $input = null ) {
		$input = self::args( $input );

		if ( ! isset( $input['query'] ) || ! is_string( $input['query'] ) || '' === trim( $input['query'] ) ) {
			return new WP_Error( 'saddle_missing_query', __( 'A non-empty "query" is required.', 'saddle' ), array( 'status' => 400 ) );
		}

		$types     = Saddle_Post_Types::content_types();
		$post_type = isset( $input['post_type'] ) && in_array( $input['post_type'], $types, true )
			? $input['post_type']
			: $types;

		// Same rule as list-posts, but there is no status input to refuse and
		// several types are queried at once: `any` means any status this caller
		// may see, which for someone who can edit none of them is `publish`.
		// collection() still drops every row the caller cannot read_post.
		$status = 'publish';
		foreach ( (array) $post_type as $type ) {
			if ( self::can_see_unpublished( $type ) ) {
				$status = 'any';
				break;
			}
		}

		$query = new WP_Query(
			array(
				's'              => $input['query'],
				'post_type'      => $post_type,
				'post_status'    => $status,
				'posts_per_page' => self::per_page( $input ),
				'paged'          => self::page( $input ),
				'no_found_rows'  => false,
			)
		);

		return self::collection( $query, array( __CLASS__, 'post_summary' ) );
	}

	/*
	---------------------------------------------------------------------
	*/

	/*
	Posts
	*/
	/* --------------------------------------------------------------------- */

	/**
	 * saddle/list-post-types.
	 *
	 * @return array
	 */
	public static function list_post_types() {
		$types = array_map( array( 'Saddle_Post_Types', 'describe' ), Saddle_Post_Types::content_types() );
		return array(
			'types' => $types,
			'count' => count( $types ),
		);
	}

	/**
	 * List posts.
	 *
	 * @param mixed $input List filters.
	 * @return array
	 */
	public static function list_posts( $input = null ) {
		$input = self::args( $input );
		$type  = Saddle_Post_Types::resolve( $input, 'post' );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		return self::list_of_type( $type, $input );
	}

	/**
	 * Fetch a single post by ID.
	 *
	 * @param mixed $input { id }.
	 * @return array|WP_Error
	 */
	public static function get_post( $input = null ) {
		$input = self::args( $input );
		$type  = Saddle_Post_Types::resolve( $input, 'post' );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		return self::get_single( $type, $input );
	}

	/**
	 * Create a post.
	 *
	 * @param mixed $input Writable fields.
	 * @return array|WP_Error
	 */
	public static function create_post( $input = null ) {
		$input = self::args( $input );
		$type  = Saddle_Post_Types::resolve( $input, 'post' );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		return self::create_of_type( $type, $input );
	}

	/**
	 * Update an existing post.
	 *
	 * @param mixed $input Writable fields incl. id.
	 * @return array|WP_Error
	 */
	public static function update_post( $input = null ) {
		$input = self::args( $input );
		$type  = Saddle_Post_Types::resolve( $input, 'post' );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		return self::update_of_type( $type, $input );
	}

	/**
	 * Delete a post through the approval gate.
	 *
	 * @param mixed $input { id, force, confirm_token }.
	 * @return array|WP_Error
	 */
	public static function delete_post( $input = null ) {
		$input = self::args( $input );
		$type  = Saddle_Post_Types::resolve( $input, 'post' );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		return self::delete_of_type( $type, 'delete_post', $input );
	}

	/**
	 * List revisions for a post or page.
	 *
	 * @param mixed $input { id }.
	 * @return array|WP_Error
	 */
	public static function list_post_revisions( $input = null ) {
		$post = self::require_readable_post( self::args( $input ), 'id' );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$id = $post->ID;

		// Revisions are the edit history, not the published artifact. Core
		// requires edit access to the parent to list them —
		// WP_REST_Revisions_Controller::get_items_permissions_check() — and so
		// does Saddle. Being able to read a post is not being able to read the
		// drafts it went through.
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return self::forbidden( __( 'You do not have permission to view this item\'s revision history.', 'saddle' ) );
		}

		$revisions = wp_get_post_revisions( $id, array( 'posts_per_page' => 50 ) );
		$out       = array();
		foreach ( $revisions as $rev ) {
			$out[] = array(
				'id'       => $rev->ID,
				'author'   => (int) $rev->post_author,
				'date_gmt' => $rev->post_date_gmt,
				'title'    => $rev->post_title,
			);
		}

		return array(
			'post_id'   => $id,
			'revisions' => $out,
			'total'     => count( $out ),
		);
	}

	/*
	---------------------------------------------------------------------
	*/

	/*
	Pages
	*/
	/* --------------------------------------------------------------------- */

	/**
	 * List pages.
	 *
	 * @param mixed $input List filters.
	 * @return array
	 */
	public static function list_pages( $input = null ) {
		return self::list_of_type( 'page', self::args( $input ) );
	}

	/**
	 * Fetch a single page by ID.
	 *
	 * @param mixed $input { id }.
	 * @return array|WP_Error
	 */
	public static function get_page( $input = null ) {
		return self::get_single( 'page', self::args( $input ) );
	}

	/**
	 * Create a page.
	 *
	 * @param mixed $input Writable fields.
	 * @return array|WP_Error
	 */
	public static function create_page( $input = null ) {
		return self::create_of_type( 'page', self::args( $input ) );
	}

	/**
	 * Update an existing page.
	 *
	 * @param mixed $input Writable fields incl. id.
	 * @return array|WP_Error
	 */
	public static function update_page( $input = null ) {
		return self::update_of_type( 'page', self::args( $input ) );
	}

	/**
	 * Delete a page through the approval gate.
	 *
	 * @param mixed $input { id, force, confirm_token }.
	 * @return array|WP_Error
	 */
	public static function delete_page( $input = null ) {
		return self::delete_of_type( 'page', 'delete_page', self::args( $input ) );
	}

	/*
	---------------------------------------------------------------------
	*/

	/*
	Media
	*/
	/* --------------------------------------------------------------------- */

	/**
	 * List media library attachments.
	 *
	 * @param mixed $input List filters.
	 * @return array
	 */
	public static function list_media( $input = null ) {
		$input = self::args( $input );

		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => self::per_page( $input ),
			'paged'          => self::page( $input ),
		);

		if ( ! empty( $input['search'] ) && is_string( $input['search'] ) ) {
			$args['s'] = $input['search'];
		}
		if ( ! empty( $input['mime_type'] ) && is_string( $input['mime_type'] ) ) {
			$args['post_mime_type'] = $input['mime_type'];
		}
		if ( ! empty( $input['parent'] ) ) {
			$args['post_parent'] = (int) $input['parent'];
		}
		if ( isset( $input['source'] ) && 'unsplash' === $input['source'] ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded, paginated lookup on a Saddle-owned key.
				array(
					'key'     => Saddle_Unsplash::META_ID,
					'compare' => 'EXISTS',
				),
			);
		}
		if ( isset( $input['tag'] ) && is_string( $input['tag'] ) && '' !== trim( $input['tag'] ) ) {
			// Slug matching makes "Misty Mountain" find the term "misty mountain".
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Bounded, paginated lookup on a Saddle-owned taxonomy.
				array(
					'taxonomy' => Saddle_Unsplash::TAXONOMY,
					'field'    => 'slug',
					'terms'    => sanitize_title( $input['tag'] ),
				),
			);
		}

		$query = new WP_Query( $args );
		return self::collection( $query, array( __CLASS__, 'media_summary' ) );
	}

	/**
	 * Fetch a single media item by ID.
	 *
	 * @param mixed $input { id }.
	 * @return array|WP_Error
	 */
	public static function get_media( $input = null ) {
		// read_post against an attachment resolves its status through
		// get_post_status(), which follows post_parent for `inherit` — so an
		// upload on a draft or private post is refused, and a parentless one
		// stays readable, exactly as core's own media endpoint behaves.
		$post = self::require_readable_post( self::args( $input ), 'id', array( 'attachment' ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$id = $post->ID;

		$meta = wp_get_attachment_metadata( $id );
		return array(
			'id'          => $id,
			'title'       => $post->post_title,
			'mime_type'   => $post->post_mime_type,
			'url'         => wp_get_attachment_url( $id ),
			'alt'         => get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'caption'     => $post->post_excerpt,
			'description' => $post->post_content,
			'attached_to' => (int) $post->post_parent,
			'sizes'       => isset( $meta['sizes'] ) ? array_keys( (array) $meta['sizes'] ) : array(),
			'date_gmt'    => $post->post_date_gmt,
		);
	}

	/**
	 * Fetch a remote file and sideload it into the media library. Shared by
	 * upload-media and unsplash-import: URL validation (including the SSRF
	 * guard), the size cap, and the temp-file lifecycle live here exactly once.
	 *
	 * @param string $url      Remote file URL.
	 * @param string $filename Explicit filename; '' derives one from the URL
	 *                         path (Unsplash-style extensionless URLs need the
	 *                         explicit name or wp_check_filetype rejects them).
	 * @param int    $post_id  Post to attach to, or 0.
	 * @return int|WP_Error Attachment ID.
	 */
	public static function sideload_url_to_library( $url, $filename = '', $post_id = 0 ) {
		$url = esc_url_raw( (string) $url );
		if ( ! wp_http_validate_url( $url ) || ! self::source_url_is_safe( $url ) ) {
			return new WP_Error( 'saddle_invalid_source_url', __( 'The "source_url" is not a valid, fetchable URL, or it resolves to a disallowed internal address. If the host is external but cannot be resolved on this server, the site owner can allow it via the "saddle_source_url_is_safe" filter.', 'saddle' ), array( 'status' => 400 ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $url );
		if ( is_wp_error( $tmp ) ) {
			return new WP_Error( 'saddle_download_failed', $tmp->get_error_message(), array( 'status' => 502 ) );
		}

		// Cap the download size — defends against an agent pointing this at a
		// huge file to exhaust memory/disk. Filterable.
		$max_bytes = (int) apply_filters( 'saddle_max_upload_bytes', 64 * MB_IN_BYTES );
		if ( $max_bytes > 0 && file_exists( $tmp ) && filesize( $tmp ) > $max_bytes ) {
			wp_delete_file( $tmp );
			return new WP_Error(
				'saddle_file_too_large',
				sprintf(
					/* translators: %s: maximum size, e.g. "64 MB". */
					__( 'The file exceeds the maximum allowed size (%s).', 'saddle' ),
					size_format( $max_bytes )
				),
				array( 'status' => 413 )
			);
		}

		$filename = sanitize_file_name( (string) $filename );
		if ( '' === $filename ) {
			$path     = wp_parse_url( $url, PHP_URL_PATH );
			$filename = $path ? sanitize_file_name( basename( $path ) ) : 'saddle-upload';
		}

		$file_array = array(
			'name'     => $filename,
			'tmp_name' => $tmp,
		);

		$attachment_id = media_handle_sideload( $file_array, $post_id );

		if ( is_wp_error( $attachment_id ) ) {
			if ( file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			return new WP_Error( 'saddle_sideload_failed', $attachment_id->get_error_message(), array( 'status' => 500 ) );
		}

		return (int) $attachment_id;
	}

	/**
	 * Add a file sent inline (base64) to the media library.
	 *
	 * The bytes go to core's own attachment controller, the handler behind
	 * `POST /wp/v2/media`, so core writes the file, checks the content against
	 * the extension (wp_check_filetype_and_ext) and creates the attachment.
	 * Saddle itself writes nothing to disk. The controller is called directly
	 * rather than through rest_do_request(): a nested REST dispatch would meet
	 * Saddle_Connection::scope_credentials(), which confines a Saddle-issued
	 * key to the MCP route, and widening that is not the answer. This
	 * ability's own gate already required the write tier and upload_files.
	 *
	 * @param string $data     Base64 file content, optionally a data: URI.
	 * @param string $filename Sanitized filename with extension.
	 * @param int    $post_id  Post to attach to, or 0.
	 * @return int|WP_Error Attachment ID.
	 */
	private static function upload_inline_to_library( $data, $filename, $post_id = 0 ) {
		if ( '' === $filename ) {
			return new WP_Error( 'saddle_missing_filename', __( 'A "filename" with an extension is required when sending "data", e.g. "hero.png".', 'saddle' ), array( 'status' => 400 ) );
		}

		$type = wp_check_filetype( $filename );
		if ( empty( $type['type'] ) ) {
			return new WP_Error( 'saddle_file_type_not_allowed', __( 'That file type is not allowed on this site. Use an extension WordPress accepts for uploads, such as .jpg, .png, .webp or .pdf.', 'saddle' ), array( 'status' => 400 ) );
		}

		$data = preg_replace( '#\Adata:[^,]*;base64,#i', '', trim( (string) $data ) );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- decoding a file the caller sent inline; the bytes go to core's upload handler, never executed.
		$bytes = base64_decode( (string) preg_replace( '/\s+/', '', $data ), true );
		if ( false === $bytes || '' === $bytes ) {
			return new WP_Error( 'saddle_invalid_data', __( '"data" is not valid base64.', 'saddle' ), array( 'status' => 400 ) );
		}

		return self::upload_bytes_to_library( $bytes, $filename, $post_id );
	}

	/**
	 * The largest file an agent may send, in bytes: Saddle's own cap or the
	 * site's upload limit, whichever is lower.
	 *
	 * @return int
	 */
	public static function max_upload_bytes() {
		return min( (int) apply_filters( 'saddle_max_upload_bytes', 64 * MB_IN_BYTES ), (int) wp_max_upload_size() );
	}

	/**
	 * Hand a file's bytes to core's attachment controller.
	 *
	 * The one place Saddle passes file content on: `upload-media` with `data`
	 * decodes into it, and an upload link (Saddle_Upload_Link) delivers into
	 * it. Core writes the file, checks the content against the extension and
	 * creates the attachment, as the current user and under core's own
	 * permission check. Saddle writes nothing to disk.
	 *
	 * @param string $bytes    The file's content.
	 * @param string $filename Sanitized filename with extension.
	 * @param int    $post_id  Post to attach to, or 0.
	 * @return int|WP_Error Attachment ID.
	 */
	public static function upload_bytes_to_library( $bytes, $filename, $post_id = 0 ) {
		$bytes = (string) $bytes;
		$type  = wp_check_filetype( (string) $filename );
		if ( '' === (string) $filename || empty( $type['type'] ) ) {
			return new WP_Error( 'saddle_file_type_not_allowed', __( 'That file type is not allowed on this site. Use an extension WordPress accepts for uploads, such as .jpg, .png, .webp or .pdf.', 'saddle' ), array( 'status' => 400 ) );
		}
		if ( '' === $bytes ) {
			return new WP_Error( 'saddle_invalid_data', __( 'The file is empty.', 'saddle' ), array( 'status' => 400 ) );
		}

		$max_bytes = self::max_upload_bytes();
		if ( $max_bytes > 0 && strlen( $bytes ) > $max_bytes ) {
			return new WP_Error(
				'saddle_file_too_large',
				sprintf(
					/* translators: %s: maximum size, e.g. "64 MB". */
					__( 'The file exceeds the maximum allowed size (%s).', 'saddle' ),
					size_format( $max_bytes )
				),
				array( 'status' => 413 )
			);
		}

		$request = new WP_REST_Request( 'POST', '/wp/v2/media' );
		$request->set_header( 'content-type', $type['type'] );
		$request->set_header( 'content-disposition', 'attachment; filename="' . $filename . '"' );
		$request->set_body( $bytes );
		if ( $post_id > 0 ) {
			$request->set_param( 'post', $post_id );
		}

		$controller = new WP_REST_Attachments_Controller( 'attachment' );
		$allowed    = $controller->create_item_permissions_check( $request );
		if ( true !== $allowed ) {
			return is_wp_error( $allowed ) ? $allowed : self::forbidden( __( 'You do not have permission to upload files.', 'saddle' ) );
		}

		$response = $controller->create_item( $request );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'saddle_upload_failed', $response->get_error_message(), array( 'status' => 400 ) );
		}

		$created = $response->get_data();
		return isset( $created['id'] ) ? (int) $created['id'] : new WP_Error( 'saddle_upload_failed', __( 'WordPress did not return the new media item.', 'saddle' ), array( 'status' => 500 ) );
	}

	/**
	 * Add a file to the media library, from a URL or sent inline.
	 *
	 * @param mixed $input Upload fields.
	 * @return array|WP_Error
	 */
	public static function upload_media( $input = null ) {
		$input = self::args( $input );

		$has_url  = isset( $input['source_url'] ) && is_string( $input['source_url'] ) && '' !== trim( $input['source_url'] );
		$has_data = isset( $input['data'] ) && is_string( $input['data'] ) && '' !== trim( $input['data'] );
		if ( $has_url === $has_data ) {
			return new WP_Error( 'saddle_missing_source_url', __( 'Pass exactly one of "source_url" (a public URL to download) or "data" (the file, base64-encoded, with a "filename").', 'saddle' ), array( 'status' => 400 ) );
		}

		// If attaching to a post, require permission to edit that post.
		$post_id = isset( $input['post_id'] ) ? (int) $input['post_id'] : 0;
		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			return self::forbidden( __( 'You do not have permission to attach media to that item.', 'saddle' ) );
		}

		$filename = '';
		if ( ! empty( $input['filename'] ) && is_string( $input['filename'] ) ) {
			$filename = sanitize_file_name( $input['filename'] );
		}

		$attachment_id = $has_url
			? self::sideload_url_to_library( trim( $input['source_url'] ), $filename, $post_id )
			: self::upload_inline_to_library( $input['data'], $filename, $post_id );
		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		return self::finish_upload( $attachment_id, $input );
	}

	/**
	 * What follows every upload: the optional title, caption, description and
	 * alt text, the log entry, and the media item as the answer.
	 *
	 * @param int         $attachment_id The new attachment.
	 * @param array       $input         { title, caption, description, alt }, all optional.
	 * @param string|null $connection    The connection to name in the log, for
	 *                                   an upload that arrives outside that
	 *                                   agent's own request (an upload link).
	 *                                   Null: the request's own connection.
	 * @return array|WP_Error
	 */
	public static function finish_upload( $attachment_id, array $input, $connection = null ) {
		$attachment_id = (int) $attachment_id;

		$update = array( 'ID' => $attachment_id );
		if ( isset( $input['title'] ) ) {
			$update['post_title'] = sanitize_text_field( $input['title'] );
		}
		if ( isset( $input['caption'] ) ) {
			$update['post_excerpt'] = wp_kses_post( $input['caption'] );
		}
		if ( isset( $input['description'] ) ) {
			$update['post_content'] = wp_kses_post( $input['description'] );
		}
		if ( count( $update ) > 1 ) {
			wp_update_post( wp_slash( $update ) );
		}
		if ( isset( $input['alt'] ) ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( $input['alt'] ) ) );
		}

		$entry = array(
			'action'  => 'upload-media',
			'target'  => (string) $attachment_id,
			'summary' => sprintf(
				/* translators: %d: attachment id. */
				__( 'Uploaded media #%d', 'saddle' ),
				$attachment_id
			),
		);
		if ( null !== $connection ) {
			$entry['connection'] = (string) $connection;
		}
		Saddle_Log::record( $entry );

		return self::get_media( array( 'id' => $attachment_id ) );
	}

	/**
	 * Update a media item's title, alt text, caption, or description.
	 *
	 * @param mixed $input { id, title, alt, caption, description }.
	 * @return array|WP_Error
	 */
	public static function update_media( $input = null ) {
		$input = self::args( $input );
		$id    = self::require_id( $input );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$post = get_post( $id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return new WP_Error( 'saddle_not_found', __( 'No media item with that ID.', 'saddle' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return self::forbidden( __( 'You do not have permission to edit this media item.', 'saddle' ) );
		}

		$update = array( 'ID' => $id );
		if ( isset( $input['title'] ) ) {
			$update['post_title'] = sanitize_text_field( $input['title'] );
		}
		if ( isset( $input['caption'] ) ) {
			$update['post_excerpt'] = wp_kses_post( $input['caption'] );
		}
		if ( isset( $input['description'] ) ) {
			$update['post_content'] = wp_kses_post( $input['description'] );
		}
		if ( count( $update ) > 1 ) {
			$result = wp_update_post( wp_slash( $update ), true );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		if ( isset( $input['alt'] ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( sanitize_text_field( $input['alt'] ) ) );
		}

		Saddle_Log::record_action(
			'update-media',
			$id,
			sprintf(
				/* translators: %d: attachment id. */
				__( 'Updated media #%d', 'saddle' ),
				$id
			)
		);

		return self::get_media( array( 'id' => $id ) );
	}

	/**
	 * Permanently delete a media item through the approval gate.
	 *
	 * @param mixed $input { id, confirm_token }.
	 * @return array|WP_Error
	 */
	public static function delete_media( $input = null ) {
		$input = self::args( $input );
		$id    = self::require_id( $input );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$post = get_post( $id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return new WP_Error( 'saddle_not_found', __( 'No media item with that ID.', 'saddle' ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'delete_post', $id ) ) {
			return self::forbidden( __( 'You do not have permission to delete this media item.', 'saddle' ) );
		}

		return Saddle_Approval::gate(
			array(
				'action'  => 'delete_media',
				'target'  => (string) $id,
				'summary' => sprintf(
					/* translators: 1: attachment id, 2: title. */
					__( 'Permanently delete media #%1$d "%2$s" and its files. Media has no trash, so this cannot be undone.', 'saddle' ),
					$id,
					$post->post_title
				),
				'done'    => sprintf(
					/* translators: 1: attachment id, 2: title. */
					__( 'Permanently deleted media #%1$d "%2$s" and its files.', 'saddle' ),
					$id,
					$post->post_title
				),
				'preview' => array(
					'id'                      => $id,
					'title'                   => $post->post_title,
					'mime_type'               => $post->post_mime_type,
					'url'                     => wp_get_attachment_url( $id ),
					'recoverable'             => false,
					'will_delete_permanently' => true,
				),
				'input'   => $input,
				'execute' => function () use ( $id ) {
					$result = wp_delete_attachment( $id, true );
					if ( ! $result ) {
						return new WP_Error( 'saddle_delete_failed', __( 'WordPress could not delete the media item.', 'saddle' ), array( 'status' => 500 ) );
					}
					return array(
						'deleted'   => true,
						'id'        => $id,
						'permanent' => true,
					);
				},
			)
		);
	}

	/*
	---------------------------------------------------------------------
	*/

	/*
	Taxonomies
	*/
	/* --------------------------------------------------------------------- */

	/**
	 * List categories.
	 *
	 * @param mixed $input List filters.
	 * @return array|WP_Error
	 */
	public static function list_categories( $input = null ) {
		return self::list_terms( 'category', self::args( $input ) );
	}

	/**
	 * List tags.
	 *
	 * @param mixed $input List filters.
	 * @return array|WP_Error
	 */
	public static function list_tags( $input = null ) {
		return self::list_terms( 'post_tag', self::args( $input ) );
	}

	/**
	 * Create a category.
	 *
	 * @param mixed $input { name, slug, parent, description }.
	 * @return array|WP_Error
	 */
	public static function create_category( $input = null ) {
		return self::create_term( 'category', self::args( $input ) );
	}

	/**
	 * Create a tag.
	 *
	 * @param mixed $input { name, slug, description }.
	 * @return array|WP_Error
	 */
	public static function create_tag( $input = null ) {
		return self::create_term( 'post_tag', self::args( $input ) );
	}

	/**
	 * List terms of a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param array  $input    Filters.
	 * @return array|WP_Error
	 */
	private static function list_terms( $taxonomy, array $input ) {
		$hide_empty = ! empty( $input['hide_empty'] );
		$per_page   = self::per_page( $input );

		$args = array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => $hide_empty,
			'number'     => $per_page,
			'offset'     => ( self::page( $input ) - 1 ) * $per_page,
			'orderby'    => 'name',
			'order'      => 'ASC',
		);
		if ( ! empty( $input['search'] ) && is_string( $input['search'] ) ) {
			$args['search'] = $input['search'];
		}

		$terms = get_terms( $args );
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		$items = array();
		foreach ( $terms as $term ) {
			$items[] = self::term_summary( $term );
		}

		return array(
			'items' => $items,
			'total' => (int) wp_count_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => $hide_empty,
				)
			),
		);
	}

	/**
	 * Create a term in a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param array  $input    Term fields.
	 * @return array|WP_Error
	 */
	private static function create_term( $taxonomy, array $input ) {
		if ( ! isset( $input['name'] ) || ! is_string( $input['name'] ) || '' === trim( $input['name'] ) ) {
			return new WP_Error( 'saddle_missing_name', __( 'A "name" is required.', 'saddle' ), array( 'status' => 400 ) );
		}

		$args = array();
		if ( ! empty( $input['slug'] ) && is_string( $input['slug'] ) ) {
			$args['slug'] = sanitize_title( $input['slug'] );
		}
		if ( isset( $input['description'] ) ) {
			$args['description'] = wp_kses_post( $input['description'] );
		}
		if ( 'category' === $taxonomy && ! empty( $input['parent'] ) ) {
			$args['parent'] = (int) $input['parent'];
		}

		$result = wp_insert_term( wp_slash( sanitize_text_field( $input['name'] ) ), $taxonomy, wp_slash( $args ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$term  = get_term( $result['term_id'], $taxonomy );
		$label = ( 'category' === $taxonomy ) ? 'category' : 'tag';
		Saddle_Log::record_action(
			'create-' . $label,
			$result['term_id'],
			sprintf(
				/* translators: 1: term type, 2: name. */
				__( 'Created %1$s "%2$s"', 'saddle' ),
				$label,
				$term->name
			)
		);

		return self::term_summary( $term );
	}

	/**
	 * Compact summary of a term.
	 *
	 * @param WP_Term $term Term object.
	 * @return array
	 */
	private static function term_summary( $term ) {
		return array(
			'id'          => (int) $term->term_id,
			'name'        => $term->name,
			'slug'        => $term->slug,
			'parent'      => (int) $term->parent,
			'count'       => (int) $term->count,
			'description' => $term->description,
		);
	}

	/*
	---------------------------------------------------------------------
	*/

	/*
	Shared post/page implementations
	*/
	/* --------------------------------------------------------------------- */

	/**
	 * List posts/pages of a type.
	 *
	 * @param string $type  'post'|'page'.
	 * @param array  $input Filters.
	 * @return array
	 */
	private static function list_of_type( $type, array $input ) {
		$status = self::status_filter( $input, $type );
		if ( is_wp_error( $status ) ) {
			return $status;
		}

		$args = array(
			'post_type'      => $type,
			'post_status'    => $status,
			'posts_per_page' => self::per_page( $input ),
			'paged'          => self::page( $input ),
			'orderby'        => self::orderby( $input ),
			'order'          => self::order( $input ),
		);

		if ( ! empty( $input['search'] ) && is_string( $input['search'] ) ) {
			$args['s'] = $input['search'];
		}
		if ( ! empty( $input['author'] ) ) {
			$args['author'] = (int) $input['author'];
		}
		if ( 'post' === $type && ! empty( $input['category_id'] ) ) {
			$args['cat'] = (int) $input['category_id'];
		}
		if ( is_post_type_hierarchical( $type ) && isset( $input['parent'] ) && '' !== $input['parent'] ) {
			$args['post_parent'] = (int) $input['parent'];
		}

		$query = new WP_Query( $args );
		return self::collection( $query, array( __CLASS__, 'post_summary' ) );
	}

	/**
	 * Get a single post/page in full.
	 *
	 * @param string $type  'post'|'page'.
	 * @param array  $input { id }.
	 * @return array|WP_Error
	 */
	private static function get_single( $type, array $input ) {
		$post = self::require_readable_post( $input, 'id', array( $type ) );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		return self::post_detail( $post );
	}

	/**
	 * Create a post/page.
	 *
	 * @param string $type  'post'|'page'.
	 * @param array  $input Writable fields.
	 * @return array|WP_Error
	 */
	private static function create_of_type( $type, array $input ) {
		// Per-object authorization (publish / assign-to-other-author) that
		// wp_insert_post() does not enforce itself.
		$denied = self::authorize_write( $type, $input, get_current_user_id(), 0 );
		if ( is_wp_error( $denied ) ) {
			return $denied;
		}

		$unknown = self::refuse_unknown( $type, $input );
		if ( is_wp_error( $unknown ) ) {
			return $unknown;
		}

		$drafts_only_override = self::apply_drafts_only_to_create( $input );

		$postarr              = self::build_postarr( $type, $input );
		$postarr['post_type'] = $type;
		if ( empty( $postarr['post_status'] ) ) {
			$postarr['post_status'] = 'draft';
		}

		// Core unslashes what it is given: without this, text loses its
		// backslashes and block attributes their \u002d and \u0022 escapes.
		$id = wp_insert_post( wp_slash( $postarr ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$meta_denied  = self::apply_terms_and_meta( $type, $id, $input );
		$terms_denied = self::apply_custom_terms( $type, $id, $input );

		$post = get_post( $id );
		Saddle_Log::record_action(
			'create-' . $type,
			$id,
			sprintf(
				/* translators: 1: the type's name, such as post, page or Event, 2: id, 3: title. */
				__( 'Created %1$s #%2$d "%3$s"', 'saddle' ),
				self::type_label( $type ),
				$id,
				$post->post_title
			)
		);

		$detail = self::post_detail( $post );
		if ( ! empty( $meta_denied ) ) {
			$detail['meta_denied'] = $meta_denied;
		}
		if ( ! empty( $terms_denied ) ) {
			$detail['terms_denied'] = $terms_denied;
		}
		if ( $drafts_only_override ) {
			$detail['drafts_only_override'] = __( 'This site is set to drafts-only: the requested publication or schedule was not applied, and the item was saved as a draft instead.', 'saddle' );
		}
		return $detail;
	}

	/**
	 * Resolve and authorize the object a read ability targets: it exists, is one
	 * of the accepted types, and the current user may actually read it.
	 *
	 * The read-side mirror of authorize_write(). The permission callback proved
	 * the caller holds `read` — which every logged-in Subscriber has, and which
	 * says nothing about this object. `read_post` is the meta capability that
	 * consults the object's own status, so it is the one that decides
	 * disclosure. The single funnel for every id-taking read ability; anything
	 * that reaches a specific post another way is a bug.
	 *
	 * @param array         $input Ability input.
	 * @param string        $key   Input key holding the ID. Default `post_id`.
	 * @param string[]|null $types Accepted post types. Default: every type
	 *                             Saddle manages (Saddle_Post_Types).
	 * @return WP_Post|WP_Error
	 */
	public static function require_readable_post( array $input, $key = 'post_id', $types = null ) {
		$types = null === $types ? Saddle_Post_Types::content_types() : (array) $types;
		$id    = self::require_id( $input, $key );
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$post = get_post( $id );
		if ( ! $post || ! in_array( $post->post_type, $types, true ) ) {
			return self::not_found( $types, $post );
		}

		if ( ! current_user_can( 'read_post', $post->ID ) ) {
			return new WP_Error( 'saddle_forbidden', __( 'You cannot read this post.', 'saddle' ), array( 'status' => 403 ) );
		}

		// map_meta_cap never consults post_password — core blanks the content at
		// render time instead. Saddle returns RAW post_content, which core only
		// ever hands out in the edit context, behind exactly this capability
		// (WP_REST_Posts_Controller::can_access_password_content()). Refuse
		// rather than blank: this reader feeds a writer on the same id, and an
		// agent handed an empty body concludes the page needs rebuilding.
		if ( '' !== (string) $post->post_password && ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error(
				'saddle_password_protected',
				__( 'This item is password-protected. Reading it needs edit access to it, which the WordPress account this agent is connected as does not have. Do not retry; tell the user to reconnect Saddle as an account that can edit this item.', 'saddle' ),
				array( 'status' => 403 )
			);
		}

		return $post;
	}

	/**
	 * Standard 404 for a read target that does not exist or is the wrong type.
	 *
	 * Whole sentences rather than sprintf() with a post-type slug: the slug is
	 * never translated, so the interpolated form ships a half-English string in
	 * every locale.
	 *
	 * @param string[]     $types Accepted post types.
	 * @param WP_Post|null $post  The item the ID names, when it exists but is
	 *                            another type. The message then says which.
	 * @return WP_Error
	 */
	private static function not_found( array $types, $post = null ) {
		if ( array( 'attachment' ) === $types ) {
			$message = __( 'No media item with that ID.', 'saddle' );
		} elseif ( array( 'post' ) === $types ) {
			$message = __( 'No post with that ID.', 'saddle' );
		} elseif ( array( 'page' ) === $types ) {
			$message = __( 'No page with that ID.', 'saddle' );
		} elseif ( count( $types ) > 2 ) {
			$message = __( 'No post, page or other content item with that ID.', 'saddle' );
		} else {
			$message = __( 'No post or page with that ID.', 'saddle' );
		}
		return new WP_Error( 'saddle_not_found', trim( $message . ' ' . self::type_hint( $post ) ), array( 'status' => 404 ) );
	}

	/**
	 * A content type's name for a sentence: "post" and "page" as Saddle
	 * writes them, and a custom type by its own singular label ("Event"),
	 * never its slug ("qa_event"). The label is the registering plugin's,
	 * already translated; the slug never is.
	 *
	 * @param string $type Post type name.
	 * @return string
	 */
	private static function type_label( $type ) {
		if ( 'post' === $type ) {
			return _x( 'post', 'content type, in a sentence', 'saddle' );
		}
		if ( 'page' === $type ) {
			return _x( 'page', 'content type, in a sentence', 'saddle' );
		}
		$object = get_post_type_object( $type );

		return ( $object && ! empty( $object->labels->singular_name ) ) ? (string) $object->labels->singular_name : (string) $type;
	}

	/**
	 * For an ID that exists but is another type than the tool asked for: which
	 * type it is and which tools reach it ("ID 59 belongs to the type Event
	 * ("qa_event"). Use the post tools with "post_type" set to "qa_event".").
	 * Without it an agent read "No post with that ID." as "it does not exist".
	 *
	 * Said only when the caller could read the item through those tools: a
	 * type Saddle manages, and read_post on the item. Anything else stays a
	 * plain "not found", so the hint discloses nothing new.
	 *
	 * @param WP_Post|null $post The item.
	 * @return string '' when there is nothing to say.
	 */
	private static function type_hint( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return '';
		}
		$type = $post->post_type;
		if ( ! in_array( $type, array_merge( Saddle_Post_Types::content_types(), array( 'attachment' ) ), true ) || ! current_user_can( 'read_post', $post->ID ) ) {
			return '';
		}

		if ( 'attachment' === $type ) {
			$next = __( 'Use the media tools.', 'saddle' );
		} elseif ( 'post' === $type ) {
			$next = __( 'Use the post tools.', 'saddle' );
		} elseif ( 'page' === $type ) {
			$next = __( 'Use the page tools.', 'saddle' );
		} else {
			/* translators: %s: post type name, such as qa_event. */
			$next = sprintf( __( 'Use the post tools with "post_type" set to "%s".', 'saddle' ), $type );
		}

		$object = get_post_type_object( $type );

		return sprintf(
			/* translators: 1: item ID, 2: the type's name, such as Event, 3: post type name, such as qa_event, 4: which tools to use. */
			__( 'ID %1$d belongs to the type %2$s ("%3$s"). %4$s', 'saddle' ),
			$post->ID,
			$object ? $object->labels->singular_name : $type,
			$type,
			$next
		);
	}

	/**
	 * Which page builder (if any) owns a post's content.
	 *
	 * Content and meta signals for the builders whose layouts live in (or are
	 * keyed off) post_content — the ones a blind `content` write destroys.
	 *
	 * @param WP_Post $post Post to inspect.
	 * @return string|null Builder name, or null for ordinary content.
	 */
	public static function builder_signature( $post ) {
		/**
		 * Filter the detected page builder for a post (null = plain content).
		 *
		 * The detection table itself lives in Saddle_Builders — one row per
		 * builder, shared with the context warnings and the native-tree
		 * namespace guard, so the labels can never drift between them.
		 *
		 * @param string|null $builder Builder name.
		 * @param WP_Post     $post    The post.
		 */
		return apply_filters( 'saddle_builder_signature', Saddle_Builders::detect( $post ), $post );
	}

	/**
	 * Refuse a raw `content` overwrite on builder-built posts.
	 *
	 * Protecting the layout is safety and lives in free Saddle; EDITING the
	 * layout is builder tooling (Saddle Pro's divi-* abilities for Divi 5).
	 *
	 * @param WP_Post $post Target post.
	 * @return true|WP_Error
	 */
	private static function guard_builder_content( $post ) {
		/**
		 * Filter whether builder-built content is protected from raw
		 * `content` overwrites (default true).
		 *
		 * @param bool    $protect Default true.
		 * @param WP_Post $post    The post.
		 */
		if ( ! apply_filters( 'saddle_protect_builder_content', true, $post ) ) {
			return true;
		}

		$builder = self::builder_signature( $post );
		if ( null === $builder ) {
			return true;
		}

		// Name the Divi tools only when this agent can call them. A registered
		// tool can still be hidden from tools/list (Divi not detected, the tool
		// turned off), and pointing at it sends the agent to a dead end.
		$hint = __( 'Layout changes need the builder’s own editor — tell the site owner instead of forcing the edit.', 'saddle' );
		if ( 'Divi 5' === $builder ) {
			if ( Saddle_Capabilities::is_callable_now( 'saddle/divi-set-page' ) ) {
				$hint = __( 'To change the layout itself, use the saddle/divi-* tools (divi-get-page, divi-edit-module, divi-set-page).', 'saddle' );
			} elseif ( ! Saddle_Divi::is_active() ) {
				$hint = Saddle_Divi::not_detected_hint();
			}
		}

		return new WP_Error(
			'saddle_builder_content',
			sprintf(
				/* translators: 1: post ID, 2: builder name. */
				__( 'Post #%1$d is built with %2$s — overwriting its content field would destroy the layout, so Saddle refuses. You can still edit its title, status, excerpt, taxonomy, and meta. ', 'saddle' ),
				$post->ID,
				$builder
			) . $hint,
			array( 'status' => 409 )
		);
	}

	/**
	 * Update a post/page.
	 *
	 * @param string $type  'post'|'page'.
	 * @param array  $input Writable fields incl. id.
	 * @return array|WP_Error
	 */
	private static function update_of_type( $type, array $input ) {
		$id = self::require_id( $input );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$existing = get_post( $id );
		if ( ! $existing || $type !== $existing->post_type ) {
			$missing = sprintf(
				/* translators: %s: the type's name, such as post, page or Event. */
				__( 'No %s with that ID.', 'saddle' ),
				self::type_label( $type )
			);
			return new WP_Error( 'saddle_not_found', trim( $missing . ' ' . self::type_hint( $existing ) ), array( 'status' => 404 ) );
		}

		// Per-object authorization. The tier + generic-cap check in the
		// permission_callback is not enough: wp_update_post() does not apply
		// map_meta_cap, so a lower-privilege account could otherwise edit content
		// it doesn't own. Enforce the real meta capabilities here.
		$denied = self::authorize_write( $type, $input, (int) $existing->post_author, $id );
		if ( is_wp_error( $denied ) ) {
			return $denied;
		}

		// Before the preview below too, so no token is given for a call that
		// can only be refused.
		$unknown = self::refuse_unknown( $type, $input );
		if ( is_wp_error( $unknown ) ) {
			return $unknown;
		}

		// Builder-content guard: overwriting a page-builder layout's `content`
		// destroys it, so refuse rather than let an agent do it blind. Other
		// fields (title, status, meta, terms) remain freely editable.
		if ( isset( $input['content'] ) ) {
			$guarded = self::guard_builder_content( $existing );
			if ( is_wp_error( $guarded ) ) {
				return $guarded;
			}
		}

		// Drafts-only policy: flipping an EXISTING item to publish is gated
		// (preview + confirm_token) rather than executed immediately. Returns
		// null when the policy is off, the status isn't changing to publish,
		// or the item is already published.
		$gated = self::guard_publish_transition( $type, $id, $existing, $input );
		if ( null !== $gated ) {
			return $gated;
		}

		return self::execute_update( $type, $id, $input );
	}

	/**
	 * Perform the actual post/page mutation: build_postarr(), wp_update_post(),
	 * terms/meta, log, and the response detail. Split out of update_of_type()
	 * so the drafts-only approval gate's `execute` closure can call the same
	 * path a direct (ungated) update uses.
	 *
	 * @param string $type  'post'|'page'.
	 * @param int    $id    Post id being updated.
	 * @param array  $input Writable fields.
	 * @param bool   $log   Whether to record this action in Saddle_Log. False
	 *                      when called from inside Saddle_Approval::gate(),
	 *                      which already logs the confirmed action itself —
	 *                      logging here too would double the entry.
	 * @return array|WP_Error
	 */
	private static function execute_update( $type, $id, array $input, $log = true ) {
		$postarr       = self::build_postarr( $type, $input );
		$postarr['ID'] = $id;

		// Slashed because core unslashes it; see create_of_type().
		$result = wp_update_post( wp_slash( $postarr ), true );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$meta_denied  = self::apply_terms_and_meta( $type, $id, $input );
		$terms_denied = self::apply_custom_terms( $type, $id, $input );

		$post = get_post( $id );
		if ( $log ) {
			Saddle_Log::record_action(
				'update-' . $type,
				$id,
				sprintf(
					/* translators: 1: the type's name, such as post, page or Event, 2: id, 3: title. */
					__( 'Updated %1$s #%2$d "%3$s"', 'saddle' ),
					self::type_label( $type ),
					$id,
					$post->post_title
				)
			);
		}

		$detail = self::post_detail( $post );
		if ( ! empty( $meta_denied ) ) {
			$detail['meta_denied'] = $meta_denied;
		}
		if ( ! empty( $terms_denied ) ) {
			$detail['terms_denied'] = $terms_denied;
		}
		return $detail;
	}

	/**
	 * Gate-protected delete for posts/pages.
	 *
	 * @param string $type   'post'|'page'.
	 * @param string $action Gate action key.
	 * @param array  $input  { id, force, confirm_token }.
	 * @return array|WP_Error
	 */
	private static function delete_of_type( $type, $action, array $input ) {
		$id = self::require_id( $input );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$post = get_post( $id );
		if ( ! $post || $type !== $post->post_type ) {
			$missing = sprintf(
				/* translators: %s: the type's name, such as post, page or Event. */
				__( 'No %s with that ID.', 'saddle' ),
				self::type_label( $type )
			);
			return new WP_Error( 'saddle_not_found', trim( $missing . ' ' . self::type_hint( $post ) ), array( 'status' => 404 ) );
		}

		// Per-object delete authorization (wp_delete_post() doesn't check).
		if ( ! current_user_can( 'delete_post', $id ) ) {
			return self::forbidden();
		}

		$force = ! empty( $input['force'] );
		// With the trash turned off (EMPTY_TRASH_DAYS = 0) WordPress deletes
		// outright, so the preview must not promise a recovery.
		$permanent = $force || ! EMPTY_TRASH_DAYS;

		// Already in the trash: nothing to move. Answered at once with no
		// token, the way activate-plugin answers for an active plugin. A call
		// that carries a token still goes through the gate, so a used token
		// is refused as used rather than answered as a no-op.
		$already   = array(
			'deleted'    => false,
			'id'         => $id,
			'permanent'  => false,
			'new_status' => 'trash',
			'note'       => sprintf(
				/* translators: 1: the type's name, such as post, page or Event, 2: id, 3: title. */
				__( 'Already in the trash: %1$s #%2$d "%3$s". Nothing changed. To delete it for good, call again with "force" set to true.', 'saddle' ),
				self::type_label( $type ),
				$id,
				$post->post_title
			),
		);
		$has_token = isset( $input['confirm_token'] ) && '' !== trim( (string) $input['confirm_token'] );
		if ( ! $permanent && 'trash' === $post->post_status && ! $has_token ) {
			return $already;
		}

		$summary = $permanent
			? sprintf(
				/* translators: 1: the type's name, such as post, page or Event, 2: id, 3: title. */
				__( 'Permanently delete %1$s #%2$d "%3$s". This cannot be undone.', 'saddle' ),
				self::type_label( $type ),
				$id,
				$post->post_title
			)
			: sprintf(
				/* translators: 1: the type's name, such as post, page or Event, 2: id, 3: title. */
				__( 'Move %1$s #%2$d "%3$s" to the trash. It can be restored from Trash.', 'saddle' ),
				self::type_label( $type ),
				$id,
				$post->post_title
			);

		$done = $permanent
			? sprintf(
				/* translators: 1: the type's name, such as post, page or Event, 2: id, 3: title. */
				__( 'Permanently deleted %1$s #%2$d "%3$s".', 'saddle' ),
				self::type_label( $type ),
				$id,
				$post->post_title
			)
			: sprintf(
				/* translators: 1: the type's name, such as post, page or Event, 2: id, 3: title. */
				__( 'Moved %1$s #%2$d "%3$s" to the trash.', 'saddle' ),
				self::type_label( $type ),
				$id,
				$post->post_title
			);

		return Saddle_Approval::gate(
			array(
				'action'  => $action,
				'target'  => (string) $id,
				// Bind permanence into the token: a "move to trash" preview must
				// not be confirmable into a permanent, unrecoverable delete.
				'bind'    => $permanent ? 'permanent' : 'trash',
				'summary' => $summary,
				'done'    => static function ( $result ) use ( $done, $type, $id, $post ) {
					return empty( $result['deleted'] )
						? sprintf(
							/* translators: 1: the type's name, such as post, page or Event, 2: id, 3: title. */
							__( 'Nothing changed: %1$s #%2$d "%3$s" was already in the trash.', 'saddle' ),
							self::type_label( $type ),
							$id,
							$post->post_title
						)
						: $done;
				},
				'preview' => array(
					'id'                      => $id,
					'type'                    => $type,
					'title'                   => $post->post_title,
					'current_status'          => $post->post_status,
					'will_delete_permanently' => $permanent,
					'recoverable'             => ! $permanent,
				),
				'input'   => $input,
				'execute' => function () use ( $id, $permanent, $already ) {
					// Trashed since the preview (the owner did it in wp-admin):
					// wp_trash_post() would return false, which read as a
					// failure. Say it is already there instead.
					if ( ! $permanent && 'trash' === get_post_status( $id ) ) {
						return $already;
					}

					// wp_trash_post(), never wp_delete_post( $id, false ): core's
					// delete only trashes posts and pages, and deletes every
					// other type outright — a custom type's "move to trash"
					// would destroy it (#137).
					$result = $permanent ? wp_delete_post( $id, true ) : wp_trash_post( $id );
					if ( ! $result ) {
						return new WP_Error( 'saddle_delete_failed', __( 'WordPress could not delete the item.', 'saddle' ), array( 'status' => 500 ) );
					}
					return array(
						'deleted'    => true,
						'id'         => $id,
						'permanent'  => $permanent,
						'new_status' => $permanent ? 'deleted' : 'trash',
					);
				},
			)
		);
	}

	/**
	 * Map create/update input onto a wp_insert_post array (core fields only).
	 *
	 * @param string $type  'post'|'page'.
	 * @param array  $input Input.
	 * @return array
	 */
	private static function build_postarr( $type, array $input ) {
		$postarr = array();

		if ( isset( $input['title'] ) ) {
			$postarr['post_title'] = sanitize_text_field( $input['title'] );
		}
		if ( isset( $input['content'] ) ) {
			$postarr['post_content'] = self::normalize_block_content( wp_kses_post( $input['content'] ) );
		}
		if ( isset( $input['excerpt'] ) ) {
			$postarr['post_excerpt'] = wp_kses_post( $input['excerpt'] );
		}
		if ( ! empty( $input['status'] ) ) {
			$postarr['post_status'] = sanitize_key( $input['status'] );
		}
		if ( ! empty( $input['slug'] ) ) {
			$postarr['post_name'] = sanitize_title( $input['slug'] );
		}
		if ( ! empty( $input['author'] ) ) {
			$postarr['post_author'] = (int) $input['author'];
		}
		if ( ! empty( $input['date'] ) ) {
			$postarr['post_date'] = sanitize_text_field( $input['date'] );
			// Updates merge the old GMT date; keep it aligned with the new schedule.
			$postarr['post_date_gmt'] = get_gmt_from_date( $postarr['post_date'] );
			$postarr['edit_date']     = true;
		}
		if ( ! empty( $input['comment_status'] ) ) {
			$postarr['comment_status'] = sanitize_key( $input['comment_status'] );
		}
		if ( ! empty( $input['ping_status'] ) ) {
			$postarr['ping_status'] = sanitize_key( $input['ping_status'] );
		}

		if ( is_post_type_hierarchical( $type ) ) {
			if ( isset( $input['parent'] ) ) {
				$postarr['post_parent'] = (int) $input['parent'];
			}
			if ( isset( $input['menu_order'] ) ) {
				$postarr['menu_order'] = (int) $input['menu_order'];
			}
		}

		return $postarr;
	}

	/**
	 * If content looks block-based, round-trip it through core's own block
	 * parser/serializer so what's stored matches the canonical form the block
	 * editor itself would produce.
	 *
	 * WordPress's block grammar is self-healing, not strict — an unclosed or
	 * mismatched block comment never throws an error server-side, it's just
	 * silently auto-closed by parse_blocks(). But the block *editor's* stricter
	 * client-side parser can still flag content that round-trips differently as
	 * "invalid content" needing recovery. Normalizing here means an agent's
	 * slightly-off block markup is corrected at write time instead of surfacing
	 * as a broken-looking post the next time a human opens it.
	 *
	 * @param string $content Already-sanitized content.
	 * @return string
	 */
	private static function normalize_block_content( $content ) {
		if ( '' === $content || ! has_blocks( $content ) ) {
			return $content;
		}
		return serialize_blocks( parse_blocks( $content ) );
	}

	/**
	 * Apply taxonomy terms, featured image, template, and custom fields after
	 * insert/update.
	 *
	 * @param string $type  'post'|'page'.
	 * @param int    $id    Post ID.
	 * @param array  $input Input.
	 * @return string[] Meta keys that were denied by capability checks.
	 */
	private static function apply_terms_and_meta( $type, $id, array $input ) {
		if ( isset( $input['featured_media'] ) ) {
			$thumb = (int) $input['featured_media'];
			if ( $thumb > 0 ) {
				set_post_thumbnail( $id, $thumb );
			} else {
				delete_post_thumbnail( $id );
			}
		}

		if ( 'post' === $type ) {
			if ( isset( $input['category_ids'] ) && is_array( $input['category_ids'] ) ) {
				wp_set_post_categories( $id, array_map( 'intval', $input['category_ids'] ) );
			}
			if ( isset( $input['tags'] ) && is_array( $input['tags'] ) ) {
				wp_set_post_terms( $id, wp_slash( array_map( 'sanitize_text_field', $input['tags'] ) ), 'post_tag' );
			}
		}

		if ( 'page' === $type && ! empty( $input['template'] ) ) {
			update_post_meta( $id, '_wp_page_template', sanitize_text_field( $input['template'] ) );
		}

		return self::apply_custom_meta( $id, $input );
	}

	/**
	 * Assign terms from the generic "terms" input: {taxonomy: [ids|names]}.
	 * Each taxonomy must be one the item's type uses and shows in wp-admin, and
	 * this account must hold its assign_terms capability. A name that isn't a
	 * term yet is created only with the taxonomy's edit_terms capability, the
	 * same line core draws; otherwise it is skipped.
	 *
	 * "category_ids" and "tags" are read for ordinary posts only, so on any
	 * other type they are reported here as not applied.
	 *
	 * @param string $type  Post type.
	 * @param int    $id    Post ID.
	 * @param array  $input Input (reads the `terms` key).
	 * @return string[] Taxonomies (or taxonomy:name, or the field) that were not applied.
	 */
	private static function apply_custom_terms( $type, $id, array $input ) {
		$denied = array();
		foreach ( array( 'category_ids', 'tags' ) as $field ) {
			if ( 'post' !== $type && ! empty( $input[ $field ] ) ) {
				$denied[] = $field;
			}
		}
		if ( empty( $input['terms'] ) || ! is_array( $input['terms'] ) ) {
			return $denied;
		}

		foreach ( $input['terms'] as $taxonomy => $terms ) {
			$taxonomy = sanitize_key( (string) $taxonomy );
			if ( ! is_array( $terms ) || ! self::can_assign_terms( $type, $taxonomy ) ) {
				$denied[] = $taxonomy;
				continue;
			}

			$object = get_taxonomy( $taxonomy );
			$values = array();
			foreach ( $terms as $term ) {
				if ( is_numeric( $term ) ) {
					$values[] = (int) $term;
					continue;
				}
				$name     = sanitize_text_field( (string) $term );
				$existing = get_term_by( 'name', wp_slash( $name ), $taxonomy );
				if ( $existing ) {
					$values[] = (int) $existing->term_id;
				} elseif ( ! $object->hierarchical && current_user_can( $object->cap->edit_terms ) ) {
					$values[] = wp_slash( $name );
				} else {
					$denied[] = $taxonomy . ':' . $name;
				}
			}

			if ( is_wp_error( wp_set_object_terms( $id, $values, $taxonomy ) ) ) {
				$denied[] = $taxonomy;
			}
		}
		return $denied;
	}

	/**
	 * Whether terms of a taxonomy can be set on a type through "terms": the
	 * type uses it, wp-admin shows it, and this account may assign its terms.
	 *
	 * @param string $type     Post type.
	 * @param string $taxonomy Taxonomy.
	 * @return bool
	 */
	private static function can_assign_terms( $type, $taxonomy ) {
		$object = get_taxonomy( $taxonomy );
		return $object && $object->show_ui && is_object_in_taxonomy( $type, $taxonomy ) && current_user_can( $object->cap->assign_terms );
	}

	/**
	 * Write caller-supplied custom fields, enforcing WordPress's per-key meta
	 * capability (`edit_post_meta` → map_meta_cap). Unregistered protected keys
	 * (leading underscore) are denied even for admins — same rule core's REST
	 * API applies — so plugin internals can't be clobbered by an agent.
	 *
	 * @param int   $id    Post ID.
	 * @param array $input Input (reads the `meta` key).
	 * @return string[] Keys that were denied and not written.
	 */
	private static function apply_custom_meta( $id, array $input ) {
		if ( empty( $input['meta'] ) || ! is_array( $input['meta'] ) ) {
			return array();
		}

		$denied = array();
		foreach ( $input['meta'] as $key => $value ) {
			$key = (string) $key;
			if ( '' === $key ) {
				continue;
			}
			if ( ! current_user_can( 'edit_post_meta', $id, $key ) ) {
				$denied[] = $key;
				continue;
			}
			if ( null === $value ) {
				delete_post_meta( $id, $key );
				continue;
			}
			if ( ! is_scalar( $value ) && ! is_array( $value ) ) {
				$denied[] = $key;
				continue;
			}
			// Strip script/unsafe markup from string values (nested included)
			// without stringifying numbers or booleans.
			$value = map_deep(
				$value,
				function ( $leaf ) {
					return is_string( $leaf ) ? wp_kses_post( $leaf ) : $leaf;
				}
			);
			update_post_meta( $id, $key, wp_slash( $value ) );
		}

		return $denied;
	}

	/*
	---------------------------------------------------------------------
	*/

	/*
	Formatting helpers
	*/
	/* --------------------------------------------------------------------- */

	/**
	 * Build a paginated collection response from a WP_Query.
	 *
	 * @param WP_Query $query     The query.
	 * @param callable $formatter Per-post formatter.
	 * @return array
	 */
	private static function collection( WP_Query $query, $formatter ) {
		// Prime every row's parent in one query: the per-row check below
		// resolves an attachment's status through post_parent, and this is the
		// only thing standing between that and a query in a loop.
		update_post_parent_caches( $query->posts );

		$items   = array();
		$dropped = 0;
		foreach ( $query->posts as $post ) {
			// The status gate narrowed what could be QUERIED; this decides what
			// may be READ, and both are needed — an author holds edit_posts and
			// may legitimately ask for drafts, and must still not receive
			// another author's. Equivalent to core's check_read_permission(),
			// including the inherit-to-post_parent resolution for attachments,
			// which is the only control that reaches list-media at all.
			if ( ! current_user_can( 'read_post', $post->ID ) ) {
				++$dropped;
				continue;
			}
			$items[] = call_user_func( $formatter, $post );
		}

		$out = array(
			'items'       => $items,
			// Counted before the filter, so it includes rows that were dropped
			// — the same inconsistency core accepts in
			// WP_REST_Posts_Controller::get_items(), because recounting means a
			// second unbounded query. What Saddle adds is the note below: an
			// agent handed a short page with no explanation retries it.
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
			'page'        => max( 1, (int) $query->get( 'paged' ) ),
		);

		if ( $dropped > 0 ) {
			$out['note'] = sprintf(
				/* translators: %d: number of items omitted from this page. */
				_n(
					'%d item on this page is not visible to the WordPress account this agent is connected as, and was left out. "total" still counts it, so this page is shorter than the page size. This is not an error and retrying will not change it.',
					'%d items on this page are not visible to the WordPress account this agent is connected as, and were left out. "total" still counts them, so this page is shorter than the page size. This is not an error and retrying will not change it.',
					$dropped,
					'saddle'
				),
				$dropped
			);
		}

		return $out;
	}

	/**
	 * Compact summary of a post/page.
	 *
	 * Pages carry their place in the tree (parent, menu order) so a client can
	 * rebuild paths without parsing permalinks (#215). A post's parent is
	 * always 0, so posts leave both out rather than spend tokens on them.
	 *
	 * @param WP_Post $post Post object.
	 * @return array
	 */
	public static function post_summary( $post ) {
		$summary = array(
			'id'       => $post->ID,
			'type'     => $post->post_type,
			'title'    => $post->post_title,
			'slug'     => $post->post_name,
			'status'   => $post->post_status,
			'author'   => (int) $post->post_author,
			'date_gmt' => $post->post_date_gmt,
			'link'     => get_permalink( $post ),
			'excerpt'  => wp_strip_all_tags( get_the_excerpt( $post ) ),
		);

		if ( is_post_type_hierarchical( $post->post_type ) ) {
			$summary['parent']     = (int) $post->post_parent;
			$summary['menu_order'] = (int) $post->menu_order;
		}

		return $summary;
	}

	/**
	 * Compact summary of an attachment.
	 *
	 * @param WP_Post $post Attachment object.
	 * @return array
	 */
	public static function media_summary( $post ) {
		$summary = array(
			'id'          => $post->ID,
			'title'       => $post->post_title,
			'mime_type'   => $post->post_mime_type,
			'url'         => wp_get_attachment_url( $post->ID ),
			'date_gmt'    => $post->post_date_gmt,
			'attached_to' => (int) $post->post_parent,
		);

		// Media tags only when assigned — token-thrifty; the term cache is
		// primed by the list query, so this costs no extra queries in lists.
		$terms = get_the_terms( $post->ID, Saddle_Unsplash::TAXONOMY );
		if ( is_array( $terms ) && ! empty( $terms ) ) {
			$summary['tags'] = array_values( wp_list_pluck( $terms, 'name' ) );
		}

		return $summary;
	}

	/**
	 * Full detail of a post/page.
	 *
	 * @param WP_Post $post Post object.
	 * @return array
	 */
	private static function post_detail( $post ) {
		$detail = array(
			'id'             => $post->ID,
			'type'           => $post->post_type,
			'title'          => $post->post_title,
			'content'        => $post->post_content,
			'excerpt'        => $post->post_excerpt,
			'status'         => $post->post_status,
			'slug'           => $post->post_name,
			'author'         => (int) $post->post_author,
			'date_gmt'       => $post->post_date_gmt,
			'modified_gmt'   => $post->post_modified_gmt,
			'link'           => get_permalink( $post ),
			'featured_media' => (int) get_post_thumbnail_id( $post->ID ),
			'comment_status' => $post->comment_status,
			'ping_status'    => $post->ping_status,
		);

		if ( 'post' === $post->post_type ) {
			$detail['category_ids'] = wp_get_post_categories( $post->ID );
			$detail['tags']         = wp_get_post_tags( $post->ID, array( 'fields' => 'names' ) );
		} else {
			$detail['parent']     = (int) $post->post_parent;
			$detail['menu_order'] = (int) $post->menu_order;
			$detail['template']   = get_page_template_slug( $post->ID );
		}

		$detail['meta'] = self::readable_meta( $post->ID );

		return $detail;
	}

	/**
	 * Custom fields safe to show the agent: every non-protected key, plus
	 * protected keys the current user is explicitly authorized for (i.e. the
	 * owning plugin registered them with an auth_callback — matches the write
	 * rule in apply_custom_meta). Unregistered protected internals like
	 * _edit_lock stay hidden even from admins.
	 *
	 * @param int $id Post ID.
	 * @return array Key => value (or array of values for multi-value keys).
	 */
	private static function readable_meta( $id ) {
		$meta = array();
		foreach ( (array) get_post_meta( $id ) as $key => $values ) {
			if ( is_protected_meta( $key, 'post' ) && ! current_user_can( 'edit_post_meta', $id, $key ) ) {
				continue;
			}
			$values       = array_map( 'maybe_unserialize', (array) $values );
			$meta[ $key ] = ( 1 === count( $values ) ) ? $values[0] : $values;
		}
		return $meta;
	}

	/*
	---------------------------------------------------------------------
	*/

	/*
	Input normalization
	*/
	/* --------------------------------------------------------------------- */

	/**
	 * Clamp the per_page input to 1-100, defaulting to 20.
	 *
	 * @param array $input Input.
	 * @return int
	 */
	private static function per_page( array $input ) {
		$value = isset( $input['per_page'] ) ? (int) $input['per_page'] : 20;
		return max( 1, min( 100, $value ) );
	}

	/**
	 * Normalize the page input to a positive integer, defaulting to 1.
	 *
	 * @param array $input Input.
	 * @return int
	 */
	private static function page( array $input ) {
		$value = isset( $input['page'] ) ? (int) $input['page'] : 1;
		return max( 1, $value );
	}

	/**
	 * Validate the status filter, and gate it on what this caller may see.
	 *
	 * WP_Query does not gate non-public statuses by itself: `post_status =>
	 * 'any'` excludes only the two `internal` statuses (trash, auto-draft),
	 * because register_post_status() derives exclude_from_search from
	 * `internal` and not from `protected` — so it returns every author's
	 * drafts, pending and private posts.
	 *
	 * `'perm' => 'readable'` is NOT a fix and is deliberately not used here: it
	 * is consulted at one place (class-wp-query.php, the $p_status branch),
	 * applies only to an explicitly requested `private`, and is a complete
	 * no-op against `any` — where $r_status and $p_status are both empty. A
	 * query var that looks like the control but isn't is worse than none.
	 *
	 * The real controls are this gate on what may be QUERIED — the same rule as
	 * WP_REST_Posts_Controller::sanitize_post_statuses() — and the per-row check
	 * in collection() on what may be READ.
	 *
	 * @param array  $input Input.
	 * @param string $type  Post type the listing targets.
	 * @return string|WP_Error
	 */
	private static function status_filter( array $input, $type ) {
		$status = isset( $input['status'] ) ? (string) $input['status'] : 'any';
		$valid  = array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' );
		if ( ! in_array( $status, $valid, true ) ) {
			$status = 'any';
		}

		if ( self::can_see_unpublished( $type ) ) {
			return $status;
		}

		$object = get_post_type_object( $type );
		if ( 'private' === $status && $object && current_user_can( $object->cap->read_private_posts ) ) {
			return $status;
		}

		// `any` is a request for whatever this caller may see, so narrow it
		// rather than refusing it — refusing the default would break read-only
		// listing entirely for a legitimate low-privilege connection.
		if ( 'any' === $status || 'publish' === $status ) {
			return 'publish';
		}

		return new WP_Error(
			'saddle_forbidden_status',
			sprintf(
				/* translators: %s: requested post status, e.g. "draft". */
				__( 'The WordPress account this agent is connected as cannot see "%s" content on this site — only published items are available to it. That is the account\'s role, not a Saddle setting. Do not retry this status; tell the user to reconnect Saddle as an account that can edit this content.', 'saddle' ),
				$status
			),
			array( 'status' => 403 )
		);
	}

	/**
	 * Whether the caller may see unpublished content of a post type at all.
	 *
	 * The same capability core gates its own status parameter on, read off the
	 * post type object so pages resolve to `edit_pages` without a second branch.
	 *
	 * @param string $type Post type name.
	 * @return bool
	 */
	private static function can_see_unpublished( $type ) {
		$object = get_post_type_object( $type );
		return $object && current_user_can( $object->cap->edit_posts );
	}

	/**
	 * Validate the orderby input, falling back to 'date'.
	 *
	 * @param array $input Input.
	 * @return string
	 */
	private static function orderby( array $input ) {
		$valid = array( 'date', 'modified', 'title', 'ID' );
		return ( isset( $input['orderby'] ) && in_array( $input['orderby'], $valid, true ) ) ? $input['orderby'] : 'date';
	}

	/**
	 * Normalize the order input to ASC or DESC, defaulting to DESC.
	 *
	 * @param array $input Input.
	 * @return string
	 */
	private static function order( array $input ) {
		return ( isset( $input['order'] ) && 'ASC' === strtoupper( (string) $input['order'] ) ) ? 'ASC' : 'DESC';
	}
}
