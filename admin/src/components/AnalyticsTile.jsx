/**
 * Saddle Analytics as a row in Overview's Add-ons (#367; a tile from #369, a
 * row since #474). See AddonTile.
 */
import { __ } from '@wordpress/i18n';
import { addAnalytics, addError, analyticsOffer } from '../analytics-addon';
import AddonTile from './AddonTile';

export default function AnalyticsTile() {
	return (
		<AddonTile
			addon="analytics"
			name={ __( 'SaddleWP Analytics', 'saddle' ) }
			tagline={ __( 'Visitor stats, no cookies', 'saddle' ) }
			getOffer={ analyticsOffer }
			add={ addAnalytics }
			errorText={ addError }
		/>
	);
}
