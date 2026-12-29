<?php
/**
 * Text is saved as sent, backslashes included, by Saddle's tools and logs (#536).
 *
 * WordPress takes one level of backslashes off everything handed to its save
 * functions, so each call must add one first. One test per place; posts and
 * pages are in content-write-test.php, Unsplash in unsplash-test.php, and the
 * site's global styles in blocks-test.php.
 *
 * @package Saddle
 */

class Saddle_Backslashes_Test extends WP_UnitTestCase {

	const TEXT = 'Paths: C:\Users\me and \d+';

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Saddle_Capabilities::set_tier( 'write' );
	}

	public function tear_down() {
		delete_option( Saddle_Capabilities::DRAFTS_ONLY_OPTION );
		Saddle_Capabilities::set_tier( 'read' );
		parent::tear_down();
	}

	/* -------- helpers -------- */

	private function run_ability( $name, array $input = array() ) {
		$result = wp_get_ability( 'saddle/' . $name )->execute( $input );
		$this->assertNotWPError( $result, $name );
		return $result;
	}

	/** The four text fields of a media item, all holding the same text. */
	private function media_fields() {
		return array_fill_keys( array( 'title', 'caption', 'description', 'alt' ), self::TEXT );
	}

	private function saved_media( $id ) {
		$post = get_post( $id );
		return array(
			'title'       => $post->post_title,
			'caption'     => $post->post_excerpt,
			'description' => $post->post_content,
			'alt'         => get_post_meta( $id, '_wp_attachment_image_alt', true ),
		);
	}

	/** A change that waits, on a target an add-on may name with any text. */
	private function gate_args() {
		return array(
			'action'  => 'an-add-on-tool',
			'target'  => 'A\B',
			'summary' => 'Run a tool',
			'execute' => '__return_true',
		);
	}

	/* -------- media -------- */

	public function test_upload_media_keeps_backslashes() {
		$png   = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
		$media = $this->run_ability(
			'upload-media',
			array(
				'data'     => $png,
				'filename' => 'dot.png',
			) + $this->media_fields()
		);

		$this->assertSame( $this->media_fields(), $this->saved_media( $media['id'] ) );
	}

	public function test_update_media_keeps_backslashes() {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => 'photo.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		$this->run_ability( 'update-media', array( 'id' => $id ) + $this->media_fields() );

		$this->assertSame( $this->media_fields(), $this->saved_media( $id ) );
	}

	/* -------- categories and tags -------- */

	/**
	 * @dataProvider term_tools
	 */
	public function test_a_new_term_keeps_backslashes( $tool ) {
		$made = $this->run_ability(
			$tool,
			array(
				'name'        => 'AC\DC',
				'description' => self::TEXT,
			)
		);
		$term = get_term( $made['id'] );

		$this->assertSame( array( 'AC\DC', self::TEXT ), array( $term->name, $term->description ) );
	}

	public function term_tools() {
		return array(
			'create-category' => array( 'create-category' ),
			'create-tag'      => array( 'create-tag' ),
		);
	}

	/* -------- Rank Math -------- */

	public function test_rank_math_post_fields_keep_backslashes() {
		$id   = self::factory()->post->create();
		$sent = array_fill_keys( array( 'title', 'description', 'og_title', 'og_description', 'twitter_title', 'twitter_description' ), self::TEXT );
		$this->run_ability( 'rank-math-edit-post-seo', array( 'post_id' => $id ) + $sent );

		$this->assertSame( $sent, array_intersect_key( $this->run_ability( 'rank-math-get-post-seo', array( 'post_id' => $id ) ), $sent ) );
		$this->assertSame( self::TEXT, get_post_meta( $id, 'rank_math_title', true ) );
	}

	public function test_rank_math_term_fields_keep_backslashes() {
		$id = self::factory()->category->create();
		$this->run_ability(
			'rank-math-edit-term-seo',
			array(
				'term_id'     => $id,
				'title'       => self::TEXT,
				'description' => self::TEXT,
			)
		);

		$this->assertSame( self::TEXT, get_term_meta( $id, 'rank_math_title', true ) );
		$this->assertSame( self::TEXT, get_term_meta( $id, 'rank_math_description', true ) );
	}

	/* -------- Logs and "Needs your OK" -------- */

	public function test_the_line_in_logs_keeps_backslashes() {
		$this->run_ability( 'create-post', array( 'title' => self::TEXT ) );

		$this->assertStringContainsString( self::TEXT, Saddle_Log::query( 1 )['entries'][0]['summary'] );
	}

	public function test_the_line_in_needs_your_ok_keeps_backslashes() {
		Saddle_Capabilities::set_drafts_only( true );
		$id = self::factory()->post->create(
			array(
				'post_status' => 'draft',
				'post_title'  => wp_slash( self::TEXT ),
			)
		);
		$asked = $this->run_ability(
			'update-post',
			array(
				'id'     => $id,
				'status' => 'publish',
			)
		);

		$this->assertStringContainsString( self::TEXT, $asked['summary'] );
		$this->assertSame( $asked['summary'], Saddle_Approval::pending()[0]['summary'], 'The owner reads what the agent was told.' );
	}

	/** An agent names itself, so its name is free text too. */
	public function test_needs_your_ok_keeps_the_agents_name() {
		update_option( Saddle_Connections::OPTION, array( 'key:no-such-key' => array( 'client_name' => 'Agent \ One' ) ) );
		$GLOBALS['wp_rest_application_password_uuid'] = 'no-such-key';
		Saddle_Approval::gate( $this->gate_args() );
		unset( $GLOBALS['wp_rest_application_password_uuid'] );

		$this->assertSame( 'Agent \ One', Saddle_Approval::pending()[0]['app'] );
		delete_option( Saddle_Connections::OPTION );
	}

	/** The confirm call compares its target with the saved one. */
	public function test_a_target_with_a_backslash_can_be_confirmed() {
		$args          = $this->gate_args();
		$args['input'] = array( 'confirm_token' => Saddle_Approval::gate( $args )['confirm_token'] );

		$this->assertTrue( Saddle_Approval::gate( $args ) );
		$this->assertSame( 'A\B', Saddle_Log::query( 1 )['entries'][0]['target'] );
	}

	/* -------- menus, patterns, skills -------- */

	public function test_a_menu_keeps_backslashes_and_is_found_by_its_name() {
		$made = $this->run_ability( 'create-menu', array( 'name' => 'AC\DC' ) );

		$this->assertSame( 'AC\DC', wp_get_nav_menu_object( $made['created'] )->name );
		$this->assertSame( $made['menu'], $this->run_ability( 'get-menu', array( 'menu' => 'AC\DC' ) ) );
	}

	public function test_a_menu_item_keeps_backslashes_when_another_field_changes() {
		$menu = wp_create_nav_menu( 'Main' );
		$id   = $this->run_ability(
			'add-menu-item',
			array(
				'menu'  => $menu,
				'type'  => 'custom',
				'url'   => 'https://example.com',
				'title' => self::TEXT,
			)
		)['added'];
		$this->assertSame( self::TEXT, get_post( $id )->post_title );

		$this->run_ability(
			'update-menu-item',
			array(
				'id'          => $id,
				'description' => self::TEXT,
			)
		);
		$this->run_ability(
			'update-menu-item',
			array(
				'id'     => $id,
				'target' => '_blank',
			)
		);
		$item = get_post( $id );
		$this->assertSame( array( self::TEXT, self::TEXT ), array( $item->post_title, $item->post_content ) );
	}

	public function test_a_saved_pattern_keeps_the_backslashes_in_its_title() {
		$made = $this->run_ability(
			'save-pattern',
			array(
				'title'   => self::TEXT,
				'content' => '<!-- wp:paragraph --><p>' . self::TEXT . '</p><!-- /wp:paragraph -->',
			)
		);

		$post = get_post( $made['id'] );
		$this->assertSame( self::TEXT, $post->post_title );
		$this->assertStringContainsString( self::TEXT, $post->post_content );
	}

	public function test_a_skill_keeps_backslashes() {
		$skill = Saddle_Skills::install( "---\nname: Paths\ndescription: " . self::TEXT . "\nwhen_to_use: " . self::TEXT . "\n---\n\n" . self::TEXT );

		$this->assertNotWPError( $skill );
		$this->assertSame( array( self::TEXT, self::TEXT, self::TEXT ), array( $skill['description'], $skill['when_to_use'], trim( $skill['body'] ) ) );
	}
}
