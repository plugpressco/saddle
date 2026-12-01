/**
 * Overview's pure helpers (#309; Status rows since #474): the last seven
 * days, which Status rows show, the connection check and the plugins the
 * agents can work inside.
 */
import {
	appTone,
	checkFailed,
	directAgents,
	selfCheckDue,
	statusRows,
	weekDays,
	weekLine,
	weekStart,
	worksWith,
} from '../../admin/src/home-logic';

const NOW = Date.parse( '2026-10-02T12:00:00Z' );

describe( 'the last seven days', () => {
	it( 'starts at midnight six days ago, so it is today and the six days before', () => {
		const start = new Date( weekStart( NOW ) * 1000 );
		const today = new Date( NOW );
		today.setHours( 0, 0, 0, 0 );
		expect( [ start.getHours(), start.getMinutes() ] ).toEqual( [ 0, 0 ] );
		expect( Math.round( ( today - start ) / 86400000 ) ).toBe( 6 );
		expect( Number.isInteger( weekStart( NOW + 999 ) ) ).toBe( true );
	} );

	it( 'puts each change on its day, today last', () => {
		const at = ( daysAgo, hour ) => {
			const d = new Date( NOW );
			d.setHours( hour, 0, 0, 0 );
			d.setDate( d.getDate() - daysAgo );
			return d.getTime() / 1000;
		};
		const days = weekDays(
			[ at( 0, 1 ), at( 0, 23 ), at( 2, 0 ), at( 6, 0 ), at( 7, 23 ) ],
			NOW
		);
		expect( days.map( ( d ) => d.count ) ).toEqual( [
			1, 0, 0, 0, 1, 0, 2,
		] );
		expect( days.map( ( d ) => d.today ) ).toEqual( [
			false,
			false,
			false,
			false,
			false,
			false,
			true,
		] );
		expect( weekDays( null, NOW ).map( ( d ) => d.count ) ).toEqual( [
			0, 0, 0, 0, 0, 0, 0,
		] );
	} );

	it( 'counts a change stamped after now (a server clock ahead) for today', () => {
		const days = weekDays( [ NOW / 1000 + 3600 ], NOW );
		expect( days[ 6 ].count ).toBe( 1 );
	} );

	it( 'says the changes and the blocked attempts in one line', () => {
		expect( weekLine( { changes: 18, blocked: 2 } ) ).toBe(
			'18 changes, 2 blocked'
		);
		expect( weekLine( { changes: 1, blocked: 0 } ) ).toBe(
			'1 change, 0 blocked'
		);
		expect( weekLine( { changes: 0, blocked: 0 } ) ).toBe(
			'0 changes, 0 blocked'
		);
	} );

	it( 'says nothing when either count failed, so the row is left out', () => {
		expect( weekLine( { changes: null, blocked: 4 } ) ).toBe( '' );
		expect( weekLine( { changes: 3, blocked: null } ) ).toBe( '' );
		expect( weekLine( { changes: -1, blocked: 0 } ) ).toBe( '' );
		expect( weekLine( null ) ).toBe( '' );
	} );
} );

describe( 'status rows (#474)', () => {
	const claude = { id: 1, app: 'claude', role: 'admin' };
	const cursor = { id: 2, app: 'cursor', role: 'read' };
	const account = { id: 3, app: 'saddle-cloud', role: 'write' };
	const week = { changes: 18, blocked: 2 };

	it( 'shows Agents and Last 7 days, in that order', () => {
		const rows = [ claude, cursor ];
		expect(
			statusRows( { agents: rows, connections: rows, week } )
		).toEqual( [ 'agents', 'week' ] );
	} );

	it( 'adds the Saddle account once this site is connected to it', () => {
		const rows = [ claude, account ];
		expect(
			statusRows( { agents: rows, connections: rows, week } )
		).toEqual( [ 'agents', 'account', 'week' ] );
	} );

	it( 'does not count the account as an agent', () => {
		expect( directAgents( [ claude, account, null ] ) ).toEqual( [
			claude,
		] );
		expect( directAgents( false ) ).toEqual( [] );
		expect(
			statusRows( {
				agents: [ account ],
				connections: [ account ],
				week,
			} )
		).toEqual( [ 'account', 'week' ] );
	} );

	it( 'keeps Last 7 days in place while it loads', () => {
		expect(
			statusRows( {
				agents: [ claude ],
				connections: [ claude ],
				week: null,
			} )
		).toEqual( [ 'agents', 'week' ] );
	} );

	it( 'leaves out a row whose data failed to load, and keeps the rest', () => {
		// The counts failed: no Last 7 days.
		expect(
			statusRows( {
				agents: [ claude ],
				connections: [ claude ],
				week: { changes: null, blocked: null },
			} )
		).toEqual( [ 'agents' ] );
		// The connections failed: the app's keys stand in for the agents, and
		// whether the account is connected is unknown, so its row is left out.
		expect(
			statusRows( {
				agents: [ { id: 'k1', name: 'Claude Code' } ],
				connections: false,
				week,
			} )
		).toEqual( [ 'agents', 'week' ] );
	} );
} );

describe( 'the connection check (#474)', () => {
	it( 'shows the problem line only when agents may not sign in', () => {
		[
			'auth_header_stripped',
			'bearer_header_stripped',
			'app_passwords_off',
		].forEach( ( status ) =>
			expect( checkFailed( { status } ) ).toBe( true )
		);
	} );

	it( 'stays quiet while it passes, could not run or has not run', () => {
		[ 'ok', 'unknown', 'nonce_header_stripped', '' ].forEach( ( status ) =>
			expect( checkFailed( { status } ) ).toBe( false )
		);
		expect( checkFailed( null ) ).toBe( false );
	} );
} );

describe( 'works with', () => {
	it( 'lists plugins, then add-ons, that are on and have tools', () => {
		const records = [
			{
				key: 'unsplash',
				kind: 'account',
				status: 'ready',
				tool_count: 2,
			},
			{
				key: 'analytics',
				kind: 'addon',
				status: 'active',
				tool_count: 9,
			},
			{ key: 'wc', kind: 'plugin', status: 'detected', tool_count: 3 },
			{ key: 'yoast', kind: 'plugin', status: 'off', tool_count: 4 },
			{ key: 'gf', kind: 'plugin', status: 'detected', tool_count: 0 },
		];
		expect( worksWith( records ).map( ( r ) => r.key ) ).toEqual( [
			'wc',
			'analytics',
		] );
		expect( worksWith( null ) ).toEqual( [] );
	} );

	it( 'leaves out an add-on Home already lists', () => {
		const records = [
			{
				key: 'analytics',
				kind: 'addon',
				status: 'active',
				tool_count: 9,
			},
			{ key: 'wc', kind: 'plugin', status: 'detected', tool_count: 3 },
		];
		expect(
			worksWith( records, [ 'analytics' ] ).map( ( r ) => r.key )
		).toEqual( [ 'wc' ] );
	} );
} );

describe( 'selfCheckDue (P12)', () => {
	it( 'waits for the week’s numbers', () => {
		expect( selfCheckDue( true, null ) ).toBe( false );
		expect( selfCheckDue( true, undefined ) ).toBe( false );
		expect( selfCheckDue( true, { changes: 1, blocked: 0 } ) ).toBe( true );
	} );

	it( 'runs even when the numbers failed to load', () => {
		expect( selfCheckDue( true, { changes: null, blocked: null } ) ).toBe(
			true
		);
	} );

	it( 'never runs with no agent connected', () => {
		expect( selfCheckDue( false, { changes: 0, blocked: 0 } ) ).toBe(
			false
		);
	} );
} );

describe( 'tiles', () => {
	it( 'gives known agents their own tone, others a steady one', () => {
		expect( appTone( 'claude-code' ) ).toBe( 'peach' );
		expect( appTone( 'some-new-app' ) ).toBe( appTone( 'some-new-app' ) );
		expect( [
			'pink',
			'lilac',
			'sky',
			'mint',
			'butter',
			'peach',
		] ).toContain( appTone( 'someone-elses-agent' ) );
		expect( appTone( '' ) ).toBe( 'pink' );
	} );
} );
