/**
 * Overview's pure helpers (#309; Status rows since #474): the last seven
 * days, which Status rows show, the connection check and the plugins the
 * agents can work inside.
 */
import {
	checkFailed,
	directAgents,
	selfCheckDue,
	statusRows,
	weekLine,
	weekStart,
	worksWith,
	addonRows,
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

describe( 'add-on rows (2026-12-16)', () => {
	it( 'lists the add-ons that named themselves, then older modules', () => {
		const rows = addonRows(
			[
				{
					key: 'analytics',
					title: 'Analytics',
					status: '12 visitors today',
					url: '/wp-admin/admin.php?page=saddle-analytics',
				},
			],
			[
				{
					key: 'rank',
					kind: 'module',
					product: 'Saddle Rank',
					title: 'Rank',
					line: '3 fixes waiting',
					state: 'attention',
					admin_url: '/wp-admin/admin.php?page=saddle-rank',
				},
				{ key: 'home', kind: 'core', title: 'Overview' },
			]
		);
		expect( rows ).toEqual( [
			{
				key: 'analytics',
				title: 'Analytics',
				line: '12 visitors today',
				url: '/wp-admin/admin.php?page=saddle-analytics',
				state: '',
			},
			{
				key: 'rank',
				title: 'Saddle Rank',
				line: '3 fixes waiting',
				url: '/wp-admin/admin.php?page=saddle-rank',
				state: 'attention',
			},
		] );
	} );

	it( 'lists an add-on once, by its own line', () => {
		const rows = addonRows(
			[ { key: 'rank', title: 'Rank', status: 'On', url: '' } ],
			[ { key: 'rank', kind: 'module', title: 'Old Rank' } ]
		);
		expect( rows.map( ( r ) => r.title ) ).toEqual( [ 'Rank' ] );
	} );

	it( 'leaves out what has no key or title, and survives nonsense', () => {
		expect(
			addonRows(
				[
					null,
					{ key: 'x' },
					{ title: 'No key' },
					{ key: 1, title: 'A' },
				],
				'nope'
			)
		).toEqual( [] );
		expect( addonRows( undefined, undefined ) ).toEqual( [] );
	} );
} );
