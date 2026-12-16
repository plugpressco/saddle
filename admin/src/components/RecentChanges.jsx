/**
 * Overview's Recent changes (#511): the last few lines of the log, in the
 * same sentences as Logs, newest first, with the agent's logo and when. A
 * blocked attempt is marked red. See logs opens the whole list.
 *
 * Draws nothing when the log could not be read; says so when it is empty.
 */
import { useEffect, useState } from '@wordpress/element';
import { Button, Skeleton } from '@plugpress/ui';
import { __ } from '@wordpress/i18n';
import { api, saddleData } from '../api';
import { parseEntryDate, rowText, shortWhen } from '../activity-format';
import { AppLogo, appKeyFromLabel } from './icons';

// How many lines Overview shows.
const SHOWN = 5;

/**
 * @param {Object}   props
 * @param {Object[]} props.caps   The capabilities list, for tool names.
 * @param {number}   props.reload Changes when the log may have grown (an
 *                                approve or reject).
 * @param {boolean}  props.quiet  Whether agents changed nothing in the last
 *                                seven days, said above the list.
 * @param {Function} props.onLogs Opens Logs.
 */
export default function RecentChanges( { caps, reload, quiet, onLogs } ) {
	// null while loading, false when the log could not be read.
	const [ entries, setEntries ] = useState( null );

	useEffect( () => {
		let alive = true;
		api( `audit-log?per_page=${ SHOWN }` ).then(
			( res ) => alive && setEntries( res.entries || [] ),
			() => alive && setEntries( false )
		);
		return () => {
			alive = false;
		};
	}, [ reload ] );

	if ( false === entries ) {
		return null;
	}

	const me = saddleData.user || '';

	return (
		<section className="saddle-home__recent">
			<div className="saddle-home-tile__head">
				<h2 className="saddle-home__recent-title">
					{ __( 'Recent changes', 'saddle' ) }
				</h2>
				<Button variant="link" size="sm" onClick={ onLogs }>
					{ __( 'See logs', 'saddle' ) }
				</Button>
			</div>
			{ quiet && entries && entries.length > 0 && (
				<p className="saddle-home__quiet">
					{ __( 'No agent changes in the last 7 days.', 'saddle' ) }
				</p>
			) }
			{ null === entries && <Skeleton height={ 13 } width={ 240 } /> }
			{ entries && 0 === entries.length && (
				<p className="saddle-home__quiet">
					{ __( 'No changes yet.', 'saddle' ) }
				</p>
			) }
			{ entries && entries.length > 0 && (
				<ul className="saddle-recent">
					{ entries.map( ( e ) => {
						const text = rowText( e, caps, me );
						const blocked = 'denied' === e.type;
						return (
							<li
								key={ e.id }
								className={ blocked ? 'is-blocked' : '' }
							>
								{ e.app ? (
									<AppLogo app={ appKeyFromLabel( e.app ) } />
								) : (
									<span
										className="saddle-recent__you"
										aria-hidden="true"
									/>
								) }
								<span
									className="saddle-recent__text"
									title={ text }
								>
									{ text }
								</span>
								<span className="saddle-recent__when">
									{ shortWhen( parseEntryDate( e.date ) ) }
								</span>
							</li>
						);
					} ) }
				</ul>
			) }
		</section>
	);
}
