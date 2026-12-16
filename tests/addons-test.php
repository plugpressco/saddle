<?php
/**
 * `saddle_addons` (2026-12-16): the add-ons with a page of their own name
 * themselves for Overview. What they hand over is another plugin's data, so
 * it is cleaned before the page draws it.
 *
 * @package Saddle
 */

class Saddle_Addons_Test extends WP_UnitTestCase {

	public function tear_down() {
		remove_all_filters( 'saddle_addons' );
		parent::tear_down();
	}

	/**
	 * Names the given add-ons through the filter.
	 *
	 * @param mixed $addons What the filter returns.
	 */
	private function name( $addons ) {
		add_filter(
			'saddle_addons',
			static function () use ( $addons ) {
				return $addons;
			}
		);
	}

	public function test_nothing_is_listed_by_default() {
		$this->assertSame( array(), Saddle_Addons::all() );
		$this->assertSame( array(), Saddle_Addons::for_app() );
	}

	public function test_an_add_on_is_listed_with_its_title_status_and_page() {
		$this->name(
			array(
				'analytics' => array(
					'title'  => 'Analytics',
					'status' => '12 visitors today',
					'url'    => admin_url( 'admin.php?page=saddle-analytics' ),
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'key'    => 'analytics',
					'title'  => 'Analytics',
					'status' => '12 visitors today',
					'url'    => admin_url( 'admin.php?page=saddle-analytics' ),
				),
			),
			Saddle_Addons::for_app()
		);
	}

	public function test_add_ons_are_sorted_by_title_whichever_loaded_first() {
		$this->name(
			array(
				'rank'      => array( 'title' => 'Rank' ),
				'zebra'     => array( 'title' => 'zebra' ),
				'analytics' => array( 'title' => 'Analytics' ),
			)
		);

		$this->assertSame( array( 'analytics', 'rank', 'zebra' ), array_keys( Saddle_Addons::all() ) );
	}

	public function test_title_and_status_are_plain_text_on_one_line() {
		$this->name(
			array(
				'rank' => array(
					'title'  => '<b>Rank</b><script>alert(1)</script>',
					'status' => "69/100,\n  <a href=\"x\">3 fixes</a>   waiting",
				),
			)
		);

		$rank = Saddle_Addons::all()['rank'];
		$this->assertSame( 'Rank', $rank['title'] );
		$this->assertSame( '69/100, 3 fixes waiting', $rank['status'] );
		$this->assertSame( '', $rank['url'], 'No address given, so no Open link.' );
	}

	public function test_bad_utf8_leaves_the_line_out_without_a_warning() {
		$this->name(
			array(
				'rank' => array(
					'title'  => 'Rank',
					'status' => "69/100 \xC3\x28 waiting",
				),
			)
		);

		$this->assertSame( '', Saddle_Addons::all()['rank']['status'] );
	}

	public function test_an_add_on_without_a_title_or_with_a_bad_shape_is_left_out() {
		$this->name(
			array(
				'blank'  => array( 'title' => '  ' ),
				'none'   => array( 'status' => 'On' ),
				'string' => 'Analytics',
				'array'  => array( 'title' => array( 'Analytics' ) ),
				''       => array( 'title' => 'No key' ),
				'ok'     => array( 'title' => 'Fine' ),
			)
		);

		$this->assertSame( array( 'ok' ), array_keys( Saddle_Addons::all() ) );
	}

	public function test_keys_are_cleaned_and_the_first_of_a_clash_wins() {
		$this->name(
			array(
				'Rank'  => array( 'title' => 'First' ),
				'rank'  => array( 'title' => 'Second' ),
				'a b!c' => array( 'title' => 'Odd key' ),
			)
		);

		$addons = Saddle_Addons::all();
		$this->assertSame( array( 'rank', 'abc' ), array_keys( $addons ) );
		$this->assertSame( 'First', $addons['rank']['title'] );
	}

	/**
	 * Only an admin page of this site becomes a link: never another site,
	 * a script address or the site's front end.
	 */
	public function test_only_an_admin_page_of_this_site_is_kept() {
		$this->name(
			array(
				'own'       => array(
					'title' => 'Own',
					'url'   => admin_url( 'admin.php?page=saddle-rank&tab=fixes' ),
				),
				'other'     => array(
					'title' => 'Other',
					'url'   => 'https://example.org/wp-admin/admin.php?page=x',
				),
				'script'    => array(
					'title' => 'Script',
					'url'   => 'javascript:alert(1)',
				),
				'front'     => array(
					'title' => 'Front',
					'url'   => home_url( '/about/' ),
				),
				'climb'     => array(
					'title' => 'Climb',
					'url'   => admin_url( '../wp-login.php' ),
				),
				'lookalike' => array(
					'title' => 'Lookalike',
					'url'   => admin_url() . '@example.org',
				),
			)
		);

		$addons = Saddle_Addons::all();
		$this->assertSame( admin_url( 'admin.php?page=saddle-rank&tab=fixes' ), $addons['own']['url'] );
		foreach ( array( 'other', 'script', 'front', 'climb' ) as $key ) {
			$this->assertSame( '', $addons[ $key ]['url'], $key );
		}
		// Still under /wp-admin/ of this host, so it is this site's admin.
		$this->assertStringStartsWith( admin_url(), $addons['lookalike']['url'] );
	}

	public function test_http_and_https_count_as_the_same_site() {
		$https = set_url_scheme( admin_url( 'admin.php?page=saddle-rank' ), 'https' );
		$http  = set_url_scheme( admin_url( 'admin.php?page=saddle-rank' ), 'http' );

		$this->assertSame( $https, Saddle_Addons::admin_link( $https ) );
		$this->assertSame( $http, Saddle_Addons::admin_link( $http ) );
	}

	public function test_a_filter_that_returns_nonsense_or_throws_breaks_nothing() {
		$this->name( 'not a list' );
		$this->assertSame( array(), Saddle_Addons::all() );

		remove_all_filters( 'saddle_addons' );
		add_filter(
			'saddle_addons',
			static function () {
				throw new RuntimeException( 'Broken add-on.' );
			}
		);
		$this->assertSame( array(), Saddle_Addons::all() );
	}

	public function test_long_lines_are_cut_and_the_list_is_capped() {
		$many = array();
		for ( $i = 0; $i < Saddle_Addons::MAX + 5; $i++ ) {
			$many[ 'addon' . $i ] = array(
				'title'  => str_repeat( 'T', 200 ),
				'status' => str_repeat( 'S', 400 ),
			);
		}
		$this->name( $many );

		$addons = Saddle_Addons::all();
		$this->assertCount( Saddle_Addons::MAX, $addons );
		$this->assertSame( Saddle_Addons::MAX_TITLE, strlen( $addons['addon0']['title'] ) );
		$this->assertSame( Saddle_Addons::MAX_LINE, strlen( $addons['addon0']['status'] ) );
	}

	public function test_a_tile_keeps_its_number_label_trend_and_note() {
		$this->name(
			array(
				'analytics' => array(
					'title'  => 'Analytics',
					'status' => '12 visitors today',
					'number' => 12,
					'label'  => 'visitors <b>today</b>',
					'trend'  => array( 3, '41', 0, 12 ),
					'note'   => '238 this week',
				),
			)
		);

		$tile = Saddle_Addons::all()['analytics'];
		$this->assertSame( 12, $tile['number'] );
		$this->assertSame( 'visitors today', $tile['label'] );
		$this->assertSame( array( 3, 41, 0, 12 ), $tile['trend'] );
		$this->assertSame( '238 this week', $tile['note'] );
		$this->assertArrayNotHasKey( 'score', $tile );
	}

	public function test_a_score_is_kept_only_from_0_to_100() {
		$this->name(
			array(
				'rank'  => array(
					'title' => 'Rank',
					'score' => 69,
				),
				'over'  => array(
					'title' => 'Over',
					'score' => 101,
				),
				'float' => array(
					'title' => 'Float',
					'score' => 6.9,
				),
			)
		);

		$addons = Saddle_Addons::all();
		$this->assertSame( 69, $addons['rank']['score'] );
		$this->assertArrayNotHasKey( 'score', $addons['over'] );
		$this->assertArrayNotHasKey( 'score', $addons['float'] );
	}

	public function test_a_part_that_is_not_clean_is_left_out_alone() {
		$this->name(
			array(
				'odd' => array(
					'title'  => 'Odd',
					'status' => 'Still here',
					'number' => -4,
					'label'  => array( 'not text' ),
					'trend'  => array( 1, 'two', 3 ),
					'note'   => '   ',
				),
				'one' => array(
					'title' => 'One point',
					'trend' => array( 5 ),
				),
				'big' => array(
					'title' => 'Too many points',
					'trend' => array_fill( 0, Saddle_Addons::MAX_TREND + 1, 1 ),
				),
			)
		);

		$addons = Saddle_Addons::all();
		$this->assertSame(
			array(
				'title'  => 'Odd',
				'status' => 'Still here',
				'url'    => '',
			),
			$addons['odd']
		);
		$this->assertArrayNotHasKey( 'trend', $addons['one'] );
		$this->assertArrayNotHasKey( 'trend', $addons['big'] );
	}

	public function test_the_app_gets_the_tile_parts_with_the_key() {
		$this->name(
			array(
				'rank' => array(
					'title' => 'Rank',
					'score' => '69',
					'label' => '3 fixes waiting',
				),
			)
		);

		$this->assertSame(
			array(
				array(
					'key'    => 'rank',
					'title'  => 'Rank',
					'status' => '',
					'url'    => '',
					'score'  => 69,
					'label'  => '3 fixes waiting',
				),
			),
			Saddle_Addons::for_app()
		);
	}
}
