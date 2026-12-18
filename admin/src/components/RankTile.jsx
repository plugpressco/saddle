/**
 * Rank by Saddle as a tile on Overview (#409; a row from #474, a tile again
 * since #511). See AddonTile.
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
