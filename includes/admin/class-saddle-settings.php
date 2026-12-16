<?php
/**
 * Admin menu page that mounts the React app.
 *
 * @package Saddle
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the Saddle menu and its pages, and enqueues the built React assets
 * onto them.
 *
 * Saddle is one top-level menu. Every page is a submenu under it: Overview,
 * Agent setup, the installed modules, Context, Logs, Settings and Get Premium
 * (see Saddle_Modules). The submenu picks the page. Every page has a header whose
 * breadcrumb reads "Saddle / Page". A module's page adds a left sidebar of
 * its sections (`&tab=`) and, in a section with pages, an icon tab row
 * (`&sub=`); a drill-in (`&view=`) opens one item (planning/MODULE-LAYOUT.md).
 */
class Saddle_Settings {

	/**
	 * Home's slug, and the menu's. The connect flow and every old link point at
	 * admin.php?page=saddle, so it stays the top-level page.
	 */
	const PAGE_SLUG = 'saddle';

	/**
	 * Register the menu and one submenu page per area. Hooked at priority 9 so
	 * the menu exists before a sibling plugin adds to it at the default 10.
	 */
	public static function register_menu() {
		$bubble = self::waiting_bubble( self::waiting_count() );

		add_menu_page(
			__( 'SaddleWP', 'saddle' ),
			__( 'SaddleWP', 'saddle' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' ),
			self::menu_icon(),
			// PlugPress ecosystem menu band (see @plugpress/ui php/menu-positions.php).
			'58.20'
		);
		self::add_bubble_to_menu( $bubble );

		self::$hooks = array();
		foreach ( Saddle_Modules::areas() as $key => $area ) {
			if ( ! $area['nav'] ) {
				continue;
			}

			// The first submenu shares the menu's slug, which is what renames
			// WordPress's automatic "Saddle" item to "Home". WordPress prints a
			// submenu title as HTML (wp-admin/menu-header.php), so the label is
			// escaped here. Labels only, no icons (#369). Overview's count
			// bubble can ride in its title: WordPress names a submenu page's
			// hook after its slug and the top-level menu, never its own title.
			$hook = add_submenu_page(
				self::PAGE_SLUG,
				/* translators: %s: page name, such as Overview or MCP. */
				sprintf( __( '%s ‹ SaddleWP', 'saddle' ), $area['title'] ),
				self::menu_title( $key, $area ) . ( 'home' === $key ? $bubble : '' ),
				$area['capability'],
				$area['slug'],
				array( __CLASS__, 'render_page' )
			);

			if ( $hook ) {
				self::$hooks[ $hook ] = $key;
			}
		}

		add_action( 'in_admin_header', array( __CLASS__, 'setup_notice_quarantine' ) );
	}

	/**
	 * Put the count bubble after the SaddleWP item's title in the menu, once
	 * the item is registered. Never in add_menu_page()'s title: WordPress
	 * names the hook and screen of every page under the menu after that title
	 * (`$admin_page_hooks`), so they would change with the count, and only
	 * while something waits. WordPress prints the title as HTML, so the name
	 * is escaped here; the bubble is built from escaped parts.
	 *
	 * @param string $bubble Markup from waiting_bubble(), or ''.
	 */
	private static function add_bubble_to_menu( $bubble ) {
		global $menu;

		if ( '' === $bubble || ! is_array( $menu ) ) {
			return;
		}

		foreach ( $menu as $position => $item ) {
			if ( isset( $item[0], $item[2] ) && self::PAGE_SLUG === $item[2] ) {
				$menu[ $position ][0] = esc_html( $item[0] ) . $bubble; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Our own item's label, after WordPress has named its hooks.
				return;
			}
		}
	}

	/**
	 * How many changes wait for the owner's OK, for the menu, or 0 for
	 * someone who cannot open SaddleWP's pages: they never see the menu, so
	 * nothing is counted for them.
	 *
	 * @return int
	 */
	private static function waiting_count() {
		if ( ! current_user_can( 'manage_options' ) || ! class_exists( 'Saddle_Approval_Count' ) ) {
			return 0;
		}

		return Saddle_Approval_Count::get();
	}

	/**
	 * WordPress's own count bubble, as on Comments, for the SaddleWP menu and
	 * its Overview item while changes wait for the owner's OK (#476). Nothing
	 * at zero.
	 *
	 * Two details differ from Comments' markup, both found on a real site.
	 * `update-plugins` beside `awaiting-mod`, as WooCommerce's menu does:
	 * WordPress darkens only an `update-plugins` bubble on the open menu of a
	 * page with a submenu, so without it the bubble is blue on blue on
	 * SaddleWP's own pages in the default "Modern" colours. And the number's
	 * class is not `pending-count`: the Comments screen and the Dashboard's
	 * Activity box add to or take from every `span.pending-count` on the page
	 * when a comment is approved, which would change this count too.
	 *
	 * @param int $count How many wait.
	 * @return string Markup, with a space before it, or ''.
	 */
	public static function waiting_bubble( $count ) {
		$count = absint( $count );
		if ( $count < 1 ) {
			return '';
		}

		return sprintf(
			' <span class="awaiting-mod update-plugins count-%1$d"><span class="saddle-waiting-count" aria-hidden="true">%2$s</span><span class="screen-reader-text">%3$s</span></span>',
			$count,
			esc_html( number_format_i18n( $count ) ),
			esc_html(
				sprintf(
					/* translators: %d: how many changes wait for the owner's OK. */
					_n( '%d change is waiting for your OK.', '%d changes are waiting for your OK.', $count, 'saddle' ),
					$count
				)
			)
		);
	}

	/**
	 * A page's label in the Saddle menu: its name, escaped (WordPress prints
	 * a submenu title as HTML), and for Get Premium a gold crown before it. No
	 * other item has an icon (#369, #373).
	 *
	 * @param string $key  Area key.
	 * @param array  $area The area.
	 * @return string Markup.
	 */
	public static function menu_title( $key, array $area ) {
		$label = esc_html( $area['title'] );
		if ( 'plans' !== $key ) {
			return $label;
		}

		$crown = Saddle_Nav_Icons::svg( 'crown', 16 );

		return '' === $crown
			? $label
			: '<span class="saddle-get-pro-crown" style="display:inline-block;vertical-align:-3px;margin-inline-end:6px;color:#f0c33c" aria-hidden="true">' . $crown . '</span>' . $label;
	}

	/**
	 * The Saddle menu's order (#489, 2026-12-06): Overview, Agent setup, the
	 * modules other plugins still register (an older Saddle Analytics
	 * first), then Context, Logs, Settings and Get Premium, as
	 * Saddle_Modules::areas() lists them. A plain list with no dividing
	 * line; only Get Premium carries an icon, its crown.
	 *
	 * A plugin that adds its own submenu item at a later priority lands
	 * after whatever is already there, so the order is settled once every
	 * plugin has had its turn: Core's first pages (and an older Analytics)
	 * lead, Core's last pages close, and everything else keeps its order
	 * between them.
	 */
	public static function order_submenu() {
		global $submenu;

		if ( empty( $submenu[ self::PAGE_SLUG ] ) || ! is_array( $submenu[ self::PAGE_SLUG ] ) ) {
			return;
		}

		$areas = Saddle_Modules::areas();
		$lead  = array( $areas['home']['slug'], $areas['connections']['slug'] );
		if ( isset( $areas['analytics'] ) ) {
			$lead[] = $areas['analytics']['slug'];
		}
		$close = array( $areas['context']['slug'], $areas['logs']['slug'], $areas['settings']['slug'] );
		if ( isset( $areas['plans'] ) ) {
			$close[] = $areas['plans']['slug'];
		}

		$first  = array();
		$middle = array();
		$last   = array();
		foreach ( $submenu[ self::PAGE_SLUG ] as $item ) {
			$slug     = isset( $item[2] ) ? $item[2] : '';
			$lead_at  = array_search( $slug, $lead, true );
			$close_at = array_search( $slug, $close, true );
			if ( false !== $lead_at ) {
				$first[ $lead_at ] = $item;
			} elseif ( false !== $close_at ) {
				$last[ $close_at ] = $item;
			} else {
				$middle[] = $item;
			}
		}

		ksort( $first );
		ksort( $last );

		$submenu[ self::PAGE_SLUG ] = array_merge( array_values( $first ), $middle, array_values( $last ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reordering our own menu's items, after every plugin has added to it.
	}

	/**
	 * Permissions was a tab of Connections until #285 and is gone: access is
	 * chosen per app on Agent setup. An old link to it
	 * (`page=saddle-connections&tab=permissions`) goes to Agent setup, once,
	 * before anything is drawn. Services was a page until #369: WordPress
	 * refuses an address it no longer knows before `admin_init`, so this also
	 * runs on `admin_page_access_denied` and sends it to Settings. The same
	 * catches Analytics' and Rank's old addresses while they are not on.
	 */
	public static function redirect_legacy() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading which page was asked for; nothing is changed.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$target = self::legacy_target( $page, $tab );
		if ( '' !== $target ) {
			wp_safe_redirect( $target );
			exit;
		}
	}

	/**
	 * Where an old Saddle admin address now lives, or '' when it is current.
	 *
	 * @param string $page `admin.php?page=` value.
	 * @param string $tab  `&tab=` value.
	 * @return string
	 */
	public static function legacy_target( $page, $tab ) {
		if ( 'saddle-connections' === $page && 'permissions' === $tab ) {
			return Saddle_Modules::url( 'connections' );
		}

		// Services was a page from #291 to #369: its accounts and add-on
		// switches are on Settings now.
		if ( 'saddle-services' === $page ) {
			return add_query_arg( 'section', 'services', Saddle_Modules::url( 'settings' ) );
		}

		// Saddle's menu had an Analytics page until 2026-12-16 (#373), and
		// Saddle Rank's page was in it too. Both add-ons have their own menu
		// now; while one is not on, its old address goes to Overview, which
		// offers it.
		if ( in_array( $page, array( 'saddle-analytics', 'saddle-rank' ), true )
			&& function_exists( 'menu_page_url' )
			&& '' === menu_page_url( $page, false ) ) {
			return Saddle_Modules::url( 'home' );
		}

		return '';
	}

	/**
	 * The Plugins screen row: "Get started" until first run is done, then
	 * "Settings".
	 *
	 * @param string[] $links The plugin's row action links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $links;
		}

		$link = Saddle_Onboarding::is_finished()
			? '<a href="' . esc_url( Saddle_Modules::url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'saddle' ) . '</a>'
			: '<a href="' . esc_url( Saddle_Modules::url( 'home' ) ) . '">' . esc_html__( 'Get started', 'saddle' ) . '</a>';

		array_unshift( $links, $link );

		return $links;
	}

	/**
	 * The Saddle brand mark as a base64 SVG for the admin menu.
	 *
	 * Single-sourced from assets/brand/mark.svg — the same file React's
	 * <BrandMark /> renders — so one SVG edit rebrands every surface. The
	 * file uses fill="currentColor"; swapped to a literal fill here (no
	 * strokes) so core's svg-painter recolors it to match the active admin
	 * color scheme.
	 *
	 * @return string data: URI.
	 */
	private static function menu_icon() {
		$svg = file_exists( SADDLE_DIR . 'assets/brand/mark.svg' )
			? file_get_contents( SADDLE_DIR . 'assets/brand/mark.svg' ) // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file, not a remote request.
			: false;

		if ( ! $svg ) {
			// Fallback: the draped-saddle disc mark as of 1.0.0, so a broken build still has an icon.
			$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 280 280"><path fill="black" fill-rule="evenodd" clip-rule="evenodd" d="M140 0C217.32 0 280 62.6801 280 140C280 217.32 217.32 280 140 280C62.6801 280 1.9021e-06 217.32 0 140C0 62.6801 62.6801 1.47276e-06 140 0ZM185.037 71.0938C167.923 71.0938 159.816 92.6963 140 92.6963C120.184 92.6963 112.077 71.0938 94.9629 71.0938C77.8491 71.0939 63.4375 85.0455 63.4375 104.848V199.358C63.4375 201.746 64.387 204.035 66.0762 205.723C67.7654 207.411 70.0564 208.359 72.4453 208.359H94.9629C97.3518 208.359 99.6428 207.411 101.332 205.723C103.021 204.035 103.971 201.746 103.971 199.358V158.854C103.971 149.305 107.767 140.147 114.523 133.395C121.28 126.643 130.445 122.85 140 122.85C149.555 122.85 158.72 126.643 165.477 133.395C172.233 140.147 176.029 149.305 176.029 158.854V199.358C176.029 201.746 176.979 204.035 178.668 205.723C180.357 207.411 182.648 208.359 185.037 208.359H207.555C209.944 208.359 212.235 207.411 213.924 205.723C215.613 204.035 216.562 201.746 216.562 199.358V104.848C216.562 85.0455 202.151 71.0939 185.037 71.0938Z"/></svg>';
		}

		$svg = str_replace( 'currentColor', 'black', $svg );

		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Standard wp-admin menu icon embedding.
	}

	/**
	 * Hook suffixes of the Saddle pages, mapped to their area keys.
	 *
	 * @var array<string,string>
	 */
	private static $hooks = array();

	/**
	 * Output-buffer level when the notice capture opened (0 = not capturing).
	 *
	 * @var int
	 */
	private static $notice_buffer_level = 0;

	/**
	 * On Saddle's screen only: capture other plugins' admin notices instead of
	 * letting them pile above the app.
	 *
	 * Saddle's own PHP notices register at priority 0 so they print BEFORE the
	 * buffer opens at priority 1; everything after (other plugins default to
	 * 10, plus all_admin_notices output) lands in a hidden container the React
	 * app surfaces behind a quiet disclosure. Notices are moved, not deleted —
	 * dismiss buttons and inline handlers keep working.
	 */
	public static function setup_notice_quarantine() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! isset( self::$hooks[ $screen->id ] ) ) {
			return;
		}
		add_action( 'admin_notices', array( __CLASS__, 'begin_notice_capture' ), 1 );
		add_action( 'all_admin_notices', array( __CLASS__, 'end_notice_capture' ), PHP_INT_MAX );
	}

	/**
	 * Open the capture buffer (admin_notices priority 1).
	 */
	public static function begin_notice_capture() {
		ob_start();
		self::$notice_buffer_level = ob_get_level();
	}

	/**
	 * Close the capture buffer and print its contents into the hidden
	 * quarantine container (all_admin_notices, last).
	 *
	 * Degrades safely: if a notice callback closed our buffer, nothing is
	 * captured and notices show exactly as they do today.
	 */
	public static function end_notice_capture() {
		if ( ! self::$notice_buffer_level || ob_get_level() < self::$notice_buffer_level ) {
			self::$notice_buffer_level = 0;
			return;
		}
		// A notice callback may have opened buffers it never closed — flush
		// them down into ours so their output isn't lost.
		while ( ob_get_level() > self::$notice_buffer_level ) {
			ob_end_flush();
		}
		$html                      = ob_get_clean();
		self::$notice_buffer_level = 0;

		if ( '' === trim( (string) $html ) ) {
			return;
		}
		// Captured wp-admin output, re-emitted verbatim in a hidden container.
		echo '<div id="saddle-foreign-notices" hidden>' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * The area, tab and page of the current request: which page this is,
	 * which of its sections, and which page inside the section. An unknown
	 * tab falls back to the first one, and an empty or unknown page to the
	 * section's first ('' when the section has no pages).
	 *
	 * @return array{0:string,1:string,2:string,3:string} Area, tab, page, and the view inside it ('' for none).
	 */
	private static function current_route() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading which page to draw; nothing is changed.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : self::PAGE_SLUG;
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : '';
		$sub  = isset( $_GET['sub'] ) ? sanitize_key( wp_unslash( (string) $_GET['sub'] ) ) : '';
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( (string) $_GET['view'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$area = Saddle_Modules::area_for_page( $page );
		if ( '' === $area ) {
			$area = 'home';
		}

		$tab = Saddle_Modules::resolve_tab( $area, $tab );

		return array( $area, $tab, Saddle_Modules::resolve_sub( $area, $tab, $sub ), $view );
	}

	/**
	 * Render the mount point for the React app, naming the page, tab and
	 * page inside the tab.
	 */
	public static function render_page() {
		list( $area, $tab, $sub, $view ) = self::current_route();

		printf(
			'<div class="wrap"><div id="saddle-root" data-area="%s" data-tab="%s" data-sub="%s" data-view="%s"></div></div>',
			esc_attr( $area ),
			esc_attr( $tab ),
			esc_attr( $sub ),
			esc_attr( $view )
		);
	}

	/**
	 * The pages, as the admin app needs them: labels, icons, URLs, tabs and
	 * each tab's pages (`subtabs`, `[]` when it has none).
	 *
	 * @return array[]
	 */
	private static function areas_for_app() {
		$out = array();
		foreach ( Saddle_Modules::areas() as $key => $area ) {
			$tabs = array();
			foreach ( $area['tabs'] as $tab => $label ) {
				$tabs[] = array(
					'key'     => $tab,
					'label'   => $label,
					'url'     => esc_url_raw( Saddle_Module_Nav::url( $area, $tab ) ),
					'icon'    => isset( $area['tab_icons'][ $tab ] ) ? $area['tab_icons'][ $tab ] : '',
					'subtabs' => Saddle_Module_Nav::for_app( $area, $tab ),
				);
			}

			$out[] = array(
				'key'     => $key,
				'title'   => $area['title'],
				'icon'    => $area['icon'],
				'url'     => esc_url_raw( Saddle_Module_Nav::url( $area ) ),
				'nav'     => (bool) $area['nav'],
				'module'  => (bool) $area['module'],
				'product' => isset( $area['product'] ) ? $area['product'] : '',
				'version' => isset( $area['version'] ) ? $area['version'] : '',
				'summary' => isset( $area['summary'] ) ? $area['summary'] : '',
				'content' => isset( $area['content'] ) ? $area['content'] : '',
				'layout'  => $area['layout'],
				// The module asked Core to draw its settings gear (#503).
				'gear'    => ! empty( $area['settings_gear'] ),
				'tabs'    => $tabs,
			);
		}

		return $out;
	}

	/**
	 * Saddle Analytics, for the welcome's question and Overview's install row
	 * (#367): whether it is on, installed but off, or missing, and whether
	 * this owner may add it from Saddle's pages. Never offered while
	 * `saddle_show_analytics_offer` says no (Saddle_Modules::offers_analytics()).
	 *
	 * @param array $addons The add-ons that named themselves (Saddle_Addons::all()).
	 * @return array See addon_offer().
	 */
	private static function analytics_offer( array $addons = array() ) {
		$offer = self::addon_offer( 'saddle-analytics', isset( $addons['analytics'] ) );
		if ( ! Saddle_Modules::offers_analytics() ) {
			$offer['canAdd'] = false;
		}

		return $offer;
	}

	/**
	 * Saddle Rank, offered the same way as Saddle Analytics (#409).
	 *
	 * @param array $addons The add-ons that named themselves (Saddle_Addons::all()).
	 * @return array See addon_offer().
	 */
	private static function rank_offer( array $addons = array() ) {
		return self::addon_offer( 'saddle-rank', isset( $addons['rank'] ) );
	}

	/**
	 * One first-party add-on, for the welcome's question and Overview's
	 * install row: whether it is on, installed but off, or missing, and
	 * whether this owner may add it from Saddle's pages. Only Saddle's own
	 * add-ons are offered, each by its fixed slug. One that named itself
	 * through `saddle_addons` is on, wherever its folder is.
	 *
	 * The page adds it through WordPress's own plugins REST endpoint
	 * (`POST /wp/v2/plugins`), signed in as the owner, exactly as the block
	 * directory installs a block: WordPress downloads the package
	 * WordPress.org names. Saddle writes no file, and a Saddle key cannot
	 * reach that route. Never offered on a network, where installing is the
	 * network admin's.
	 *
	 * @param string $slug   The add-on's folder and main file, such as `saddle-rank`.
	 * @param bool   $listed Whether it named itself through `saddle_addons`.
	 * @return array { state: active|inactive|missing, canAdd: bool, url: string, manualUrl: string }
	 */
	private static function addon_offer( $slug, $listed = false ) {
		$file = $slug . '/' . $slug . '.php';
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( $listed || is_plugin_active( $file ) ) {
			$state = 'active';
		} elseif ( file_exists( WP_PLUGIN_DIR . '/' . $file ) ) {
			$state = 'inactive';
		} else {
			$state = 'missing';
		}
		$allowed = ! is_multisite()
			&& current_user_can( 'activate_plugins' )
			&& ( 'missing' !== $state || current_user_can( 'install_plugins' ) );

		return array(
			'state'     => $state,
			'canAdd'    => 'active' !== $state && $allowed,
			'url'       => esc_url_raw( admin_url( 'admin.php?page=' . $slug ) ),
			// Where the owner can do it by hand when the page can't.
			'manualUrl' => esc_url_raw(
				'missing' === $state
					? admin_url( 'plugin-install.php?s=' . $slug . '&tab=search&type=term' )
					: admin_url( 'plugins.php' )
			),
		);
	}

	/**
	 * Enqueue the built React bundle on the Saddle page only.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( ! isset( self::$hooks[ $hook_suffix ] ) ) {
			return;
		}

		list( $area, $tab, $sub, $view ) = self::current_route();

		$areas = Saddle_Modules::areas();
		$setup = ! empty( $areas[ $area ]['module'] ) ? Saddle_Modules::setup( $area ) : null;

		$build_dir = SADDLE_DIR . 'admin/build/';
		$build_url = SADDLE_URL . 'admin/build/';
		$asset_php = $build_dir . 'index.asset.php';

		// The build emits index.asset.php with the exact dependency array and a
		// content hash. Fall back to a hand-maintained list if the build hasn't
		// run yet, so a missing build degrades to "unstyled" rather than fatal.
		if ( file_exists( $asset_php ) ) {
			$asset = require $asset_php;
		} else {
			$asset = array(
				'dependencies' => array( 'react', 'react-dom', 'react-jsx-runtime', 'wp-api-fetch', 'wp-element', 'wp-hooks', 'wp-i18n' ),
				'version'      => SADDLE_VERSION,
			);
		}

		$script_path = $build_dir . 'index.js';
		if ( ! file_exists( $script_path ) ) {
			// No build at all — show a helpful note instead of a blank page.
			// Priority 0 keeps it ahead of the notice quarantine.
			add_action(
				'admin_notices',
				function () {
					if ( get_current_screen() && false !== strpos( get_current_screen()->id, self::PAGE_SLUG ) ) {
						echo '<div class="notice notice-warning"><p>';
						echo esc_html__( 'SaddleWP: the admin UI has not been built yet. Run "npm install && npm run build" in the plugin folder.', 'saddle' );
						echo '</p></div>';
					}
				},
				0
			);
			return;
		}

		wp_enqueue_script(
			'saddle-admin',
			$build_url . 'index.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		// wp-scripts (default config) emits two stylesheets: "index.css" holds the
		// plain-CSS imports (the @plugpress/ui design system), and
		// "style-index.css" holds the compiled style.scss (Saddle's own rules,
		// which alias the design-system --pp-* tokens). Load the design system
		// first, then Saddle on top so its higher-specificity rules win.
		// $asset['version'] hashes index.js only, so a CSS-only change kept the
		// old ?ver= and browsers served the cached stylesheet (#307); each
		// stylesheet carries its own file time as well.
		$ds_dep = array();
		if ( file_exists( $build_dir . 'index.css' ) ) {
			wp_enqueue_style(
				'saddle-admin-ds',
				$build_url . 'index.css',
				array(),
				$asset['version'] . '.' . filemtime( $build_dir . 'index.css' )
			);
			$ds_dep = array( 'saddle-admin-ds' );
		}
		if ( file_exists( $build_dir . 'style-index.css' ) ) {
			wp_enqueue_style(
				'saddle-admin',
				$build_url . 'style-index.css',
				$ds_dep,
				$asset['version'] . '.' . filemtime( $build_dir . 'style-index.css' )
			);
		}

		wp_set_script_translations( 'saddle-admin', 'saddle' );

		$current_user = wp_get_current_user();

		// The design system (light-only) reads its --pp-* tokens from a .pp-scope
		// ancestor, so the page body carries it (portaled overlays inherit too).
		// `saddle-admin-page` marks every Saddle page alike, whatever WordPress
		// names its screen (toplevel_page_saddle, saddle_page_saddle-settings…).
		add_filter(
			'admin_body_class',
			static function ( $classes ) {
				return $classes . ' pp-scope saddle-admin-page';
			}
		);

		// Each add-on works out its own status line, so the filter runs only
		// on Overview, the one page that shows it.
		$addons = 'home' === $area ? Saddle_Addons::all() : array();

		wp_add_inline_script(
			'saddle-admin',
			'window.saddleData = ' . wp_json_encode(
				array(
					'root'          => esc_url_raw( rest_url() ),
					// Base for the ?rest_route= fallback when a host WAF blocks a
					// pretty REST path before WordPress runs (20i StackProtect
					// blocks */settings) — see admin/src/api.js.
					'homeUrl'       => esc_url_raw( trailingslashit( home_url() ) ),
					'nonce'         => wp_create_nonce( 'wp_rest' ),
					'ns'            => Saddle_REST_Admin::REST_NAMESPACE,
					'mcpUrl'        => esc_url_raw( rest_url( Saddle_MCP::REST_NAMESPACE . Saddle_MCP::ROUTE ) ),
					'user'          => $current_user ? $current_user->user_login : '',
					// Per-site MCP server slug ("saddle-plugpress") so someone
					// connecting several Saddle sites gets distinct entries in
					// their client, not five servers all named "saddle".
					'serverSlug'    => Saddle_MCP::server_slug(),
					'adapter'       => Saddle::adapter_available(),
					// Whether ChatGPT can connect at all. ChatGPT's connector
					// screen has no field for a custom HTTP header, so it needs
					// the OAuth path — the wizard uses this to show the right
					// instructions instead of one that cannot be followed.
					'oauth'         => Saddle_OAuth::is_enabled(),
					// Environment facts so the UI can warn before a connect fails.
					'appPasswords'  => function_exists( 'wp_is_application_passwords_available' ) ? (bool) wp_is_application_passwords_available() : true,
					'ssl'           => is_ssl(),
					// Where WordPress itself lists these credentials — linked
					// from the Connect tab for transparency.
					'profileUrl'    => esc_url_raw( admin_url( 'profile.php#application-passwords-section' ) ),
					// Settings → Permalinks: a Saddle account needs pretty
					// permalinks, and the welcome links straight there (#432).
					'permalinksUrl' => esc_url_raw( admin_url( 'options-permalink.php' ) ),
					// The roles' names and hints, weakest first: Agent setup's
					// access list and the welcome read them here, the Allow
					// screen reads the same source (Saddle_Access).
					'roles'         => Saddle_Access::choices(),
					// Offered when the dashboard's own REST calls come back 401 —
					// one cause is simply an expired session, and signing in again
					// is the whole fix. Returns to this screen afterwards.
					'loginUrl'      => esc_url_raw( wp_login_url( Saddle_Modules::url( $area, $tab, $sub ) ) ),
					// Header chrome: plugin version + outbound links. Docs opens the
					// guides on saddle.to, the plugin's own site (its Plugin URI);
					// until they were written it opened the WordPress.org listing.
					// The review link stays on WordPress.org, where reviews live.
					// Both are filterable.
					'version'       => SADDLE_VERSION,
					'docsUrl'       => esc_url_raw( apply_filters( 'saddle_docs_url', 'https://saddle.to/docs/' ) ),
					'rateUrl'       => esc_url_raw( apply_filters( 'saddle_rate_url', 'https://wordpress.org/support/plugin/saddle/reviews/' ) ),
					// The admin app's extension-contract version — addon bundles
					// gate on it before registering (admin/src/extensions.js).
					'shellVersion'  => SADDLE_SHELL_VERSION,
					// Which page this is, and every page the menu has. The
					// frame draws its header and tabs from these, so the menu
					// and the page can never disagree.
					'area'          => $area,
					'tab'           => $tab,
					'sub'           => $sub,
					'view'          => $view,
					// A module's setup tasks, cleaned; Core draws the
					// unfinished ones above the module's first tab.
					'setup'         => $setup ? $setup : array(),
					'areas'         => self::areas_for_app(),
					// The notices for this page and tab, most severe first.
					'notices'       => Saddle_Notices::for_screen( 'saddle', $area . '/' . $tab ),
					// The add-ons with a page of their own (`saddle_addons`),
					// read only for Overview, which lists them.
					'addons'        => Saddle_Addons::for_app( $addons ),
					// Saddle Analytics and Saddle Rank: on, off or missing,
					// and whether this owner may add them here (the welcome,
					// Overview).
					'analytics'     => self::analytics_offer( $addons ),
					'rank'          => self::rank_offer( $addons ),
				)
			) . ';',
			'before'
		);

		// A module's own bundle, which registers its screens (shell v2). It
		// loads after Saddle's, so its filters are in place before the app
		// mounts.
		$areas = Saddle_Modules::areas();
		if ( ! empty( $areas[ $area ]['script'] ) && wp_script_is( $areas[ $area ]['script'], 'registered' ) ) {
			wp_enqueue_script( $areas[ $area ]['script'] );
		}

		/**
		 * Fires after Saddle's admin bundle is enqueued on its page.
		 *
		 * Extenders hook this to enqueue their own bundle with a dependency on
		 * the passed handle — that ordering guarantees their wp.hooks filters
		 * register (at script evaluation) before the app mounts on
		 * DOMContentLoaded. See admin/src/extensions.js for the seam contract.
		 *
		 * @param string $handle Saddle's admin script handle.
		 */
		do_action( 'saddle_admin_enqueue', 'saddle-admin' );
	}
}
