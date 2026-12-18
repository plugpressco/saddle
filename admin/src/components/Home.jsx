/**
 * Overview (#309, the Dashboard until then; one short page since #474; tiles
 * since #511, Fahim's pick C on 2026-12-16): what needs the owner, what the
 * agents did, and how the add-ons are doing.
 *
 * Top to bottom: one line with Check when the connection self-check fails;
 * Needs your OK while something waits; then a row of tiles: Agents (the
 * changes this week, a bar per day, who worked here, the Saddle account),
 * one per add-on that names itself through `saddle_addons` or still
 * registers as a module, and Saddle's offer to add Saddle Analytics or
 * Saddle Rank while it is not on. Then Recent changes, the last lines of the
 * log. Then the rows other plugins add (`saddle.admin.homeCards`) as quiet
 * lines; a card marked `tile` joins the row of tiles instead (#521). Last, an empty slot the usage-data card (PlugPress
 * Insight, see saddle.php) is moved into.
 *
 * A part whose own data failed to load is left out and the rest of the page
 * stays. The AI switch is in the header on every page, so Overview does not
 * repeat it.
 */
import { useState, useEffect } from '@wordpress/element';
import { Button, Row, RowList, Skeleton, StatusDot } from '@plugpress/ui';
import { __ } from '@wordpress/i18n';
import { api, saddleData } from '../api';
import { analyticsOffer } from '../analytics-addon';
import { rankOffer } from '../rank-addon';
import { connectedToCloud } from '../get-pro-logic';
import { parseModules } from '../onboarding-logic';
import AnalyticsTile from './AnalyticsTile';
import RankTile from './RankTile';
import NeedsYourOk from './NeedsYourOk';
import RecentChanges from './RecentChanges';
import { AddonCard, AgentsTile } from './OverviewTiles';
import {
	addonRows,
	agentsByLastWork,
	checkFailed,
	selfCheckDue,
	weekStart,
} from '../home-logic';

// Session cache for the connection self-check so re-opening Overview doesn't
// re-run the loopback probe. Reset on full reload, which is the right
// granularity.
let healthCache = null;

/**
 * The last seven days from the log: the changes agents made, with when each
 * happened (for the bars), and the attempts Saddle blocked.
 *
 * @return {Promise<Object>} `{ changes, blocked, times }`; a count is null
 *                           when it failed.
 */
function weekLog() {
	const since = weekStart();
	const total = ( res ) =>
		Number.isInteger( res.total ) ? res.total : null;
	return Promise.all( [
		api(
			`audit-log?per_page=1&type=executed&since=${ since }&by=app&times=1`
		).then(
			( res ) => ( {
				changes: total( res ),
				times: Array.isArray( res.times ) ? res.times : [],
			} ),
			() => ( { changes: null, times: [] } )
		),
		api( `audit-log?per_page=1&type=denied&since=${ since }` ).then(
			total,
			() => null
		),
	] ).then( ( [ executed, blocked ] ) => ( { ...executed, blocked } ) );
}

/**
 * Overview's shape while it loads (P12): three tiles and a block. No h1 or
 * h2 in it: the app draws this before WordPress has moved its notices (see
 * Frame). No Insight slot either, so the card waits for the page.
 */
export function HomeSkeleton() {
	return (
		<div className="saddle-home" aria-hidden="true">
			<div className="saddle-home__tiles">
				{ [ 0, 1, 2 ].map( ( i ) => (
					<div key={ i } className="saddle-home-tile">
						<Skeleton height={ 12 } width={ 80 } />
						<Skeleton height={ 34 } width={ 140 } />
					</div>
				) ) }
			</div>
			<div className="saddle-home__recent">
				<RowList loading loadingRows={ 3 } />
			</div>
		</div>
	);
}

/**
 * @param {Object}   props
 * @param {Array}    props.clients    The keys the app loaded, the fallback
 *                                    when GET /connections fails.
 * @param {Function} props.onNavigate Navigation helper.
 * @param {Function} props.onConnect  Opens Agent setup's steps.
 * @param {*}        props.cards      The cards other plugins add, for the
 *                                    page's foot.
 * @param {*}        props.tiles      Their tiles, for the row of tiles.
 * @param {Object[]} props.caps       The capabilities list, for tool names
 *                                    in Recent changes.
 */
export default function Home( {
	clients,
	onNavigate,
	onConnect,
	cards,
	tiles = null,
	caps = [],
} ) {
	// Keys and address (OAuth) connections, from the connection registry.
	// `false` means the route failed: fall back to the keys the app already
	// loaded rather than claim there are none.
	const [ connections, setConnections ] = useState( null );
	// Every page and module, fetched once for the modules an older add-on
	// still registers.
	const [ areas, setAreas ] = useState( null );
	const [ health, setHealth ] = useState( healthCache );
	// Bumped after an approve or reject, so the week and Recent changes
	// show it.
	const [ feedKey, setFeedKey ] = useState( 0 );
	// The last 7 days: changes agents made (and when) and attempts Saddle
	// blocked; null while they load.
	const [ week, setWeek ] = useState( null );
	// Whether the page offers Saddle Analytics, as it first knew it: its
	// tile stays after the add, to say it is on.
	const [ offerAnalyticsAtStart ] = useState( () => analyticsOffer().canAdd );
	// The same for Saddle Rank (#409).
	const [ offerRankAtStart ] = useState( () => rankOffer().canAdd );

	const apps =
		false === connections
			? clients.map( ( c ) => ( {
					id: c.uuid,
					name: c.label || c.name,
			  } ) )
			: connections;
	const connected = Array.isArray( apps ) && apps.length > 0;

	useEffect( () => {
		if ( ! connected ) {
			return;
		}
		let alive = true;
		weekLog().then( ( got ) => alive && setWeek( got ) );
		return () => {
			alive = false;
		};
	}, [ feedKey, connected ] );

	useEffect( () => {
		api( 'connections' )
			.then( ( res ) => setConnections( res.connections || [] ) )
			.catch( () => setConnections( false ) );
	}, [] );

	useEffect( () => {
		let alive = true;
		api( 'modules' )
			.then( ( res ) => alive && setAreas( parseModules( res ) ) )
			.catch( () => alive && setAreas( [] ) );
		return () => {
			alive = false;
		};
	}, [] );

	// The loopback header probe runs last (selfCheckDue).
	const probeDue = selfCheckDue( connected, week );
	useEffect( () => {
		if ( healthCache || ! probeDue ) {
			return; // Already probed this session, or not yet.
		}
		api( 'self-check' )
			.then( ( res ) => {
				healthCache = { status: res.status || 'unknown' };
				setHealth( healthCache );
			} )
			.catch( () => {
				healthCache = { status: 'unknown' };
				setHealth( healthCache );
			} );
	}, [ probeDue ] );

	// Until the connections are in, which page this is is unknown: draw its
	// shape.
	if ( ! Array.isArray( apps ) ) {
		return <HomeSkeleton />;
	}

	const agents = agentsByLastWork( apps );
	const account =
		Array.isArray( connections ) && connectedToCloud( connections );
	const addons = addonRows( saddleData.addons, areas || [] );
	const listed = addons.map( ( a ) => a.key );
	const offerAnalytics =
		offerAnalyticsAtStart && ! listed.includes( 'analytics' );
	const offerRank = offerRankAtStart && ! listed.includes( 'rank' );

	return (
		<div className="saddle-home">
			{ connected && checkFailed( health ) && (
				<RowList className="saddle-home__problem">
					<Row
						icon={ <StatusDot tone="warning" /> }
						title={ __(
							'Agents may not be able to sign in to this site.',
							'saddle'
						) }
						actions={
							<Button
								variant="secondary"
								size="sm"
								onClick={ () =>
									onNavigate( {
										area: 'settings',
										tab: 'general',
										args: { section: 'check' },
									} )
								}
							>
								{ __( 'Check', 'saddle' ) }
							</Button>
						}
					/>
				</RowList>
			) }

			{ /* Big changes an agent asked for, waiting for the owner (#287).
			     Draws nothing when there are none. */ }
			{ connected && (
				<NeedsYourOk onChange={ () => setFeedKey( ( k ) => k + 1 ) } />
			) }

			<div className="saddle-home__tiles">
				<AgentsTile
					connected={ connected }
					agents={ agents }
					week={ week }
					account={ account }
					onManage={ () => onNavigate( 'connect' ) }
					onConnect={ onConnect }
				/>
				{ addons.map( ( addon ) => (
					<AddonCard key={ addon.key } addon={ addon } />
				) ) }
				{ tiles }
				{ offerAnalytics && <AnalyticsTile /> }
				{ offerRank && <RankTile /> }
			</div>

			{ connected && (
				<RecentChanges
					caps={ caps }
					reload={ feedKey }
					quiet={ !! week && 0 === week.changes }
					onLogs={ () =>
						onNavigate( { area: 'logs', tab: 'overview' } )
					}
				/>
			) }

			{ /* Other plugins' rows, as quiet lines. */ }
			<div className="saddle-home__more">{ cards }</div>

			{ /* The usage-data card's place (saddle.php, `slot`): its script
			     moves the card in here once this is drawn. Last on the page,
			     and empty, hidden, when there is no card. */ }
			<div className="saddle-home__insight" />
		</div>
	);
}
