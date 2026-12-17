/**
 * Analytics by Saddle as a tile on Overview (#367; a row from #474, a tile
 * again since #511). See AddonTile.
 */
import { __ } from '@wordpress/i18n';
import { addAnalytics, addError, analyticsOffer } from '../analytics-addon';
import AddonTile from './AddonTile';

export default function AnalyticsTile() {
	return (
		<AddonTile
			name={ __( 'Analytics', 'saddle' ) }
			tagline={ __( 'Visitor stats, no cookies', 'saddle' ) }
			getOffer={ analyticsOffer }
			add={ addAnalytics }
			errorText={ addError }
		/>
	);
}
