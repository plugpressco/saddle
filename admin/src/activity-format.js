/**
 * Shared formatting for audit-log entries. Both the Home "Recent activity"
 * preview and the full Activity screen read the same `audit-log` records, so
 * they share one set of pure helpers here — same timestamp parsing, same
 * labels — instead of each re-deriving (and drifting on) them. No JSX.
 */
import { __, sprintf } from '@wordpress/i18n';
import { bareToolName } from './onboarding-logic';

const WHEN_FMT = new Intl.DateTimeFormat( undefined, {
	dateStyle: 'medium',
	timeStyle: 'short',
} );
const RELATIVE_FMT = new Intl.RelativeTimeFormat( undefined, {
	numeric: 'auto',
} );

/**
 * Parse a stored GMT timestamp ("YYYY-MM-DD HH:MM:SS") into a Date. Normalizes
 * to ISO 8601 (space → "T", trailing "Z") so every caller parses identically.
 *
 * @param {string} gmt Timestamp from the audit-log API.
 * @return {Date|null} Parsed date, or null if empty/invalid.
 */
export const parseEntryDate = ( gmt ) => {
	if ( ! gmt ) {
		return null;
	}
	const iso = gmt.replace( ' ', 'T' );
	const d = new Date( iso.endsWith( 'Z' ) ? iso : `${ iso }Z` );
	return isNaN( d.getTime() ) ? null : d;
};

/**
 * "5 minutes ago" for fresh entries, the plain date once it's history.
 *
 * @param {Date|null} d Parsed entry date.
 * @return {string} Human relative/absolute time, or '' when there is no date.
 */
export const relativeWhen = ( d ) => {
	if ( ! d ) {
		return '';
	}
	const mins = Math.round( ( d.getTime() - Date.now() ) / 60000 );
	if ( mins > -1 ) {
		return RELATIVE_FMT.format( 0, 'minute' ); // "now"-ish
	}
	if ( mins > -60 ) {
		return RELATIVE_FMT.format( mins, 'minute' );
	}
	const hours = Math.round( mins / 60 );
	if ( hours > -24 ) {
		return RELATIVE_FMT.format( hours, 'hour' );
	}
	const days = Math.round( hours / 24 );
	if ( days > -7 ) {
		return RELATIVE_FMT.format( days, 'day' );
	}
	return WHEN_FMT.format( d );
};

// A day without its time, with the year only when it is not this year.
const DAY_FMT = new Intl.DateTimeFormat( undefined, {
	month: 'short',
	day: 'numeric',
} );
const DAY_YEAR_FMT = new Intl.DateTimeFormat( undefined, {
	month: 'short',
	day: 'numeric',
	year: 'numeric',
} );

/**
 * Like relativeWhen(), but once a date is a week old it is the day alone
 * ("Nov 17"), with its year only when that is not this year. For Overview's
 * short lines (#511).
 *
 * @param {Date|null} d   Parsed entry date.
 * @param {number}    now Milliseconds, for tests.
 * @return {string} Human time, or '' when there is no date.
 */
export const shortWhen = ( d, now = Date.now() ) => {
	if ( ! d ) {
		return '';
	}
	if ( now - d.getTime() < 7 * 86400000 ) {
		return relativeWhen( d );
	}
	return (
		d.getFullYear() === new Date( now ).getFullYear()
			? DAY_FMT
			: DAY_YEAR_FMT
	).format( d );
};

/**
 * Day-group heading ("Today" / "Yesterday" / "Mon, Jul 7").
 *
 * @param {Date} d Parsed entry date.
 * @return {string} Group label.
 */
export const dayLabel = ( d ) => {
	const today = new Date();
	const that = new Date( d.getFullYear(), d.getMonth(), d.getDate() );
	const now = new Date(
		today.getFullYear(),
		today.getMonth(),
		today.getDate()
	);
	const days = Math.round( ( now - that ) / 86400000 );
	if ( days === 0 ) {
		return __( 'Today', 'saddle' );
	}
	if ( days === 1 ) {
		return __( 'Yesterday', 'saddle' );
	}
	return d.toLocaleDateString( undefined, {
		weekday: 'short',
		month: 'short',
		day: 'numeric',
		...( d.getFullYear() !== today.getFullYear()
			? { year: 'numeric' }
			: {} ),
	} );
};

/**
 * Wall-clock time for an entry ("3:04 PM").
 *
 * @param {Date} d Parsed entry date.
 * @return {string} Localized time.
 */
export const clock = ( d ) =>
	d.toLocaleTimeString( undefined, { hour: 'numeric', minute: '2-digit' } );

const TIER_NAMES = {
	read: __( 'Read only', 'saddle' ),
	write: __( 'Edit content', 'saddle' ),
	admin: __( 'Manage the site', 'saddle' ),
};

// The tool an entry used, by the label Change tools shows ("Update post"),
// or a plain version of its name; and the access it needs.
const toolOf = ( entry, caps ) => {
	const short = bareToolName( entry.action ).replace( /^denied-/, '' );
	const cap = ( caps || [] ).find( ( c ) => c.short === short );
	const plain = short.replace( /[-_]+/g, ' ' );
	return cap && cap.label
		? cap
		: { label: plain.charAt( 0 ).toUpperCase() + plain.slice( 1 ) };
};

// Who made an entry, to start its sentence: the agent by the name Agent
// setup shows, "You" for the person looking, or the WordPress user.
const actor = ( entry, me ) => {
	if ( entry.app ) {
		return entry.app;
	}
	if ( me && entry.user === me ) {
		return __( 'You', 'saddle' );
	}
	return entry.user ? entry.user_name || entry.user : '';
};

// What a change did, as a whole sentence: who (%1$s), then the thing (%2$s).
const DID = {
	created: ( who, thing ) =>
		/* translators: 1: who made the change, 2: what they created. */
		sprintf( __( '%1$s created %2$s.', 'saddle' ), who, thing ),
	edited: ( who, thing ) =>
		/* translators: 1: who made the change, 2: what they edited. */
		sprintf( __( '%1$s edited %2$s.', 'saddle' ), who, thing ),
	uploaded: ( who, thing ) =>
		/* translators: 1: who made the change, 2: what they uploaded. */
		sprintf( __( '%1$s uploaded %2$s.', 'saddle' ), who, thing ),
	trashed: ( who, thing ) =>
		/* translators: 1: who made the change, 2: what went to the trash. */
		sprintf( __( '%1$s moved %2$s to the trash.', 'saddle' ), who, thing ),
	deleted: ( who, thing ) =>
		/* translators: 1: who made the change, 2: what they deleted. */
		sprintf( __( '%1$s deleted %2$s.', 'saddle' ), who, thing ),
	content: ( who, thing ) =>
		sprintf(
			/* translators: 1: who made the change, 2: a page or post. */
			__( '%1$s edited the content of %2$s.', 'saddle' ),
			who,
			thing
		),
	seo: ( who, thing ) =>
		sprintf(
			/* translators: 1: who made the change, 2: a page or post. */
			__( '%1$s changed the SEO settings of %2$s.', 'saddle' ),
			who,
			thing
		),
};

// The thing when the log has no title for it, by kind; and once it is gone.
const UNNAMED = {
	post: __( 'a post', 'saddle' ),
	page: __( 'a page', 'saddle' ),
	media: __( 'a file', 'saddle' ),
	term: __( 'a category or tag', 'saddle' ),
	settings: __( 'the site settings', 'saddle' ),
	'': __( 'an item', 'saddle' ),
};
const GONE = {
	post: __( 'a deleted post', 'saddle' ),
	page: __( 'a deleted page', 'saddle' ),
	media: __( 'a deleted file', 'saddle' ),
	'': __( 'a deleted item', 'saddle' ),
};
const KINDS = {
	post: 'post',
	page: 'page',
	media: 'media',
	option: 'settings',
};

/**
 * What an entry's action did, when SaddleWP can say it in a sentence: the
 * sentence, the kind of thing it names, and whether the stored summary
 * quotes the thing's title. Null for anything else (a plugin update, an
 * add-on's tool), which keeps its summary.
 *
 * @param {Object} entry Audit-log entry.
 * @return {{did: string, kind: string, quoted: boolean}|null} What it did.
 */
export const describe = ( entry ) => {
	const action = bareToolName( entry.action );
	const m = action.match( /^(create|update|upload|delete)[-_](.+)$/ );
	if ( m && ( KINDS[ m[ 2 ] ] || entry.target_title || entry.target_gone ) ) {
		const kind = KINDS[ m[ 2 ] ] || '';
		const did = {
			create: 'created',
			update: 'edited',
			upload: 'uploaded',
			// A deleted post still there went to the trash; media has none.
			delete:
				entry.target_gone || 'media' === kind ? 'deleted' : 'trashed',
		}[ m[ 1 ] ];
		return {
			did,
			kind,
			quoted: 'settings' !== kind,
		};
	}
	const on = [
		[
			/^(set-blocks|(add|edit|move|remove)-block|insert-block-pattern)$/,
			'content',
			'post',
		],
		[
			/^divi-(set-page|(add|edit|move|remove)-module|add-interaction)$/,
			'content',
			'page',
		],
		[ /-edit-post-(seo|schema)$|^rank-update-seo-meta$/, 'seo', 'post' ],
		[ /-edit-term-seo$/, 'seo', 'term' ],
	].find( ( [ re ] ) => re.test( action ) );
	return on ? { did: on[ 1 ], kind: on[ 2 ], quoted: false } : null;
};

// The title an entry's thing has now, else the one its summary quotes.
const titleOf = ( entry, what ) => {
	const quoted =
		what.quoted && String( entry.summary || '' ).match( /"(.*)"/ );
	return entry.target_title || ( quoted ? quoted[ 1 ].trim() : '' );
};

/**
 * The thing an entry changed: its title now, its last known title (the one
 * the stored summary quotes) when it is gone, else "a page" or "a deleted
 * page". Never a bare id.
 *
 * @param {Object} entry Audit-log entry, with `target_title` and `target_gone`.
 * @param {Object} what  From describe().
 * @return {string} The thing.
 */
export const thingName = ( entry, what ) => {
	const title = titleOf( entry, what );
	if ( title ) {
		return title;
	}
	return entry.target_gone
		? GONE[ what.kind ] || GONE[ '' ]
		: UNNAMED[ what.kind ] || UNNAMED[ '' ];
};

/**
 * A line for the owner without the post ids the log and the undo plan keep
 * for agents: 'Moved post #7 "Menu"' and 'Restore “Menu” (#7)' both lose
 * "#7". A title that holds "(#7)" itself keeps it.
 *
 * @param {string} text The line.
 * @return {string} The line without ids.
 */
export const withoutIds = ( text ) =>
	String( text )
		// Before a title, as the log's summaries write it: post #7 "Menu".
		.replace( /#\d+ (?=")/g, '' )
		// After a title, as the undo plan writes it: “Menu” (#7).
		.replace( /([”“"»’」])\s*\(#\d+\)/g, '$1' );

// An undo line for the owner: no ids. A bare "#12" is a post that is gone,
// so the plan has no title for it; when it is the entry's own post, it
// becomes the title the row knows, in quotes like the plan's others, or
// "a deleted post".
const undoLine = ( line, entry ) => {
	const text = withoutIds( line );
	const target = String( ( entry && entry.target ) || '' );
	if ( ! /^\d+$/.test( target ) ) {
		return text;
	}
	const what = describe( entry ) || { kind: '', quoted: false };
	const title = titleOf( entry, what );
	const name = title
		? /* translators: %s: the title of a page or post. */
		  sprintf( __( '“%s”', 'saddle' ), title )
		: GONE[ what.kind ] || GONE[ '' ];
	return text.replace(
		new RegExp( `(^|\\s)#${ target }(?=[\\s.,;:!?]|$)`, 'g' ),
		( m, before, at ) =>
			before +
			( 0 === at
				? name.charAt( 0 ).toUpperCase() + name.slice( 1 )
				: name )
	);
};

/**
 * Why a call was blocked, in words, and whether Agent setup can change it:
 * an agent's access, a tool turned off and a changed site address can be; a
 * pause and the WordPress account's own role can't.
 *
 * @param {Object}   entry A blocked entry; its target holds the reason.
 * @param {Object[]} caps  The capabilities list.
 * @return {{label: string, access: boolean}} The reason; '' when none.
 */
export const blockReason = ( entry, caps ) => {
	const need = TIER_NAMES[ toolOf( entry, caps ).tier ];
	const reasons = {
		tier: need
			? /* translators: %s: an access level, such as Edit content. */
			  sprintf( __( 'Needs %s', 'saddle' ), need )
			: __( 'Needs more access', 'saddle' ),
		disabled: __( 'Tool turned off', 'saddle' ),
		domain: __( 'Site address changed', 'saddle' ),
		paused: __( 'SaddleWP was paused', 'saddle' ),
		capability: __( 'No WordPress permission', 'saddle' ),
	};
	const why = String( entry.target || '' );
	return {
		label: reasons[ why ] || '',
		access: [ 'tier', 'disabled', 'domain' ].includes( why ),
	};
};

/**
 * Group entries into consecutive day buckets, preserving the API's newest-first
 * order. Each item is the entry augmented with its parsed `d` (Date|null).
 *
 * @param {Object[]} entries Audit-log entries in API order.
 * @return {{label: string, items: Object[]}[]} Day groups.
 */
export const groupByDay = ( entries ) => {
	const groups = [];
	entries.forEach( ( e ) => {
		const d = parseEntryDate( e.date );
		const label = d ? dayLabel( d ) : __( 'Earlier', 'saddle' );
		const last = groups[ groups.length - 1 ];
		if ( last && last.label === label ) {
			last.items.push( { ...e, d } );
		} else {
			groups.push( { label, items: [ { ...e, d } ] } );
		}
	} );
	return groups;
};

/**
 * The sentence a row shows: who did what to which thing ("Claude edited
 * Spring hours."). A blocked call names the tool it tried (the row shows why
 * beside it), a rehearsal says nothing was saved, and a change with no
 * sentence of its own keeps its stored summary after the agent's name.
 *
 * @param {Object}   entry Audit-log entry.
 * @param {Object[]} caps  The capabilities list.
 * @param {string}   me    The login of the person looking (saddleData.user).
 * @return {string} Text.
 */
export const rowText = ( entry, caps, me = '' ) => {
	const who = actor( entry, me );
	const agent = who || __( 'An agent', 'saddle' );
	if ( 'denied' === entry.type ) {
		return sprintf(
			/* translators: 1: an agent's name, 2: a tool, such as Update post. */
			__( '%1$s was blocked from using %2$s.', 'saddle' ),
			agent,
			toolOf( entry, caps ).label
		);
	}
	const what = describe( entry );
	if ( 'rehearsed' === entry.type ) {
		return sprintf(
			/* translators: 1: an agent's name, 2: a page or post, or a tool. */
			__(
				'%1$s rehearsed a change to %2$s. Nothing was saved.',
				'saddle'
			),
			agent,
			what ? thingName( entry, what ) : toolOf( entry, caps ).label
		);
	}
	if ( what && who ) {
		return DID[ what.did ]( who, thingName( entry, what ) );
	}
	const summary = withoutIds( entry.summary || toolOf( entry, caps ).label );
	return entry.app
		? /* translators: 1: an agent's name, 2: what it did, as the log says. */
		  sprintf( __( '%1$s: %2$s', 'saddle' ), entry.app, summary )
		: summary;
};

/**
 * A row's tooltip: the whole line, which the row may cut short, and who
 * made it on the next line.
 *
 * @param {string} text The row's line.
 * @param {string} who  From madeBy(), or ''.
 * @return {string|undefined} The tooltip, or undefined when both are empty.
 */
export const rowTitle = ( text, who ) =>
	[ text, who ].filter( Boolean ).join( '\n' ) || undefined;

/**
 * Whether the owner can undo an entry from the feed: a change that ran,
 * with something recorded to put back. Reads the entry's log `id` and its
 * `undo` state ('available', 'undone' or 'not-recorded') from GET /audit-log.
 *
 * @param {Object} entry Audit-log entry.
 * @return {boolean} True when Undo applies.
 */
export const canUndo = ( entry ) =>
	!! entry &&
	'executed' === ( entry.type || 'executed' ) &&
	'available' === entry.undo &&
	Number.isInteger( entry.id ) &&
	entry.id > 0;

/**
 * Whether an entry was undone already.
 *
 * @param {Object} entry Audit-log entry.
 * @return {boolean} True when it was.
 */
export const wasUndone = ( entry ) => !! entry && 'undone' === entry.undo;

/**
 * What an undo preview (POST /undo without a token) says about one entry:
 * what comes back, or why nothing can, in the owner's words: posts by
 * title, without the ids agents read in the same plan.
 *
 * @param {Object} res   The preview.
 * @param {Object} entry The audit-log entry, with its log `id`.
 * @return {{ready: boolean, steps: string[], reasons: string[], token: string}} The plan.
 */
export const undoPlan = ( res, entry ) => {
	const id = entry && entry.id;
	const entries = res && Array.isArray( res.entries ) ? res.entries : [];
	const report = entries.find( ( e ) => e && e.id === id );
	const lines = ( list ) => list.map( ( l ) => undoLine( l, entry ) );
	if ( ! report ) {
		return {
			ready: false,
			steps: [],
			reasons: [
				__( 'This change is no longer in the activity log.', 'saddle' ),
			],
			token: '',
		};
	}
	const token = res && res.confirm_token ? String( res.confirm_token ) : '';
	if ( 'ready' === report.status && token ) {
		return {
			ready: true,
			steps: Array.isArray( report.steps ) ? lines( report.steps ) : [],
			reasons: [],
			token,
		};
	}
	const reasons = Array.isArray( report.reasons ) ? report.reasons : [];
	return {
		ready: false,
		steps: [],
		reasons: reasons.length
			? lines( reasons )
			: [
					__(
						'Nothing was recorded to undo for this change.',
						'saddle'
					),
			  ],
		token: '',
	};
};

/**
 * What a confirmed undo (POST /undo with the token) did: done, or the
 * reason it stopped, without ids like undoPlan().
 *
 * @param {Object} res   The answer.
 * @param {Object} entry The audit-log entry undone.
 * @return {{done: boolean, message: string}} The outcome.
 */
export const undoOutcome = ( res, entry ) => {
	if ( res && res.undone > 0 ) {
		return { done: true, message: __( 'Change undone.', 'saddle' ) };
	}
	const report = ( ( res && res.entries ) || [] ).find(
		( e ) => e && Array.isArray( e.reasons ) && e.reasons.length
	);
	return {
		done: false,
		message: report
			? undoLine( report.reasons[ 0 ], entry )
			: __( 'Nothing was undone. Try again.', 'saddle' ),
	};
};

/**
 * Who made an entry, in words: "via Claude Code" for an agent; "by you" for
 * the person looking, who acted in wp-admin (an approval, a new role); "by
 * Jane" for another WordPress user, by display name when the log has it.
 *
 * @param {Object} entry Audit-log entry.
 * @param {string} me    The login of the person looking (saddleData.user).
 * @return {string} The line, or '' when the entry names no one.
 */
export const madeBy = ( entry, me = '' ) => {
	if ( entry && entry.app ) {
		return sprintf(
			/* translators: %s: the agent that made the change, such as "Claude Code". */
			__( 'via %s', 'saddle' ),
			entry.app
		);
	}
	if ( ! entry || ! entry.user ) {
		return '';
	}
	if ( me && entry.user === me ) {
		return __( 'by you', 'saddle' );
	}
	return sprintf(
		/* translators: %s: the name of the person who made the change. */
		__( 'by %s', 'saddle' ),
		entry.user_name || entry.user
	);
};
