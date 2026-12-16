/**
 * Overview's pure helpers (#309; tiles since #511): the last seven days and
 * their bars, the agents by their last work, the connection check, the
 * add-ons and their tiles, and the plugins the agents can work inside.
 */
import {
	agentsByLastWork,
	checkFailed,
	dayCounts,
	dayNames,
	directAgents,
	linePoints,
	selfCheckDue,
	tileParts,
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

	it( 'counts the changes of each of the seven days, today last', () => {
		const at = ( daysAgo, hour ) => {
			const d = new Date( NOW );
			d.setDate( d.getDate() - daysAgo );
			d.setHours( hour, 30, 0, 0 );
			return Math.floor( d.getTime() / 1000 );
		};
		expect(
			dayCounts(
				[
					at( 0, 9 ),
					at( 0, 1 ),
					at( 2, 23 ),
					at( 6, 0 ),
					at( 7, 12 ),
				],
				NOW
			)
		).toEqual( [ 1, 0, 0, 0, 1, 0, 2 ] );
	} );

	it( 'counts nothing it cannot read', () => {
		expect( dayCounts( [ 'x', NaN, null ], NOW ) ).toEqual( [
			0, 0, 0, 0, 0, 0, 0,
		] );
		expect( dayCounts( undefined, NOW ) ).toEqual( [
			0, 0, 0, 0, 0, 0, 0,
		] );
	} );

	it( 'names the seven days, Today last', () => {
		const names = dayNames( NOW );
		expect( names ).toHaveLength( 7 );
		expect( names[ 6 ] ).toBe( 'Today' );
		expect( new Set( names ).size ).toBe( 7 );
	} );
} );

describe( 'the agents (#511)', () => {
	const claude = {
		id: 'k1',
		app: 'claude-code',
		name: 'Claude Code',
		last_tool_at: 100,
		last_seen_at: 300,
	};
	const chatgpt = {
		id: 'o1',
		app: 'chatgpt',
		name: 'ChatGPT',
		last_tool_at: 200,
	};
	const fresh = { id: 'k2', name: 'New key' };
	const account = { id: 'o2', app: 'saddle-cloud', name: 'Saddle' };

	it( 'lists the one that worked here last first, without the account', () => {
		expect(
			agentsByLastWork( [ fresh, chatgpt, account, claude ] )
		).toEqual( [
			{ id: 'k1', name: 'Claude Code', app: 'claude-code', last: 300 },
			{ id: 'o1', name: 'ChatGPT', app: 'chatgpt', last: 200 },
			{ id: 'k2', name: 'New key', app: '', last: 0 },
		] );
	} );

	it( 'does not count the account as an agent', () => {
		expect( directAgents( [ claude, account, null ] ) ).toEqual( [
			claude,
		] );
		expect( directAgents( false ) ).toEqual( [] );
		expect( agentsByLastWork( false ) ).toEqual( [] );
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

describe( 'add-on tiles (#511)', () => {
	it( 'keeps the clean parts of a tile, each on its own', () => {
		expect(
			tileParts( {
				number: 12,
				label: 'visitors today',
				trend: [ 3, 41, 0, 12 ],
				note: '238 this week',
				score: 101,
			} )
		).toEqual( {
			number: 12,
			label: 'visitors today',
			trend: [ 3, 41, 0, 12 ],
			note: '238 this week',
		} );
		expect(
			tileParts( {
				number: -1,
				score: 69,
				trend: [ 1, 'two' ],
				label: '  ',
			} )
		).toEqual( { score: 69 } );
		expect( tileParts( { trend: [ 5 ] } ) ).toEqual( {} );
	} );

	it( 'passes the tile with the add-on, and nothing for an older one', () => {
		const [ analytics, rank ] = addonRows(
			[
				{ key: 'analytics', title: 'Analytics', status: '3 today' },
				{ key: 'rank', title: 'Rank', status: '69/100', score: 69 },
			],
			[]
		);
		expect( rank.score ).toBe( 69 );
		expect( rank.line ).toBe( '69/100' );
		expect( Object.keys( analytics ) ).toEqual( [
			'key',
			'title',
			'line',
			'url',
			'state',
		] );
	} );

	it( 'draws a line from the oldest on the left, the highest at the top', () => {
		expect( linePoints( [ 0, 10 ], 100, 56 ) ).toBe( '0.0,53.0 100.0,3.0' );
		expect( linePoints( [ 0, 0, 0 ], 100, 56 ) ).toBe(
			'0.0,53.0 50.0,53.0 100.0,53.0'
		);
		expect( linePoints( [ 4 ], 100, 56 ) ).toBe( '' );
	} );
} );
