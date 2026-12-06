/**
 * Agent setup → What agents may do (#481; on Settings until then): the
 * Safety switches, then one Tools row with how many tools ask first or are
 * off, Use recommended set, and Change tools, which opens every tool in a
 * drawer with a search. Each switch and each tool saves the moment it
 * changes.
 */
import {
	useState,
	useEffect,
	useMemo,
	useRef,
	useCallback,
} from '@wordpress/element';
import {
	Button,
	Drawer,
	HelpTip,
	Row,
	RowList,
	SearchInput,
	Select,
	Skeleton,
	Switch,
	Tooltip,
	toast,
} from '@plugpress/ui';
import { __, _n, sprintf } from '@wordpress/i18n';
import { api } from '../api';
import {
	groupTools,
	modeCounts,
	modeMap,
	modesFor,
	withMode,
} from '../tools-list';
import { runnableTools, safetyPrefs } from '../settings-logic';
import SectionHeader from './SectionHeader';

// A label with its longer explanation behind a "?".
const Labelled = ( { children, help } ) => (
	<span className="saddle-settings__label">
		{ children }
		<HelpTip>{ help }</HelpTip>
	</span>
);

/**
 * The Safety switches: drafts-only, rehearsal, the domain check and major
 * WordPress releases (#359), each saved on flip through `POST /preferences`.
 * Rows of What agents may do; Settings had them until #481.
 *
 * @param {Object}   props
 * @param {Function} props.onRehearsalChanged Tells the frame (its status pill)
 *                                            the new rehearsal value.
 */
function Safety( { onRehearsalChanged } ) {
	const [ prefs, setPrefs ] = useState( null );
	// How many flips of each switch are on their way, so an answer to an
	// older flip never moves a switch the owner has flipped again since.
	const pending = useRef( {} );

	useEffect( () => {
		api( 'preferences' )
			.then( ( res ) => setPrefs( safetyPrefs( res ) ) )
			.catch( () => setPrefs( safetyPrefs( {} ) ) );
	}, [] );

	// Optimistic: the switch moves at once and stays usable (R9). The server's
	// answer confirms it with "Saved." (P16) or puts it back with the error.
	const flip = ( key ) => {
		const next = ! prefs[ key ];
		pending.current[ key ] = ( pending.current[ key ] || 0 ) + 1;
		setPrefs( ( p ) => ( { ...p, [ key ]: next } ) );
		api( 'preferences', {
			method: 'POST',
			data: { [ key ]: next },
		} )
			.then( ( res ) => {
				pending.current[ key ] -= 1;
				if ( pending.current[ key ] === 0 ) {
					const saved = safetyPrefs( res );
					setPrefs( ( p ) => ( { ...p, [ key ]: saved[ key ] } ) );
					if ( 'rehearsal' === key && onRehearsalChanged ) {
						onRehearsalChanged( saved.rehearsal );
					}
				}
				toast.success( __( 'Saved.', 'saddle' ) );
			} )
			.catch( ( e ) => {
				pending.current[ key ] -= 1;
				if ( pending.current[ key ] === 0 ) {
					setPrefs( ( p ) => ( { ...p, [ key ]: ! next } ) );
				}
				toast.error(
					e?.message || __( 'Could not save that setting.', 'saddle' )
				);
			} );
	};

	const row = ( { key, id, title, help, meta, label } ) => (
		<Row
			key={ key }
			title={
				help ? <Labelled help={ help }>{ title }</Labelled> : title
			}
			description={ meta }
			actions={
				prefs ? (
					<Switch
						id={ id }
						checked={ !! prefs[ key ] }
						onChange={ () => flip( key ) }
						aria-label={ label || title }
					/>
				) : (
					// Its state is not known yet: a placeholder, not a
					// switch that reads Off.
					<Skeleton round width={ 32 } height={ 18 } />
				)
			}
		/>
	);

	return (
		<>
			{ row( {
				key: 'drafts_only',
				id: 'saddle-drafts-only-switch',
				title: __( 'Publishing needs my OK', 'saddle' ),
				help: __(
					'New posts and pages an agent asks to publish or schedule are saved as drafts. Publishing or scheduling an existing item needs your confirmation. Edits to content that is already live still go through.',
					'saddle'
				),
				meta: __(
					'Agents save drafts; you approve what goes live.',
					'saddle'
				),
			} ) }
			{ row( {
				key: 'rehearsal',
				id: 'saddle-rehearsal-switch',
				title: __( 'Practice mode', 'saddle' ),
				help: __(
					'Agents can try anything their access allows and nothing is saved. Each tool that would change the site says what it would have done, and the attempt shows in Activity as rehearsed. Reading works as usual.',
					'saddle'
				),
				meta: __(
					'Agents try changes but nothing is saved.',
					'saddle'
				),
			} ) }
			{ row( {
				key: 'domain_enforced',
				id: 'saddle-domain-switch',
				title: __( 'Stop writes if the site moves', 'saddle' ),
				help: __(
					'If the site address changes, for example after copying it to another domain, agents are refused writes until you confirm their access again.',
					'saddle'
				),
				meta: __(
					'After an address change, confirm access again.',
					'saddle'
				),
			} ) }
			{ row( {
				key: 'core_major_updates',
				// The address an agent gives the owner when it is refused
				// a major release (the settings registry's field id).
				id: 'saddle-field-saddle-core_major_updates',
				title: __( 'Major WordPress releases', 'saddle' ),
				help: __(
					'Lets an agent update WordPress to a new major version, such as 7.1 to 7.2, after you approve its preview. A major release has no automatic rollback and upgrades the database. Minor and security releases never need this. WordPress’s own “automatic updates for all new versions” in Dashboard → Updates is a separate setting.',
					'saddle'
				),
				meta: __(
					'Agents can update WordPress to a new major version.',
					'saddle'
				),
			} ) }
		</>
	);
}

// The three modes, as the menu names them (#364).
const MODE_LABELS = {
	allow: __( 'Allow', 'saddle' ),
	ask: __( 'Ask first', 'saddle' ),
	off: __( 'Off', 'saddle' ),
};

/**
 * What each tool may do, in Change tools' drawer: a search, then every tool
 * that can run on this site as a row with Allow, Ask first or Off, grouped
 * by area (#364). A choice shows at once and saves through
 * `POST /tool-modes`; it holds for every agent, under each agent's own role.
 * A tool for a plugin that isn't active is left out of the list, and its
 * mode is kept.
 *
 * @param {Object}   props
 * @param {Array}    props.caps      Every tool, from `GET /capabilities`.
 * @param {Array}    props.listed    The tools to list (runnableTools()).
 * @param {Function} props.onChanged Reloads the tools.
 */
function ToolModes( { caps, listed, onChanged } ) {
	const [ query, setQuery ] = useState( '' );
	const [ modes, setModes ] = useState( () => modeMap( caps ) );
	// Saves on their way. The tools reload only when the last one is back,
	// so a reload never shows a mode from before a newer choice.
	const pending = useRef( 0 );

	// The server's answer wins whenever the tools reload.
	useEffect( () => setModes( modeMap( caps ) ), [ caps ] );

	const groups = useMemo(
		() => groupTools( listed, query, __( 'Other', 'saddle' ) ),
		[ listed, query ]
	);

	const settle = useCallback( () => {
		pending.current -= 1;
		if ( 0 === pending.current && onChanged ) {
			onChanged();
		}
	}, [ onChanged ] );

	const choose = ( short, mode ) => {
		const before = modes.get( short );
		if ( before === mode ) {
			return;
		}
		setModes( ( now ) => withMode( now, short, mode ) );
		pending.current += 1;
		api( 'tool-modes', {
			method: 'POST',
			data: { tool: short, mode },
		} )
			.then( () => toast.success( __( 'Saved.', 'saddle' ) ) )
			.catch( ( e ) => {
				// Put back this one tool; any other choice stands.
				setModes( ( now ) => withMode( now, short, before ) );
				toast.error(
					e?.message || __( 'Could not save that change.', 'saddle' )
				);
			} )
			.finally( settle );
	};

	return (
		<div className="saddle-tools">
			<SearchInput
				value={ query }
				onChange={ ( e ) => setQuery( e.target.value ) }
				placeholder={ __( 'Search tools…', 'saddle' ) }
				aria-label={ __( 'Search tools', 'saddle' ) }
			/>
			{ 0 === groups.length && (
				<p className="saddle-tools__empty">
					{ __( 'No tools match.', 'saddle' ) }
				</p>
			) }
			{ groups.map( ( { category, tools } ) => (
				<div key={ category } className="saddle-tools__group">
					<h3 className="saddle-tools__area">{ category }</h3>
					<RowList>
						{ tools.map( ( tool ) => (
							<Row
								key={ tool.short }
								title={
									<Tooltip content={ tool.description }>
										<span>{ tool.label }</span>
									</Tooltip>
								}
								actions={
									<>
										<Select
											className="saddle-tools__mode"
											size="sm"
											options={ modesFor( tool ).map(
												( m ) => ( {
													value: m,
													label: MODE_LABELS[ m ],
												} )
											) }
											value={ modes.get( tool.short ) }
											onChange={ ( mode ) =>
												choose( tool.short, mode )
											}
											aria-label={ sprintf(
												/* translators: %s: tool name. */
												__(
													'What %s may do',
													'saddle'
												),
												tool.label
											) }
										/>
									</>
								}
							/>
						) ) }
					</RowList>
				</div>
			) ) }
		</div>
	);
}

// What Ask first means: under the Tools row's "?" and atop the drawer.
const ASK_FIRST_HELP = __(
	'Ask first: the agent shows you the change and it waits under Needs your OK on Overview. It runs only after you approve it there. An agent you set to Run without asking does not wait.',
	'saddle'
);

/**
 * The Tools row's line: how many tools ask first and how many are off.
 *
 * @param {{ask: number, off: number}} counts From modeCounts().
 * @return {string} The line.
 */
const toolsLine = ( counts ) =>
	counts.ask || counts.off
		? sprintf(
				/* translators: 1: tools set to Ask first, 2: tools turned off. */
				__( 'Ask first: %1$d. Off: %2$d.', 'saddle' ),
				counts.ask,
				counts.off
		  )
		: __( 'Every tool is on Allow.', 'saddle' );

/**
 * @param {Object}   props
 * @param {Array}    props.caps               Every tool, from `GET /capabilities`.
 * @param {Function} props.loadCaps           Reloads the tools.
 * @param {Function} props.onRehearsalChanged See Safety.
 */
export default function AgentControls( {
	caps,
	loadCaps,
	onRehearsalChanged,
} ) {
	const [ drawer, setDrawer ] = useState( false );
	const [ applying, setApplying ] = useState( false );
	// The recommended set turns on a Safety switch; remounting Safety reloads it.
	const [ safetyKey, setSafetyKey ] = useState( 0 );
	const tools = useMemo( () => runnableTools( caps ), [ caps ] );
	const counts = useMemo( () => modeCounts( tools ), [ tools ] );

	// One click, and it only tightens (non-negotiable #2).
	const applyRecommended = () => {
		setApplying( true );
		api( 'tool-modes/recommended', { method: 'POST' } )
			.then( ( res ) => {
				const moved = ( res && res.moved ) || [];
				toast.success(
					moved.length
						? sprintf(
								/* translators: %d: number of tools. */
								_n(
									'%d tool now asks you first. Publishing needs your OK.',
									'%d tools now ask you first. Publishing needs your OK.',
									moved.length,
									'saddle'
								),
								moved.length
						  )
						: __(
								'Already set. Publishing needs your OK.',
								'saddle'
						  )
				);
				setSafetyKey( ( k ) => k + 1 );
				if ( loadCaps ) {
					loadCaps();
				}
			} )
			.catch( ( e ) =>
				toast.error(
					e?.message || __( 'Could not save that change.', 'saddle' )
				)
			)
			.finally( () => setApplying( false ) );
	};

	return (
		<section className="saddle-section">
			<SectionHeader title={ __( 'What agents may do', 'saddle' ) } />
			<RowList>
				<Safety
					key={ safetyKey }
					onRehearsalChanged={ onRehearsalChanged }
				/>
				<Row
					title={
						<Labelled help={ ASK_FIRST_HELP }>
							{ __( 'Tools', 'saddle' ) }
						</Labelled>
					}
					description={ tools.length ? toolsLine( counts ) : null }
					actions={
						<span className="saddle-controls__tools">
							<Tooltip
								content={ __(
									'Ask first for plugins, themes, updates, settings and anything that deletes. Publishing needs your OK. Content edits stay allowed. Nothing you turned off is turned on.',
									'saddle'
								) }
							>
								<Button
									variant="secondary"
									size="sm"
									onClick={ applyRecommended }
									disabled={ applying }
								>
									{ __( 'Use recommended set', 'saddle' ) }
								</Button>
							</Tooltip>
							<Button
								variant="secondary"
								size="sm"
								onClick={ () => setDrawer( true ) }
							>
								{ __( 'Change tools', 'saddle' ) }
							</Button>
						</span>
					}
				/>
			</RowList>
			<Drawer
				open={ drawer }
				onOpenChange={ setDrawer }
				title={ sprintf(
					/* translators: %d: number of tools. */
					__( 'What each tool may do (%d)', 'saddle' ),
					tools.length
				) }
				description={ ASK_FIRST_HELP }
				closeLabel={ __( 'Close', 'saddle' ) }
				size="lg"
			>
				<ToolModes
					caps={ caps }
					listed={ tools }
					onChanged={ loadCaps }
				/>
			</Drawer>
		</section>
	);
}
