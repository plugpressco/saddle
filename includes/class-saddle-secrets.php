<?php
/**
 * Secrets in a tool call: found, hidden, and never stored.
 *
 * @package Saddle
 */

defined( 'ABSPATH' ) || exit;

/**
 * A key an agent pastes to connect a service is used once and never kept. A
 * tool call can carry one (an API key, a setup key, a password), and three
 * places echo a call's input: the preview of a destructive partner tool
 * (`Saddle_Integration_Engine`), an Ask-first request
 * (`Saddle_Tool_Modes`) and a rehearsal answer (`Saddle_Rehearsal`). Each
 * passes the input through hide() first, so the token post's meta, the
 * owner's Needs your OK page and the agent's tool answer all show
 * "•••• (hidden)" in place of the value.
 *
 * A field is a secret when its name says so (see is_secret_name()) or its
 * input schema marks it `writeOnly: true`, at any depth: nested objects and
 * the items of a list included.
 *
 * The confirm call still has to match the full call the preview was made
 * for: bind() hashes the whole input, secrets included, keyed with the
 * site's own salt, so the stored digest cannot be used to guess a short
 * secret. The input itself is never stored, so the confirm call carries it
 * again, as it always has.
 *
 * Why a class of its own: three wrappers and the gate share it, and
 * `Saddle_Approval`, its nearest home, is already three times the size a
 * class may be.
 */
class Saddle_Secrets {

	/**
	 * Field names that are a secret on their own, compared lowercased with
	 * hyphens read as underscores.
	 */
	const NAMES = array( 'api_key', 'apikey', 'key', 'token', 'secret', 'password', 'passwd', 'passphrase' );

	/**
	 * Endings that make a field name a secret: `stripe_key`, `access_token`.
	 */
	const ENDINGS = array( '_key', '_token', '_secret', '_password' );

	/**
	 * Endings that name a field rather than hold a secret: a custom field's
	 * name (`meta_key`, `post_meta_key`) is never one.
	 */
	const NOT_SECRET_ENDINGS = array( 'meta_key' );

	/**
	 * A hidden value keeps its last four characters only when it is at
	 * least this long, so a short password shows none of itself.
	 */
	const TAIL_FROM = 16;

	/**
	 * Whether a field name says it holds a secret. `apiKey` and `API-KEY`
	 * count the same as `api_key`.
	 *
	 * @param string|int $name Field name.
	 * @return bool
	 */
	public static function is_secret_name( $name ) {
		if ( ! is_string( $name ) || '' === $name ) {
			return false;
		}
		$name = strtolower( str_replace( '-', '_', (string) preg_replace( '/([a-z0-9])([A-Z])/', '$1_$2', $name ) ) );

		foreach ( self::NOT_SECRET_ENDINGS as $ending ) {
			if ( substr( $name, -strlen( $ending ) ) === $ending ) {
				return false;
			}
		}
		if ( in_array( $name, self::NAMES, true ) ) {
			return true;
		}
		foreach ( self::ENDINGS as $ending ) {
			if ( strlen( $name ) > strlen( $ending ) && substr( $name, -strlen( $ending ) ) === $ending ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A copy of a call's input with every secret value hidden.
	 *
	 * @param mixed $value     The input.
	 * @param mixed $schema    Its JSON schema, for `writeOnly`. Optional.
	 * @param bool  $keep_tail False to show no part of any secret, for a
	 *                         digest that must not change with one. Default true.
	 * @return mixed
	 */
	public static function hide( $value, $schema = array(), $keep_tail = true ) {
		$hidden = array();
		return self::walk( $value, $schema, '', $hidden, (bool) $keep_tail );
	}

	/**
	 * Where the secrets in a call's input are, as dotted paths
	 * (`api_key`, `auth.token`, `servers.0.password`).
	 *
	 * @param mixed $value  The input.
	 * @param mixed $schema Its JSON schema, for `writeOnly`. Optional.
	 * @return string[]
	 */
	public static function hidden_fields( $value, $schema = array() ) {
		$hidden = array();
		self::walk( $value, $schema, '', $hidden, false );
		return $hidden;
	}

	/**
	 * A secret value as it is shown: "•••• (hidden)", or "••••cdef (hidden)"
	 * for a long one. Nothing to hide (null, '', true or false, an empty
	 * list) is kept as it is.
	 *
	 * @param mixed $value     The secret.
	 * @param bool  $keep_tail False to show no part of it. Default true.
	 * @return mixed
	 */
	public static function mask( $value, $keep_tail = true ) {
		if ( null === $value || '' === $value || is_bool( $value ) || array() === $value ) {
			return $value;
		}

		$tail = '';
		if ( $keep_tail && ( is_string( $value ) || is_int( $value ) || is_float( $value ) ) ) {
			$text = (string) $value;
			$last = substr( $text, -4 );
			if ( strlen( $text ) >= self::TAIL_FROM && 1 === preg_match( '/^[\x21-\x7e]{4}$/', $last ) ) {
				$tail = $last;
			}
		}

		/* translators: %s: the last four characters of a hidden key, or nothing. Keep the dots. */
		return sprintf( __( '••••%s (hidden)', 'saddle' ), $tail );
	}

	/**
	 * The hash that binds a confirm call to the call it previewed: the whole
	 * input, keys sorted at every depth so the client's key order does not
	 * matter, keyed with the site's salt. '' for a call with no input.
	 *
	 * @param array $input The call, without its confirm_token.
	 * @return string
	 */
	public static function bind( array $input ) {
		if ( ! $input ) {
			return '';
		}
		return hash_hmac( 'sha256', (string) wp_json_encode( self::canonical( $input ) ), wp_salt( 'auth' ) );
	}

	/**
	 * Sort an array by key at every depth.
	 *
	 * @param array $args Arguments.
	 * @return array Key-sorted copy.
	 */
	private static function canonical( array $args ) {
		ksort( $args );
		foreach ( $args as $key => $value ) {
			if ( is_array( $value ) ) {
				$args[ $key ] = self::canonical( $value );
			}
		}
		return $args;
	}

	/**
	 * Hide the secrets in one value, noting where each one was.
	 *
	 * @param mixed    $value  The value.
	 * @param mixed    $schema Its schema node.
	 * @param string   $path   Its dotted path, '' at the top.
	 * @param string[] $hidden Paths hidden so far.
	 * @param bool     $tail   Whether a long secret keeps its last four.
	 * @return mixed
	 */
	private static function walk( $value, $schema, $path, array &$hidden, $tail ) {
		$node = self::node( $schema );

		if ( '' !== $path && ! empty( $node['writeOnly'] ) ) {
			return self::hide_one( $value, $path, $hidden, $tail );
		}

		$is_object = is_object( $value );
		if ( ! $is_object && ! is_array( $value ) ) {
			return $value;
		}

		$out     = array();
		$is_list = ! $is_object && array_values( $value ) === $value;
		foreach ( ( $is_object ? get_object_vars( $value ) : $value ) as $key => $child ) {
			$here = '' === $path ? (string) $key : $path . '.' . $key;
			if ( ! $is_list && self::is_secret_name( (string) $key ) ) {
				$out[ $key ] = self::hide_one( $child, $here, $hidden, $tail );
				continue;
			}
			$out[ $key ] = self::walk( $child, self::child( $node, $key, $is_list ), $here, $hidden, $tail );
		}

		return $is_object ? (object) $out : $out;
	}

	/**
	 * Hide one value and note its path, unless there is nothing to hide.
	 *
	 * @param mixed    $value  The value.
	 * @param string   $path   Its dotted path.
	 * @param string[] $hidden Paths hidden so far.
	 * @param bool     $tail   Whether a long secret keeps its last four.
	 * @return mixed
	 */
	private static function hide_one( $value, $path, array &$hidden, $tail ) {
		$shown = self::mask( $value, $tail );
		if ( $shown !== $value ) {
			$hidden[] = $path;
		}
		return $shown;
	}

	/**
	 * One schema node with what its `allOf`, `anyOf` and `oneOf` branches
	 * add: `writeOnly` when any branch says so, and their properties.
	 *
	 * @param mixed $schema A schema node.
	 * @return array
	 */
	private static function node( $schema ) {
		$schema = is_object( $schema ) ? (array) $schema : $schema;
		if ( ! is_array( $schema ) ) {
			return array();
		}

		$node = $schema;
		foreach ( array( 'allOf', 'anyOf', 'oneOf' ) as $group ) {
			if ( empty( $schema[ $group ] ) || ! is_array( $schema[ $group ] ) ) {
				continue;
			}
			foreach ( $schema[ $group ] as $branch ) {
				$branch = is_object( $branch ) ? (array) $branch : $branch;
				if ( ! is_array( $branch ) ) {
					continue;
				}
				if ( ! empty( $branch['writeOnly'] ) ) {
					$node['writeOnly'] = true;
				}
				if ( isset( $branch['properties'] ) ) {
					// The node's own properties win over a branch's.
					$node['properties'] = ( isset( $node['properties'] ) ? (array) $node['properties'] : array() ) + (array) $branch['properties'];
				}
				if ( isset( $branch['items'] ) && ! isset( $node['items'] ) ) {
					$node['items'] = $branch['items'];
				}
			}
		}
		return $node;
	}

	/**
	 * The schema node for one child of an object or list.
	 *
	 * @param array      $node Parent node.
	 * @param string|int $key  Child key or index.
	 * @param bool       $is_list Whether the parent is a list.
	 * @return mixed
	 */
	private static function child( array $node, $key, $is_list ) {
		if ( $is_list ) {
			if ( ! isset( $node['items'] ) ) {
				return array();
			}
			$items = is_object( $node['items'] ) ? (array) $node['items'] : $node['items'];
			// A tuple: one schema per position.
			if ( is_array( $items ) && array_values( $items ) === $items && isset( $items[0] ) && ( is_array( $items[0] ) || is_object( $items[0] ) ) ) {
				return isset( $items[ $key ] ) ? $items[ $key ] : array();
			}
			return $items;
		}

		$properties = isset( $node['properties'] ) ? (array) $node['properties'] : array();
		if ( isset( $properties[ $key ] ) ) {
			return $properties[ $key ];
		}
		return ( isset( $node['additionalProperties'] ) && ( is_array( $node['additionalProperties'] ) || is_object( $node['additionalProperties'] ) ) ) ? $node['additionalProperties'] : array();
	}
}
