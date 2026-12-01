/**
 * Needs your OK on Overview (#476), rendered: each row says how long it has
 * left; Approve keeps the row and says to tell the agent to go ahead in
 * time; Reject removes it; at zero the row says it expired and loses its
 * buttons; the count on the SaddleWP menu follows, without a reload.
 */

global.IS_REACT_ACT_ENVIRONMENT = true;

/* eslint-disable import/no-extraneous-dependencies -- React comes with
   @wordpress/scripts here; in wp-admin the screens get it from WordPress as
   wp.element, which Jest stands in for below. */

const NOW = 1800000000;

const CLAUDE = {
	id: 11,
	app: 'Claude',
	connection: 'oauth:abc',
	waits: false,
	tool: 'delete_post',
	target: '46',
	summary: 'Move post #46 to the trash',
	preview: { title: 'We are hiring' },
	created_at: NOW - 180,
	expires_at: NOW - 180 + 900,
};

const CHATGPT = {
	...CLAUDE,
	id: 12,
	app: 'ChatGPT',
	connection: 'oauth:def',
	waits: true,
	summary: 'Update post #90',
	created_at: NOW - 60,
	expires_at: NOW - 60 + 900,
};

function fakeApi( routes ) {
	const calls = [];
	const api = ( path, options = {} ) => {
		const method = options.method || 'GET';
		const key = `${ method } ${ path }`;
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

function setup( routes ) {
	jest.resetModules();
	const api = fakeApi( routes );
	jest.doMock( '@wordpress/element', () => require( 'react' ), {
		virtual: true,
	} );
	jest.doMock( '../../admin/src/api', () => ( { api } ) );
	const React = require( 'react' );
	const { createRoot } = require( 'react-dom/client' );
	return {
		React,
		api,
		createRoot,
		NeedsYourOk: require( '../../admin/src/components/NeedsYourOk' )
			.default,
	};
}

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
		root.render( <env.NeedsYourOk /> );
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

/** The SaddleWP menu as WordPress prints it with two waiting. */
function menu() {
	const bubble =
		'<span class="awaiting-mod update-plugins count-2"><span class="saddle-waiting-count" aria-hidden="true">2</span><span class="screen-reader-text">2 changes are waiting for your OK.</span></span>';
	const nav = document.createElement( 'ul' );
	nav.innerHTML = `<li id="toplevel_page_saddle"><div class="wp-menu-name">SaddleWP ${ bubble }</div><ul class="wp-submenu"><li><a>Overview ${ bubble }</a></li></ul></li>`;
	document.body.appendChild( nav );
}

const rows = () => [ ...document.querySelectorAll( '.pp-rowlist__row' ) ];
const rowText = ( i ) => rows()[ i ].textContent.replace( /\s+/g, ' ' );
const counts = () =>
	[
		...document.querySelectorAll(
			'#toplevel_page_saddle .awaiting-mod .saddle-waiting-count'
		),
	].map( ( el ) => el.textContent );
const buttonIn = ( row, text ) =>
	[ ...row.querySelectorAll( 'button' ) ].find(
		( b ) => b.textContent.trim() === text
	);

beforeEach( () => {
	document.body.innerHTML = '';
	jest.useFakeTimers( { now: NOW * 1000 } );
	menu();
} );

afterEach( () => {
	jest.useRealTimers();
} );

describe( 'Needs your OK', () => {
	it( 'shows the time left on each row, not "waits until you decide"', async () => {
		const env = setup( {
			'GET approvals': { approvals: [ CLAUDE, CHATGPT ], now: NOW },
		} );
		await render( env );

		expect( rows() ).toHaveLength( 2 );
		expect( rowText( 0 ) ).toContain(
			'Asked 1 min ago · Only you can approve it · Expires in 14 min'
		);
		expect( rowText( 1 ) ).toContain(
			'Asked 3 min ago · Expires in 12 min'
		);
		expect( document.body.textContent ).not.toContain( 'until you decide' );
		expect( counts() ).toEqual( [ '2', '2' ] );
	} );

	it( 'counts against the server clock, not the browser clock', async () => {
		// The browser is ten minutes behind the server.
		const env = setup( {
			'GET approvals': { approvals: [ CLAUDE ], now: NOW + 600 },
		} );
		await render( env );

		expect( rowText( 0 ) ).toContain(
			'Asked 13 min ago · Expires in 2 min'
		);
	} );

	it( 'keeps an approved row and says to tell the agent to go ahead', async () => {
		const env = setup( {
			'GET approvals': { approvals: [ CLAUDE, CHATGPT ], now: NOW },
			'POST approvals/11': { id: 11, decision: 'approve' },
		} );
		await render( env );

		await click( env, buttonIn( rows()[ 1 ], 'Approve' ) );

		expect( env.api.calls.map( ( c ) => c.key ) ).toContain(
			'POST approvals/11'
		);
		expect( rows() ).toHaveLength( 2 );
		expect( rowText( 1 ) ).toContain(
			'Approved. Tell Claude to go ahead within 12 min.'
		);
		expect( buttonIn( rows()[ 1 ], 'Approve' ) ).toBeUndefined();
		expect( buttonIn( rows()[ 1 ], 'Reject' ) ).toBeUndefined();
		expect( counts() ).toEqual( [ '1', '1' ] );

		// The time left keeps counting down, then the row says it expired.
		await env.React.act( async () => {
			jest.advanceTimersByTime( ( 11 * 60 + 30 ) * 1000 );
		} );
		expect( rowText( 1 ) ).toContain(
			'Approved. Tell Claude to go ahead now. Less than a minute is left.'
		);
		await env.React.act( async () => {
			jest.advanceTimersByTime( 60 * 1000 );
		} );
		expect( rowText( 1 ) ).toContain(
			'Expired. Ask the agent to try again.'
		);
	} );

	it( 'removes a rejected row, and the bubbles at zero', async () => {
		const env = setup( {
			'GET approvals': { approvals: [ CLAUDE ], now: NOW },
			'POST approvals/11': { id: 11, decision: 'reject' },
		} );
		await render( env );

		await click( env, buttonIn( rows()[ 0 ], 'Reject' ) );

		expect( rows() ).toHaveLength( 0 );
		expect( counts() ).toEqual( [] );
	} );

	it( 'says a request expired while the page is open, with no buttons', async () => {
		const env = setup( {
			'GET approvals': { approvals: [ CLAUDE, CHATGPT ], now: NOW },
		} );
		await render( env );

		await env.React.act( async () => {
			jest.advanceTimersByTime( 13 * 60 * 1000 );
		} );

		expect( rows() ).toHaveLength( 2 );
		expect( rowText( 1 ) ).toContain(
			'Expired. Ask the agent to try again.'
		);
		expect( buttonIn( rows()[ 1 ], 'Approve' ) ).toBeUndefined();
		expect( rowText( 0 ) ).toContain( 'Expires in 1 min' );
		expect( counts() ).toEqual( [ '1', '1' ] );
	} );
} );
