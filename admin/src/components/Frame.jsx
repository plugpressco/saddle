/**
 * The frame Core draws on every Saddle page (#274, #280,
 * planning/MODULE-LAYOUT.md; the logo bar since 2026-12-16).
 *
 * A white logo bar across the full width, its row lined up with the content
 * column: the mark and `Saddle › Page` (Overview reads the mark and
 * `Saddle`), a one-page module's settings gear when it asks for one (#503),
 * the notices bell, and the AI switch (#309): "AI on" or "Paused", which
 * opens a small panel to pause or resume every app. While paused, a strip
 * under the bar says so on every Saddle page.
 *
 * Four levels, one control each. WordPress's Saddle submenu picks the page.
 * A module's page has two columns: a left sidebar of its sections
 * (SectionNav, `&tab=`), and the content with an icon tab row of the
 * section's pages on top (`&sub=`, drawn when a section has two or more).
 * A drill-in (`&view=`) opens one item: the breadcrumb reads
 * `Saddle / Module / Section / title` and the icon tab row steps aside.
 * Core's pages keep one column and their header tab row, if they have one.
 * Then a quiet footer. A module's content sits in the same frame, so every
 * Saddle page reads as one product. The logic is frame-logic.js.
 *
 * While the app is still loading the frame draws its shape only (P12): the
 * breadcrumb as plain text, a placeholder for the AI switch, and the page's
 * skeleton. Never a heading then: WordPress's common.js moves every `.notice`
 * to just after the first `.wrap h1` or `h2` once the page has loaded, and a
 * heading would pull the quarantined notices back into view.
 */
import { useState, useEffect, useCallback, useRef } from '@wordpress/element';
import {
	AppContent,
	Button,
	Popover,
	Skeleton,
	SkipLink,
	TabsList,
	TabsRoot,
	TabsTrigger,
	Tooltip,
	VisuallyHidden,
} from '@plugpress/ui';
import { __, sprintf, _n } from '@wordpress/i18n';
import { saddleData } from '../api';
import { frameHeader, isPlainClick, tabsHaveIcons } from '../frame-logic';
import { NavIcon } from '../icons/iconoir';
import { icons } from '../icons/kit';
import { BrandMark, LogoMark } from './icons';
import NoticeItem from './NoticeItem';
import SectionNav, { revealActive } from './SectionNav';

// One content width for every page, Overview's included (#369; 1040 since
// 2026-12-16, the logo bar's row lines up with it): sparse pages don't feel
// empty and the column never resizes between tabs. An older module's column
// is narrower and starts on the left, beside its sidebar.
const PAGE_WIDTH = 1040;
const ONE_PAGE_WIDTH = 1040;
const MODULE_WIDTH = 920;

/**
 * The chevron between the name and the page in the logo bar.
 */
function Chevron() {
	return (
		<svg
			width="14"
			height="14"
			viewBox="0 0 24 24"
			fill="none"
			stroke="currentColor"
			strokeWidth="2"
			strokeLinecap="round"
			strokeLinejoin="round"
			aria-hidden="true"
			focusable="false"
		>
			<path d="M9 6l6 6-6 6" />
		</svg>
	);
}

// A page shows at most one tab row (Core's header row or a module
// section's pages), and its tabs swap the one content column. So every tab
// controls that column, the tab panel, and the panel is named by the active
// tab. Kit tabs on their own point each tab at a panel of its own that
// Saddle never draws (QA 1.5.0 S5).
const PANEL_ID = 'saddle-tabpanel';
const tabId = ( key ) => `saddle-tab-${ key }`;

/**
 * A row of tabs in the minimal style, each with its icon when every tab has
 * one: Core's header row and a module section's pages.
 *
 * @param {Object}   props
 * @param {Array}    props.items    `[ { key, label, icon } ]`.
 * @param {string}   props.value    The active key.
 * @param {Function} props.onChange Called with a key.
 * @param {string}   props.label    The row's accessible name.
 */
function TabRow( { items, value, onChange, label } ) {
	const withIcons = tabsHaveIcons( items );
	return (
		<TabsRoot
			value={ value }
			onChange={ onChange }
			style={ { display: 'contents' } }
		>
			<TabsList aria-label={ label }>
				{ items.map( ( t ) => (
					<TabsTrigger
						key={ t.key }
						value={ t.key }
						id={ tabId( t.key ) }
						aria-controls={ PANEL_ID }
					>
						{ withIcons && <NavIcon name={ t.icon } /> }
						{ t.label }
					</TabsTrigger>
				) ) }
			</TabsList>
		</TabsRoot>
	);
}

/**
 * The breadcrumb in the header's h1. Every part but the last is a link: the
 * mark and "Saddle" go to Home; a module's name to its first section; a
 * section to itself with no item open. Those last two stay in the app on a
 * plain click, so the screen unmounts and can save what the owner typed.
 *
 * While the app loads it is a plain block, not a heading: WordPress's
 * common.js moves every notice after the first `.wrap h1` or `h2` once the
 * page is ready, and would pull the quarantined notices into view.
 *
 * @param {Object}   props
 * @param {Array}    props.crumbs  From frameHeader().
 * @param {Function} props.onCrumb Called with a crumb's key on a plain click;
 *                                 returns true when it navigated in the app.
 * @param {boolean}  props.plain   Draw a div instead of the h1.
 */
function Breadcrumb( { crumbs, onCrumb, plain = false } ) {
	const Title = plain ? 'div' : 'h1';
	const [ first, ...rest ] = crumbs;
	const homeInner = (
		<>
			<LogoMark />
			<span className="saddle-header__home-name">{ first.label }</span>
		</>
	);

	return (
		<Title className="saddle-header__title">
			{ first.url ? (
				<a className="saddle-header__home" href={ first.url }>
					{ homeInner }
				</a>
			) : (
				<span
					className="saddle-header__home"
					aria-current={ rest.length ? undefined : 'page' }
				>
					{ homeInner }
				</span>
			) }
			{ rest.map( ( crumb, i ) => (
				<span
					key={ `${ crumb.key }-${ i }` }
					className="saddle-header__crumb"
				>
					<span className="saddle-header__sep" aria-hidden="true">
						<Chevron />
					</span>
					{ crumb.url ? (
						<a
							className="saddle-header__link"
							href={ crumb.url }
							onClick={ ( event ) => {
								if (
									onCrumb &&
									isPlainClick( event ) &&
									onCrumb( crumb.key )
								) {
									event.preventDefault();
								}
							} }
						>
							{ crumb.label }
						</a>
					) : (
						<span aria-current="page">{ crumb.label }</span>
					) }
				</span>
			) ) }
		</Title>
	);
}

/**
 * The AI switch, on every Saddle page: "AI on" or "Paused". It opens a small
 * panel that says what the state means and pauses or resumes every app. The
 * one control that matters on every page lives in the header, not on a card.
 *
 * @param {Object}   props
 * @param {boolean}  props.paused
 * @param {boolean}  props.pausing  A save is in flight.
 * @param {Function} props.onToggle Pause or resume.
 */
function AiSwitch( { paused, pausing, onToggle } ) {
	const [ open, setOpen ] = useState( false );
	return (
		<Popover
			className="saddle-ai__panel"
			open={ open }
			onOpenChange={ setOpen }
			align="end"
			trigger={
				<button
					type="button"
					className={ `saddle-ai${ paused ? ' is-paused' : '' }` }
				>
					<span className="saddle-ai__dot" aria-hidden="true" />
					<span>
						{ paused
							? __( 'Paused', 'saddle' )
							: __( 'AI on', 'saddle' ) }
					</span>
					<icons.ChevronDown size={ 12 } />
				</button>
			}
		>
			<p className="saddle-ai__head">
				{ paused
					? __( 'AI is paused', 'saddle' )
					: __( 'AI is on', 'saddle' ) }
			</p>
			<p className="saddle-ai__text">
				{ paused
					? __(
							'No agent can read or change this site until you resume.',
							'saddle'
					  )
					: __(
							'Your agents can work on this site, each within the access you gave it.',
							'saddle'
					  ) }
			</p>
			<Button
				variant="secondary"
				size="sm"
				loading={ pausing }
				disabled={ pausing }
				onClick={ () => {
					onToggle();
					setOpen( false );
				} }
			>
				{ paused
					? __( 'Resume', 'saddle' )
					: __( 'Pause all agents', 'saddle' ) }
			</Button>
		</Popover>
	);
}

/**
 * A one-page module's settings gear (#503, feature `settings-gear`): a link
 * to the module's Settings tab, round like the header's other controls. Its
 * name, "Analytics settings" and so on, is read by screen readers and shown
 * as a tooltip. A plain click opens the tab in the app; any other click
 * follows the link.
 *
 * @param {Object}   props
 * @param {string}   props.title The module's name.
 * @param {Object}   props.gear  `{ tab, url }` from frameHeader().
 * @param {Function} props.onTab Opens a tab in the app.
 */
function SettingsGear( { title, gear, onTab } ) {
	const label = sprintf(
		/* translators: %s: a module's name, such as Analytics. */
		__( '%s settings', 'saddle' ),
		title
	);
	return (
		<Tooltip content={ label }>
			<a
				className="saddle-header__gear"
				href={ gear.url }
				onClick={ ( event ) => {
					if ( onTab && isPlainClick( event ) ) {
						event.preventDefault();
						onTab( gear.tab );
					}
				} }
			>
				<NavIcon name="settings" size={ 20 } />
				<VisuallyHidden>{ label }</VisuallyHidden>
			</a>
		</Tooltip>
	);
}

/**
 * Other plugins' admin notices, captured server-side into a hidden container
 * (see Saddle_Settings::setup_notice_quarantine), surfaced behind a quiet
 * disclosure instead of piling above the page. Nodes are MOVED into the panel
 * — not re-rendered — so their own dismiss buttons and handlers keep working.
 *
 * Saddle's own notices that did not win the frame's one slot (#276) sit above
 * them as their own section, and the count includes them.
 *
 * @param {Object}    props
 * @param {Object[]=} props.extra     Saddle notices for the bell.
 * @param {Function=} props.onDismiss Called with a dismissible notice.
 */
function ForeignNotices( { extra = [], onDismiss } ) {
	const [ count, setCount ] = useState( 0 );
	const [ open, setOpen ] = useState( false );

	// A holder this component owns and keeps for its whole life. The popover
	// unmounts its content on close, so notices parented straight to the panel
	// would be destroyed on the first close — and these are the plugins' OWN
	// nodes, moved rather than copied, so losing them loses their dismiss
	// handlers with them. Parking them here keeps them alive while detached.
	const holderRef = useRef( null );
	if ( ! holderRef.current ) {
		holderRef.current = document.createElement( 'div' );
		holderRef.current.className = 'saddle-foreign__list';
	}

	useEffect( () => {
		const source = document.getElementById( 'saddle-foreign-notices' );
		if ( ! source ) {
			return;
		}
		setCount( source.children.length );
		while ( source.firstChild ) {
			holderRef.current.appendChild( source.firstChild );
		}
	}, [] );

	// A callback ref, not a ref object read from an effect: the popover mounts
	// its panel lazily when opened, so an effect keyed on `open` can run on a
	// tick where the panel does not exist yet.
	const mountList = useCallback( ( node ) => {
		if ( node && holderRef.current.parentNode !== node ) {
			node.appendChild( holderRef.current );
		}
	}, [] );

	const total = count + extra.length;
	if ( ! total ) {
		return null;
	}

	const foreignLabel = sprintf(
		/* translators: %d: number of notices. */
		_n(
			'%d notice from other plugins',
			'%d notices from other plugins',
			count,
			'saddle'
		),
		count
	);
	const label = extra.length
		? sprintf(
				/* translators: %d: number of notices. */
				_n( '%d notice', '%d notices', total, 'saddle' ),
				total
		  )
		: foreignLabel;

	return (
		<Popover
			className="saddle-foreign"
			open={ open }
			onOpenChange={ setOpen }
			align="end"
			trigger={
				<button
					type="button"
					className="saddle-foreign__button"
					aria-label={ label }
				>
					<NavIcon name="bell" size={ 20 } />
					<span>{ total }</span>
				</button>
			}
		>
			{ extra.length > 0 && (
				<div className="saddle-foreign__saddle">
					<div className="saddle-foreign__head">
						{ __( 'From Saddle', 'saddle' ) }
					</div>
					{ extra.map( ( notice ) => (
						<NoticeItem
							key={ notice.id }
							notice={ notice }
							onDismiss={
								notice.dismiss && onDismiss
									? onDismiss
									: undefined
							}
						/>
					) ) }
				</div>
			) }
			{ count > 0 && (
				<>
					<div className="saddle-foreign__head">{ foreignLabel }</div>
					<div ref={ mountList } />
				</>
			) }
		</Popover>
	);
}

/**
 * The footer strip on every page: which build this is, and where to read more.
 *
 * @param {Object} props
 * @param {Object} props.area The page; a module page also names its product.
 */
function Footer( { area } ) {
	const parts = [
		sprintf(
			/* translators: %s: plugin version. */
			__( 'Saddle %s', 'saddle' ),
			saddleData.version || ''
		).trim(),
	];
	if ( area.module && area.product ) {
		parts.push(
			[ area.product, area.version ].filter( Boolean ).join( ' ' )
		);
	}

	return (
		<footer className="saddle-footer">
			<span className="saddle-footer__brand">
				<BrandMark />
				{ parts.join( ' · ' ) }
			</span>
			{ saddleData.docsUrl && (
				<a href={ saddleData.docsUrl } target="_blank" rel="noreferrer">
					{ __( 'Docs', 'saddle' ) }
				</a>
			) }
			{ saddleData.rateUrl && (
				<a href={ saddleData.rateUrl } target="_blank" rel="noreferrer">
					{ __( 'Rate Saddle', 'saddle' ) }
				</a>
			) }
		</footer>
	);
}

/**
 * @param {Object}   props
 * @param {Object}   props.area            The page, from saddleData.areas.
 * @param {string}   props.tab             The active tab (a module's section).
 * @param {string}   props.sub             The active page inside the tab, or ''.
 * @param {string}   props.view            The module's view inside the page, or ''.
 * @param {?Object}  props.drill           The screen's drill-in, `{ title, tab, sub, view }`.
 * @param {Function} props.onTab           Called with a tab key.
 * @param {Function} props.onSub           Called with a page key.
 * @param {Function} props.onBack          Leaves the drill-in for its page, in the app.
 * @param {Object}   props.status          { paused, pausing, onToggle }.
 * @param {boolean}  props.notices         Show the notices bell.
 * @param {boolean}  props.showTabs        Draw the page's tabs (first run doesn't).
 * @param {string=}  props.crumb           The name in the header, when it is not
 *                                         the page's own title (first run).
 * @param {Object=}  props.notice          The one notice shown under the header.
 * @param {Object[]} props.moreNotices     The rest, for the bell.
 * @param {Function} props.onDismissNotice Called with a dismissible notice.
 * @param {boolean}  props.loading         The app is still loading: draw the
 *                                         frame's shape (no heading, no bell,
 *                                         no AI switch) around a skeleton.
 * @param {?Object}  props.sidebar         A Core page's own sidebar, drawn like a
 *                                         module's (Settings, #517): `{ label,
 *                                         items: [ { key, label, icon, url } ],
 *                                         active, onSelect, footer }`.
 * @param {*}        props.children        The page content.
 */
export default function Frame( {
	area,
	tab,
	sub = '',
	view = '',
	drill = null,
	onTab,
	onSub,
	onBack,
	status,
	notices = true,
	showTabs = true,
	crumb,
	notice = null,
	moreNotices = [],
	onDismissNotice,
	loading = false,
	sidebar = null,
	children,
} ) {
	const home = ( saddleData.areas || [] ).find( ( a ) => a.key === 'home' );
	const head = frameHeader( {
		area,
		tab,
		sub,
		view,
		drill,
		crumb,
		home: { label: __( 'Saddle', 'saddle' ), url: home ? home.url : '' },
	} );
	const tabs = showTabs && head.showTabs ? area.tabs : null;
	const current = ( area.tabs || [] ).find( ( t ) => t.key === tab );
	const pages = head.showSubtabs && current ? current.subtabs : null;
	const pagesRef = useRef( null );
	useEffect(
		() =>
			revealActive(
				pagesRef.current,
				'[role="tab"][data-state="active"]'
			),
		[ tab, sub, pages ]
	);

	// A module crumb opens the first section, a section crumb closes the
	// item; both in the app. Any other link loads its page.
	const onCrumb = ( key ) => {
		if ( 'module' === key && onTab && area.tabs && area.tabs[ 0 ] ) {
			onTab( area.tabs[ 0 ].key );
			return true;
		}
		if ( 'section' === key && onBack ) {
			onBack();
			return true;
		}
		return false;
	};

	// The tab row's active key, when this page draws one: the content column
	// is then its tab panel.
	let active = '';
	if ( tabs ) {
		active = tab;
	} else if ( pages ) {
		active = sub;
	}
	const panel = active
		? {
				role: 'tabpanel',
				id: PANEL_ID,
				'aria-labelledby': tabId( active ),
				tabIndex: 0,
		  }
		: {};

	const wide = head.showSidebar || !! sidebar;
	let width = PAGE_WIDTH;
	if ( sidebar ) {
		// Settings beside its sidebar: the cards fill what is left of the
		// page, up to the one page width (#519; 760px in #517 read as half).
		width = PAGE_WIDTH;
	} else if ( head.showSidebar ) {
		width = MODULE_WIDTH;
	} else if ( 'page' === head.layout ) {
		// One page is wide; its Settings reads like a module's.
		width =
			area.tabs && area.tabs[ 0 ] && area.tabs[ 0 ].key === tab
				? ONE_PAGE_WIDTH
				: MODULE_WIDTH;
	} else if ( 'plans' === area.key ) {
		width = ONE_PAGE_WIDTH;
	}

	const content = (
		<main
			id="pp-main"
			className="saddle-frame"
			// Browser agents wait for this to know the screen is drawn, so it
			// is left off while the skeleton shows.
			data-saddle-screen={
				loading
					? undefined
					: [ area.key, tab, sub, view ].filter( Boolean ).join( '/' )
			}
			aria-busy={ loading || undefined }
		>
			<AppContent width={ width } { ...panel }>
				{ notice && (
					<NoticeItem
						className="saddle-frame__notice"
						notice={ notice }
						onDismiss={
							notice.dismiss && onDismissNotice
								? onDismissNotice
								: undefined
						}
					/>
				) }
				{ children }
			</AppContent>
		</main>
	);

	return (
		<div
			className={ `pp-app saddle-app saddle-app--frame${
				wide ? ' saddle-app--wide' : ''
			}` }
			style={ { '--saddle-col': `${ width }px` } }
		>
			<SkipLink href="#pp-main">
				{ __( 'Skip to content', 'saddle' ) }
			</SkipLink>
			<header
				className={ `saddle-header${
					tabs ? ' saddle-header--tabs' : ''
				}` }
			>
				<div className="saddle-header__inner">
					<div className="saddle-header__row">
						<Breadcrumb
							crumbs={ head.crumbs }
							onCrumb={ onCrumb }
							plain={ loading }
						/>
						<div className="saddle-header__actions">
							{ head.gear && (
								<SettingsGear
									title={ area.title }
									gear={ head.gear }
									onTab={ onTab }
								/>
							) }
							{ /* The bell moves other plugins' notices into itself
						     once; it waits until the page is drawn for good. */ }
							{ notices && ! loading && (
								<ForeignNotices
									extra={ moreNotices }
									onDismiss={ onDismissNotice }
								/>
							) }
							{ loading && (
								<Skeleton round width={ 76 } height={ 36 } />
							) }
							{ status && ! loading && (
								<AiSwitch { ...status } />
							) }
						</div>
					</div>
					{ tabs && (
						<div className="saddle-header__tabs">
							<TabRow
								items={ tabs }
								value={ tab }
								onChange={ onTab }
								label={ area.title }
							/>
						</div>
					) }
				</div>
			</header>
			{ status && status.paused && (
				<div className="saddle-paused" role="status">
					<span>
						<strong>{ __( 'AI is paused.', 'saddle' ) }</strong>{ ' ' }
						{ __(
							'No agent can read or change this site until you resume.',
							'saddle'
						) }
					</span>
					<Button
						variant="secondary"
						size="sm"
						loading={ status.pausing }
						disabled={ status.pausing }
						onClick={ status.onToggle }
					>
						{ __( 'Resume', 'saddle' ) }
					</Button>
				</div>
			) }
			{ sidebar && (
				<div className="saddle-module">
					<SectionNav
						area={ { title: sidebar.label, tabs: sidebar.items } }
						tab={ sidebar.active }
						onSection={ sidebar.onSelect }
						footer={ sidebar.footer }
					/>
					<div className="saddle-module__body">{ content }</div>
				</div>
			) }
			{ ! sidebar && head.showSidebar && (
				<div className="saddle-module">
					<SectionNav area={ area } tab={ tab } onSection={ onTab } />
					<div className="saddle-module__body">
						{ pages && (
							<div className="saddle-subtabs" ref={ pagesRef }>
								<TabRow
									items={ pages }
									value={ sub }
									onChange={ onSub }
									label={ current.label }
								/>
							</div>
						) }
						{ content }
					</div>
				</div>
			) }
			{ ! wide && content }
			<Footer area={ area } />
		</div>
	);
}
