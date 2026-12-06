/**
 * What each Saddle page shows, tab by tab (#274).
 *
 * Four pages (#285; Services went to Settings in #369):
 *
 * - Overview: what waits for the owner, the status rows and the add-ons
 *   (#309; one short page since #474)
 * - Agent setup: the two ways to connect (Saddle Cloud, or just this site),
 *   each app's steps behind "Connect this site", the connected apps with
 *   their access, and what agents may do (Safety, the tools; #481)
 * - Context: what every app knows — instructions as named fields, skills,
 *   memory, and what Saddle tells every app automatically
 * - Settings: one page, in sections: Integrations, the add-ons' sections,
 *   Advanced
 * - Logs: every change an app made and every blocked attempt, with Undo
 * - Get Premium: Saddle Cloud's plans, while Saddle Pro is not installed (#373)
 * - Analytics, until Saddle Analytics is on: what it does and one button
 *   that adds it (#373)
 *
 * A module's page shows the screen its own bundle registered for the tab, or
 * for the page inside it (`saddle.admin.screens`, most specific first), or
 * mounts its app into a slot (`saddle.admin.mount`).
 */
import { useMemo, useEffect, useRef, useState } from '@wordpress/element';
import { doAction } from '@wordpress/hooks';
import {
	Button,
	CopyButton,
	Notice,
	Row,
	RowList,
	Skeleton,
	VisuallyHidden,
} from '@plugpress/ui';
import { __, sprintf } from '@wordpress/i18n';
import { api, saddleData } from './api';
import { findScreen } from './frame-logic';
import { findArea, subtabsOf, withArg } from './routes';
import { opensSiteSteps } from './apps-logic';
import Home, { HomeSkeleton } from './components/Home';
import GetPro from './components/GetPro';
import Activity from './components/Activity';
import AnalyticsOffer from './components/AnalyticsOffer';
import Context from './components/Guidance';
import ConnectApps from './components/ConnectApps';
import ConnectWays from './components/ConnectWays';
import Apps from './components/ConnectedClients';
import AgentControls from './components/AgentControls';
import SettingsForm from './components/SettingsForm';
import SettingsPage from './components/SettingsPage';
import SignInCard, { useOauthSettings } from './components/SignInCard';
import SectionHeader from './components/SectionHeader';
import ModuleSetup from './components/ModuleSetup';
import {
	collectCards,
	collectSettingsCards,
	collectScreens,
	collectTabs,
	kit,
	ui,
	SHELL_VERSION,
} from './extensions';

/**
 * Cards another plugin added to this spot.
 *
 * @param {Object} props
 * @param {string} props.where    `home` or `connections`.
 * @param {*}      props.navigate Navigation helper handed to each card.
 */
function Cards( { where, navigate } ) {
	const cards = useMemo( () => collectCards( where ), [ where ] );
	return cards.map( ( c ) => (
		<c.Component
			key={ c.id }
			ui={ ui }
			kit={ kit }
			navigate={ navigate }
			shellVersion={ SHELL_VERSION }
		/>
	) );
}

/**
 * The element a `mount` module draws its own app into. React renders the
 * empty element and never touches what goes inside it.
 *
 * @param {Object} props
 * @param {string} props.module Module key.
 * @param {string} props.tab    Tab key.
 */
function MountSlot( { module, tab } ) {
	const ref = useRef( null );
	useEffect( () => {
		if ( ref.current ) {
			doAction( 'saddle.admin.mount', ref.current, { module, tab } );
		}
	}, [ module, tab ] );
	return <div id="saddle-module-slot" ref={ ref } />;
}

/**
 * A module's content for one tab, or one page inside it.
 *
 * @param {Object}   props
 * @param {Object}   props.area     The module's page.
 * @param {string}   props.tab      The tab (a section).
 * @param {string}   props.sub      The page inside the tab, or ''.
 * @param {string}   props.view     The view inside the page, or ''.
 * @param {Object}   props.args     The module's own query arguments.
 * @param {Function} props.navigate Navigation helper.
 * @param {Object}   props.header   The drill-in header (K4), from App.
 */
function ModuleScreen( { area, tab, sub, view, args, navigate, header } ) {
	const screens = useMemo( collectScreens, [] );

	// The screen sees `header.drillIn` only. Leaving it (another view or
	// tab) clears the title it set.
	const screenHeader = useMemo(
		() => ( header ? { drillIn: header.drillIn } : undefined ),
		[ header ]
	);
	useEffect( () => () => header && header.clear(), [ header ] );

	// Core draws the module's unfinished setup tasks above its first tab's
	// first page.
	const pages = subtabsOf( area, tab );
	const firstTab =
		area.tabs[ 0 ] &&
		area.tabs[ 0 ].key === tab &&
		( ! pages.length || pages[ 0 ].key === sub );

	if ( area.content === 'mount' ) {
		return <MountSlot module={ area.key } tab={ tab } />;
	}

	const entry = findScreen( screens, area.key, tab, sub );
	if ( ! entry && 'settings' === tab ) {
		// Core appends a Settings tab to a module that has settings; when the
		// module drew nothing there, the schema draws it.
		return <SettingsForm scope={ area.key } />;
	}
	if ( ! entry ) {
		return (
			<Notice tone="warning">
				{ sprintf(
					/* translators: %s: module name, such as SaddleWP Analytics. */
					__(
						'%s did not add this screen. Updating it may add it.',
						'saddle'
					),
					area.product || area.title
				) }
			</Notice>
		);
	}

	return (
		<>
			{ firstTab && ! view && (
				<ModuleSetup tasks={ saddleData.setup } navigate={ navigate } />
			) }
			<entry.Component
				ui={ ui }
				kit={ kit }
				module={ area.key }
				tab={ tab }
				sub={ sub || '' }
				view={ view || '' }
				args={ args || {} }
				navigate={ navigate }
				header={ screenHeader }
				api={ api }
				shellVersion={ SHELL_VERSION }
			/>
		</>
	);
}

// Settings' old `&section=signin`, forwarded here (routes.js): Connect
// directly opens with the sign-in switch in view.
const SIGNIN_ASKED =
	'signin' === new URLSearchParams( window.location.search ).get( 'section' );

/**
 * Agent setup (#369; AI apps until then), after Saddle Cloud's page: the
 * Saddle account on top (#432; two equal ways from 2026-11-06), then the
 * closed "Connect directly" row; once open, this site's address, the
 * sign-in switch and the agents with their steps. Then the connected apps
 * with their access, and what agents may do (#481: Safety and the tools,
 * on Settings until then). The connected list's Setup guide and Rotate
 * key, and `&add=<app>` or `&key=`, open that agent's steps at once.
 *
 * @param {Object}   props
 * @param {?Object}  props.setupFocus         An app to show: `{ app, key, rotate, n }`.
 * @param {Function} props.onSetupFocus       Asks for an app's steps.
 * @param {Function} props.refreshClients     Reloads the connected apps.
 * @param {Function} props.removeClient       Drops a revoked app from the list.
 * @param {Array}    props.clients            Connected apps (keys).
 * @param {string}   props.tier               The site's level.
 * @param {*}        props.navigate           Navigation helper.
 * @param {Array}    props.caps               The tools.
 * @param {Function} props.loadCaps           Reloads the tools.
 * @param {Function} props.onRehearsalChanged Tells the frame about practice mode.
 */
function AppsTab( {
	setupFocus,
	onSetupFocus,
	refreshClients,
	removeClient,
	clients,
	tier,
	navigate,
	caps,
	loadCaps,
	onRehearsalChanged,
} ) {
	const signIn = useOauthSettings();
	// "Connect directly" was opened, or closed: a time each, so the newest
	// of a click and an ask for an agent's steps (setupFocus) wins, and each
	// opening brings the agents into view again.
	const [ siteAsked, setSiteAsked ] = useState( SIGNIN_ASKED ? 1 : 0 );
	const [ siteClosed, setSiteClosed ] = useState( 0 );
	const focusAt = opensSiteSteps( setupFocus ) ? setupFocus.n || 1 : 0;
	const siteOpen = Math.max( siteAsked, focusAt ) > siteClosed;
	const toggleSite = () =>
		siteOpen ? setSiteClosed( Date.now() ) : setSiteAsked( Date.now() );
	const site = useRef( null );
	const signInBlock = useRef( null );

	// `&section=signin`: bring the switch into view. The blocks above load
	// their own data and grow, so the jump repeats as the page settles.
	useEffect( () => {
		if ( ! SIGNIN_ASKED ) {
			return undefined;
		}
		const timers = [ 0, 400, 1200 ].map( ( delay ) =>
			setTimeout( () => {
				if ( signInBlock.current ) {
					signInBlock.current.scrollIntoView( { block: 'start' } );
				}
			}, delay )
		);
		return () => timers.forEach( clearTimeout );
	}, [] );

	useEffect( () => {
		const el = site.current;
		// 1 is `&section=signin`'s opening, which scrolls to the switch.
		if ( ! siteAsked || ! el || 1 === siteAsked ) {
			return;
		}
		const reduced =
			window.matchMedia &&
			window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		el.scrollIntoView( {
			behavior: reduced ? 'auto' : 'smooth',
			block: 'start',
		} );
		// Keyboard and screen reader users land on the agent that is chosen.
		const chosen = el.querySelector( '[aria-pressed="true"]' );
		if ( chosen ) {
			chosen.focus( { preventScroll: true } );
		}
	}, [ siteAsked ] );

	return (
		<div className="saddle-setup">
			<ConnectWays
				oauth={ signIn.oauth }
				onOauth={ signIn.set }
				onReload={ signIn.reload }
				onSite={ toggleSite }
				siteOpen={ siteOpen }
			/>
			{ siteOpen && (
				<div
					ref={ site }
					className="saddle-setup__site"
					id="saddle-site-connect"
				>
					<RowList>
						<Row
							title={ __( 'This site’s address', 'saddle' ) }
							description={
								<code className="saddle-setup__address">
									{ saddleData.mcpUrl }
								</code>
							}
							actions={
								<CopyButton
									value={ saddleData.mcpUrl || '' }
									variant="secondary"
									size="sm"
									copiedLabel={ __( 'Copied', 'saddle' ) }
								>
									{ __( 'Copy', 'saddle' ) }
								</CopyButton>
							}
						/>
					</RowList>
					<div
						ref={ signInBlock }
						className="saddle-setup__signin"
						id="saddle-signin"
					>
						<SignInCard
							oauth={ signIn.oauth }
							save={ signIn.save }
						/>
					</div>
					<ConnectApps
						oauth={ signIn.oauth }
						onSignIn={ signIn.save }
						onConnected={ refreshClients }
						focus={ setupFocus }
					/>
				</div>
			) }
			<Apps
				clients={ clients }
				onClientsChanged={ refreshClients }
				onClientRemoved={ removeClient }
				siteTier={ tier }
				onGuide={ ( app ) =>
					onSetupFocus( { app, key: false, n: Date.now() } )
				}
				onRotate={ ( app, uuid ) =>
					onSetupFocus( { app, rotate: uuid, n: Date.now() } )
				}
			/>
			<AgentControls
				caps={ caps }
				loadCaps={ loadCaps }
				onRehearsalChanged={ onRehearsalChanged }
			/>
			<Cards where="connections" navigate={ navigate } />
		</div>
	);
}

/**
 * Settings: Integrations (SettingsPage), then whatever other plugins add (a
 * licence, say), each as a section of its own, then Advanced, and a plain
 * link to run setup again at the end.
 *
 * @param {Object} props
 * @param {Array}  props.extTabs Sections contributed as v1 tabs.
 */
function SettingsScreen( { extTabs } ) {
	// Collected at mount: addon bundles registered before the app mounted.
	const cards = useMemo( collectSettingsCards, [] );
	const home = findArea( saddleData.areas, 'home' );

	return (
		<>
			<SettingsPage>
				{ cards.map( ( card ) => (
					<section key={ card.id } className="saddle-stack">
						{ ( card.title || card.label ) && (
							<SectionHeader title={ card.title || card.label } />
						) }
						<card.Component
							ui={ ui }
							kit={ kit }
							shellVersion={ SHELL_VERSION }
						/>
					</section>
				) ) }
				{ extTabs.map( ( t ) => (
					<section key={ t.id } className="saddle-stack">
						<SectionHeader title={ t.label } />
						<t.Component ui={ ui } shellVersion={ SHELL_VERSION } />
					</section>
				) ) }
			</SettingsPage>
			{ home && (
				<div>
					<Button
						href={ withArg( home.url, 'setup', '1' ) }
						variant="link"
						size="sm"
					>
						{ __( 'Run setup again', 'saddle' ) }
					</Button>
				</div>
			) }
		</>
	);
}

/**
 * A page's shape while the app loads (P12): Overview's blocks, or a heading
 * and a block of rows. No h1 or h2 (see Frame).
 *
 * @param {Object} props
 * @param {Object} props.area The page.
 * @param {string} props.tab  The tab.
 */
export function ScreenSkeleton( { area, tab } ) {
	if ( 'home' === area.key && ( ! tab || 'overview' === tab ) ) {
		return <HomeSkeleton />;
	}
	return (
		<div className="saddle-skeleton">
			<VisuallyHidden>{ __( 'Loading', 'saddle' ) }</VisuallyHidden>
			<Skeleton height={ 15 } width={ 120 } aria-hidden="true" />
			<RowList loading loadingRows={ 3 } aria-hidden="true" />
		</div>
	);
}

/**
 * The content of one tab of one page.
 *
 * @param {Object} props See App.jsx for each prop; they are the app's state.
 */
export default function Screen( props ) {
	const {
		area,
		tab,
		sub,
		view,
		args,
		navigate,
		header,
		tier,
		caps,
		clients,
		refreshClients,
		removeClient,
		setupFocus,
		onSetupFocus,
		openConnect,
		loadCaps,
		onRehearsalChanged,
	} = props;
	const extTabs = useMemo( collectTabs, [] );

	if ( area.module ) {
		return (
			<ModuleScreen
				area={ area }
				tab={ tab }
				sub={ sub }
				view={ view }
				args={ args }
				navigate={ navigate }
				header={ header }
			/>
		);
	}

	switch ( `${ area.key }/${ tab }` ) {
		// Other plugins' cards (`saddle.admin.homeCards`) sit after Status,
		// before Add-ons.
		case 'home/overview':
			return (
				<Home
					clients={ clients }
					onNavigate={ navigate }
					onConnect={ () => openConnect() }
					cards={ <Cards where="home" navigate={ navigate } /> }
				/>
			);

		case 'connections/apps':
			return (
				<AppsTab
					setupFocus={ setupFocus }
					onSetupFocus={ onSetupFocus }
					refreshClients={ refreshClients }
					removeClient={ removeClient }
					clients={ clients }
					tier={ tier }
					navigate={ navigate }
					caps={ caps }
					loadCaps={ loadCaps }
					onRehearsalChanged={ onRehearsalChanged }
				/>
			);

		case 'settings/general':
			return <SettingsScreen extTabs={ extTabs } />;

		case 'context/overview':
			return <Context />;

		case 'plans/overview':
			return <GetPro />;

		// Every change and blocked attempt, Overview's feed until 2026-10-23.
		case 'logs/overview':
			return <Activity caps={ caps } className="saddle-soft-card" />;

		// Saddle Analytics is not on: Saddle's page recommends it (#373).
		case 'analytics/overview':
			return <AnalyticsOffer />;
	}

	return null;
}
