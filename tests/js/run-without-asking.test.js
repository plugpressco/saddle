/**
 * Run without asking on Agent setup (2026-11-06): only an agent set to
 * Manage the site has the switch; it starts off; turning it on asks the
 * owner once and then saves; turning it off saves at once; moving the agent
 * below Manage the site takes the switch away. Since #475 the switch, its
 * name and a "?" sit on one line, and the full text, which promises no undo
 * for updates and installs, is in the confirm only. The access list's words
 * come from the page (`saddleData.roles`), the Allow screen's source.
 */

global.IS_REACT_ACT_ENVIRONMENT = true;

/* eslint-disable import/no-extraneous-dependencies -- React comes with
   @wordpress/scripts here; in wp-admin the screens get it from WordPress as
   wp.element, which Jest stands in for below. */

const ADMIN = {
	id: 'key:aaaa-1111',
	kind: 'key',
	role: 'admin',
	app: 'claude-code',
	name: 'Claude Code',
	run_without_asking: false,
	created_at: 100,
	last_seen_at: 200,
};

const WRITER = {
	id: 'key:bbbb-2222',
	kind: 'key',
	role: 'write',
	app: 'cursor',
	name: 'Cursor',
	run_without_asking: false,
	created_at: 100,
	last_seen_at: 200,
};

/**
 * A fake REST API that records each call as "METHOD path" with its data.
 *
 * @param {Object} routes "METHOD path" → value, or function( options ).
 * @return {Function} The fake `api()`, with `.calls`.
 */
function fakeApi( routes ) {
	const calls = [];
	const api = ( path, options = {} ) => {
		const method = options.method || 'GET';
		const key = `${ method } ${ path.split( '?' )[ 0 ] }`;
		calls.push( { key, data: options.data } );
		if ( ! ( key in routes ) ) {
			return new Promise( () => {} );
		}
		const value = routes[ key ];
		return Promise.resolve(
			'function' === typeof value ? value( options ) : value
		);
	};
	api.calls = calls;
	return api;
}

function setup( routes, data = {} ) {
	jest.resetModules();
	window.saddleData = {
		mcpUrl: 'https://example.com/wp-json/saddle/v1/mcp',
		...data,
	};
	const api = fakeApi( routes );
	jest.doMock( '@wordpress/element', () => require( 'react' ), {
		virtual: true,
	} );
	jest.doMock( '../../admin/src/api', () => ( {
		api,
		saddleData: window.saddleData,
		connectionPath: ( id, rest = '' ) =>
			[ 'connections', id, rest ].filter( Boolean ).join( '/' ),
	} ) );
	jest.doMock( '../../admin/src/icons/kit', () => ( {
		icons: new Proxy(
			{},
			{
				get: () => ( props ) =>
					require( 'react' ).createElement( 'span', {
						'aria-label': props[ 'aria-label' ],
					} ),
			}
		),
	} ) );
	jest.doMock( '../../admin/src/components/icons', () => ( {
		AppLogo: () => null,
		BrandMark: () => null,
		appKeyFromLabel: ( label ) =>
			String( label || '' )
				.toLowerCase()
				.replace( /\s+/g, '-' ),
	} ) );
	const React = require( 'react' );
	const { createRoot } = require( 'react-dom/client' );
	const ui = require( '@plugpress/ui' );
	return {
		React,
		api,
		createRoot,
		ui,
		Apps: require( '../../admin/src/components/ConnectedClients' ).default,
		ROLES: require( '../../admin/src/components/ConnectedClients' ).ROLES,
	};
}

// The confirm's words: what it means, and that updates and installs have no
// undo (Saddle_Undo refuses them).
const CONFIRM_TEXT =
	'This agent’s changes and deletes run right away, with no preview and no OK from you. Deleted posts and pages go to the Trash. Every change is logged. Updates and installs can’t be undone.';

async function settle( env ) {
	for ( let i = 0; i < 6; i++ ) {
		await env.React.act( async () => {
			await Promise.resolve();
		} );
	}
}

async function render( env ) {
	const el = document.createElement( 'div' );
	document.body.appendChild( el );
	const root = env.createRoot( el );
	await env.React.act( async () => {
		root.render(
			<env.ui.TooltipProvider>
				<env.ui.ConfirmProvider>
					<env.Apps
						clients={ [] }
						siteTier="read"
						onGuide={ () => {} }
						onRotate={ () => {} }
					/>
				</env.ui.ConfirmProvider>
			</env.ui.TooltipProvider>
		);
	} );
	await settle( env );
	return el;
}

async function click( env, node ) {
	await env.React.act( async () => {
		node.dispatchEvent(
			new window.MouseEvent( 'click', { bubbles: true } )
		);
	} );
	await settle( env );
}

const switches = () => [ ...document.querySelectorAll( '[role="switch"]' ) ];

const buttonNamed = ( text ) =>
	[ ...document.querySelectorAll( 'button' ) ].find(
		( b ) => b.textContent.trim() === text
	);

const posts = ( env ) =>
	env.api.calls.filter( ( c ) => c.key.endsWith( '/run-without-asking' ) );

beforeEach( () => {
	document.body.innerHTML = '';
} );

describe( 'Run without asking on Agent setup', () => {
	it( 'shows the switch, off, only for an agent set to Manage the site', async () => {
		const env = setup( {
			'GET connections': { connections: [ ADMIN, WRITER ] },
		} );
		const el = await render( env );

		expect( el.textContent ).toContain( 'Run without asking' );
		expect( switches() ).toHaveLength( 1 );
		expect( switches()[ 0 ].getAttribute( 'aria-checked' ) ).toBe(
			'false'
		);
		// The switch is named by its visible label.
		const label = el.querySelector(
			`label[for="${ switches()[ 0 ].id }"]`
		);
		expect( label.textContent ).toBe( 'Run without asking' );
	} );

	it( 'puts the switch, its name and one line of help on one line, with no promise of undo', async () => {
		const env = setup( {
			'GET connections': { connections: [ ADMIN ] },
		} );
		const el = await render( env );

		// One line: the switch, its label and the "?" are siblings.
		const line = switches()[ 0 ].parentElement;
		expect( line.className ).toBe( 'saddle-apps__trust' );
		expect( line.querySelector( 'label' ).textContent ).toBe(
			'Run without asking'
		);
		const tip = line.querySelector( '.pp-helptip' );
		expect( tip.textContent ).toBe(
			'Changes and deletes run right away, with no preview and no OK from you.'
		);
		// The long text is the confirm's alone, and nothing says every
		// change can be undone.
		expect( el.textContent ).not.toContain( 'Deleted posts and pages' );
		expect( el.textContent ).not.toContain( 'can be undone' );
	} );

	it( 'asks the owner once before turning it on, then saves it', async () => {
		const env = setup( {
			'GET connections': { connections: [ ADMIN ] },
			'POST connections/key:aaaa-1111/run-without-asking': {
				...ADMIN,
				run_without_asking: true,
			},
		} );
		await render( env );

		await click( env, switches()[ 0 ] );
		expect( document.body.textContent ).toContain(
			'Let Claude Code run without asking?'
		);
		expect( document.body.textContent ).toContain( CONFIRM_TEXT );
		expect( document.body.textContent ).not.toContain( 'can be undone' );
		expect( posts( env ) ).toHaveLength( 0 );

		await click( env, buttonNamed( 'Run without asking' ) );
		expect( posts( env ) ).toEqual( [
			{
				key: 'POST connections/key:aaaa-1111/run-without-asking',
				data: { on: true },
			},
		] );
	} );

	it( 'saves nothing when the owner keeps asking', async () => {
		const env = setup( {
			'GET connections': { connections: [ ADMIN ] },
		} );
		await render( env );

		await click( env, switches()[ 0 ] );
		await click( env, buttonNamed( 'Keep asking' ) );

		expect( posts( env ) ).toHaveLength( 0 );
		expect( switches()[ 0 ].getAttribute( 'aria-checked' ) ).toBe(
			'false'
		);
	} );

	it( 'turns it off at once', async () => {
		const env = setup( {
			'GET connections': {
				connections: [ { ...ADMIN, run_without_asking: true } ],
			},
			'POST connections/key:aaaa-1111/run-without-asking': ADMIN,
		} );
		await render( env );

		expect( switches()[ 0 ].getAttribute( 'aria-checked' ) ).toBe( 'true' );
		await click( env, switches()[ 0 ] );

		expect( posts( env ) ).toEqual( [
			{
				key: 'POST connections/key:aaaa-1111/run-without-asking',
				data: { on: false },
			},
		] );
	} );
} );

describe( 'the access list’s words', () => {
	const SENT = [
		{
			key: 'read',
			label: 'Read only',
			hint: 'Looks at everything, changes nothing',
		},
		{
			key: 'write',
			label: 'Edit content',
			hint: 'Posts, pages, media, menus and SEO',
		},
		{
			key: 'admin',
			label: 'Manage the site',
			hint: 'Also plugins, themes, updates and settings',
		},
	];

	it( 'come from the page, in the roles’ order', () => {
		// Sent in another order: the keys keep theirs.
		const env = setup( {}, { roles: [ SENT[ 2 ], SENT[ 0 ], SENT[ 1 ] ] } );
		expect( env.ROLES ).toEqual( SENT );
	} );

	it( 'fall back to the keys without the page’s words', () => {
		const env = setup( {} );
		expect( env.ROLES ).toEqual( [
			{ key: 'read', label: 'read', hint: '' },
			{ key: 'write', label: 'write', hint: '' },
			{ key: 'admin', label: 'admin', hint: '' },
		] );
	} );

	it( 'name the agent’s role in its row', async () => {
		const env = setup(
			{ 'GET connections': { connections: [ ADMIN ] } },
			{ roles: SENT }
		);
		const el = await render( env );
		const box = el.querySelector( '.saddle-apps__access' );
		// The closed box shows the name; CSS hides the hint there.
		expect( box.querySelector( '.saddle-role__name' ).textContent ).toBe(
			'Manage the site'
		);
		expect( box.querySelector( '.saddle-role__hint' ).textContent ).toBe(
			'Also plugins, themes, updates and settings'
		);
	} );
} );

describe( 'the connected list when it cannot load (#481)', () => {
	it( 'says so with Try again, never an empty list, and loads again', async () => {
		let fail = true;
		const env = setup( {
			'GET connections': () =>
				fail
					? Promise.reject( new Error( 'Offline' ) )
					: { connections: [ ADMIN ] },
		} );
		const el = await render( env );

		expect( el.textContent ).toContain( 'Could not load agents.' );
		expect( el.textContent ).not.toContain( 'Claude Code' );
		// No loading rows left behind the message.
		expect( el.querySelector( '.pp-rowlist' ).hidden ).toBe( true );

		fail = false;
		await click( env, buttonNamed( 'Try again' ) );

		expect( el.textContent ).not.toContain( 'Could not load agents.' );
		expect( el.textContent ).toContain( 'Claude Code' );
	} );
} );
