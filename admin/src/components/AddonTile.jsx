/**
 * One of Saddle's own add-ons as a tile on Overview (Saddle Analytics in
 * #367, a tile from #369, a plain row from #474 to 2026-12-16, a tile again
 * since #511; Saddle Rank in #409), while it is not on and this owner may
 * add it. One button installs it from
 * WordPress.org and turns it on without leaving the page (see addon.js);
 * then the tile opens it on its own page. A failure says why and links to
 * the Plugins screen.
 */
import { useState } from '@wordpress/element';
import { Button } from '@plugpress/ui';
import { __ } from '@wordpress/i18n';
import { Tile } from './OverviewTiles';

/**
 * @param {Object}   props
 * @param {string}   props.name      The add-on's name, such as "Analytics".
 * @param {string}   props.tagline   One short line about it.
 * @param {Function} props.getOffer  Where it stands (see addon.js).
 * @param {Function} props.add       Adds it; a promise.
 * @param {Function} props.errorText Says why adding failed.
 */
export default function AddonTile( {
	name,
	tagline,
	getOffer,
	add: addIt,
	errorText,
} ) {
	// What the page knew when this tile first drew: it keeps drawing after
	// the add, to say it is on.
	const [ offer ] = useState( getOffer );
	const [ phase, setPhase ] = useState( 'idle' );
	const [ error, setError ] = useState( '' );

	if ( ! offer.canAdd ) {
		return null;
	}

	const installed = 'inactive' === offer.state;
	const add = () => {
		setPhase( 'busy' );
		setError( '' );
		addIt().then(
			() => setPhase( 'done' ),
			( e ) => {
				setError( errorText( e ) );
				setPhase( 'failed' );
			}
		);
	};

	let line = tagline;
	let action = (
		<Button
			variant="secondary"
			size="sm"
			disabled={ 'busy' === phase }
			aria-busy={ 'busy' === phase || undefined }
			onClick={ add }
		>
			{ installed
				? __( 'Turn on', 'saddle' )
				: __( 'Install', 'saddle' ) }
		</Button>
	);
	if ( 'busy' === phase ) {
		line = installed
			? __( 'Turning it on…', 'saddle' )
			: __( 'Installing from WordPress.org…', 'saddle' );
	} else if ( 'done' === phase ) {
		line = __( 'On', 'saddle' );
		action = (
			<Button variant="link" size="sm" href={ offer.url }>
				{ __( 'Open', 'saddle' ) }
			</Button>
		);
	} else if ( 'failed' === phase ) {
		line = error;
		action = (
			<Button variant="link" size="sm" href={ offer.manualUrl }>
				{ __( 'Open Plugins', 'saddle' ) }
			</Button>
		);
	}

	return (
		<Tile
			title={ name }
			action={ 'done' === phase ? action : undefined }
			className="saddle-home-tile--offer"
		>
			<p className="saddle-home-tile__fact">{ line }</p>
			{ 'done' !== phase && (
				<div className="saddle-home-tile__foot">{ action }</div>
			) }
		</Tile>
	);
}
