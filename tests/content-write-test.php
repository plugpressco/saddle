<?php
/**
 * What create-post, update-post, create-page and update-page save (#533).
 *
 * What must hold: text is saved as sent, backslashes included, and comes back
 * the same after an undo; an author, category, term, featured image or parent
 * that does not exist is refused by name before anything is saved, and before
 * a confirm token is given.
 *
 * @package Saddle
 */

class Saddle_Content_Write_Test extends WP_UnitTestCase {

	/** An id no user, post or term has. */
	const NOBODY = 999999;

	const TITLE   = 'Paths: C:\Users\me and \d+';
	const EXCERPT = 'Match \w+ in C:\temp\new';
	const CONTENT = '<p>Open C:\Users\me, then match <code>\d+\.\d{2}</code> and \\\\server\share.</p>';

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Saddle_Capabilities::set_tier( 'write' );
		register_post_type(
			'book',
			array(
				'public'       => true,
				'show_in_rest' => true,
				'hierarchical' => true,
				'supports'     => array( 'title', 'editor', 'excerpt', 'page-attributes' ),
			)
		);
		register_taxonomy( 'genre', array( 'book', 'post', 'page' ), array( 'show_ui' => true ) );
		register_taxonomy(
			'shelf',
			array( 'book', 'post', 'page' ),
			array(
				'show_ui'      => true,
				'hierarchical' => true,
			)
		);
	}

	public function tear_down() {
		_unregister_post_type( 'book' );
		_unregister_taxonomy( 'genre' );
		_unregister_taxonomy( 'shelf' );
		delete_option( Saddle_Capabilities::DRAFTS_ONLY_OPTION );
		Saddle_Capabilities::set_tier( 'read' );
		parent::tear_down();
	}

	/* -------- helpers -------- */

	private function run_ability( $name, array $input = array() ) {
		return wp_get_ability( 'saddle/' . $name )->execute( $input );
	}

	private function image() {
		return self::factory()->attachment->create_object(
			array(
				'file'           => 'photo.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
	}

	private function count_all() {
		return count(
			get_posts(
				array(
					'post_type'   => array( 'post', 'page', 'book' ),
					'post_status' => 'any',
					'numberposts' => -1,
					'fields'      => 'ids',
				)
			)
		);
	}

	/** The tool's suffix, and the input that picks the type. */
	public function data_types() {
		return array(
			'post'        => array( 'post', array() ),
			'page'        => array( 'page', array() ),
			'custom type' => array( 'post', array( 'post_type' => 'book' ) ),
		);
	}

	/* -------- text is saved as sent -------- */

	private function assert_text_saved( $result ) {
		$this->assertNotWPError( $result );
		$post = get_post( $result['id'] );
		$this->assertSame( self::TITLE, $post->post_title );
		$this->assertSame( self::CONTENT, $post->post_content );
		$this->assertSame( self::EXCERPT, $post->post_excerpt );
		$this->assertSame( self::TITLE, $result['title'], 'The answer shows what was saved.' );
	}

	private function text() {
		return array(
			'title'   => self::TITLE,
			'content' => self::CONTENT,
			'excerpt' => self::EXCERPT,
		);
	}

	/** @dataProvider data_types */
	public function test_create_keeps_backslashes( $tool, $input ) {
		$this->assert_text_saved( $this->run_ability( 'create-' . $tool, $input + $this->text() ) );
	}

	/** @dataProvider data_types */
	public function test_update_keeps_backslashes( $tool, $input ) {
		$created = $this->run_ability( 'create-' . $tool, $input + array( 'title' => 'Plain' ) );

		$this->assert_text_saved( $this->run_ability( 'update-' . $tool, $input + array( 'id' => $created['id'] ) + $this->text() ) );
	}

	/** Without unfiltered_html core filters the text again while saving. */
	public function test_backslashes_are_kept_for_an_account_whose_html_is_filtered() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		kses_init();
		$this->assertFalse( current_user_can( 'unfiltered_html' ) );

		$this->assert_text_saved( $this->run_ability( 'create-post', $this->text() ) );
	}

	/** An update that leaves the text out does not touch it. */
	public function test_an_update_of_the_status_leaves_the_text_alone() {
		$created = $this->run_ability( 'create-post', $this->text() );

		$this->assert_text_saved(
			$this->run_ability(
				'update-post',
				array(
					'id'     => $created['id'],
					'status' => 'publish',
				)
			)
		);
	}

	/** @dataProvider data_types */
	public function test_block_attributes_come_back_equal( $tool, $input ) {
		$attrs   = array(
			'style'     => array( 'color' => array( 'background' => 'var(--wp--preset--color--ink)' ) ),
			'className' => 'say-"hi"-<b>&amp;-C:\temp',
			'metadata'  => array( 'name' => "Caf\u{e9} \u{2014} \"quoted\"" ),
		);
		$content = get_comment_delimited_block_content( 'core/group', $attrs, '<div class="wp-block-group"></div>' );

		$created = $this->run_ability(
			'create-' . $tool,
			$input + array(
				'title'   => 'Blocks',
				'content' => $content,
			)
		);
		$this->assertNotWPError( $created );
		$this->assertSame( $attrs, parse_blocks( get_post( $created['id'] )->post_content )[0]['attrs'] );

		// The agent reads the page and sends the same content back.
		$updated = $this->run_ability(
			'update-' . $tool,
			$input + array(
				'id'      => $created['id'],
				'content' => $created['content'],
			)
		);
		$this->assertNotWPError( $updated );
		$this->assertSame( $created['content'], $updated['content'], 'A read and a save change nothing.' );
		$this->assertSame( $attrs, parse_blocks( get_post( $created['id'] )->post_content )[0]['attrs'] );
	}

	/** A quote written as \" in the block's JSON, the way an agent may send it. */
	public function test_an_escaped_quote_in_block_json_keeps_its_meaning() {
		$created = $this->run_ability(
			'create-post',
			array(
				'title'   => 'Blocks',
				'content' => '<!-- wp:group {"className":"say \"hi\" \u002d\u002d"} --><div class="wp-block-group"></div><!-- /wp:group -->',
			)
		);

		$this->assertSame( array( 'className' => 'say "hi" --' ), parse_blocks( get_post( $created['id'] )->post_content )[0]['attrs'] );
	}

	/** Custom fields were slashed already: once is enough. */
	public function test_custom_fields_keep_backslashes() {
		$fields  = array(
			'path' => 'C:\Users\me',
			'list' => array( '\d+', array( 'deep' => 'a\b' ) ),
		);
		$created = $this->run_ability(
			'create-post',
			array(
				'title' => 'Fields',
				'meta'  => $fields,
			)
		);

		$this->assertSame( $fields['path'], get_post_meta( $created['id'], 'path', true ) );
		$this->assertSame( $fields['list'], get_post_meta( $created['id'], 'list', true ) );
	}

	/** A tag or term made by name keeps its backslash, and is found again. */
	public function test_a_new_term_name_keeps_its_backslash() {
		$input   = array(
			'title' => 'Terms',
			'tags'  => array( 'AC\DC' ),
			'terms' => array( 'genre' => array( 'Sci\Fi' ) ),
		);
		$created = $this->run_ability( 'create-post', $input );

		$this->assertSame( array( 'AC\DC' ), wp_get_post_tags( $created['id'], array( 'fields' => 'names' ) ) );
		$this->assertSame( array( 'Sci\Fi' ), wp_get_object_terms( $created['id'], 'genre', array( 'fields' => 'names' ) ) );

		$this->run_ability( 'create-post', $input );
		$this->assertCount( 1, get_terms( array( 'taxonomy' => 'genre', 'hide_empty' => false ) ) );
	}

	/** A hierarchical taxonomy takes a name only when the term is there. */
	public function test_a_term_is_found_by_a_name_with_backslashes_or_quotes() {
		foreach ( array( 'A\B', 'Rock \'n\' "Roll"' ) as $name ) {
			$shelf   = wp_insert_term( wp_slash( $name ), 'shelf' );
			$created = $this->run_ability(
				'create-post',
				array(
					'title' => 'Shelved',
					'tags'  => array( $name ),
					'terms' => array( 'shelf' => array( $name ) ),
				)
			);

			$this->assertArrayNotHasKey( 'terms_denied', $created );
			$this->assertSame( array( $shelf['term_id'] ), wp_get_object_terms( $created['id'], 'shelf', array( 'fields' => 'ids' ) ) );
			$this->assertSame( array( $name ), wp_get_post_tags( $created['id'], array( 'fields' => 'names' ) ) );
		}
	}

	/** @dataProvider data_types */
	public function test_undoing_an_update_returns_the_text_with_its_backslashes( $tool, $input ) {
		$created = $this->run_ability( 'create-' . $tool, $input + $this->text() );
		$before  = get_post( $created['id'] );
		$this->run_ability(
			'update-' . $tool,
			$input + array(
				'id'      => $created['id'],
				'title'   => 'Later \x',
				'content' => '<p>Later \y</p>',
				'excerpt' => 'Later \z',
			)
		);
		$this->assertSame( 'Later \x', get_post( $created['id'] )->post_title );

		$entries = array( $this->run_ability( 'recall-changes', array( 'limit' => 1 ) )['changes'][0]['id'] );
		$preview = $this->run_ability( 'undo-changes', array( 'entries' => $entries ) );
		$undone  = $this->run_ability(
			'undo-changes',
			array(
				'entries'       => $entries,
				'confirm_token' => $preview['confirm_token'],
			)
		);

		$this->assertSame( 1, $undone['undone'] );
		$after = get_post( $created['id'] );
		$this->assertSame( self::TITLE, $after->post_title );
		$this->assertSame( $before->post_content, $after->post_content );
		$this->assertSame( self::CONTENT, $after->post_content );
		$this->assertSame( self::EXCERPT, $after->post_excerpt );
	}

	/* -------- what does not exist is refused before anything is saved -------- */

	/** Tool, input naming something that does not exist, error code, what the message says. */
	public function data_unknown() {
		$cases = array();
		foreach ( $this->data_types() as $label => $type ) {
			list( $tool, $input )               = $type;
			$cases[ "$label: author" ]          = array( $tool, $input, array( 'author' => self::NOBODY ), 'saddle_unknown_author', 'No user with ID 999999' );
			$cases[ "$label: featured image" ]  = array( $tool, $input, array( 'featured_media' => self::NOBODY ), 'saddle_unknown_featured_media', 'No image with ID 999999' );
			$cases[ "$label: term id" ]         = array( $tool, $input, array( 'terms' => array( 'genre' => array( self::NOBODY ) ) ), 'saddle_unknown_term', 'No genre term with ID 999999' );
			$cases[ "$label: term id as text" ] = array( $tool, $input, array( 'terms' => array( 'shelf' => array( '999999' ) ) ), 'saddle_unknown_term', 'No shelf term with ID 999999' );
			if ( 'post' !== $label ) {
				$cases[ "$label: parent" ] = array( $tool, $input, array( 'parent' => self::NOBODY ), 'saddle_unknown_parent', 'No item with ID 999999' );
			}
		}
		$cases['post: category']       = array( 'post', array(), array( 'category_ids' => array( 1, self::NOBODY, 999998 ) ), 'saddle_unknown_term', 'No category term with ID 999999, 999998' );
		$cases['post: category terms'] = array( 'post', array(), array( 'terms' => array( 'category' => array( self::NOBODY ) ) ), 'saddle_unknown_term', 'saddle/list-categories' );
		$cases['post: tag terms']      = array( 'post', array(), array( 'terms' => array( 'post_tag' => array( self::NOBODY ) ) ), 'saddle_unknown_term', 'saddle/list-tags' );
		return $cases;
	}

	private function assert_refused( $result, $code, $says ) {
		$this->assertWPError( $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertStringContainsString( $says, $result->get_error_message() );
		$this->assertStringContainsString( 'Nothing was saved.', $result->get_error_message() );
	}

	/** @dataProvider data_unknown */
	public function test_create_refuses_what_does_not_exist( $tool, $input, $unknown, $code, $says ) {
		$before = $this->count_all();
		$tags   = wp_count_terms( array( 'taxonomy' => 'post_tag' ) );

		$result = $this->run_ability(
			'create-' . $tool,
			$input + $unknown + array(
				'title' => 'Never saved',
				'tags'  => array( 'never-made' ),
			)
		);

		$this->assert_refused( $result, $code, $says );
		$this->assertSame( $before, $this->count_all(), 'Nothing was created.' );
		$this->assertSame( $tags, wp_count_terms( array( 'taxonomy' => 'post_tag' ) ), 'No tag was made for it.' );
	}

	/** @dataProvider data_unknown */
	public function test_update_refuses_what_does_not_exist( $tool, $input, $unknown, $code, $says ) {
		$image  = $this->image();
		$parent = self::factory()->post->create( array( 'post_type' => isset( $input['post_type'] ) ? $input['post_type'] : $tool ) );
		$genre  = self::factory()->term->create( array( 'taxonomy' => 'genre' ) );
		$start  = array(
			'title'          => 'Old title',
			'featured_media' => $image,
			'parent'         => $parent,
			'terms'          => array( 'genre' => array( $genre ) ),
		);
		if ( 'post' === $tool && ! $input ) {
			$start['category_ids'] = array( self::factory()->category->create() );
		}
		$created = $this->run_ability( 'create-' . $tool, $input + $start );
		$this->assertNotWPError( $created );
		$id     = $created['id'];
		$before = $this->state( $id );
		$this->assertSame( $image, $before['image'] );
		$this->assertSame( array( $genre ), $before['genre'] );

		$result = $this->run_ability(
			'update-' . $tool,
			$input + $unknown + array(
				'id'    => $id,
				'title' => 'New title',
			)
		);

		$this->assert_refused( $result, $code, $says );
		$this->assertSame( $before, $this->state( $id ), 'The item is as it was.' );
	}

	private function state( $id ) {
		$post = get_post( $id );
		return array(
			'title'    => $post->post_title,
			'author'   => $post->post_author,
			'parent'   => $post->post_parent,
			'image'    => get_post_thumbnail_id( $id ),
			'category' => wp_get_object_terms( $id, 'category', array( 'fields' => 'ids' ) ),
			'genre'    => wp_get_object_terms( $id, 'genre', array( 'fields' => 'ids' ) ),
		);
	}

	/** A file that is not an image took the current featured image away. */
	public function test_a_featured_image_that_is_not_an_image_is_refused() {
		$image = $this->image();
		$pdf   = self::factory()->attachment->create_object(
			array(
				'file'           => 'terms.pdf',
				'post_mime_type' => 'application/pdf',
			)
		);
		$page  = $this->run_ability(
			'create-page',
			array(
				'title'          => 'Pictured',
				'featured_media' => $image,
			)
		);

		foreach ( array( $pdf, $page['id'] ) as $not_an_image ) {
			$this->assert_refused(
				$this->run_ability(
					'update-page',
					array(
						'id'             => $page['id'],
						'featured_media' => $not_an_image,
					)
				),
				'saddle_unknown_featured_media',
				'No image with ID ' . $not_an_image
			);
			$this->assertSame( $image, get_post_thumbnail_id( $page['id'] ) );
		}
	}

	/** With drafts only on, a publish previews first; not for a call that can't work. */
	public function test_no_confirm_token_for_a_refused_call() {
		Saddle_Capabilities::set_drafts_only( true );
		$id      = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$pending = count( Saddle_Approval::pending() );
		$publish = array(
			'id'     => $id,
			'status' => 'publish',
		);

		foreach ( array(
			'saddle_unknown_author'         => array( 'author' => self::NOBODY ),
			'saddle_unknown_term'           => array( 'category_ids' => array( self::NOBODY ) ),
			'saddle_unknown_featured_media' => array( 'featured_media' => self::NOBODY ),
		) as $code => $unknown ) {
			$this->assert_refused( $this->run_ability( 'update-post', $publish + $unknown ), $code, '999999' );
		}
		$this->assertCount( $pending, Saddle_Approval::pending() );
		$this->assertSame( 'draft', get_post_status( $id ) );

		$this->assertArrayHasKey( 'confirm_token', $this->run_ability( 'update-post', $publish ), 'The same call without the mistake still previews.' );
	}

	/** Who may not set another author is told so, not which accounts exist. */
	public function test_an_account_that_may_not_set_the_author_learns_nothing_about_users() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$result = $this->run_ability(
			'create-post',
			array(
				'title'  => 'Mine',
				'author' => self::NOBODY,
			)
		);

		$this->assertSame( 'saddle_forbidden', $result->get_error_code() );
	}

	/* -------- what worked before still works -------- */

	public function test_what_exists_is_saved_and_zero_still_removes() {
		$author = self::factory()->user->create( array( 'role' => 'editor' ) );
		$image  = $this->image();
		$parent = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$shelf  = self::factory()->term->create( array( 'taxonomy' => 'shelf' ) );

		$page = $this->run_ability(
			'create-page',
			array(
				'title'          => 'All of it',
				'author'         => $author,
				'featured_media' => $image,
				'parent'         => $parent,
				'terms'          => array( 'shelf' => array( $shelf ) ),
			)
		);
		$this->assertSame( array( $author, $image, $parent ), array( $page['author'], $page['featured_media'], $page['parent'] ) );
		$this->assertSame( array( $shelf ), wp_get_object_terms( $page['id'], 'shelf', array( 'fields' => 'ids' ) ) );

		$page = $this->run_ability(
			'update-page',
			array(
				'id'             => $page['id'],
				'featured_media' => 0,
				'parent'         => 0,
				'terms'          => array( 'shelf' => array() ),
			)
		);
		$this->assertSame( array( $author, 0, 0 ), array( $page['author'], $page['featured_media'], $page['parent'] ) );
		$this->assertSame( array(), wp_get_object_terms( $page['id'], 'shelf', array( 'fields' => 'ids' ) ) );
	}

	/** Documented answers stay: the rest is saved, and terms_denied names what was not. */
	public function test_an_unknown_name_and_a_foreign_taxonomy_are_still_reported() {
		$created = $this->run_ability(
			'create-post',
			array(
				'post_type' => 'book',
				'title'     => 'Reported',
				'terms'     => array(
					'shelf'    => array( 'No such shelf' ),
					'category' => array( self::NOBODY ),
				),
			)
		);

		$this->assertNotWPError( $created );
		$this->assertSame( array( 'shelf:No such shelf', 'category' ), $created['terms_denied'] );
	}

	/**
	 * "category_ids" and "tags" are for ordinary posts. On any other type they
	 * set nothing, so the answer says so.
	 */
	public function test_category_ids_and_tags_on_another_type_are_reported() {
		$news = self::factory()->category->create();
		$sent = array(
			'post_type'    => 'book',
			'title'        => 'Reported',
			'category_ids' => array( $news ),
			'tags'         => array( 'fresh' ),
			'terms'        => array( 'genre' => array( 'Fiction' ) ),
		);

		$created = $this->run_ability( 'create-post', $sent );
		$this->assertNotWPError( $created );
		$this->assertSame( array( 'category_ids', 'tags' ), $created['terms_denied'] );
		$this->assertSame( array( 'Fiction' ), wp_get_object_terms( $created['id'], 'genre', array( 'fields' => 'names' ) ) );

		$updated = $this->run_ability(
			'update-post',
			array(
				'post_type' => 'book',
				'id'        => $created['id'],
				'tags'      => array( 'fresh' ),
			)
		);
		$this->assertNotWPError( $updated );
		$this->assertSame( array( 'tags' ), $updated['terms_denied'] );

		// Empty lists ask for nothing, and a post sets both.
		$empty = $this->run_ability(
			'create-post',
			array(
				'category_ids' => array(),
				'tags'         => array(),
			) + $sent
		);
		$this->assertArrayNotHasKey( 'terms_denied', $empty );
		$post = $this->run_ability( 'create-post', array( 'post_type' => 'post' ) + $sent );
		$this->assertArrayNotHasKey( 'terms_denied', $post );
		$this->assertSame( array( array( $news ), array( 'fresh' ) ), array( $post['category_ids'], $post['tags'] ) );
	}

	/** Posts have no parent: the field is documented as ignored there. */
	public function test_a_parent_is_still_ignored_for_posts() {
		$created = $this->run_ability(
			'create-post',
			array(
				'title'  => 'No parent',
				'parent' => self::NOBODY,
			)
		);

		$this->assertNotWPError( $created );
		$this->assertSame( 0, get_post( $created['id'] )->post_parent );
	}
}
