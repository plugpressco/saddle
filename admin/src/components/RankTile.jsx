/**
 * Saddle Rank as a row in Overview's Add-ons (#409; a row since #474). See
 * AddonTile.
 */
import { __ } from '@wordpress/i18n';
import { addRank, addRankError, rankOffer } from '../rank-addon';
import AddonTile from './AddonTile';

export default function RankTile() {
	return (
		<AddonTile
			addon="rank"
			name={ __( 'SaddleWP Rank', 'saddle' ) }
			tagline={ __( 'SEO and AI search visibility', 'saddle' ) }
			getOffer={ rankOffer }
			add={ addRank }
			errorText={ addRankError }
		/>
	);
}
