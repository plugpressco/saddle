<?php
/**
 * The add-ons Overview lists: plugins with a page of their own.
 *
 * @package Saddle
 */

defined( 'ABSPATH' ) || exit;

/**
 * The `saddle_addons` filter (2026-12-16). Saddle Analytics and Saddle Rank
 * stand on their own now, each with its own menu under Dashboard, so they are
 * no longer pages inside Saddle. Each names itself here instead, with one line
 * of status, and Overview draws it as a row with Open. Any plugin may add one.
 *
 * A separate class, not a method on Saddle_Modules: a module is a page Saddle
 * draws, an add-on is a page Saddle only links to. Older add-ons that still
 * register through `saddle_modules` keep working as modules.
 *
 * What comes back is another plugin's data, so it is cleaned here: the title
 * and status are plain text, the address must be an admin page of this site,
 * and an add-on that throws is left out without breaking Overview.
 */
class Saddle_Addons {

	/**
	 * The most add-ons Overview lists, and the longest title and status line.
	 */
	const MAX       = 20;
	const MAX_TITLE = 60;
	const MAX_LINE  = 160;

	/**
	 * Every add-on a plugin named, cleaned, sorted by title (so Analytics
	 * comes before Rank, as in WordPress's menu, whichever plugin loaded
	 * first).
	 *
	 * @return array<string,array{title:string,status:string,url:string}>
	 *         Keyed by the add-on's key. `url` is '' when the plugin gave none
	 *         that is an admin page of this site.
	 */
	public static function all() {
		try {
			/**
			 * Name an add-on for Saddle's Overview: a plugin with a page of its
			 * own. Overview draws one row: the title, the status line and Open.
			 *
			 *     add_filter( 'saddle_addons', function ( $addons ) {
			 *         $addons['analytics'] = array(
			 *             'title'  => 'Analytics',
			 *             'status' => '12 visitors today',
			 *             'url'    => admin_url( 'admin.php?page=saddle-analytics' ),
			 *         );
			 *         return $addons;
			 *     } );
			 *
			 * The key is the add-on's own (`analytics`, `rank`). Title and
			 * status are plain text; the url must be an admin page of this
			 * site. The filter runs only when Overview is drawn.
			 *
			 * @param array $addons Add-ons keyed by their key.
			 */
			$raw = apply_filters( 'saddle_addons', array() );
		} catch ( \Throwable $e ) {
			return array();
		}

		$addons = array();
		foreach ( is_array( $raw ) ? $raw : array() as $key => $addon ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key || ! is_array( $addon ) || isset( $addons[ $key ] ) ) {
				continue;
			}

			$title = self::text( isset( $addon['title'] ) ? $addon['title'] : '', self::MAX_TITLE );
			if ( '' === $title ) {
				continue;
			}

			$addons[ $key ] = array(
				'title'  => $title,
				'status' => self::text( isset( $addon['status'] ) ? $addon['status'] : '', self::MAX_LINE ),
				'url'    => self::admin_link( isset( $addon['url'] ) ? $addon['url'] : '' ),
			);

			if ( count( $addons ) >= self::MAX ) {
				break;
			}
		}

		uasort(
			$addons,
			static function ( $a, $b ) {
				return strnatcasecmp( $a['title'], $b['title'] );
			}
		);

		return $addons;
	}

	/**
	 * The add-ons as the admin app reads them: a list, each with its key.
	 *
	 * @param array|null $addons From all(), or null to read them now.
	 * @return array[] `[ { key, title, status, url } ]`.
	 */
	public static function for_app( $addons = null ) {
		$out = array();
		foreach ( null === $addons ? self::all() : $addons as $key => $addon ) {
			$out[] = array( 'key' => $key ) + $addon;
		}

		return $out;
	}

	/**
	 * One line of plain text: tags stripped, white space folded, cut to a
	 * length.
	 *
	 * @param mixed $value What the plugin gave.
	 * @param int   $max   The most characters kept.
	 * @return string
	 */
	private static function text( $value, $max ) {
		if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
			return '';
		}

		// Bad UTF-8 makes preg_replace() give null: such a line is left out.
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $value ) ) );

		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}

	/**
	 * The address when it is an admin page of this site, else ''. http and
	 * https count as the same site, so a mixed setup still links.
	 *
	 * @param mixed $url What the plugin gave.
	 * @return string
	 */
	public static function admin_link( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return '';
		}

		$url = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( '' === $url || false !== strpos( $url, '..' ) ) {
			return '';
		}

		$bare = static function ( $address ) {
			return strtolower( (string) preg_replace( '#^https?:#i', '', $address ) );
		};

		return 0 === strpos( $bare( $url ), $bare( admin_url() ) ) ? $url : '';
	}
}
