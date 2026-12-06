/**
 * The connect screens, rendered (1.5.0 release QA; Agent setup since #369):
 * an agent's steps make a key in place and read like the address path (S7),
 * point at what works on this computer (P7), tick only agents that connected
 * (R10) and clean up a key a reload left (R1); Agent setup shows the steps
 * an address or the connected list asked for, a new key included; the
 * welcome never asks for the agent again; Sign-in for agents says nothing it
 * doesn't know while loading (R3) and draws no heading of its own (#293);
 * the connect block names the Saddle account with no plan facts, and its
 * button turns on sign-in, opens the account and sends nothing (#432, #475).
 */

const SITE = {
	mcpUrl: 'https://example.com/wp-json/saddle/v1/mcp',
	user: 'admin',
	serverSlug: 'saddle-example',
	areas: [],
	appPasswords: true,
	ssl: true,
};

const LOCAL = {
	...SITE,
	mcpUrl: 'http://localhost:8080/wp-json/saddle/v1/mcp',
};

const SIGN_IN_OFF = { enabled: false, ready: true, permalinks: true };
const SIGN_IN_ON = { enabled: true, ready: true, permalinks: true, ssl: true };
const NO_SIGN_IN = { enabled: false, ready: false, permalinks: true };

const NEW_KEY = {
	uuid: 'aaaa-1111',
	label: 'Claude Code',
	password: 'abcd efgh ijkl',
};

global.IS_REACT_ACT_ENVIRONMENT = true;

/* eslint-disable import/no-extraneous-dependencies -- React comes with
   @wordpress/scripts here; in wp-admin the screens get it from WordPress as
   wp.element, which Jest stands in for below. */

/**
 * A fake REST API: each route answers from `routes`, and every call is
 * recorded as "METHOD path".
 *
 * @param {Object} routes "METHOD path" → value, or function( options ).
 * @return {Function} The fake `api()`, with `.calls`.
 */
function fakeApi( routes ) {
	const calls = [];
	const api = ( path, options = {} ) => {
		const method = options.method || 'GET';
		const key = `${ method } ${ path.split( '?' )[ 0 ] }`;
		calls.push( key );
		if ( ! ( key in routes ) ) {
			// Never answers: a route the test doesn't care about.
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

/**
 * Load the connect screens fresh, against a page's data and a fake API.
 *
 * @param {Object} data   window.saddleData for this load.
 * @param {Object} routes The fake API's answers.
 * @return {Object} React, the renderer and the components.
 */
function setup( data, routes ) {
	jest.resetModules();
	window.saddleData = data;
	const api = fakeApi( routes );
	jest.doMock( '@wordpress/element', () => require( 'react' ), {
		virtual: true,
	} );
	jest.doMock( '../../admin/src/api', () => ( {
		api,
		saddleData: data,
		connectionPath: ( id, rest = '' ) =>
			[ 'connections', id, rest ].filter( Boolean ).join( '/' ),
	} ) );
	// The interface icons and the agent logos are SVG imports, which Jest
	// can't read. An icon keeps its label.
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
	jest.doMock( '../../admin/src/icons/iconoir', () => ( {
		NavIcon: () => null,
	} ) );
	jest.doMock( '../../admin/src/components/icons', () => ( {
		AppLogo: () => null,
		BrandMark: () => null,
		appKeyFromLabel: ( label ) =>
			String( label || '' )
				.toLowerCase()
				.replace( /\s+\d+$/, '' )
				.replace( /\s+/g, '-' ),
	} ) );
	const React = require( 'react' );
	const { createRoot } = require( 'react-dom/client' );
	return {
		React,
		api,
		createRoot,
		ConnectApps: require( '../../admin/src/components/ConnectApps' )
			.default,
		ConnectWizard: require( '../../admin/src/components/ConnectWizard' )
			.default,
		SignInCard: require( '../../admin/src/components/SignInCard' ).default,
		ConnectWays: require( '../../admin/src/components/ConnectWays' )
			.default,
		// The app mounts every screen inside one, as App.jsx does.
		TooltipProvider: require( '@plugpress/ui' ).TooltipProvider,
	};
}

/**
 * Render an element into the document and let its effects settle.
 *
 * @param {Object} env     From setup().
 * @param {Object} element The element.
 * @return {Promise<Object>} `{ el, unmount }`.
 */
async function render( env, element ) {
	const el = document.createElement( 'div' );
	document.body.appendChild( el );
	const root = env.createRoot( el );
	await env.React.act( async () => {
		root.render( element );
	} );
	await settle( env );
	return {
		el,
		unmount: async () => {
			await env.React.act( async () => root.unmount() );
			await settle( env );
		},
	};
}

// Let pending promises and the renders they cause finish.
async function settle( env ) {
	for ( let i = 0; i < 5; i++ ) {
		await env.React.act( async () => {
			await Promise.resolve();
		} );
	}
}

async function click( env, node ) {
	await env.React.act( async () => {
		node.dispatchEvent(
			new window.MouseEvent( 'click', { bubbles: true } )
		);
	} );
	await settle( env );
}

const button = ( el, text ) =>
	[ ...el.querySelectorAll( 'button, a' ) ].find(
		( b ) => b.textContent.trim() === text
	);

beforeEach( () => {
	window.sessionStorage.clear();
	document.body.innerHTML = '';
} );

describe( 'the steps’ key path (S7)', () => {
	const routes = ( extra = {} ) => ( {
		'GET connections': { connections: [] },
		'POST clients': NEW_KEY,
		'GET connections/pulse': { now: 1000, connections: [] },
		...extra,
	} );

	it( 'makes the key in place and shows it as one line per step', async () => {
		const env = setup( SITE, routes() );
		const { el } = await render(
			env,
			<env.ConnectApps
				oauth={ SIGN_IN_OFF }
				focus={ { app: 'claude-code', n: 0 } }
			/>
		);

		expect( el.textContent ).toContain(
			'Sign-in for agents is off, so Claude Code connects with a key.'
		);
		await click( env, button( el, 'Make a key for Claude Code' ) );

		expect( env.api.calls ).toContain( 'POST clients' );
		const steps = el.querySelectorAll( '.saddle-connect__list > li' );
		expect( steps ).toHaveLength( 2 );
		expect( steps[ 0 ].textContent ).toContain(
			'Paste this into your terminal and press Enter.'
		);
		expect( steps[ 0 ].querySelector( 'code' ).textContent ).toContain(
			'--header "Authorization: Basic'
		);
		expect( el.textContent ).toContain(
			'Waiting for Claude Code to connect…'
		);
		// None of the old wizard's chrome, and the agent isn't asked again.
		expect( el.textContent ).not.toMatch(
			/Choose app|Paste setup|Set up Claude Code|will be able to do|Which app are you connecting/
		);
	} );

	it( 'deletes a key nobody copied when the page closes', async () => {
		const env = setup(
			SITE,
			routes( { [ `DELETE clients/${ NEW_KEY.uuid }` ]: {} } )
		);
		const { el, unmount } = await render(
			env,
			<env.ConnectApps
				oauth={ SIGN_IN_OFF }
				focus={ { app: 'claude-code', n: 0 } }
			/>
		);
		await click( env, button( el, 'Make a key for Claude Code' ) );
		await unmount();

		expect( env.api.calls ).toContain( `DELETE clients/${ NEW_KEY.uuid }` );
	} );

	it( 'deletes a key that arrives after the page closed', async () => {
		let answer;
		const env = setup(
			SITE,
			routes( {
				'POST clients': () =>
					new Promise( ( resolve ) => {
						answer = resolve;
					} ),
				[ `DELETE clients/${ NEW_KEY.uuid }` ]: {},
			} )
		);
		const { el, unmount } = await render(
			env,
			<env.ConnectApps
				oauth={ SIGN_IN_OFF }
				focus={ { app: 'claude-code', n: 0 } }
			/>
		);
		await click( env, button( el, 'Make a key for Claude Code' ) );
		await unmount();
		await env.React.act( async () => answer( NEW_KEY ) );
		await settle( env );

		expect( env.api.calls ).toContain( `DELETE clients/${ NEW_KEY.uuid }` );
	} );

	it( 'keeps a key once its setup was copied', async () => {
		const env = setup(
			SITE,
			routes( { [ `DELETE clients/${ NEW_KEY.uuid }` ]: {} } )
		);
		const { el, unmount } = await render(
			env,
			<env.ConnectApps
				oauth={ SIGN_IN_OFF }
				focus={ { app: 'claude-code', n: 0 } }
			/>
		);
		await click( env, button( el, 'Make a key for Claude Code' ) );
		await click( env, el.querySelector( '.pp-code__copy' ) );
		await unmount();

		expect( env.api.calls ).not.toContain(
			`DELETE clients/${ NEW_KEY.uuid }`
		);
	} );

	it( 'offers to replace an older key for the agent instead of stacking one', async () => {
		const env = setup(
			SITE,
			routes( {
				'GET connections': {
					connections: [
						{
							id: 'key:old-1',
							kind: 'key',
							app: 'claude-code',
							name: 'Claude Code',
							created_at: 100,
							last_seen_at: 200,
						},
					],
				},
				'POST clients/old-1/rotate': NEW_KEY,
			} )
		);
		const { el } = await render(
			env,
			<env.ConnectApps
				oauth={ SIGN_IN_OFF }
				focus={ { app: 'claude-code', n: 0 } }
			/>
		);
		await click( env, button( el, 'Make a key for Claude Code' ) );

		expect( el.textContent ).toContain( 'Claude Code already has a key.' );
		expect( env.api.calls ).not.toContain( 'POST clients' );
		await click( env, button( el, 'Replace its key (recommended)' ) );

		expect( env.api.calls ).toContain( 'POST clients/old-1/rotate' );
		expect(
			el.querySelectorAll( '.saddle-connect__list > li' )
		).toHaveLength( 2 );
	} );

	it( 'switches to a key in place from the address steps', async () => {
		const env = setup( SITE, routes() );
		const { el } = await render(
			env,
			<env.ConnectApps
				oauth={ SIGN_IN_ON }
				focus={ { app: 'cursor', n: 0 } }
			/>
		);

		expect( el.textContent ).toContain( 'Approve it on the screen' );
		await click( env, button( el, 'Use a key instead' ) );

		expect( env.api.calls ).toContain( 'POST clients' );
		expect( el.textContent ).toContain( 'Use the address instead' );
		expect( el.querySelector( 'code' ).textContent ).toContain(
			'Authorization'
		);
	} );

	it( 'says ChatGPT needs sign-in instead of offering a key it can’t use', async () => {
		const env = setup( SITE, routes() );
		const { el } = await render(
			env,
			<env.ConnectApps
				oauth={ SIGN_IN_OFF }
				focus={ { app: 'chatgpt', n: 0 } }
			/>
		);

		expect( el.textContent ).toContain(
			'ChatGPT connects only through sign-in for agents, which is off.'
		);
		expect( el.textContent ).not.toContain( 'connects with a key' );
		expect( button( el, 'Make a key for ChatGPT' ) ).toBeUndefined();
	} );

	it( 'makes the sign-in switch ChatGPT’s first step, with no link away (#481)', async () => {
		const env = setup( SITE, routes() );
		const turned = [];
		const { el } = await render(
			env,
			<env.ConnectApps
				oauth={ SIGN_IN_OFF }
				onSignIn={ ( changes ) => turned.push( changes ) }
				focus={ { app: 'chatgpt', n: 0 } }
			/>
		);

		const first = el.querySelector( '.saddle-connect__list li' );
		expect( first.textContent ).toContain(
			'ChatGPT connects only through sign-in for agents, which is off.'
		);
		expect( el.querySelector( 'a[href*="section=signin"]' ) ).toBeNull();
		expect( button( el, 'Turn it on' ) ).toBeUndefined();

		await click( env, first.querySelector( '[role="switch"]' ) );
		expect( turned ).toEqual( [ { enabled: true } ] );
	} );
} );

describe( 'the steps on a site on this computer (P7)', () => {
	it( 'points at the agents that run here, then Claude’s desktop bridge', async () => {
		const env = setup( LOCAL, {
			'GET connections': { connections: [] },
		} );
		const { el } = await render(
			env,
			<env.ConnectApps
				oauth={ SIGN_IN_ON }
				focus={ { app: 'claude', n: 0 } }
			/>
		);
		const text = el.textContent;

		expect( text ).toContain( 'Claude can’t reach this site' );
		const tiles = [
			...el.querySelectorAll(
				'#saddle-app-steps .saddle-connect__links button'
			),
		];
		expect( tiles.map( ( t ) => t.textContent ) ).toEqual( [
			'Claude Code',
			'Cursor',
			'Codex',
		] );
		const key = button( el, 'Make a key for Claude' );
		expect( key.className ).toContain( 'pp-btn--secondary' );
		// The tiles come first; the key follows the line about the bridge.
		const order = [ ...el.querySelectorAll( '*' ) ];
		expect( order.indexOf( tiles[ 0 ] ) ).toBeLessThan(
			order.indexOf( key )
		);
		// No address steps that can't work here.
		expect( text ).not.toContain( 'Approve it on the screen' );
	} );

	it( 'shows the desktop setup for the key it makes', async () => {
		const env = setup( LOCAL, {
			'GET connections': { connections: [] },
			'POST clients': { ...NEW_KEY, label: 'Claude' },
			'GET connections/pulse': { now: 1000, connections: [] },
		} );
		const { el } = await render(
			env,
			<env.ConnectApps
				oauth={ SIGN_IN_ON }
				focus={ { app: 'claude', n: 0 } }
			/>
		);
		await click( env, button( el, 'Make a key for Claude' ) );

		const first = el.querySelector( '.saddle-connect__list > li' );
		expect( first.textContent ).toContain( 'In the Claude desktop app' );
		expect( first.textContent ).toContain( 'mcp-remote' );
	} );

	it( 'opens an agent it points at', async () => {
		const env = setup( LOCAL, {
			'GET connections': { connections: [] },
		} );
		const { el } = await render(
			env,
			<env.ConnectApps
				oauth={ SIGN_IN_OFF }
				focus={ { app: 'claude', n: 0 } }
			/>
		);
		await click( env, button( el, 'Cursor' ) );

		expect(
			el.querySelector( '#saddle-app-steps-title' ).textContent
		).toBe( 'Connect Cursor' );
		expect( button( el, 'Make a key for Cursor' ) ).toBeDefined();
	} );
} );

describe( 'MCP’s list of agents (#369, R10)', () => {
	const appButton = ( el, name ) =>
		[ ...el.querySelectorAll( '.saddle-setup__app' ) ].find(
			( b ) =>
				name ===
				b.querySelector( '.saddle-setup__app-name' ).textContent
		);

	it( 'shows one agent’s steps from the start, beside every agent', async () => {
		const env = setup( SITE, { 'GET connections': { connections: [] } } );
		const { el } = await render(
			env,
			<env.ConnectApps oauth={ SIGN_IN_OFF } />
		);

		expect(
			el.querySelectorAll( '.saddle-setup__app' ).length
		).toBeGreaterThan( 8 );
		expect( appButton( el, 'Claude' ).getAttribute( 'aria-pressed' ) ).toBe(
			'true'
		);
		expect(
			el.querySelector( '#saddle-app-steps-title' ).textContent
		).toBe( 'Connect Claude' );
	} );

	it( 'ticks an agent once it connected, not one whose key was never used', async () => {
		let answer;
		const env = setup( SITE, {
			'GET connections': () =>
				new Promise( ( resolve ) => {
					answer = resolve;
				} ),
		} );
		const { el } = await render(
			env,
			<env.ConnectApps oauth={ SIGN_IN_OFF } />
		);

		expect( el.querySelector( '[aria-label="Connected"]' ) ).toBeNull();

		await env.React.act( async () =>
			answer( {
				connections: [
					{
						id: 'key:1',
						kind: 'key',
						app: 'cursor',
						last_seen_at: 50,
					},
					{ id: 'key:2', kind: 'key', app: 'codex' },
				],
			} )
		);
		await settle( env );

		expect(
			appButton( el, 'Cursor' ).querySelector(
				'[aria-label="Connected"]'
			)
		).not.toBeNull();
		expect(
			appButton( el, 'Codex' ).querySelector( '[aria-label="Connected"]' )
		).toBeNull();
	} );

	it( 'makes a key at once when the address asks for one (`&key=`)', async () => {
		const env = setup( SITE, {
			'GET connections': { connections: [] },
			'POST clients': NEW_KEY,
			'GET connections/pulse': { now: 1000, connections: [] },
		} );
		const { el } = await render(
			env,
			<env.ConnectApps
				oauth={ SIGN_IN_OFF }
				focus={ { app: 'claude-code', key: true, n: 0 } }
			/>
		);

		expect( env.api.calls ).toContain( 'POST clients' );
		expect(
			el.querySelectorAll( '.saddle-connect__list > li' )
		).toHaveLength( 2 );
	} );

	it( 'shows a rotated key’s new setup from the connected list', async () => {
		const env = setup( SITE, {
			'GET connections': { connections: [] },
			'POST clients/old-1/rotate': NEW_KEY,
			'GET connections/pulse': { now: 1000, connections: [] },
		} );
		const { el } = await render(
			env,
			<env.ConnectApps
				oauth={ SIGN_IN_ON }
				focus={ { app: 'claude-code', rotate: 'old-1', n: 1 } }
			/>
		);

		expect( env.api.calls ).toContain( 'POST clients/old-1/rotate' );
		expect( env.api.calls ).not.toContain( 'POST clients' );
		expect(
			el.querySelector( '.saddle-connect__list code' ).textContent
		).toContain( 'Authorization' );
	} );
} );

describe( 'a key a reload left behind (R1)', () => {
	it( 'is removed when the next screen opens, unless an agent used it', async () => {
		window.sessionStorage.setItem( 'saddle-pending-key', 'left-1' );
		const env = setup( SITE, {
			'GET connections': { connections: [] },
			'GET clients': {
				clients: [
					{ uuid: 'left-1', label: 'Claude', last_used: null },
				],
			},
			'DELETE clients/left-1': {},
		} );
		await render( env, <env.ConnectApps oauth={ SIGN_IN_OFF } /> );

		expect( env.api.calls ).toContain( 'DELETE clients/left-1' );
		expect( window.sessionStorage.getItem( 'saddle-pending-key' ) ).toBe(
			null
		);
	} );

	it( 'stays when an agent used it after all', async () => {
		window.sessionStorage.setItem( 'saddle-pending-key', 'left-1' );
		const env = setup( SITE, {
			'GET connections': { connections: [] },
			'GET clients': {
				clients: [ { uuid: 'left-1', label: 'Claude', last_used: 99 } ],
			},
		} );
		await render( env, <env.ConnectApps oauth={ SIGN_IN_OFF } /> );

		expect( env.api.calls ).not.toContain( 'DELETE clients/left-1' );
	} );

	it( 'is cleaned up in the welcome too', async () => {
		window.sessionStorage.setItem( 'saddle-pending-key', 'left-1' );
		const env = setup( SITE, {
			'GET clients': {
				clients: [
					{ uuid: 'left-1', label: 'Claude', last_used: null },
				],
			},
			'DELETE clients/left-1': {},
		} );
		await render(
			env,
			<env.TooltipProvider>
				<env.ConnectWizard
					embedded
					presetApp="claude"
					oauth={ SIGN_IN_OFF }
					clients={ [] }
					renderWaiting={ () => null }
					onExit={ () => {} }
				/>
			</env.TooltipProvider>
		);

		expect( env.api.calls ).toContain( 'DELETE clients/left-1' );
	} );
} );

describe( 'the welcome’s connect step', () => {
	it( 'asks about an older key without showing the agent picker again', async () => {
		const env = setup( SITE, {} );
		const { el } = await render(
			env,
			<env.TooltipProvider>
				<env.ConnectWizard
					embedded
					presetApp="claude-code"
					oauth={ NO_SIGN_IN }
					clients={ [
						{ uuid: 'old-1', label: 'Claude Code', last_used: 99 },
					] }
					renderWaiting={ () => null }
					onExit={ () => {} }
				/>
			</env.TooltipProvider>
		);

		expect( el.textContent ).toContain( 'Claude Code already has a key.' );
		expect( button( el, 'Replace its key (recommended)' ) ).toBeDefined();
		expect( el.textContent ).not.toMatch(
			/Which AI do you use|Which app are you connecting|More apps/
		);
		expect( el.querySelector( '[role="radiogroup"]' ) ).toBeNull();
	} );

	it( 'shows this site’s address and the sign-in switch in place, and "Add to Claude" beside its line (R8, #483)', async () => {
		const env = setup( SITE, {} );
		const saved = [];
		const { el } = await render(
			env,
			<env.TooltipProvider>
				<env.ConnectWizard
					embedded
					presetApp="claude"
					oauth={ SIGN_IN_OFF }
					onSignIn={ ( changes ) => saved.push( changes ) }
					clients={ [] }
					renderWaiting={ () => null }
					onExit={ () => {} }
				/>
			</env.TooltipProvider>
		);

		// The same two as Agent setup's Connect directly, before the steps.
		const direct = el.querySelector( '.saddle-wizard__direct' );
		expect( direct.textContent ).toContain( 'This site’s address' );
		expect( direct.textContent ).toContain( SITE.mcpUrl );
		expect( button( direct, 'Copy' ) ).toBeDefined();
		expect( direct.textContent ).toContain( 'Let agents sign in' );
		expect( direct.textContent ).toContain(
			'Claude signs in through your WordPress instead of a pasted key'
		);
		// No link out of the welcome, and no advanced options in it.
		expect( el.querySelector( 'a[href*="section=signin"]' ) ).toBeNull();
		expect( el.textContent ).not.toContain( 'Advanced sign-in options' );
		expect( button( el, 'Turn on sign-in' ) ).toBeUndefined();

		await click( env, direct.querySelector( '[role="switch"]' ) );
		expect( saved ).toEqual( [ { enabled: true } ] );

		const install = el.querySelector( '.saddle-wizard__install' );
		expect( install.textContent ).toContain( 'Or open Claude' );
		expect( button( install, 'Add to Claude' ).parentElement ).toBe(
			install
		);
	} );

	it( 'shows Claude’s desktop bridge on a site on this computer (P7)', async () => {
		const env = setup( LOCAL, {
			'POST clients': { ...NEW_KEY, label: 'Claude' },
		} );
		const { el } = await render(
			env,
			<env.TooltipProvider>
				<env.ConnectWizard
					embedded
					presetApp="claude"
					oauth={ SIGN_IN_ON }
					clients={ [] }
					renderWaiting={ () => null }
					onExit={ () => {} }
				/>
			</env.TooltipProvider>
		);

		expect( el.textContent ).toContain(
			'The Claude desktop app can reach it through a small bridge.'
		);
		expect( el.textContent ).toContain( 'In the Claude desktop app' );
		expect( el.textContent ).not.toContain( 'Older Claude desktop builds' );
		expect( button( el, 'Use the address instead' ) ).toBeUndefined();
	} );

	it( 'tells a local ChatGPT owner to pick an agent on this computer', async () => {
		const env = setup( LOCAL, {} );
		const { el } = await render(
			env,
			<env.TooltipProvider>
				<env.ConnectWizard
					embedded
					presetApp="chatgpt"
					oauth={ SIGN_IN_ON }
					clients={ [] }
					renderWaiting={ () => {
						throw new Error( 'nothing to wait for' );
					} }
					onExit={ () => {} }
				/>
			</env.TooltipProvider>
		);

		expect( el.textContent ).toContain(
			'Try Claude Code, Cursor or Codex here'
		);
		expect( el.querySelector( '.saddle-wizard__config' ) ).toBeNull();
	} );

	it( 'shows the address without the switch when sign-in is already on (#483)', async () => {
		const env = setup( SITE, {} );
		const { el } = await render(
			env,
			<env.TooltipProvider>
				<env.ConnectWizard
					embedded
					presetApp="claude-code"
					oauth={ SIGN_IN_ON }
					clients={ [] }
					renderWaiting={ () => <p>waiting line</p> }
					onExit={ () => {} }
				/>
			</env.TooltipProvider>
		);

		const direct = el.querySelector( '.saddle-wizard__direct' );
		expect( direct.textContent ).toContain( 'This site’s address' );
		expect( direct.querySelector( '[role="switch"]' ) ).toBeNull();
		expect( el.textContent ).toContain( 'waiting line' );
	} );

	it( 'says why sign-in can’t be turned on yet, with the switch off (#483)', async () => {
		const env = setup( SITE, {} );
		const { el } = await render(
			env,
			<env.TooltipProvider>
				<env.ConnectWizard
					embedded
					presetApp="chatgpt"
					oauth={ NO_SIGN_IN }
					clients={ [] }
					renderWaiting={ () => <p>waiting line</p> }
					onExit={ () => {} }
				/>
			</env.TooltipProvider>
		);

		const direct = el.querySelector( '.saddle-wizard__direct' );
		expect( direct.textContent ).toContain( 'Needs HTTPS first.' );
		expect( direct.querySelector( '[role="switch"]' ).disabled ).toBe(
			true
		);
		expect( el.textContent ).not.toContain( 'waiting line' );
	} );
} );

describe( 'Sign-in for agents (R3, #293)', () => {
	it( 'says nothing it doesn’t know while the setting loads', async () => {
		const env = setup( SITE, {} );
		const { el } = await render(
			env,
			<env.TooltipProvider>
				<env.SignInCard
					oauth={ null }
					saving={ false }
					save={ () => {} }
				/>
			</env.TooltipProvider>
		);

		expect( el.textContent ).not.toContain( 'Off' );
		expect( el.querySelector( '[role="switch"]' ) ).toBeNull();
		expect( el.querySelector( '[role="status"]' ) ).not.toBeNull();
	} );

	it( 'shows the switch once the setting is known', async () => {
		const env = setup( SITE, {} );
		const { el } = await render(
			env,
			<env.TooltipProvider>
				<env.SignInCard
					oauth={ SIGN_IN_ON }
					saving={ false }
					save={ () => {} }
				/>
			</env.TooltipProvider>
		);

		expect( el.textContent ).toContain( 'On. You approve each agent.' );
		expect(
			el.querySelector( '[role="switch"]' ).getAttribute( 'aria-checked' )
		).toBe( 'true' );
	} );

	it( 'draws no heading of its own: the disclosure names it', async () => {
		const env = setup( SITE, {} );
		const { el } = await render(
			env,
			<env.TooltipProvider>
				<env.SignInCard
					oauth={ SIGN_IN_OFF }
					saving={ false }
					save={ () => {} }
				/>
			</env.TooltipProvider>
		);

		expect(
			el.querySelector( 'h1, h2, h3, .saddle-section-head' )
		).toBeNull();
		expect( el.textContent ).toContain( 'Let agents sign in' );
	} );
} );

describe( 'the connect block (#432, #475)', () => {
	const HOME = { ...SITE, homeUrl: 'https://example.com/' };
	const NOT_CONNECTED = { 'GET connections': { connections: [] } };
	// What the card must never say: a plan fact (#475).
	const PLAN_FACTS = /Free|calls a month|counted|\d+ AI agent/;

	const link = ( el ) => el.querySelector( '.saddle-account a' );
	// jsdom has no navigation: the link's own click still runs.
	const clickLink = async ( env, el ) => {
		const stop = ( e ) => e.preventDefault();
		window.addEventListener( 'click', stop );
		await click( env, link( el ) );
		window.removeEventListener( 'click', stop );
	};
	const changes = ( env ) =>
		env.api.calls.filter( ( c ) => ! c.startsWith( 'GET ' ) );

	it( 'names the Saddle account in one line, with no plan facts, tile, chip or logos', async () => {
		const env = setup( HOME, NOT_CONNECTED );
		const { el } = await render(
			env,
			<env.ConnectWays oauth={ SIGN_IN_ON } onSite={ () => {} } />
		);

		const card = el.querySelector( '.saddle-account' );
		expect( card.querySelector( 'h3' ).textContent ).toBe(
			'Your Saddle account'
		);
		expect( card.textContent ).toContain(
			'One address for all your sites and agents.'
		);
		expect( el.textContent ).not.toMatch( PLAN_FACTS );
		expect( el.textContent ).not.toContain( 'SaddleWP account' );
		expect(
			el.querySelector(
				'.saddle-tile, .saddle-chip, .saddle-setup__logos'
			)
		).toBeNull();
		expect( el.querySelector( '.saddle-direct' ).textContent ).toContain(
			'Your AI agent talks to this site’s own address. No account needed.'
		);
	} );

	it( 'says the click turns on sign-in while it is off, then turns it on and opens the account', async () => {
		const posted = [];
		const env = setup( HOME, {
			...NOT_CONNECTED,
			'POST oauth-settings': ( options ) => {
				posted.push( options.data );
				return SIGN_IN_ON;
			},
		} );
		const onOauth = jest.fn();
		const { el } = await render(
			env,
			<env.ConnectWays
				oauth={ SIGN_IN_OFF }
				onOauth={ onOauth }
				onSite={ () => {} }
			/>
		);

		expect( el.querySelector( '.saddle-account__hint' ).textContent ).toBe(
			'Turns on sign-in for agents and opens your Saddle account in a new tab.'
		);
		// A plain link to the account, this site filled in, in a new tab.
		expect( link( el ).getAttribute( 'href' ) ).toBe(
			'https://cloud.saddle.to/start?site=https%3A%2F%2Fexample.com'
		);
		expect( link( el ).getAttribute( 'target' ) ).toBe( '_blank' );
		expect( link( el ).getAttribute( 'rel' ) ).toBe(
			'noopener noreferrer'
		);

		await clickLink( env, el );

		// The one change is this site's own sign-in switch; nothing else is sent.
		expect( changes( env ) ).toEqual( [ 'POST oauth-settings' ] );
		expect( posted ).toEqual( [ { enabled: true } ] );
		expect( onOauth ).toHaveBeenCalledWith( SIGN_IN_ON );
		expect( el.textContent ).toContain(
			'Your Saddle account opened in a new tab. Sign up or log in there.'
		);
		expect( el.textContent ).toContain(
			'Approve it on this site when it asks.'
		);
		expect( link( el ).textContent ).toContain(
			'Open my Saddle account again'
		);
	} );

	it( 'changes nothing on the site when sign-in is already on', async () => {
		const env = setup( HOME, NOT_CONNECTED );
		const { el } = await render(
			env,
			<env.ConnectWays oauth={ SIGN_IN_ON } onSite={ () => {} } />
		);

		expect( el.querySelector( '.saddle-account__hint' ).textContent ).toBe(
			'Opens your Saddle account in a new tab.'
		);
		await clickLink( env, el );
		expect( changes( env ) ).toEqual( [] );
	} );

	it( 'says so once the account is connected', async () => {
		const env = setup( HOME, {
			'GET connections': {
				connections: [ { id: 'oauth:1', app: 'saddle-cloud' } ],
			},
		} );
		const { el } = await render(
			env,
			<env.ConnectWays oauth={ SIGN_IN_ON } onSite={ () => {} } />
		);

		expect( el.textContent ).toContain(
			'Connected to your Saddle account'
		);
		expect( link( el ) ).toBeNull();
	} );

	it( 'says why an account can’t reach the site, with no plan facts', async () => {
		const cases = [
			[
				{ ...LOCAL, homeUrl: 'http://localhost:8080/' },
				SIGN_IN_ON,
				'This site runs on your computer, so a Saddle account can’t reach it. Connect your AI agent straight to its own address.',
			],
			[
				HOME,
				{ ...SIGN_IN_ON, permalinks: false },
				'AI agents need pretty permalinks to sign in.',
			],
			[
				HOME,
				{ ...SIGN_IN_ON, ssl: false },
				'This site has no HTTPS yet, so AI agents can’t sign in to it safely.',
			],
		];
		for ( const [ data, oauth, words ] of cases ) {
			const env = setup( data, NOT_CONNECTED );
			const { el, unmount } = await render(
				env,
				<env.ConnectWays oauth={ oauth } onSite={ () => {} } />
			);
			expect( el.textContent ).toContain( words );
			expect( el.textContent ).not.toMatch( PLAN_FACTS );
			expect( el.querySelector( '.saddle-tile' ) ).toBeNull();
			await unmount();
		}
	} );

	it( 'shows the welcome the same card, with the direct way out', async () => {
		const started = [];
		const env = setup( HOME, NOT_CONNECTED );
		const { el } = await render(
			env,
			<env.ConnectWays
				heading={ false }
				oauth={ SIGN_IN_OFF }
				onSite={ () => {} }
				onCloud={ ( p ) => started.push( p ) }
			/>
		);

		expect( el.querySelector( 'h3' ).textContent ).toBe(
			'Your Saddle account'
		);
		expect( el.textContent ).toContain(
			'One address for all your sites and agents.'
		);
		expect( el.textContent ).toContain(
			'Turns on sign-in for agents and opens your Saddle account in a new tab.'
		);
		expect( el.textContent ).not.toMatch( PLAN_FACTS );
		expect( button( el, 'Connect directly instead' ) ).toBeDefined();
		await clickLink( env, el );
		expect( started ).toHaveLength( 1 );
	} );
} );
