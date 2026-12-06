/**
 * Logs rows: one sentence each (#485), Undo, and the undo drawer.
 */
import {
	blockReason,
	canUndo,
	madeBy,
	rowText,
	rowTitle,
	undoOutcome,
	undoPlan,
	wasUndone,
	withoutIds,
} from '../../admin/src/activity-format';

const caps = [
	{ short: 'update-option', label: 'Update option', tier: 'admin' },
	{ short: 'create-post', label: 'Create post', tier: 'write' },
];

// QA 1.5.0 P2: the owner's own lines read "via admin", as if an agent were
// named after the WordPress login.
describe( 'madeBy', () => {
	it( 'names the agent that made a change', () => {
		expect( madeBy( { app: 'Claude Code', user: 'admin' }, 'admin' ) ).toBe(
			'via Claude Code'
		);
	} );

	it( 'says "by you" for the person looking', () => {
		expect( madeBy( { app: '', user: 'admin' }, 'admin' ) ).toBe(
			'by you'
		);
	} );

	it( 'names another WordPress user by login, never as "via"', () => {
		const line = madeBy( { app: '', user: 'jane' }, 'admin' );
		expect( line ).toBe( 'by jane' );
		expect( line ).not.toMatch( /^via/ );
	} );

	it( 'uses the display name when the log has one', () => {
		expect(
			madeBy( { app: '', user: 'jane', user_name: 'Jane Doe' }, 'admin' )
		).toBe( 'by Jane Doe' );
	} );

	it( 'is empty when no one is named', () => {
		expect( madeBy( { app: '', user: '' }, 'admin' ) ).toBe( '' );
		expect( madeBy( null, 'admin' ) ).toBe( '' );
	} );
} );

describe( 'rowText: one sentence per row (#485)', () => {
	const row = ( extra ) =>
		rowText( { type: 'executed', app: 'Claude', ...extra }, caps, 'admin' );

	it( 'says who did what to which thing, by its title', () => {
		expect(
			row( {
				action: 'rank-update-seo-meta',
				target: '14',
				target_title: 'Menu',
				summary: 'Save SEO Fields (via the SaddleWP Rank integration).',
			} )
		).toBe( 'Claude changed the SEO settings of Menu.' );
		expect(
			row( {
				action: 'create-post',
				target: '8',
				target_title: 'Spring hours',
				summary: 'Created post #8 "Spring hours"',
			} )
		).toBe( 'Claude created Spring hours.' );
		// The title now, not the one the summary kept.
		expect(
			row( {
				action: 'update-page',
				target: '3',
				target_title: 'About us',
				summary: 'Updated page #3 "About"',
			} )
		).toBe( 'Claude edited About us.' );
	} );

	it( 'names a deleted target by its last known title, else as deleted', () => {
		expect(
			row( {
				action: 'delete_post',
				target: '9',
				target_gone: true,
				summary: 'Permanently deleted post #9 "Old notice".',
			} )
		).toBe( 'Claude deleted Old notice.' );
		expect(
			row( { action: 'add-block', target: '9', target_gone: true } )
		).toBe( 'Claude edited the content of a deleted post.' );
		// Still there: it went to the trash.
		expect(
			row( {
				action: 'delete_post',
				target: '7',
				target_title: 'Summer menu',
				summary: 'Moved post #7 "Summer menu" to the trash.',
			} )
		).toBe( 'Claude moved Summer menu to the trash.' );
	} );

	it( 'says the kind when no title is known, never a bare id', () => {
		const lines = [
			row( {
				action: 'update-media',
				target: '5',
				summary: 'Updated media #5',
			} ),
			row( {
				action: 'divi-edit-module',
				target: '4',
				summary: 'Edited x on Divi page #4.',
			} ),
			row( {
				action: 'update-option',
				target: 'blogname',
				summary: 'Changed "Site Title"',
			} ),
			row( {
				action: 'yoast-edit-term-seo',
				target: '6',
				summary: 'Edited on term #6.',
			} ),
		];
		expect( lines ).toEqual( [
			'Claude edited a file.',
			'Claude edited the content of a page.',
			'Claude edited the site settings.',
			'Claude changed the SEO settings of a category or tag.',
		] );
		lines.forEach( ( l ) => expect( l ).not.toMatch( /#\d/ ) );
	} );

	it( 'keeps the summary of anything else, after the agent, without ids', () => {
		expect(
			row( {
				action: 'update-plugin',
				target: 'akismet/akismet.php',
				summary: 'Updated Akismet from 5.3 to 5.7.',
			} )
		).toBe( 'Claude: Updated Akismet from 5.3 to 5.7.' );
		// The owner's own steps keep theirs as they are.
		expect(
			rowText(
				{
					action: 'owner-approved',
					user: 'admin',
					summary:
						'You approved Claude’s request: Move post #7 "Menu" to the trash.',
				},
				caps,
				'admin'
			)
		).toBe(
			'You approved Claude’s request: Move post "Menu" to the trash.'
		);
	} );

	it( 'names the tool a blocked call tried, and a rehearsal', () => {
		expect(
			rowText(
				{
					type: 'denied',
					app: 'ChatGPT',
					action: 'denied-update-option',
					target: 'tier',
				},
				caps
			)
		).toBe( 'ChatGPT was blocked from using Update option.' );
		expect(
			row( {
				type: 'rehearsed',
				action: 'update-post',
				target: '8',
				target_title: 'Spring hours',
			} )
		).toBe(
			'Claude rehearsed a change to Spring hours. Nothing was saved.'
		);
	} );

	it( 'puts the whole line in the tooltip, then who did it', () => {
		const long =
			'You approved Claude Code’s request: Move post "Summer pop-up" to the trash.';
		expect( rowTitle( long, 'by you' ) ).toBe( `${ long }\nby you` );
		expect( rowTitle( '', '' ) ).toBeUndefined();
	} );
} );

describe( 'blockReason', () => {
	const denied = ( action, target ) => ( { type: 'denied', action, target } );

	it( 'names the reason, and offers Change access only for access', () => {
		expect(
			blockReason( denied( 'denied-update-option', 'tier' ), caps )
		).toEqual( {
			label: 'Needs Manage the site',
			access: true,
		} );
		expect( blockReason( denied( 'denied-x', 'tier' ), [] ) ).toEqual( {
			label: 'Needs more access',
			access: true,
		} );
		expect(
			blockReason( denied( 'denied-create-post', 'disabled' ), caps )
		).toEqual( {
			label: 'Tool turned off',
			access: true,
		} );
		expect(
			blockReason( denied( 'denied-create-post', 'domain' ), caps ).access
		).toBe( true );
		expect(
			blockReason( denied( 'denied-create-post', 'paused' ), caps )
		).toEqual( {
			label: 'SaddleWP was paused',
			access: false,
		} );
		expect(
			blockReason( denied( 'denied-create-post', 'capability' ), caps )
		).toEqual( {
			label: 'No WordPress permission',
			access: false,
		} );
		// An upload link's refusal records no reason.
		expect(
			blockReason( denied( 'create-upload-link', '' ), caps )
		).toEqual( {
			label: '',
			access: false,
		} );
	} );
} );

describe( 'canUndo and wasUndone', () => {
	it( 'offers Undo only for a recorded change with its log id', () => {
		expect(
			canUndo( { id: 12, type: 'executed', undo: 'available' } )
		).toBe( true );
		// Entries from before the log carried a type are changes.
		expect( canUndo( { id: 12, undo: 'available' } ) ).toBe( true );
	} );

	it( 'leaves out attempts, undone and unrecorded changes, and rows without an id', () => {
		expect( canUndo( { id: 12, type: 'denied', undo: 'available' } ) ).toBe(
			false
		);
		expect(
			canUndo( { id: 12, type: 'rehearsed', undo: 'available' } )
		).toBe( false );
		expect( canUndo( { id: 12, type: 'executed', undo: 'undone' } ) ).toBe(
			false
		);
		expect(
			canUndo( { id: 12, type: 'executed', undo: 'not-recorded' } )
		).toBe( false );
		// An older server sends neither field: no Undo, rather than a broken one.
		expect( canUndo( { type: 'executed', summary: 'x' } ) ).toBe( false );
		expect(
			canUndo( { id: '12', type: 'executed', undo: 'available' } )
		).toBe( false );
		expect( canUndo( null ) ).toBe( false );
	} );

	it( 'knows an undone change', () => {
		expect( wasUndone( { undo: 'undone' } ) ).toBe( true );
		expect( wasUndone( { undo: 'available' } ) ).toBe( false );
		expect( wasUndone( undefined ) ).toBe( false );
	} );
} );

describe( 'undoPlan', () => {
	it( 'lists what comes back with the token when the entry is ready', () => {
		const res = {
			entries: [
				{
					id: 5,
					status: 'ready',
					steps: [ 'Put back the title “One”.' ],
				},
			],
			ready: 1,
			confirm_token: 'abc',
		};
		expect( undoPlan( res, { id: 5 } ) ).toEqual( {
			ready: true,
			steps: [ 'Put back the title “One”.' ],
			reasons: [],
			token: 'abc',
		} );
	} );

	it( 'gives undo’s own reasons when it is skipped', () => {
		const res = {
			entries: [
				{
					id: 5,
					status: 'skipped',
					steps: [],
					reasons: [ 'The post was changed since.' ],
				},
			],
			ready: 0,
		};
		expect( undoPlan( res, { id: 5 } ) ).toEqual( {
			ready: false,
			steps: [],
			reasons: [ 'The post was changed since.' ],
			token: '',
		} );
	} );

	it( 'is never ready without a token', () => {
		const res = { entries: [ { id: 5, status: 'ready', steps: [ 'x' ] } ] };
		expect( undoPlan( res, { id: 5 } ).ready ).toBe( false );
		expect( undoPlan( res, { id: 5 } ).reasons ).toHaveLength( 1 );
	} );

	it( 'says so when the entry is not in the answer', () => {
		const plan = undoPlan( { entries: [], unknown: [ 5 ] }, { id: 5 } );
		expect( plan.ready ).toBe( false );
		expect( plan.reasons[ 0 ] ).toMatch( /no longer in the activity log/ );
		expect( undoPlan( null, { id: 5 } ).ready ).toBe( false );
	} );

	// #497: the drawer showed 'Restore “Spring hours” (#108) …'; agents keep
	// the ids, the owner reads titles.
	it( 'names posts by title, without the ids agents read', () => {
		const res = {
			entries: [
				{
					id: 112,
					status: 'ready',
					steps: [
						'Restore “Spring hours” (#108) to its earlier version.',
						'Restore the category on “Spring hours” (#108).',
					],
				},
			],
			confirm_token: 'abc',
		};
		const entry = {
			id: 112,
			action: 'update-post',
			target: '108',
			target_title: 'Spring hours',
			summary: 'Updated post #108 "Spring hours"',
		};
		expect( undoPlan( res, entry ).steps ).toEqual( [
			'Restore “Spring hours” to its earlier version.',
			'Restore the category on “Spring hours”.',
		] );
	} );

	it( 'names a post that is gone by the title the row knows', () => {
		const skipped = ( id, reasons ) => ( {
			entries: [ { id, status: 'skipped', reasons } ],
		} );
		const created = {
			id: 114,
			action: 'create-post',
			target: '113',
			target_title: '',
			target_gone: true,
			summary: 'Created post #113 "Old notice"',
		};
		expect(
			undoPlan(
				skipped( 114, [
					'#113 has changed since, so it was left alone.',
					'This WordPress account may not change #113.',
				] ),
				created
			).reasons
		).toEqual( [
			'“Old notice” has changed since, so it was left alone.',
			'This WordPress account may not change “Old notice”.',
		] );
		// No title anywhere: what the row says instead.
		const block = {
			id: 117,
			action: 'add-block',
			target: '113',
			target_title: '',
			target_gone: true,
			summary: 'Added core/paragraph to post #113 at 1.',
		};
		expect(
			undoPlan(
				skipped( 117, [
					'#113 has changed since, so it was left alone.',
				] ),
				block
			).reasons
		).toEqual( [
			'A deleted post has changed since, so it was left alone.',
		] );
	} );

	it( 'leaves a number that is not the entry’s post alone', () => {
		const res = {
			entries: [
				{
					id: 120,
					status: 'ready',
					steps: [ 'Set blogdescription back to “Shop #1 in town”.' ],
				},
			],
			confirm_token: 'abc',
		};
		expect(
			undoPlan( res, { id: 120, action: 'update-option', target: 'x' } )
				.steps
		).toEqual( [ 'Set blogdescription back to “Shop #1 in town”.' ] );
	} );
} );

describe( 'withoutIds', () => {
	it( 'drops an id before or after a quoted title', () => {
		expect( withoutIds( 'Moved post #7 "Menu" to the trash.' ) ).toBe(
			'Moved post "Menu" to the trash.'
		);
		expect(
			withoutIds( 'Restore “Menu” (#7) to its earlier version.' )
		).toBe( 'Restore “Menu” to its earlier version.' );
	} );

	it( 'keeps a title that holds an id-like part itself', () => {
		expect( withoutIds( 'Restore “Top 10 (#1)” (#7).' ) ).toBe(
			'Restore “Top 10 (#1)”.'
		);
		expect( withoutIds( 'Updated Akismet from 5.3 to 5.7.' ) ).toBe(
			'Updated Akismet from 5.3 to 5.7.'
		);
	} );
} );

describe( 'undoOutcome', () => {
	it( 'reports a done undo', () => {
		expect( undoOutcome( { undone: 1, entries: [] } ) ).toEqual( {
			done: true,
			message: 'Change undone.',
		} );
	} );

	it( 'gives the reason a confirmed undo stopped', () => {
		const res = {
			undone: 0,
			entries: [
				{ id: 5, status: 'failed', reasons: [ 'The post is locked.' ] },
			],
		};
		expect( undoOutcome( res ) ).toEqual( {
			done: false,
			message: 'The post is locked.',
		} );
		expect( undoOutcome( {} ).done ).toBe( false );
	} );

	it( 'gives that reason without ids', () => {
		const res = {
			undone: 0,
			entries: [
				{
					id: 112,
					status: 'failed',
					reasons: [
						'WordPress would not restore “Spring hours” (#108).',
					],
				},
			],
		};
		expect(
			undoOutcome( res, {
				id: 112,
				action: 'update-post',
				target: '108',
			} ).message
		).toBe( 'WordPress would not restore “Spring hours”.' );
	} );
} );
