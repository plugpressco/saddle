/**
 * Pure helpers for Overview (#309; its Status rows since #474; tiles since
 * #511): the last seven days and their bars, the agents by their last work,
 * whether the connection check failed, the add-ons and their tiles, and the
 * plugins the agents can work inside. No React, no network.
 */
import { __ } from '@wordpress/i18n';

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
 * How many changes agents made on each of the last seven days (#511), oldest
 * first and today last, by local day like weekStart(). For the Agents tile's
 * bars.
 *
 * @param {number[]} times When each change happened, Unix seconds (GET
 *                         /audit-log with `times`).
 * @param {number}   now   Milliseconds, for tests.
 * @return {number[]} Seven counts.
 */
export function dayCounts( times, now = Date.now() ) {
	const start = weekStart( now ) * 1000;
	const counts = [ 0, 0, 0, 0, 0, 0, 0 ];
	( Array.isArray( times ) ? times : [] ).forEach( ( t ) => {
		if ( ! Number.isFinite( t ) ) {
			return;
		}
		const day = new Date( t * 1000 );
		day.setHours( 0, 0, 0, 0 );
		// Rounded, so a day of 23 or 25 hours (a clock change) still counts
		// as one.
		const i = Math.round( ( day.getTime() - start ) / 86400000 );
		if ( i >= 0 && i < 7 ) {
			counts[ i ] += 1;
		}
	} );
	return counts;
}

/**
 * The names under the bars: the short weekday of each of the last seven
 * days, and Today last.
 *
 * @param {number} now Milliseconds, for tests.
 * @return {string[]} Seven names.
 */
export function dayNames( now = Date.now() ) {
	const fmt = new Intl.DateTimeFormat( undefined, { weekday: 'short' } );
	const names = [];
	for ( let back = 6; back >= 0; back-- ) {
		const d = new Date( now );
		d.setHours( 12, 0, 0, 0 );
		d.setDate( d.getDate() - back );
		names.push( back ? fmt.format( d ) : __( 'Today', 'saddle' ) );
	}
	return names;
}

/**
 * The agents Overview lists: every connection but the Saddle account's own,
 * which has a line of its own.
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
 * The agents the Agents tile lists (#511): every connection but the Saddle
 * account's, the one that worked here last first. A connection's last work
 * is its last tool call, else the last time it was seen.
 *
 * @param {Array} rows GET /connections, or the keys the app loaded.
 * @return {Array<Object>} `{ id, name, app, last }`; `last` in Unix seconds,
 *                         0 when never.
 */
export function agentsByLastWork( rows ) {
	const seconds = ( n ) => ( Number.isFinite( n ) && n > 0 ? n : 0 );
	return directAgents( rows )
		.map( ( row ) => ( {
			id: row.id,
			name: row.name || row.client || '',
			app: row.app || '',
			last: Math.max(
				seconds( row.last_tool_at ),
				seconds( row.last_seen_at )
			),
		} ) )
		.sort( ( a, b ) => b.last - a.last );
}

/**
 * The points of a tile's line (#511), for an SVG polyline in a box of the
 * given size: the oldest on the left, the highest value at the top, a flat
 * line along the foot when every value is 0.
 *
 * @param {number[]} trend  Two or more values.
 * @param {number}   width  The box's width.
 * @param {number}   height The box's height.
 * @return {string} `x,y x,y …`, or '' for fewer than two values.
 */
export function linePoints( trend, width, height ) {
	if ( ! Array.isArray( trend ) || trend.length < 2 ) {
		return '';
	}
	const pad = 3;
	const max = Math.max( 1, ...trend );
	const step = width / ( trend.length - 1 );
	return trend
		.map(
			( v, i ) =>
				`${ ( i * step ).toFixed( 1 ) },${ (
					height -
					pad -
					( v / max ) * ( height - 2 * pad )
				).toFixed( 1 ) }`
		)
		.join( ' ' );
}

/**
 * What an add-on's tile shows beyond its line (#511), as the server cleaned
 * it (`Saddle_Addons::tile()`), checked again so a part that is not clean is
 * left out on its own: `number`, `score` (0 to 100), `trend`, `label` and
 * `note`.
 *
 * @param {Object} a One of `saddleData.addons`.
 * @return {Object} The clean parts; none for an older add-on.
 */
export function tileParts( a ) {
	const whole = ( n ) => Number.isInteger( n ) && n >= 0;
	const parts = {};
	if ( whole( a.number ) ) {
		parts.number = a.number;
	}
	if ( whole( a.score ) && a.score <= 100 ) {
		parts.score = a.score;
	}
	if (
		Array.isArray( a.trend ) &&
		a.trend.length >= 2 &&
		a.trend.length <= 14 &&
		a.trend.every( whole )
	) {
		parts.trend = a.trend;
	}
	[ 'label', 'note' ].forEach( ( key ) => {
		if ( 'string' === typeof a[ key ] && a[ key ].trim() ) {
			parts[ key ] = a[ key ];
		}
	} );
	return parts;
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
 * The add-ons Overview draws as tiles (rows from 2026-12-16, tiles since
 * #511): those that named themselves through `saddle_addons`
 * (`saddleData.addons`, cleaned by the server), then the modules an older
 * add-on still registers. An add-on in both is listed once, by its own line.
 *
 * @param {Array} addons  `saddleData.addons`: `{ key, title, status, url }`
 *                        and the tile's parts (tileParts()).
 * @param {Array} modules GET /modules' module areas.
 * @return {Array<Object>} `{ key, title, line, url, state }` and any tile
 *                         parts, in order.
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
			...tileParts( a ),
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
