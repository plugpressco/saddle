/**
 * The count on the SaddleWP menu (#476). The server prints WordPress's own
 * bubble on the menu and its Overview item while changes wait for the
 * owner's OK. After the owner approves or rejects on Overview, or a request
 * expires there, this updates the bubbles already on the page, so the menu
 * never shows a count that is no longer true. At zero they go.
 */
import { _n, sprintf } from '@wordpress/i18n';

/**
 * @param {number}   count How many changes still wait.
 * @param {Document} doc   The page; a test passes its own.
 */
export function showWaitingCount( count, doc = window.document ) {
	const menu = doc.getElementById( 'toplevel_page_saddle' );
	if ( ! menu ) {
		return;
	}
	const n = Math.max( 0, Math.floor( Number( count ) || 0 ) );
	menu.querySelectorAll( '.awaiting-mod' ).forEach( ( bubble ) => {
		if ( n < 1 ) {
			bubble.remove();
			return;
		}
		bubble.className = `awaiting-mod update-plugins count-${ n }`;
		const number = bubble.querySelector( '.saddle-waiting-count' );
		if ( number ) {
			number.textContent = String( n );
		}
		const text = bubble.querySelector( '.screen-reader-text' );
		if ( text ) {
			text.textContent = sprintf(
				/* translators: %d: how many changes wait for the owner's OK. */
				_n(
					'%d change is waiting for your OK.',
					'%d changes are waiting for your OK.',
					n,
					'saddle'
				),
				n
			);
		}
	} );
}
