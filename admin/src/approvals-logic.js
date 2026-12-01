/**
 * Pure helpers for "Needs your OK" (#287): the wording of a request, how long
 * ago it was asked and how long it has left (#476). No React, no network.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * "3 min ago" for a Unix timestamp, against `now` (Unix seconds).
 *
 * @param {number} createdAt Unix seconds.
 * @param {number} now       Unix seconds.
 * @return {string} Relative time.
 */
export function askedAgo( createdAt, now = Math.floor( Date.now() / 1000 ) ) {
	const seconds = Math.max( 0, now - createdAt );
	if ( seconds < 60 ) {
		return __( 'just now', 'saddle' );
	}
	const minutes = Math.floor( seconds / 60 );
	if ( minutes < 60 ) {
		return sprintf(
			/* translators: %d: minutes. */
			_n( '%d min ago', '%d min ago', minutes, 'saddle' ),
			minutes
		);
	}
	const hours = Math.floor( minutes / 60 );
	return sprintf(
		/* translators: %d: hours. */
		_n( '%d hour ago', '%d hours ago', hours, 'saddle' ),
		hours
	);
}

/**
 * How far the server's clock is ahead of the browser's, in whole seconds, so
 * the time left is counted on the clock that decides it. 0 when the server
 * sent no time.
 *
 * @param {*}      serverNow The reply's `now`, Unix seconds.
 * @param {number} clientMs  The browser's `Date.now()` when the reply came.
 * @return {number} Seconds to add to the browser's clock.
 */
export function clockSkew( serverNow, clientMs ) {
	const server = Number( serverNow );
	return Number.isFinite( server ) && server > 0
		? Math.round( server - clientMs / 1000 )
		: 0;
}

/**
 * Whole seconds a request has left, against `now` (Unix seconds). Zero or
 * less means it has expired.
 *
 * @param {number} expiresAt Unix seconds.
 * @param {number} now       Unix seconds.
 * @return {number} Seconds.
 */
export function secondsLeft( expiresAt, now ) {
	return Math.floor( Number( expiresAt ) - now );
}

/**
 * Where a row stands on the page: still `waiting`, `approved` here (the
 * agent still has to call again), or `expired`. An approved row expires too.
 *
 * @param {Object} approval A row from GET /approvals; `approved` is page state.
 * @param {number} now      Unix seconds.
 * @return {string} `waiting`, `approved` or `expired`.
 */
export function rowState( approval, now ) {
	if ( ! ( secondsLeft( approval.expires_at, now ) > 0 ) ) {
		return 'expired';
	}
	return approval.approved ? 'approved' : 'waiting';
}

/**
 * How many rows still wait for the owner: the number the menu's count shows.
 *
 * @param {Object[]} approvals Rows on the page.
 * @param {number}   now       Unix seconds.
 * @return {number} Count.
 */
export function waitingCount( approvals, now ) {
	return ( approvals || [] ).filter(
		( a ) => 'waiting' === rowState( a, now )
	).length;
}

/**
 * "Expires in 9 min", "Expires in less than a minute", or '' once expired.
 *
 * @param {number} expiresAt Unix seconds.
 * @param {number} now       Unix seconds.
 * @return {string} The time left.
 */
export function expiresIn( expiresAt, now ) {
	const left = secondsLeft( expiresAt, now );
	if ( ! ( left > 0 ) ) {
		return '';
	}
	if ( left < 60 ) {
		return __( 'Expires in less than a minute', 'saddle' );
	}
	const minutes = Math.floor( left / 60 );
	return sprintf(
		/* translators: %d: minutes left before the request expires. */
		_n( 'Expires in %d min', 'Expires in %d min', minutes, 'saddle' ),
		minutes
	);
}

/**
 * The line under a request. Waiting: when it was asked, that only the owner
 * can approve it when it is set to ask first, and the time left. Approved:
 * the agent must still call again, so tell it to, within the time left.
 * Expired: ask again. A request made in a browser has no agent to tell.
 *
 * @param {Object} approval A row from GET /approvals; `approved` is page state.
 * @param {number} now      Unix seconds.
 * @return {string} The line.
 */
export function requestLine( approval, now ) {
	const state = rowState( approval, now );
	const browser = '' === approval.connection;

	if ( 'expired' === state ) {
		return browser
			? __( 'Expired. Send the request again.', 'saddle' )
			: __( 'Expired. Ask the agent to try again.', 'saddle' );
	}

	if ( 'approved' === state ) {
		const left = secondsLeft( approval.expires_at, now );
		const app = approval.app || __( 'An agent', 'saddle' );
		if ( left < 60 ) {
			return browser
				? __(
						'Approved. Send the same request again now. Less than a minute is left.',
						'saddle'
				  )
				: sprintf(
						/* translators: %s: agent name, such as Claude. */
						__(
							'Approved. Tell %s to go ahead now. Less than a minute is left.',
							'saddle'
						),
						app
				  );
		}
		const minutes = Math.floor( left / 60 );
		return browser
			? sprintf(
					/* translators: %d: minutes left to send the request again. */
					_n(
						'Approved. Send the same request again within %d min.',
						'Approved. Send the same request again within %d min.',
						minutes,
						'saddle'
					),
					minutes
			  )
			: sprintf(
					/* translators: 1: agent name, such as Claude, 2: minutes left for it to go ahead. */
					_n(
						'Approved. Tell %1$s to go ahead within %2$d min.',
						'Approved. Tell %1$s to go ahead within %2$d min.',
						minutes,
						'saddle'
					),
					app,
					minutes
			  );
	}

	const asked = askedAgo( approval.created_at, now );
	const left = expiresIn( approval.expires_at, now );
	return approval.waits
		? sprintf(
				/* translators: 1: how long ago, e.g. "3 min ago", 2: time left, e.g. "Expires in 9 min". */
				__( 'Asked %1$s · Only you can approve it · %2$s', 'saddle' ),
				asked,
				left
		  )
		: sprintf(
				/* translators: 1: how long ago, e.g. "3 min ago", 2: time left, e.g. "Expires in 9 min". */
				__( 'Asked %1$s · %2$s', 'saddle' ),
				asked,
				left
		  );
}

/**
 * A fresh list from the server, keeping the rows approved on this page: the
 * server no longer lists them, and the owner still needs the line that says
 * to tell the agent. They go on the next page load.
 *
 * @param {Object[]} fresh Rows from GET /approvals.
 * @param {Object[]} prev  Rows on the page.
 * @return {Object[]} Sorted rows.
 */
export function mergeApprovals( fresh, prev ) {
	const ids = new Set( ( fresh || [] ).map( ( a ) => a.id ) );
	return sortApprovals( [
		...( fresh || [] ),
		...( prev || [] ).filter( ( a ) => a.approved && ! ids.has( a.id ) ),
	] );
}

/**
 * Newest first, then by id so two asked in one second keep a stable order.
 * Does not mutate its argument.
 *
 * @param {Object[]} approvals Rows from GET /approvals.
 * @return {Object[]} Sorted copy.
 */
export function sortApprovals( approvals ) {
	return [ ...( approvals || [] ) ].sort(
		( a, b ) => b.created_at - a.created_at || b.id - a.id
	);
}

/**
 * "Claude wants to publish “Spring sale”": the agent, then the gate's one-line
 * summary with its first letter lowered so it reads as a sentence.
 *
 * @param {Object} approval A row from GET /approvals.
 * @return {string} Title.
 */
export function requestTitle( approval ) {
	const summary = String( approval.summary || '' ).trim();
	const app = approval.app || __( 'An agent', 'saddle' );
	if ( ! summary ) {
		return sprintf(
			/* translators: %s: agent name. */
			__( '%s wants to make a change', 'saddle' ),
			app
		);
	}
	// Keep acronyms and quoted names: only lower a plain capitalised word.
	const lowered = /^[A-Z][a-z]/.test( summary )
		? summary.charAt( 0 ).toLowerCase() + summary.slice( 1 )
		: summary;
	return sprintf(
		/* translators: 1: agent name, 2: what it wants to do, e.g. "publish “Spring sale”". */
		__( '%1$s wants to %2$s', 'saddle' ),
		app,
		lowered
	);
}

/**
 * The before/after pair of a stored preview, when it has one.
 *
 * @param {*} preview The stored preview.
 * @return {{before: *, after: *}|null} The pair, or null.
 */
export function beforeAfter( preview ) {
	if (
		preview &&
		typeof preview === 'object' &&
		( 'before' in preview || 'after' in preview )
	) {
		return { before: preview.before ?? null, after: preview.after ?? null };
	}
	return null;
}

/**
 * "children_move_up" → "children move up".
 *
 * @param {string} key A field name.
 * @return {string} The words.
 */
function words( key ) {
	return String( key ).replace( /[_-]+/g, ' ' ).trim();
}

/**
 * "Children move up": a field name as a label, when there is no better one.
 *
 * @param {string} key A preview field name.
 * @return {string} A label.
 */
function plainLabel( key ) {
	const text = words( key );
	return text.charAt( 0 ).toUpperCase() + text.slice( 1 );
}

/**
 * The preview fields the owner reads, in the owner's words. A field not
 * listed keeps a plain version of its name.
 *
 * @return {Object} Labels by field name.
 */
const fieldLabels = () => ( {
	type: __( 'Type', 'saddle' ),
	title: __( 'Title', 'saddle' ),
	status: __( 'Status', 'saddle' ),
	current_status: __( 'Status now', 'saddle' ),
	new_status: __( 'New status', 'saddle' ),
	recoverable: __( 'Can be restored', 'saddle' ),
	changes: __( 'What changes', 'saddle' ),
	mime_type: __( 'File type', 'saddle' ),
	url: __( 'File', 'saddle' ),
	menu: __( 'Menu', 'saddle' ),
	children: __( 'Blocks inside', 'saddle' ),
	children_move_up: __( 'Sub-items that move up', 'saddle' ),
	name: __( 'Setting', 'saddle' ),
	current_value: __( 'Value now', 'saddle' ),
	new_value: __( 'New value', 'saddle' ),
	module: __( 'Module', 'saddle' ),
	items: __( 'Items', 'saddle' ),
	note: __( 'Note', 'saddle' ),
	plugin_name: __( 'Plugin', 'saddle' ),
	theme_name: __( 'Theme', 'saddle' ),
	version: __( 'Version', 'saddle' ),
} );

/**
 * Fields that name the same thing as a friendlier field beside them: a
 * plugin's file ("hello.php") next to its name ("Hello Dolly"), a theme's
 * folder next to its name. The file is for the agent (R4).
 */
const SHOWN_BY = {
	plugin: 'plugin_name',
	stylesheet: 'theme_name',
};

/**
 * Fields that are for the agent, not the owner: ids, tool names, block
 * addresses, and a design spec as code. The title already names the item.
 */
const HIDDEN = [ 'id', 'tool', 'address', 'spec', 'store' ];

/**
 * @param {string} key A preview field name.
 * @return {string} Its label.
 */
function labelFor( key ) {
	const known = fieldLabels();
	return Object.prototype.hasOwnProperty.call( known, key )
		? known[ key ]
		: plainLabel( key );
}

/**
 * WordPress's post statuses, as the post list names them.
 *
 * @return {Object} Words by status.
 */
const statusWords = () => ( {
	publish: __( 'Published', 'saddle' ),
	draft: __( 'Draft', 'saddle' ),
	'auto-draft': __( 'Draft', 'saddle' ),
	pending: __( 'Pending review', 'saddle' ),
	private: __( 'Private', 'saddle' ),
	future: __( 'Scheduled', 'saddle' ),
	trash: __( 'In the trash', 'saddle' ),
} );

/**
 * Content types, as the admin menu names them.
 *
 * @return {Object} Words by type.
 */
const typeWords = () => ( {
	post: __( 'Post', 'saddle' ),
	page: __( 'Page', 'saddle' ),
	attachment: __( 'Media', 'saddle' ),
	plugin: __( 'Plugin', 'saddle' ),
	theme: __( 'Theme', 'saddle' ),
} );

/**
 * One field's value in words: a status or a type by its name in WordPress
 * (anything else as stored), and the fields a change touches as a list of
 * names, not their contents.
 *
 * @param {string} key   A preview field name.
 * @param {*}      value Its value.
 * @return {string} Text.
 */
function readable( key, value ) {
	if ( typeof value === 'string' ) {
		const map =
			{
				status: statusWords(),
				current_status: statusWords(),
				new_status: statusWords(),
				type: typeWords(),
			}[ key ] || null;
		if ( map && Object.prototype.hasOwnProperty.call( map, value ) ) {
			return map[ value ];
		}
	}
	if ( 'changes' === key && isPlain( value ) ) {
		return Object.keys( value ).map( words ).join( ', ' );
	}
	return shortValue( value );
}

/**
 * Whether a field is left out: an internal one, a file name shown by its
 * name, or the second way a delete preview says it can't be undone ("Can be
 * restored" already says it).
 *
 * @param {Object} preview The flat preview.
 * @param {string} key     A field name.
 * @return {boolean} True to leave it out.
 */
function hidden( preview, key ) {
	if ( HIDDEN.includes( key ) ) {
		return true;
	}
	const has = ( k ) =>
		Object.prototype.hasOwnProperty.call( preview, k ) &&
		null !== preview[ k ] &&
		'' !== preview[ k ];
	if ( SHOWN_BY[ key ] && has( SHOWN_BY[ key ] ) ) {
		return true;
	}
	return 'will_delete_permanently' === key && has( 'recoverable' );
}

/**
 * One preview value as short text: Yes/No for booleans, a list joined with
 * commas, anything deeper as compact JSON.
 *
 * @param {*} value Any JSON value.
 * @return {string} Text.
 */
function shortValue( value ) {
	if ( typeof value === 'boolean' ) {
		return value ? __( 'Yes', 'saddle' ) : __( 'No', 'saddle' );
	}
	if (
		Array.isArray( value ) &&
		value.every( ( v ) => typeof v !== 'object' || v === null )
	) {
		return value.join( ', ' );
	}
	if ( value !== null && typeof value === 'object' ) {
		return JSON.stringify( value );
	}
	return String( value );
}

/**
 * A stored preview as label/value rows the owner can read, instead of JSON.
 * A before/after preview gives one row per field that changes, with both
 * values. Empty values and internal fields (ids, tool names) are left out,
 * and labels and values use WordPress's words ("Status now: Published").
 *
 * @param {*} preview The stored preview.
 * @return {Array<{label: string, value: string, before?: string}>} Rows.
 */
export function previewRows( preview ) {
	const pair = beforeAfter( preview );
	if ( pair && isPlain( pair.before ) && isPlain( pair.after ) ) {
		const keys = [
			...new Set( [
				...Object.keys( pair.before ),
				...Object.keys( pair.after ),
			] ),
		];
		return keys
			.filter(
				( k ) =>
					! HIDDEN.includes( k ) &&
					JSON.stringify( pair.before[ k ] ) !==
						JSON.stringify( pair.after[ k ] )
			)
			.map( ( k ) => ( {
				label: labelFor( k ),
				before: readable( k, pair.before[ k ] ?? '' ),
				value: readable( k, pair.after[ k ] ?? '' ),
			} ) );
	}
	if ( ! isPlain( preview ) ) {
		return [];
	}
	return Object.keys( preview )
		.filter(
			( k ) =>
				preview[ k ] !== null &&
				preview[ k ] !== '' &&
				! hidden( preview, k )
		)
		.map( ( k ) => ( {
			label: labelFor( k ),
			value: readable( k, preview[ k ] ),
		} ) );
}

function isPlain( value ) {
	return !! value && typeof value === 'object' && ! Array.isArray( value );
}
