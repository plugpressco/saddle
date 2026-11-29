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
 * (`Saddle_Integration_Engine`), an Ask-first request (`Saddle_Tool_Modes`)
 * and a rehearsal answer (`Saddle_Rehearsal`). Each passes the input through
 * hide() first, so the token post's meta, the owner's Needs your OK page and
 * the agent's tool answer all show "•••• (hidden)" in place of the value.
 *
 * A field is a secret when its input schema marks it `writeOnly: true`, or
 * when its name says so (secret_kind()) and the schema does not mark it
 * `writeOnly: false`. Nested objects and the items of a list count too. Only
 * field names are read: a secret inside a JSON string or a URL is not found,
 * so a partner tool marks such a field `writeOnly`.
 *
 * The confirm call still has to match the full call the preview was made
 * for: bind() hashes the whole input, secrets included. The input itself is
 * never stored, so the confirm call carries it again, as it always has.
 *
 * Why a class of its own: three wrappers share it, and `Saddle_Approval`,
 * its nearest home, is already three times the size a class may be.
 */
class Saddle_Secrets {

	/**
	 * Whole names that are a secret, as secret_kind() spells them.
	 */
	const NAMES = array( 'api_key', 'api_keys', 'apikey', 'apikeys', 'token', 'secret', 'password', 'passwd', 'passphrase', 'pass', 'pwd', 'auth', 'authorization', 'bearer', 'credentials', 'cookie' );

	/**
	 * Endings that make a name a secret (`stripe_key`, `access_tokens`). A
	 * plural needs a prefix: bare `keys` and `tokens` stay visible.
	 */
	const ENDINGS = array( '_key', '_keys', '_token', '_tokens', '_secret', '_secrets', '_password', '_passwords', '_pass', '_pwd', '_auth', '_credentials' );

	/**
	 * Endings that name a field rather than hold a secret: a custom field's
	 * name (`meta_key`, `post_meta_key`) is never one.
	 */
	const NOT_SECRET_ENDINGS = array( 'meta_key', 'meta_keys' );

	/**
	 * Last words that still name the same secret: `password_confirmation`.
	 * A number at the end (`api_key_2`) counts the same way.
	 */
	const QUALIFIERS = array( 'confirmation', 'confirm', 'again', 'repeat', 'new', 'old', 'current', 'previous', 'hash', 'hashed', 'encrypted', 'plain', 'raw', 'value' );

	/**
	 * Last words of the names whose long values keep their last four
	 * characters, so the owner can tell two keys apart. Never a password.
	 */
	const TAIL_WORDS = array( 'key', 'keys', 'apikey', 'apikeys', 'token', 'tokens' );

	/**
	 * What every hidden value starts with.
	 */
	const MASK = '••••';

	/**
	 * A value keeps its last four characters only when it is at least this
	 * long.
	 */
	const TAIL_FROM = 16;

	/**
	 * Whether a field name says it holds a secret.
	 *
	 * @param string|int $name Field name.
	 * @return bool
	 */
	public static function is_secret_name( $name ) {
		return '' !== self::secret_kind( $name );
	}

	/**
	 * What a field name says about its value: 'key' (a key or token, whose
	 * long value may keep its last four), 'secret' (any other secret) or ''.
	 * `apiKey`, `APIToken` and `api-key` read as `api_key` and `api_token`.
	 *
	 * @param string|int $name Field name.
	 * @return string
	 */
	public static function secret_kind( $name ) {
		if ( ! is_string( $name ) || '' === $name ) {
			return '';
		}
		$name = (string) preg_replace( array( '/([A-Z]+)([A-Z][a-z])/', '/([a-z0-9])([A-Z])/' ), '$1_$2', $name );
		$name = trim( (string) preg_replace( '/[^a-z0-9]+/', '_', strtolower( $name ) ), '_' );

		// Drop what only qualifies the secret: a number, or a word such as "confirmation".
		do {
			$before = $name;
			$name   = (string) preg_replace( '/_?[0-9]+$/', '', $name );
			$parts  = explode( '_', $name );
			if ( count( $parts ) > 1 && in_array( end( $parts ), self::QUALIFIERS, true ) ) {
				array_pop( $parts );
				$name = implode( '_', $parts );
			}
		} while ( $name !== $before && '' !== $name );

		foreach ( self::NOT_SECRET_ENDINGS as $ending ) {
			if ( substr( $name, -strlen( $ending ) ) === $ending ) {
				return '';
			}
		}
		$secret = in_array( $name, self::NAMES, true );
		foreach ( self::ENDINGS as $ending ) {
			$secret = $secret || ( strlen( $name ) > strlen( $ending ) && substr( $name, -strlen( $ending ) ) === $ending );
		}
		if ( ! $secret ) {
			return '';
		}
		$parts = explode( '_', $name );
		return in_array( end( $parts ), self::TAIL_WORDS, true ) ? 'key' : 'secret';
	}

	/**
	 * A copy of a call's input with every secret value hidden.
	 *
	 * @param mixed $value     The input.
	 * @param mixed $schema    Its JSON schema, for `writeOnly`. Optional.
	 * @param bool  $keep_tail False to show no part of any secret. Default true.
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
	 * A refusal when a secret field holds a hidden value from a preview
	 * ("••••6b5c (hidden)") instead of the real one, else null. Callers run
	 * it before the gate, so the token is not spent and the agent can send
	 * the real value with it.
	 *
	 * @param array $input  The call, without its confirm_token.
	 * @param mixed $schema Its JSON schema. Optional.
	 * @return WP_Error|null
	 */
	public static function refuse_masked( array $input, $schema = array() ) {
		$masked = array();
		self::walk( $input, $schema, '', $masked, false, true );
		if ( ! $masked ) {
			return null;
		}
		return new WP_Error(
			'saddle_hidden_value_sent',
			__( 'Send the real value, not the hidden one from the preview.', 'saddle' ),
			array(
				'status' => 400,
				'fields' => $masked,
			)
		);
	}

	/**
	 * A secret value as it is shown: "•••• (hidden)", or "••••cdef (hidden)"
	 * for a long one whose tail may show. Nothing to hide (null, '', true or
	 * false, an empty list) is kept as it is.
	 *
	 * @param mixed $value     The secret.
	 * @param bool  $keep_tail Whether a long value keeps its last four. Default true.
	 * @return mixed
	 */
	public static function mask( $value, $keep_tail = true ) {
		if ( self::is_empty( $value ) ) {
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
	 * input, keys sorted at every depth so their order does not matter,
	 * keyed with the site's auth salt. The stored digest then tells nothing
	 * about a short secret in the call, but only while the salts are defined
	 * in wp-config.php: when WordPress keeps them in the database, whoever
	 * reads the database can work the digest out too. '' for no input.
	 *
	 * @param array $input The call, without its confirm_token.
	 * @return string
	 */
	public static function bind( array $input ) {
		if ( ! $input ) {
			return '';
		}
		return hash_hmac( 'sha256', 'saddle-bind|' . wp_json_encode( self::canonical( $input ) ), wp_salt( 'auth' ) );
	}

	/**
	 * A short digest that names a call with no id in it, for the log and the
	 * token: its input with every secret fully hidden and its keys sorted, so
	 * it is the same whatever the key order and whatever the secret.
	 *
	 * @param array $input  The call, without its confirm_token.
	 * @param mixed $schema Its JSON schema. Optional.
	 * @return string 12 hex characters.
	 */
	public static function target( array $input, $schema = array() ) {
		$shown = self::hide( $input, $schema, false );
		return substr( md5( (string) wp_json_encode( self::canonical( (array) $shown ) ) ), 0, 12 );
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
	 * Hide the secrets below one value, noting where each one was.
	 *
	 * @param mixed    $value  The value.
	 * @param mixed    $schema Its schema node.
	 * @param string   $path   Its dotted path, '' at the top.
	 * @param string[] $found  Paths noted so far.
	 * @param bool     $tail   Whether a key's long value keeps its last four.
	 * @param bool     $masked True to note only secrets that hold a hidden value.
	 * @return mixed
	 */
	private static function walk( $value, $schema, $path, array &$found, $tail, $masked = false ) {
		$is_object = is_object( $value );
		if ( ! $is_object && ! is_array( $value ) ) {
			return $value;
		}

		$node    = self::node( $schema );
		$out     = array();
		$is_list = ! $is_object && array_values( $value ) === $value;
		foreach ( ( $is_object ? get_object_vars( $value ) : $value ) as $key => $child ) {
			$here         = '' === $path ? (string) $key : $path . '.' . $key;
			$child_schema = self::child( $node, $key, $is_list );
			$child_node   = self::node( $child_schema );
			$kind         = $is_list ? '' : self::secret_kind( (string) $key );
			if ( ! empty( $child_node['writeOnly'] ) ) {
				$kind = 'secret';
			} elseif ( array_key_exists( 'writeOnly', $child_node ) && false === $child_node['writeOnly'] ) {
				$kind = '';
			}

			if ( '' === $kind ) {
				$out[ $key ] = self::walk( $child, $child_schema, $here, $found, $tail, $masked );
				continue;
			}
			if ( $masked ? ( is_string( $child ) && 0 === strpos( $child, self::MASK ) ) : ! self::is_empty( $child ) ) {
				$found[] = $here;
			}
			$out[ $key ] = self::mask( $child, $tail && 'key' === $kind );
		}

		return $is_object ? (object) $out : $out;
	}

	/**
	 * Whether a value has nothing to hide: null, '', true or false, an empty list.
	 *
	 * @param mixed $value The value.
	 * @return bool
	 */
	private static function is_empty( $value ) {
		return null === $value || '' === $value || is_bool( $value ) || array() === $value;
	}

	/**
	 * One schema node with what its `allOf`, `anyOf` and `oneOf` branches
	 * add: `writeOnly` when any branch says so, their properties, and their
	 * `additionalProperties` and `items` when the node has none.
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
			foreach ( isset( $schema[ $group ] ) && is_array( $schema[ $group ] ) ? $schema[ $group ] : array() as $branch ) {
				$branch = self::node( $branch );
				if ( ! empty( $branch['writeOnly'] ) ) {
					$node['writeOnly'] = true;
				}
				if ( isset( $branch['properties'] ) ) {
					// The node's own properties win over a branch's.
					$node['properties'] = ( isset( $node['properties'] ) ? (array) $node['properties'] : array() ) + (array) $branch['properties'];
				}
				foreach ( array( 'additionalProperties', 'items' ) as $part ) {
					if ( isset( $branch[ $part ] ) && ! isset( $node[ $part ] ) ) {
						$node[ $part ] = $branch[ $part ];
					}
				}
			}
		}
		return $node;
	}

	/**
	 * The schema node for one child of an object or list.
	 *
	 * @param array      $node    Parent node.
	 * @param string|int $key     Child key or index.
	 * @param bool       $is_list Whether the parent is a list.
	 * @return mixed
	 */
	private static function child( array $node, $key, $is_list ) {
		if ( $is_list ) {
			$items = isset( $node['items'] ) ? $node['items'] : array();
			$items = is_object( $items ) ? (array) $items : $items;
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
		$extra = isset( $node['additionalProperties'] ) ? $node['additionalProperties'] : array();
		return ( is_array( $extra ) || is_object( $extra ) ) ? $extra : array();
	}
}
