import {
	askedAgo,
	sortApprovals,
	requestTitle,
	beforeAfter,
	previewRows,
	clockSkew,
	secondsLeft,
	expiresIn,
	rowState,
	waitingCount,
	requestLine,
	mergeApprovals,
} from '../../admin/src/approvals-logic';

describe( 'askedAgo', () => {
	it( 'says just now under a minute', () => {
		expect( askedAgo( 1000, 1030 ) ).toBe( 'just now' );
		expect( askedAgo( 1000, 900 ) ).toBe( 'just now' );
	} );
	it( 'counts minutes and hours', () => {
		expect( askedAgo( 1000, 1000 + 180 ) ).toBe( '3 min ago' );
		expect( askedAgo( 1000, 1000 + 3600 ) ).toBe( '1 hour ago' );
		expect( askedAgo( 1000, 1000 + 7300 ) ).toBe( '2 hours ago' );
	} );
} );

describe( 'sortApprovals', () => {
	it( 'puts the newest first without mutating', () => {
		const rows = [
			{ id: 1, created_at: 10 },
			{ id: 3, created_at: 20 },
			{ id: 2, created_at: 20 },
		];
		expect( sortApprovals( rows ).map( ( r ) => r.id ) ).toEqual( [
			3, 2, 1,
		] );
		expect( rows[ 0 ].id ).toBe( 1 );
		expect( sortApprovals( null ) ).toEqual( [] );
	} );
} );

describe( 'requestTitle', () => {
	it( 'reads as a sentence', () => {
		expect(
			requestTitle( { app: 'Claude', summary: 'Publish “Spring sale”' } )
		).toBe( 'Claude wants to publish “Spring sale”' );
	} );
	it( 'leaves acronyms alone and copes with no summary', () => {
		expect( requestTitle( { app: 'Cursor', summary: 'SEO reset' } ) ).toBe(
			'Cursor wants to SEO reset'
		);
		expect( requestTitle( { app: 'Cursor', summary: '' } ) ).toBe(
			'Cursor wants to make a change'
		);
	} );
} );

describe( 'beforeAfter', () => {
	it( 'finds a before/after pair', () => {
		expect( beforeAfter( { before: 'a', after: 'b' } ) ).toEqual( {
			before: 'a',
			after: 'b',
		} );
		expect( beforeAfter( { id: 4 } ) ).toBeNull();
		expect( beforeAfter( null ) ).toBeNull();
	} );
} );

describe( 'previewRows', () => {
	it( 'turns a flat preview into labelled rows, Yes/No for booleans', () => {
		expect(
			previewRows( {
				title: 'Spring sale',
				current_status: 'draft',
				recoverable: true,
				note: '',
				tags: [ 'a', 'b' ],
			} )
		).toEqual( [
			{ label: 'Title', value: 'Spring sale' },
			{ label: 'Status now', value: 'Draft' },
			{ label: 'Can be restored', value: 'Yes' },
			{ label: 'Tags', value: 'a, b' },
		] );
	} );
	it( 'keeps only the fields a before/after preview changes', () => {
		expect(
			previewRows( {
				before: { status: 'draft', title: 'Sale' },
				after: { status: 'publish', title: 'Sale' },
			} )
		).toEqual( [
			{ label: 'Status', before: 'Draft', value: 'Published' },
		] );
	} );
	// QA 1.5.0 P4: the Review drawer read "Id 6", "Type post", "Current
	// status publish", "Will delete permanently No".
	it( 'reads a delete preview in plain words, without its id', () => {
		expect(
			previewRows( {
				id: 6,
				type: 'post',
				title: 'Our new rye starter',
				current_status: 'publish',
				will_delete_permanently: false,
				recoverable: true,
			} )
		).toEqual( [
			{ label: 'Type', value: 'Post' },
			{ label: 'Title', value: 'Our new rye starter' },
			{ label: 'Status now', value: 'Published' },
			{ label: 'Can be restored', value: 'Yes' },
		] );
	} );
	it( 'keeps "permanently" when nothing else says it', () => {
		expect( previewRows( { will_delete_permanently: true } ) ).toEqual( [
			{ label: 'Will delete permanently', value: 'Yes' },
		] );
	} );
	it( 'names the fields a publish changes, not their contents', () => {
		expect(
			previewRows( {
				id: 9,
				type: 'page',
				current_status: 'draft',
				new_status: 'future',
				changes: { status: 'future', post_content: '<p>Long</p>' },
			} )
		).toEqual( [
			{ label: 'Type', value: 'Page' },
			{ label: 'Status now', value: 'Draft' },
			{ label: 'New status', value: 'Scheduled' },
			{ label: 'What changes', value: 'status, post content' },
		] );
	} );
	it( 'keeps a status or type it does not know as stored', () => {
		expect(
			previewRows( {
				type: 'core/paragraph',
				current_status: 'wc-on-hold',
			} )
		).toEqual( [
			{ label: 'Type', value: 'core/paragraph' },
			{ label: 'Status now', value: 'wc-on-hold' },
		] );
	} );
	it( 'gives nothing for a preview that is not an object', () => {
		expect( previewRows( null ) ).toEqual( [] );
		expect( previewRows( 'text' ) ).toEqual( [] );
	} );
} );

describe( 'previewRows for plugins and themes (R4)', () => {
	it( 'names the plugin, not its file', () => {
		expect(
			previewRows( {
				plugin: 'hello.php',
				plugin_name: 'Hello Dolly',
				version: '1.7.2',
			} )
		).toEqual( [
			{ label: 'Plugin', value: 'Hello Dolly' },
			{ label: 'Version', value: '1.7.2' },
		] );
	} );

	it( 'keeps the file when there is no name to show instead', () => {
		expect( previewRows( { plugin: 'hello.php', version: '' } ) ).toEqual( [
			{ label: 'Plugin', value: 'hello.php' },
		] );
	} );

	it( 'names the theme, not its folder', () => {
		expect(
			previewRows( {
				stylesheet: 'twentytwentyfive',
				theme_name: 'Twenty Twenty-Five',
				version: '1.2',
			} )
		).toEqual( [
			{ label: 'Theme', value: 'Twenty Twenty-Five' },
			{ label: 'Version', value: '1.2' },
		] );
	} );
} );

// #476: a request lives 15 minutes, so the page says how long it has left,
// what Approve means (the agent must still call again) and when it expired.
describe( 'expiresIn', () => {
	it( 'counts whole minutes when more than a minute is left', () => {
		expect( expiresIn( 1000 + 900, 1000 ) ).toBe( 'Expires in 15 min' );
		expect( expiresIn( 1000 + 599, 1000 ) ).toBe( 'Expires in 9 min' );
		expect( expiresIn( 1000 + 60, 1000 ) ).toBe( 'Expires in 1 min' );
	} );
	it( 'says less than a minute under a minute', () => {
		expect( expiresIn( 1000 + 59, 1000 ) ).toBe(
			'Expires in less than a minute'
		);
		expect( expiresIn( 1000 + 1, 1000 ) ).toBe(
			'Expires in less than a minute'
		);
	} );
	it( 'says nothing at zero or once past', () => {
		expect( expiresIn( 1000, 1000 ) ).toBe( '' );
		expect( expiresIn( 1000, 1300 ) ).toBe( '' );
	} );
} );

describe( 'secondsLeft and rowState', () => {
	it( 'counts the seconds left, negative once past', () => {
		expect( secondsLeft( 1900, 1000 ) ).toBe( 900 );
		expect( secondsLeft( 1000, 1000 ) ).toBe( 0 );
		expect( secondsLeft( 1000, 1030 ) ).toBe( -30 );
	} );
	it( 'is waiting, approved, or expired at zero and after', () => {
		expect( rowState( { expires_at: 1100 }, 1000 ) ).toBe( 'waiting' );
		expect( rowState( { expires_at: 1100, approved: true }, 1000 ) ).toBe(
			'approved'
		);
		expect( rowState( { expires_at: 1000 }, 1000 ) ).toBe( 'expired' );
		expect( rowState( { expires_at: 900, approved: true }, 1000 ) ).toBe(
			'expired'
		);
		expect( rowState( {}, 1000 ) ).toBe( 'expired' );
	} );
	it( 'counts only the rows that still wait', () => {
		const rows = [
			{ id: 1, expires_at: 1500 },
			{ id: 2, expires_at: 1500, approved: true },
			{ id: 3, expires_at: 900 },
			{ id: 4, expires_at: 1001 },
		];
		expect( waitingCount( rows, 1000 ) ).toBe( 2 );
		expect( waitingCount( rows, 1001 ) ).toBe( 1 );
		expect( waitingCount( null, 1000 ) ).toBe( 0 );
	} );
} );

describe( 'requestLine', () => {
	const NOW = 10000;
	const row = ( extra = {} ) => ( {
		id: 1,
		app: 'Claude',
		connection: 'oauth:abc',
		waits: false,
		created_at: NOW - 180,
		expires_at: NOW - 180 + 900,
		...extra,
	} );

	it( 'says when it was asked and the time left, not that it waits', () => {
		expect( requestLine( row(), NOW ) ).toBe(
			'Asked 3 min ago · Expires in 12 min'
		);
		expect( requestLine( row(), NOW ) ).not.toContain( 'until you decide' );
	} );
	it( 'says only the owner can approve a request set to ask first', () => {
		expect( requestLine( row( { waits: true } ), NOW ) ).toBe(
			'Asked 3 min ago · Only you can approve it · Expires in 12 min'
		);
	} );
	it( 'counts down under a minute', () => {
		expect(
			requestLine(
				row( { created_at: NOW - 870, expires_at: NOW + 30 } ),
				NOW
			)
		).toBe( 'Asked 14 min ago · Expires in less than a minute' );
	} );
	it( 'after Approve tells the owner to have the agent go ahead in time', () => {
		expect( requestLine( row( { approved: true } ), NOW ) ).toBe(
			'Approved. Tell Claude to go ahead within 12 min.'
		);
		expect(
			requestLine( row( { approved: true, expires_at: NOW + 45 } ), NOW )
		).toBe(
			'Approved. Tell Claude to go ahead now. Less than a minute is left.'
		);
	} );
	it( 'names no agent for a request made in a browser', () => {
		const browser = { connection: '', app: 'Your browser' };
		expect(
			requestLine( row( { ...browser, approved: true } ), NOW )
		).toBe( 'Approved. Send the same request again within 12 min.' );
		expect(
			requestLine(
				row( { ...browser, approved: true, expires_at: NOW + 5 } ),
				NOW
			)
		).toBe(
			'Approved. Send the same request again now. Less than a minute is left.'
		);
		expect(
			requestLine( row( { ...browser, expires_at: NOW } ), NOW )
		).toBe( 'Expired. Send the request again.' );
	} );
	it( 'says it expired at zero and after, approved or not', () => {
		expect( requestLine( row( { expires_at: NOW } ), NOW ) ).toBe(
			'Expired. Ask the agent to try again.'
		);
		expect(
			requestLine( row( { expires_at: NOW - 60, approved: true } ), NOW )
		).toBe( 'Expired. Ask the agent to try again.' );
	} );
} );

describe( 'clockSkew', () => {
	it( 'is how far the server clock is ahead, in seconds', () => {
		expect( clockSkew( 2000, 1900 * 1000 ) ).toBe( 100 );
		expect( clockSkew( 1900, 2000 * 1000 ) ).toBe( -100 );
	} );
	it( 'is zero when the server sent no time', () => {
		expect( clockSkew( undefined, 2000 * 1000 ) ).toBe( 0 );
		expect( clockSkew( 'soon', 2000 * 1000 ) ).toBe( 0 );
	} );
} );

describe( 'mergeApprovals', () => {
	it( 'takes the fresh list and keeps rows approved on the page', () => {
		const prev = [
			{ id: 1, created_at: 10, approved: true },
			{ id: 2, created_at: 20 },
		];
		const fresh = [ { id: 3, created_at: 30 } ];
		expect( mergeApprovals( fresh, prev ).map( ( r ) => r.id ) ).toEqual( [
			3, 1,
		] );
	} );
	it( 'does not list a row twice', () => {
		const prev = [ { id: 1, created_at: 10, approved: true } ];
		expect( mergeApprovals( [ { id: 1, created_at: 10 } ], prev ) ).toEqual(
			[ { id: 1, created_at: 10 } ]
		);
		expect( mergeApprovals( undefined, [] ) ).toEqual( [] );
	} );
} );
