/**
 * Pure helpers for Overview (#309; its Status rows since #474; one card of
 * rows since 2026-12-16): the last seven days, which rows to draw, whether
 * the connection check failed, the add-ons, and the plugins the agents can
 * work inside. No React, no network.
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

/**
 * The add-ons Overview lists as rows (2026-12-16): those that named
 * themselves through `saddle_addons` (`saddleData.addons`, cleaned by the
 * server), then the modules an older add-on still registers. An add-on in
 * both is listed once, by its own line.
 *
 * @param {Array} addons  `saddleData.addons`: `{ key, title, status, url }`.
 * @param {Array} modules GET /modules' module areas.
 * @return {Array<Object>} `{ key, title, line, url, state }`, in order.
 */
export function addonRows( addons, modules ) {
	const rows = [];
	const seen = new Set();
	const text = ( v ) => ( 'string' === typeof v ? v : '' );
	( Array.isArray( addons ) ? addons : [] ).forEach( ( a ) => {
		if (
			! a ||
			! text( a.key ) ||
			! text( a.title ) ||
			seen.has( a.key )
		) {
			return;
		}
		seen.add( a.key );
		rows.push( {
			key: a.key,
			title: a.title,
			line: text( a.status ),
			url: text( a.url ),
			state: '',
		} );
	} );
	( Array.isArray( modules ) ? modules : [] ).forEach( ( m ) => {
		if ( ! m || 'module' !== m.kind || seen.has( m.key ) ) {
			return;
		}
		seen.add( m.key );
		rows.push( {
			key: m.key,
			title: text( m.product ) || text( m.title ),
			line: text( m.line ),
			url: text( m.admin_url ),
			state: text( m.state ),
		} );
	} );
	return rows;
}
