/**
 * Pure helpers for Overview (#309; its Status rows since #474): the last
 * seven days, which Status rows to draw, whether the connection check failed,
 * and the plugins the agents can work inside. No React, no network.
 */
import { _n, sprintf } from '@wordpress/i18n';
import { connectedToCloud } from './get-pro-logic';

/**
 * The start of this week, for GET /audit-log's `since`: midnight six days
 * ago, so the week is today and the six days before it (#369). Local time,
 * as the Activity feed groups its days.
 *
 * @param {number} now Milliseconds, for tests.
 * @return {number} Unix seconds.
 */
export function weekStart( now = Date.now() ) {
	const d = new Date( now );
	d.setHours( 0, 0, 0, 0 );
	d.setDate( d.getDate() - 6 );
	return Math.floor( d.getTime() / 1000 );
}

/**
 * The week's seven days, oldest first, each with how many of `times` fell on
 * it (#369). A time before the week is left out; one after now (a server
 * clock ahead of the browser's) counts for today.
 *
 * @param {number[]} times When each change happened, Unix seconds.
 * @param {number}   now   Milliseconds, for tests.
 * @return {Array<{date:Date,count:number,today:boolean}>} The days.
 */
export function weekDays( times, now = Date.now() ) {
	const first = new Date( weekStart( now ) * 1000 );
	const days = Array.from( { length: 7 }, ( _, i ) => {
		const date = new Date( first );
		date.setDate( first.getDate() + i );
		return { date, count: 0, today: 6 === i };
	} );
	( Array.isArray( times ) ? times : [] ).forEach( ( time ) => {
		const at = time * 1000;
		for ( let i = 6; i >= 0; i-- ) {
			if ( at >= days[ i ].date.getTime() ) {
				days[ i ].count++;
				return;
			}
		}
	} );
	return days;
}

/**
 * Overview's Last 7 days row (#474): the changes agents made and the attempts
 * SaddleWP blocked, in one line. Empty when either count failed to load, so
 * the row is left out rather than drawn half full.
 *
 * @param {?Object} week `{ changes, blocked }`, each a count or null.
 * @return {string} Such as "18 changes, 2 blocked", or ''.
 */
export function weekLine( week ) {
	const count = ( n ) => Number.isInteger( n ) && n >= 0;
	if ( ! week || ! count( week.changes ) || ! count( week.blocked ) ) {
		return '';
	}
	return sprintf(
		/* translators: 1: changes agents made in the last 7 days, 2: attempts SaddleWP blocked in that time. */
		_n(
			'%1$s change, %2$s blocked',
			'%1$s changes, %2$s blocked',
			week.changes,
			'saddle'
		),
		week.changes.toLocaleString(),
		week.blocked.toLocaleString()
	);
}

/**
 * The agents Overview's Agents row lists: every connection but the Saddle
 * account's own, which has a row of its own.
 *
 * @param {Array} rows Connections, or the keys the app loaded.
 * @return {Array} The agents.
 */
export function directAgents( rows ) {
	return ( Array.isArray( rows ) ? rows : [] ).filter(
		( row ) => row && 'saddle-cloud' !== row.app
	);
}

/**
 * The Status rows Overview draws, in order (#474). A row whose own data
 * failed to load is left out and the others stay. Last 7 days keeps its
 * place while its numbers load.
 *
 * @param {Object}      data
 * @param {Array}       data.agents      What can reach the site: the
 *                                       connections, or the app's keys when
 *                                       those failed to load.
 * @param {Array|false} data.connections GET /connections, false if it failed.
 * @param {?Object}     data.week        `{ changes, blocked }`, null while
 *                                       it loads.
 * @return {string[]} `agents`, `account` and `week`, as they apply.
 */
export function statusRows( { agents, connections, week } ) {
	const rows = [];
	if ( directAgents( agents ).length ) {
		rows.push( 'agents' );
	}
	if ( Array.isArray( connections ) && connectedToCloud( connections ) ) {
		rows.push( 'account' );
	}
	if ( null === week || weekLine( week ) ) {
		rows.push( 'week' );
	}
	return rows;
}

// What the self-check may say while agents can still sign in. A stripped
// X-WP-Nonce header only touches this screen's own requests, which SaddleWP
// works around; `unknown` is a check that could not run.
const CHECK_FINE = [ 'ok', 'unknown', 'nonce_header_stripped' ];

/**
 * Whether Overview shows its connection problem line (#474): the self-check
 * found something that stops agents signing in.
 *
 * @param {?Object} health `{ status }` from GET /self-check, or null.
 * @return {boolean} True to show it.
 */
export function checkFailed( health ) {
	return !! (
		health &&
		health.status &&
		! CHECK_FINE.includes( health.status )
	);
}

/**
 * The plugins on this site the agents can work inside: the Services page's
 * plugin and add-on records that are on, with tools. An add-on already listed
 * elsewhere is left out (#367), so no name shows twice. Overview listed them
 * as "Works with" until #474; Settings → Integrations does since #481.
 *
 * @param {Array}    records From GET /services.
 * @param {string[]} listed  Keys the page already shows elsewhere.
 * @return {Array<Object>} The records, plugins first.
 */
export function worksWith( records, listed = [] ) {
	const list = Array.isArray( records ) ? records : [];
	const on = ( r ) =>
		r &&
		( 'plugin' === r.kind || 'addon' === r.kind ) &&
		! listed.includes( r.key ) &&
		( 'active' === r.status ||
			'detected' === r.status ||
			'ready' === r.status ) &&
		( r.tool_count || 0 ) > 0;
	return [
		...list.filter( ( r ) => on( r ) && 'plugin' === r.kind ),
		...list.filter( ( r ) => on( r ) && 'addon' === r.kind ),
	];
}

/**
 * Whether Overview runs the connection self-check now (P12). The check calls
 * the site back, so on a server that answers one request at a time it would
 * hold everything sent after it: it waits until the last seven days' numbers
 * are in, which Overview asks for first. Its answer matters only once an
 * agent is connected.
 *
 * @param {boolean} connected Whether an agent is connected.
 * @param {?Object} week      The week's numbers, or null while they load.
 * @return {boolean} True to run it.
 */
export function selfCheckDue( connected, week ) {
	return !! connected && null !== week && undefined !== week;
}

// The pastel tones of the tiles behind agents' logos (#369), Cloud's set.
const TONES = [ 'pink', 'lilac', 'sky', 'mint', 'butter', 'peach' ];

// An agent's tile, picked to sit well under its logo's own colours.
const APP_TONES = {
	claude: 'peach',
	'claude-code': 'peach',
	'claude-desktop': 'peach',
	chatgpt: 'mint',
	codex: 'mint',
	cursor: 'sky',
	'gemini-cli': 'sky',
	antigravity: 'sky',
	vscode: 'lilac',
	windsurf: 'mint',
	grok: 'lilac',
	openclaw: 'peach',
};

/**
 * A tone for anything without its own, the same every time for one key.
 *
 * @param {string} key Any key.
 * @return {string} One of TONES.
 */
function toneFor( key ) {
	let sum = 0;
	for ( const ch of String( key || '' ) ) {
		sum = ( sum * 31 + ch.charCodeAt( 0 ) ) % 9973;
	}
	return TONES[ sum % TONES.length ];
}

/**
 * The tile behind an agent's logo on Agent setup (#369).
 *
 * @param {string} app The agent key (connect-apps.js), or ''.
 * @return {string} A tone.
 */
export function appTone( app ) {
	return APP_TONES[ app ] || ( app ? toneFor( app ) : 'pink' );
}
