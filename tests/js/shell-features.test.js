/**
 * What the shell tells add-ons it supports (`window.saddleShell.has()`),
 * so an add-on can feature-detect with no version compare. The settings
 * gear (#503) is how a one-page module knows Core draws its gear.
 */

/* eslint-disable import/no-extraneous-dependencies -- React comes with
   @wordpress/scripts here; in wp-admin the bundle gets it from WordPress as
   wp.element, which Jest stands in for below. */

/**
 * Load the shell's extension seam fresh, as the bundle evaluates it.
 *
 * @return {Object} window.saddleShell after the load.
 */
function loadShell() {
	jest.resetModules();
	delete window.saddleShell;
	jest.doMock( '@wordpress/element', () => require( 'react' ), {
		virtual: true,
	} );
	jest.doMock( '../../admin/src/api', () => ( {
		api: () => new Promise( () => {} ),
		saddleData: {},
	} ) );
	// The interface icons are SVG imports, which Jest can't read.
	jest.doMock( '../../admin/src/icons/kit', () => ( { icons: {} } ) );
	require( '../../admin/src/extensions' );
	return window.saddleShell;
}

describe( 'window.saddleShell', () => {
	it( 'says Core draws a one-page module’s settings gear', () => {
		const shell = loadShell();
		expect( shell.has( 'settings-gear' ) ).toBe( true );
	} );

	it( 'says Settings shows its sections in a sidebar', () => {
		const shell = loadShell();
		expect( shell.has( 'settings-sidebar' ) ).toBe( true );
	} );

	it( 'keeps the features it already offered', () => {
		const shell = loadShell();
		expect( shell.has( 'page-layout' ) ).toBe( true );
		expect( shell.has( 'settings-card-kit' ) ).toBe( true );
	} );

	it( 'says no to a feature it does not have', () => {
		const shell = loadShell();
		expect( shell.has( 'no-such-feature' ) ).toBe( false );
	} );
} );
