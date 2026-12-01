/**
 * The count on the SaddleWP menu (#476): after a decision on Overview the
 * bubbles WordPress already drew show the new number, and go at zero.
 */
import { showWaitingCount } from '../../admin/src/menu-count';

const bubble = ( n ) =>
	`<span class="awaiting-mod update-plugins count-${ n }"><span class="saddle-waiting-count" aria-hidden="true">${ n }</span><span class="screen-reader-text">${ n } changes are waiting for your OK.</span></span>`;

function menu( n ) {
	document.body.innerHTML = `
		<ul id="adminmenu">
			<li id="toplevel_page_saddle">
				<a href="admin.php?page=saddle"><div class="wp-menu-name">SaddleWP ${ bubble(
					n
				) }</div></a>
				<ul class="wp-submenu">
					<li class="wp-submenu-head">SaddleWP ${ bubble( n ) }</li>
					<li><a href="admin.php?page=saddle">Overview ${ bubble( n ) }</a></li>
					<li><a href="admin.php?page=saddle-settings">Settings</a></li>
				</ul>
			</li>
			<li id="menu-comments"><a>Comments <span class="awaiting-mod count-4"><span class="pending-count">4</span></span></a></li>
		</ul>`;
}

const ours = () => [
	...document.querySelectorAll( '#toplevel_page_saddle .awaiting-mod' ),
];

describe( 'showWaitingCount', () => {
	it( 'shows the new number in every bubble on the SaddleWP menu', () => {
		menu( 3 );
		showWaitingCount( 2 );
		expect( ours() ).toHaveLength( 3 );
		ours().forEach( ( el ) => {
			expect( el.className ).toBe(
				'awaiting-mod update-plugins count-2'
			);
			expect(
				el.querySelector( '.saddle-waiting-count' ).textContent
			).toBe( '2' );
			expect(
				el.querySelector( '.screen-reader-text' ).textContent
			).toBe( '2 changes are waiting for your OK.' );
		} );
		showWaitingCount( 1 );
		expect(
			ours()[ 0 ].querySelector( '.screen-reader-text' ).textContent
		).toBe( '1 change is waiting for your OK.' );
	} );

	it( 'removes the bubbles at zero and leaves other menus alone', () => {
		menu( 1 );
		showWaitingCount( 0 );
		expect( ours() ).toHaveLength( 0 );
		expect(
			document.querySelector( '#toplevel_page_saddle .wp-menu-name' )
				.textContent
		).toContain( 'SaddleWP' );
		expect(
			document.querySelector( '#menu-comments .pending-count' )
				.textContent
		).toBe( '4' );
	} );

	it( 'does nothing without the menu or without a bubble', () => {
		document.body.innerHTML = '<div></div>';
		expect( () => showWaitingCount( 2 ) ).not.toThrow();
		menu( 0 );
		document
			.querySelectorAll( '.awaiting-mod' )
			.forEach( ( el ) => el.remove() );
		showWaitingCount( 2 );
		expect( ours() ).toHaveLength( 0 );
	} );
} );
