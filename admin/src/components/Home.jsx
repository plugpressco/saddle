/**
 * Overview (#309, the Dashboard until then; one short page since #474): what
 * needs the owner, and whether it all works.
 *
 * Top to bottom: one line with Check when the connection self-check fails;
 * Needs your OK while something waits; Status (the agents, the Saddle account
 * once this site is connected to it, the last seven days); the cards other
 * plugins add (`saddle.admin.homeCards`); the add-ons as rows; and, last, an
 * empty slot the usage-data card (PlugPress Insight, see saddle.php) is moved
 * into.
 *
 * With nothing connected: one line and Connect an agent, then the blocks that
 * need no agent. A row whose own data failed to load is left out and the rest
 * of the page stays. The week's chart, the agent cards and "Works with" went
 * in #474: Logs and Agent setup hold the agents and their changes, and
 * `worksWith()` stays for Settings. The AI switch is in the header on every
 * page, so Overview does not repeat it.
 */
import { useState, useEffect } from '@wordpress/element';
import { Button, Row, RowList, Skeleton, StatusDot } from '@plugpress/ui';
import { __, _nx, sprintf } from '@wordpress/i18n';
import { api, saddleData } from '../api';
import { analyticsOffer } from '../analytics-addon';
import { rankOffer } from '../rank-addon';
import { parseModules } from '../onboarding-logic';
import { findArea } from '../routes';
import AnalyticsTile from './AnalyticsTile';
import RankTile from './RankTile';
import NeedsYourOk from './NeedsYourOk';
import SectionHeader from './SectionHeader';
import { AddonIcon, AppLogo, appKeyFromLabel, hasAddonIcon } from './icons';
import { NavIcon } from '../icons/iconoir';
import {
	checkFailed,
	directAgents,
	selfCheckDue,
	statusRows,
	weekLine,
	weekStart,
} from '../home-logic';

// Session cache for the connection self-check so re-opening Overview doesn't
// re-run the loopback probe. Reset on full reload, which is the right
// granularity.
let healthCache = null;

// A module's state, when it asks for the owner, as words beside a dot.
const STATE_WORD = {
	'needs-setup': __( 'Set up', 'saddle' ),
	attention: __( 'Check', 'saddle' ),
	off: __( 'Off', 'saddle' ),
};

/**
 * How many log entries of one type the last seven days hold.
 *
 * @param {string}  type  'executed' or 'denied'.
 * @param {boolean} byApp Count only what agents did, leaving out the owner's
 *                        own steps (approvals, rejections, new roles).
 * @return {Promise<?number>} The count, or null when it failed.
 */
function weekLog( type, byApp = false ) {
	return api(
		`audit-log?per_page=1&type=${ type }&since=${ weekStart() }${
			byApp ? '&by=app' : ''
		}`
	).then(
		( res ) => ( Number.isInteger( res.total ) ? res.total : null ),
		() => null
	);
}

/**
 * A block of rows with its title: white, 8px corners, a 1px edge.
 *
 * @param {Object} props
 * @param {string} props.title     The block's name.
 * @param {string} props.className Optional extra class.
 * @param {*}      props.children  Its RowList.
 */
function Block( { title, className, children } ) {
	return (
		<section
			className={ `saddle-home__block${
				className ? ` ${ className }` : ''
			}` }
		>
			<SectionHeader title={ title } />
			{ children }
		</section>
	);
}

/**
 * One Status row: its name, then the fact, then one link.
 *
 * @param {Object} props
 * @param {string} props.label    The row's name.
 * @param {*}      props.actions  Optional link on the right.
 * @param {*}      props.children The fact.
 */
function StatusRow( { label, actions, children } ) {
	return (
		<Row actions={ actions }>
			<span className="saddle-home__label">{ label }</span>
			<span className="saddle-home__fact">{ children }</span>
		</Row>
	);
}

/**
 * Overview's shape while it loads (P12): Status and Add-ons as placeholder
 * rows. No h1 or h2 in it: the app draws this before WordPress has moved its
 * notices (see Frame). No Insight slot either, so the card waits for the page.
 */
export function HomeSkeleton() {
	return (
		<div className="saddle-home" aria-hidden="true">
			{ [ 3, 2 ].map( ( rows ) => (
				<div className="saddle-home__block" key={ rows }>
					<Skeleton height={ 15 } width={ 72 } />
					<RowList loading loadingRows={ rows } />
				</div>
			) ) }
		</div>
	);
}

/**
 * @param {Object}   props
 * @param {Array}    props.clients    The keys the app loaded, the fallback
 *                                    when GET /connections fails.
 * @param {Function} props.onNavigate Navigation helper.
 * @param {Function} props.onConnect  Opens Agent setup's steps.
 * @param {*}        props.cards      The cards other plugins add.
 */
export default function Home( { clients, onNavigate, onConnect, cards } ) {
	// Keys and address (OAuth) connections, from the connection registry.
	// `false` means the route failed: fall back to the keys the app already
	// loaded rather than claim there are none.
	const [ connections, setConnections ] = useState( null );
	// Every page and module, fetched once for Add-ons.
	const [ areas, setAreas ] = useState( null );
	const [ health, setHealth ] = useState( healthCache );
	// Bumped after an approve or reject, so Last 7 days shows it.
	const [ feedKey, setFeedKey ] = useState( 0 );
	// Last 7 days: changes agents made and attempts SaddleWP blocked; null
	// while they load.
	const [ week, setWeek ] = useState( null );
	// Whether Add-ons offers SaddleWP Analytics, as the page first knew it: its
	// row stays after the add, to say it is on.
	const [ offerAnalytics ] = useState( () => analyticsOffer().canAdd );
	// The same for SaddleWP Rank (#409).
	const [ offerRank ] = useState( () => rankOffer().canAdd );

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
		Promise.all( [
			weekLog( 'executed', true ),
			weekLog( 'denied' ),
		] ).then(
			( [ changes, blocked ] ) => alive && setWeek( { changes, blocked } )
		);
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

	const agents = directAgents( apps );
	const rows = connected
		? statusRows( { agents: apps, connections, week } )
		: [];
	// Each agent's logo once, in the order they connected.
	const logos = [
		...new Set(
			agents.map(
				( c ) => c.app || appKeyFromLabel( c.name || c.client )
			)
		),
	];
	const modules = ( areas || [] ).filter( ( a ) => 'module' === a.kind );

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

			{ ! connected && (
				<RowList className="saddle-home__empty">
					<Row
						title={ __( 'No agent is connected yet.', 'saddle' ) }
						actions={
							<Button variant="primary" onClick={ onConnect }>
								{ __( 'Connect an agent', 'saddle' ) }
							</Button>
						}
					/>
				</RowList>
			) }

			{ rows.length > 0 && (
				<Block
					title={ __( 'Status', 'saddle' ) }
					className="saddle-home__status"
				>
					<RowList>
						{ rows.includes( 'agents' ) && (
							<StatusRow
								label={ __( 'Agents', 'saddle' ) }
								actions={
									<Button
										variant="link"
										size="sm"
										onClick={ () =>
											onNavigate( 'connect' )
										}
									>
										{ __( 'Manage', 'saddle' ) }
									</Button>
								}
							>
								<span className="saddle-home__logos">
									{ logos.map( ( app ) => (
										<AppLogo key={ app } app={ app } />
									) ) }
								</span>
								{ sprintf(
									/* translators: %s: how many agents can reach this site. */
									_nx(
										'%s connected',
										'%s connected',
										agents.length,
										'a number of agents',
										'saddle'
									),
									agents.length.toLocaleString()
								) }
							</StatusRow>
						) }
						{ rows.includes( 'account' ) && (
							<StatusRow
								label={ __( 'Your Saddle account', 'saddle' ) }
							>
								<StatusDot tone="success" />
								{ __( 'Connected', 'saddle' ) }
							</StatusRow>
						) }
						{ rows.includes( 'week' ) && (
							<StatusRow
								label={ __( 'Last 7 days', 'saddle' ) }
								actions={
									<Button
										variant="link"
										size="sm"
										onClick={ () =>
											onNavigate( {
												area: 'logs',
												tab: 'overview',
											} )
										}
									>
										{ __( 'See logs', 'saddle' ) }
									</Button>
								}
							>
								{ null === week ? (
									<Skeleton height={ 13 } width={ 140 } />
								) : (
									weekLine( week )
								) }
							</StatusRow>
						) }
					</RowList>
				</Block>
			) }

			{ cards }

			{ ( modules.length > 0 || offerAnalytics || offerRank ) && (
				<Block title={ __( 'Add-ons', 'saddle' ) }>
					<RowList>
						{ modules.map( ( m ) => {
							const area = findArea( saddleData.areas, m.key );
							const name = m.product || m.title;
							const state = STATE_WORD[ m.state ];
							return (
								<Row
									key={ m.key }
									icon={
										hasAddonIcon( m.key ) ? (
											<AddonIcon
												addon={ m.key }
												width="24"
												height="24"
												className="saddle-home__addon-icon"
											/>
										) : (
											<NavIcon
												name={
													( area && area.icon ) ||
													'view-grid'
												}
												size={ 20 }
											/>
										)
									}
									title={ name }
									description={ m.line }
									actions={
										<>
											{ state && (
												<span className="saddle-home__state">
													<StatusDot
														tone={
															'off' === m.state
																? 'neutral'
																: 'warning'
														}
													/>
													{ state }
												</span>
											) }
											<Button
												variant="link"
												size="sm"
												href={ m.admin_url }
												aria-label={ sprintf(
													/* translators: %s: an add-on's name, such as "SaddleWP Analytics". */
													__( 'Open %s', 'saddle' ),
													name
												) }
											>
												{ __( 'Open', 'saddle' ) }
											</Button>
										</>
									}
								/>
							);
						} ) }
						{ offerAnalytics && <AnalyticsTile /> }
						{ offerRank && <RankTile /> }
					</RowList>
				</Block>
			) }

			{ /* The usage-data card's place (saddle.php, `slot`): its script
			     moves the card in here once this is drawn. Last on the page,
			     and empty, hidden, when there is no card. */ }
			<div className="saddle-home__insight" />
		</div>
	);
}
