/**
 * Agent setup → Connected (#285, #309; a soft card since #369): one row per
 * app that can reach the site.
 *
 * Each row is an app with its own access: a dropdown of Read only, Edit
 * content, Manage the site, changed on the spot (`POST
 * /connections/{id}/role`), one line under its name (when it was last used
 * or connected), and a ⋯ menu for the setup guide, a new key and
 * disconnecting. An agent set to Manage the site also gets Run without
 * asking (2026-11-06, `POST /connections/{id}/run-without-asking`), off
 * until the owner turns it on and confirms. Keys and apps that signed in themselves are one list, from
 * the connection registry. With nothing connected the card is not drawn:
 * the apps and their steps below it are the page. The setup guide and a new
 * key show in those steps, not in a drawer. The endpoint test and server
 * health checks are their own collapsed section (ConnectionDetails), which
 * Settings → Advanced shows.
 */
import { useState, useEffect } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Collapsible,
	RowList,
	Row,
	Badge,
	Snippet,
	HelpTip,
	Select,
	Switch,
	DropdownMenu,
	DropdownItem,
	DropdownSeparator,
	IconButton,
	useConfirm,
	toast,
} from '@plugpress/ui';
import SectionHeader from './SectionHeader';
import { __, sprintf } from '@wordpress/i18n';
import { saddleData, api, connectionPath } from '../api';
import { APPS } from '../connect-apps';
import { metaLine } from '../apps-logic';
import { useConnections } from './ConnectApps';
import ConnectionHealth from './ConnectionHealth';
import McpDiagnostics from './McpDiagnostics';
import { AppLogo, appKeyFromLabel } from './icons';
import { icons } from '../icons/kit';
import { appTone } from '../home-logic';

const MCP_URL = saddleData.mcpUrl || '';

/**
 * The three roles, in the order the dropdown lists them. Their names and
 * hints come from the page (`saddleData.roles`, from `Saddle_Access::
 * choices()`), the one source the Allow screen reads too. Each `hint` is what
 * that role adds, shown under its name in the open list, so the choice
 * explains itself where it is made. Without the page's words (a test), a
 * role shows its key.
 */
export const ROLES = [ 'read', 'write', 'admin' ].map( ( key ) => {
	const sent =
		( Array.isArray( saddleData.roles ) ? saddleData.roles : [] ).find(
			( r ) => r && r.key === key
		) || {};
	return { key, label: sent.label || key, hint: sent.hint || '' };
} );

// The open list shows each role's hint under its name; the closed box shows
// the name only (the hint is hidden there in CSS).
const ROLE_OPTIONS = ROLES.map( ( r ) => ( {
	value: r.key,
	label: (
		<span className="saddle-role">
			<span className="saddle-role__name">{ r.label }</span>
			<span className="saddle-role__hint">{ r.hint }</span>
		</span>
	),
} ) );

const roleLabel = ( key ) =>
	( ROLES.find( ( r ) => r.key === key ) || {} ).label || key;

/**
 * What Run without asking does, in the confirm that turning it on opens.
 * Updates and installs have no undo (Saddle_Undo says why), so it never
 * promises one.
 */
const RUN_WITHOUT_ASKING_HELP = __(
	'This agent’s changes and deletes run right away, with no preview and no OK from you. Deleted posts and pages go to the Trash. Every change is logged. Updates and installs can’t be undone.',
	'saddle'
);

/**
 * The Run without asking switch under a Manage-the-site agent's name: the
 * switch, its name and a "?" with one line on what it does, on one line.
 * Plain inline elements: it sits inside the row's description line.
 *
 * @param {Object}   props
 * @param {Object}   props.c        A row from GET /connections.
 * @param {Function} props.onChange Called with the row and the new value.
 */
function RunWithoutAsking( { c, onChange } ) {
	const id = `saddle-run-without-asking-${ c.id.replace(
		/[^A-Za-z0-9-]/g,
		'-'
	) }`;
	return (
		<span className="saddle-apps__trust">
			<Switch
				id={ id }
				size="sm"
				checked={ !! c.run_without_asking }
				onChange={ ( next ) => onChange( c, next ) }
			/>
			<label htmlFor={ id } className="saddle-apps__trust-label">
				{ __( 'Run without asking', 'saddle' ) }
			</label>
			<HelpTip>
				{ __(
					'Changes and deletes run right away, with no preview and no OK from you.',
					'saddle'
				) }
			</HelpTip>
		</span>
	);
}

/**
 * What an agent's role is. Until the server sends one (an older Core), a
 * grant's own level stands in, and a key falls back to the site's tier.
 *
 * @param {Object} c        A row from GET /connections.
 * @param {string} siteTier The site's tier.
 * @return {string} read, write or admin.
 */
const roleOf = ( c, siteTier ) =>
	c.role || ( 'oauth' === c.kind ? c.level : siteTier ) || 'read';

/**
 * The agent as the owner knows it: what they named it, else the agent Saddle
 * recognised, else what the agent calls itself.
 *
 * @param {Object} c A row from GET /connections.
 * @return {string} Label.
 */
function nameOf( c ) {
	const app = APPS.find( ( a ) => a.key === c.app );
	return c.name || ( app && app.label ) || c.client || __( 'App', 'saddle' );
}

/**
 * Which app a connection is, for its logo and its steps.
 *
 * @param {Object} c A row from GET /connections.
 * @return {string} An app key; `other` when Saddle can't tell.
 */
const appOf = ( c ) => c.app || appKeyFromLabel( c.name || c.client );

/**
 * @param {Object}   props
 * @param {Array}    props.clients          The keys (GET /clients); a change
 *                                          here reloads the list.
 * @param {Function} props.onClientsChanged Reloads the keys.
 * @param {Function} props.onClientRemoved  Drops a revoked key from the list.
 * @param {string}   props.siteTier         The site's level (older Core).
 * @param {Function} props.onGuide          Shows an agent's steps, by agent key.
 * @param {Function} props.onRotate         Shows an agent's steps with a new
 *                                          key in place of its old one: the
 *                                          agent key and the key's uuid.
 */
export default function Apps( {
	clients,
	onClientsChanged,
	onClientRemoved,
	siteTier,
	onGuide,
	onRotate,
} ) {
	const confirm = useConfirm();
	// The agents' steps read the same cache, so they know at once which agents
	// are connected (R10).
	const connections = useConnections();
	const { refresh } = connections;
	// null until the list arrives; an empty list if it can't.
	let rows = null;
	if ( Array.isArray( connections.data ) ) {
		rows = connections.data;
	} else if ( 'error' === connections.phase ) {
		rows = [];
	}
	const setRows = ( next ) => connections.mutate( next( rows || [] ) );

	// A new key, a removed key, or the wizard closing changes `clients`.
	useEffect( () => {
		refresh();
	}, [ refresh, clients ] );

	const changeRole = ( c, role ) => {
		if ( role === roleOf( c, siteTier ) ) {
			return;
		}
		// Optimistic, then reconcile. Below Manage the site, Run without
		// asking goes too (the server clears it the same way).
		setRows( ( list ) =>
			list.map( ( x ) =>
				x.id === c.id
					? {
							...x,
							role,
							run_without_asking:
								'admin' === role && !! x.run_without_asking,
					  }
					: x
			)
		);
		api( connectionPath( c.id, 'role' ), {
			method: 'POST',
			data: { role },
		} )
			.then( () => {
				toast.success(
					sprintf(
						/* translators: 1: the agent name, 2: its access, such as "Edit content". */
						__(
							'%1$s is now set to “%2$s”. Reopen the agent to pick up its new tools.',
							'saddle'
						),
						nameOf( c ),
						roleLabel( role )
					)
				);
				refresh();
			} )
			.catch( ( e ) => {
				toast.error( e.message );
				refresh();
			} );
	};

	// Turning it on asks once, with what it means; turning it off does not.
	const changeRunWithoutAsking = async ( c, on ) => {
		if ( on ) {
			const ok = await confirm( {
				title: sprintf(
					/* translators: %s: the agent name. */
					__( 'Let %s run without asking?', 'saddle' ),
					nameOf( c )
				),
				description: RUN_WITHOUT_ASKING_HELP,
				danger: true,
				confirmLabel: __( 'Run without asking', 'saddle' ),
				cancelLabel: __( 'Keep asking', 'saddle' ),
			} );
			if ( ! ok ) {
				return;
			}
		}
		setRows( ( list ) =>
			list.map( ( x ) =>
				x.id === c.id ? { ...x, run_without_asking: on } : x
			)
		);
		api( connectionPath( c.id, 'run-without-asking' ), {
			method: 'POST',
			data: { on },
		} )
			.then( () => {
				toast.success(
					on
						? sprintf(
								/* translators: %s: the agent name. */
								__(
									'%s now runs changes without asking.',
									'saddle'
								),
								nameOf( c )
						  )
						: sprintf(
								/* translators: %s: the agent name. */
								__( '%s asks first again.', 'saddle' ),
								nameOf( c )
						  )
				);
				refresh();
			} )
			.catch( ( e ) => {
				toast.error( e.message );
				refresh();
			} );
	};

	const askRotate = async ( c ) => {
		const ok = await confirm( {
			title: sprintf(
				/* translators: %s: the agent name. */
				__( 'Rotate “%s”’s key?', 'saddle' ),
				nameOf( c )
			),
			description: __(
				'The current key stops working when you confirm, and a new one is issued under the same name. The agent can’t connect until you paste the new setup into it.',
				'saddle'
			),
			danger: true,
			confirmLabel: __( 'Rotate key', 'saddle' ),
			cancelLabel: __( 'Keep the current key', 'saddle' ),
		} );
		if ( ! ok ) {
			return;
		}
		// The steps make the new key and show its setup once.
		onRotate( appOf( c ), c.id.replace( /^key:/, '' ) );
	};

	const askRevoke = async ( c ) => {
		const isKey = 'key' === c.kind;
		const ok = await confirm( {
			title: sprintf(
				/* translators: %s: the agent name. */
				__( 'Disconnect “%s”?', 'saddle' ),
				nameOf( c )
			),
			description: isKey
				? __(
						'Its key stops working when you confirm, and the agent loses access to this site. You can connect it again later with a new key.',
						'saddle'
				  )
				: __(
						'It loses access when you confirm. To use it again, you approve it once more.',
						'saddle'
				  ),
			danger: true,
			confirmLabel: __( 'Disconnect', 'saddle' ),
			cancelLabel: __( 'Keep it connected', 'saddle' ),
		} );
		if ( ! ok ) {
			return;
		}
		const path = isKey
			? `clients/${ c.id.replace( /^key:/, '' ) }`
			: `oauth-connections/${ c.id.replace( /^oauth:/, '' ) }`;

		// Optimistic, then reconcile: a failed refetch surfaces as a toast
		// rather than a silently stale row.
		setRows( ( list ) => list.filter( ( x ) => x.id !== c.id ) );
		api( path, { method: 'DELETE' } )
			.then( () => {
				if ( isKey && onClientRemoved ) {
					onClientRemoved( c.id.replace( /^key:/, '' ) );
				}
				toast.success(
					__(
						'Disconnected. That agent’s sign-in no longer works.',
						'saddle'
					)
				);
				if ( isKey && onClientsChanged ) {
					onClientsChanged();
				}
				refresh();
			} )
			.catch( ( e ) => {
				toast.error( e.message );
				refresh();
			} );
	};

	// Nothing connected: the agents and their steps below are the page.
	if ( null !== rows && 0 === rows.length ) {
		return null;
	}

	return (
		<section className="saddle-soft-card saddle-apps">
			<div className="saddle-soft-card__head">
				<h2 className="saddle-soft-card__title">
					{ __( 'Connected', 'saddle' ) }
				</h2>
			</div>

			<RowList loading={ null === rows } loadingRows={ 1 }>
				{ ( rows || [] ).map( ( c ) => (
					<Row
						key={ c.id }
						icon={
							<span
								className={ `saddle-tile saddle-tile--${ appTone(
									appOf( c )
								) }` }
								aria-hidden="true"
							>
								<AppLogo app={ appOf( c ) } />
							</span>
						}
						title={ nameOf( c ) }
						description={
							'admin' === roleOf( c, siteTier ) ? (
								<>
									{ metaLine( c ) }
									<RunWithoutAsking
										c={ c }
										onChange={ changeRunWithoutAsking }
									/>
								</>
							) : (
								metaLine( c )
							)
						}
						actions={
							<>
								<Select
									className="saddle-apps__access"
									contentClassName="saddle-role__list"
									options={ ROLE_OPTIONS }
									value={ roleOf( c, siteTier ) }
									aria-label={ sprintf(
										/* translators: %s: the agent name. */
										__( 'What %s can do', 'saddle' ),
										nameOf( c )
									) }
									onChange={ ( role ) =>
										changeRole( c, role )
									}
								/>
								<DropdownMenu
									trigger={
										<IconButton
											aria-label={ sprintf(
												/* translators: %s: the agent name. */
												__( 'More for %s', 'saddle' ),
												nameOf( c )
											) }
										>
											<icons.MoreHorizontal size={ 16 } />
										</IconButton>
									}
								>
									{ 'key' === c.kind && (
										<>
											<DropdownItem
												onSelect={ () =>
													onGuide( appOf( c ) )
												}
											>
												{ __(
													'Setup guide',
													'saddle'
												) }
											</DropdownItem>
											<DropdownItem
												onSelect={ () =>
													askRotate( c )
												}
											>
												{ __( 'Rotate key', 'saddle' ) }
											</DropdownItem>
											<DropdownSeparator />
										</>
									) }
									<DropdownItem
										danger
										onSelect={ () => askRevoke( c ) }
									>
										{ __( 'Disconnect', 'saddle' ) }
									</DropdownItem>
								</DropdownMenu>
							</>
						}
					/>
				) ) }
			</RowList>
		</section>
	);
}

/**
 * Connection details: the address, an endpoint test, the server health checks
 * and the request record. For troubleshooting, so it starts collapsed.
 */
export function ConnectionDetails() {
	const [ open, setOpen ] = useState( false );
	const [ test, setTest ] = useState( null );

	// Live round-trip against the MCP endpoint using the admin session. The
	// adapter's HTTP transport requires an MCP session, so initialize first to
	// get the Mcp-Session-Id, then list tools with it.
	const runTest = () => {
		setTest( { state: 'running' } );
		const started = window.performance ? window.performance.now() : 0;
		const accept = 'application/json, text/event-stream';
		const elapsed = () =>
			window.performance
				? Math.round( window.performance.now() - started )
				: null;

		apiFetch( {
			url: MCP_URL,
			method: 'POST',
			parse: false, // need the raw Response to read the session header
			headers: { Accept: accept },
			data: {
				jsonrpc: '2.0',
				id: 0,
				method: 'initialize',
				params: {
					protocolVersion: '2025-11-25',
					capabilities: {},
					clientInfo: { name: 'Saddle Admin', version: '1' },
				},
			},
		} )
			.then( ( resp ) => {
				const sid = resp.headers.get( 'Mcp-Session-Id' );
				return resp.json().then( ( init ) => ( { sid, init } ) );
			} )
			.then( ( { sid, init } ) => {
				if ( init && init.error ) {
					throw new Error( init.error.message );
				}
				if ( ! sid ) {
					setTest( { state: 'ok', count: null, ms: elapsed() } );
					return;
				}
				return apiFetch( {
					url: MCP_URL,
					method: 'POST',
					headers: { Accept: accept, 'Mcp-Session-Id': sid },
					data: { jsonrpc: '2.0', id: 1, method: 'tools/list' },
				} ).then( ( res ) => {
					if ( res && res.error ) {
						throw new Error( res.error.message );
					}
					const count =
						res && res.result && Array.isArray( res.result.tools )
							? res.result.tools.length
							: null;
					setTest( { state: 'ok', count, ms: elapsed() } );
				} );
			} )
			.catch( ( e ) =>
				setTest( { state: 'error', message: e.message } )
			);
	};

	return (
		<section className="saddle-section saddle-details">
			<SectionHeader title={ __( 'Connection details', 'saddle' ) } />
			<Collapsible
				open={ open }
				onOpenChange={ setOpen }
				trigger={ __( 'Health and diagnostics', 'saddle' ) }
			>
				<div className="saddle-apps__advanced">
					{ /* Label stacked ABOVE the control rather than ridden into
					     the DS Snippet's inline label bar, which squeezed the
					     title and the value into one short row. */ }
					<div className="saddle-apps__field">
						<span className="saddle-apps__fieldlabel">
							{ __(
								'Your site’s address for AI agents',
								'saddle'
							) }
						</span>
						<Snippet value={ MCP_URL } />
					</div>
					<div className="saddle-apps__test">
						<Button
							variant="secondary"
							onClick={ runTest }
							loading={ test && test.state === 'running' }
							disabled={ test && test.state === 'running' }
						>
							{ __( 'Test the endpoint', 'saddle' ) }
						</Button>
						{ test && test.state === 'ok' && (
							<Badge tone="success">
								{ test.count !== null
									? sprintf(
											/* translators: 1: tool count, 2: milliseconds. */
											__(
												'%1$d tools · %2$dms',
												'saddle'
											),
											test.count,
											test.ms
									  )
									: `${ __( 'Responding', 'saddle' ) } · ${
											test.ms
									  }ms` }
							</Badge>
						) }
						{ test && test.state === 'error' && (
							<Badge tone="danger">{ test.message }</Badge>
						) }
					</div>
					<ConnectionHealth />
					<p className="saddle-apps__transport">
						<span>{ __( 'Transport', 'saddle' ) }</span>
						<HelpTip>
							{ saddleData.adapter
								? __(
										'SaddleWP is using the MCP Adapter plugin, which is active on this site. It changes only how requests are carried, not your tools, access levels or approvals.',
										'saddle'
								  )
								: __(
										'SaddleWP speaks MCP itself, so there is nothing else to install. If you add the MCP Adapter plugin, SaddleWP uses it. Your tools, access levels and approvals stay the same.',
										'saddle'
								  ) }
						</HelpTip>
					</p>
					<McpDiagnostics />
				</div>
			</Collapsible>
		</section>
	);
}
