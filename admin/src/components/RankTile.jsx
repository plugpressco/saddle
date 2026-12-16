/**
 * Saddle Rank as a row in Overview's card (#409; a row since #474). See
 * AddonTile.
 */
import { __ } from '@wordpress/i18n';
import { addRank, addRankError, rankOffer } from '../rank-addon';
import AddonTile from './AddonTile';

export default function RankTile() {
	return (
		<AddonTile
			name={ __( 'Rank', 'saddle' ) }
			tagline={ __( 'SEO and AI search visibility', 'saddle' ) }
			getOffer={ rankOffer }
			add={ addRank }
			errorText={ addRankError }
		/>
	);
}
