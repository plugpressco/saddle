/**
 * The welcome's connect step (#269). First run has already asked which AI.
 * This shows that app's setup inside Saddle's message: the address, or a key
 * made the moment the step opens, the one-click links, and the waiting line
 * FirstRun draws (`renderWaiting`). It never asks for the app again (S7): an
 * error or an older key for the app shows its own choice, and Back returns
 * to the app chips. Agent setup shows the same steps beside its list of
 * apps, `&key=<app>` included (#369).
 *
 * Two paths, and the welcome leads with the address whenever the site can
 * turn sign-in on (`connectPath`):
 *
 * - **Address.** The app gets the site's MCP address and nothing else. It
 *   registers itself with Saddle's sign-in server, opens the owner's browser,
 *   and the owner approves it on Saddle's consent screen. No key is minted.
 * - **Key.** The credential is created server-side (core Application
 *   Passwords, secret never in a URL) and dropped straight into the app's
 *   config. A key nobody copied is deleted when the owner leaves, even by a
 *   reload (`useKeyMaker`). The fallback for apps and sites that can't sign
 *   in, and the only way to Claude on a site on this computer.
 *
 * Sign-in is off by default on purpose. On the address path the welcome
 * shows this site's address and, while sign-in is off, the same "Let agents
 * sign in" switch as Agent setup (#483), right in the step; it never flips
 * it on its own, and nothing sends the owner to another page for it.
 */
import { useState, useEffect, useRef } from '@wordpress/element';
import { Button, Notice, Spinner, CodeBlock, useCopy } from '@plugpress/ui';
import { __, sprintf } from '@wordpress/i18n';
import { saddleData } from '../api';
import SelfCheck from './SelfCheck';
import SignInCard from './SignInCard';
import SiteAddress from './SiteAddress';
import { useKeyMaker } from './ConnectApps';
import { appKeyFromLabel } from './icons';
import {
	APPS,
	IS_LOCAL,
	buildConfig,
	connectPath,
	howFor,
	installLinks,
	unreachableHere,
} from '../connect-apps';

/**
 * @param {Object} props See WelcomeConnect.
 */
export default function ConnectWizard( props ) {
	return <WelcomeConnect { ...props } />;
}

/**
 * The welcome's connect step.
 *
 * @param {Object}   props
 * @param {Array}    props.clients          Keys (GET /clients), for an older
 *                                          key for the same app.
 * @param {Function} props.onExit           Skip the welcome.
 * @param {Function} props.onClientsChanged Reloads the keys.
 * @param {Function} props.onConnected      Called with the app once it
 *                                          connects.
 * @param {string}   props.presetApp        The app first run chose.
 * @param {Function} props.renderWaiting    Draws the waiting line and calls
 *                                          `connected()` when it sees the
 *                                          app, and `onSlow()` once the wait
 *                                          has run long, which shows the
 *                                          checks. Gets `{ app, appLabel,
 *                                          keyId, connected, onSlow }`.
 * @param {Function} props.onBack           Back to the app choice.
 * @param {?Object}  props.oauth            The sign-in settings (the
 *                                          welcome's useOauthSettings()),
 *                                          or null while they load.
 * @param {Function} props.onSignIn         Saves sign-in changes (its
 *                                          `save`): the switch.
 */
function WelcomeConnect( {
	clients = [],
	onExit,
	onClientsChanged,
	onConnected,
	presetApp = null,
	renderWaiting = null,
	onBack = null,
	oauth = null,
	onSignIn = () => {},
} ) {
	const [ step, setStep ] = useState( 0 ); // 0 getting ready, 1 setup, 3 connected
	const [ app, setApp ] = useState( null );
	// A picked agent that already has a key: replace it or add another,
	// instead of silently stacking "Claude Code 2".
	const [ duplicateOf, setDuplicateOf ] = useState( null ); // { key, existing }
	const { copied: configCopied, copy: copyConfig } = useCopy();
	const [ patienceUp, setPatienceUp ] = useState( false );
	const keys = useKeyMaker( onClientsChanged );
	const cred = keys.made;

	// Live sign-in state, read by the welcome when it opened and kept by it
	// (saddleData.oauth is a page-load snapshot, and the switch here changes
	// it). A failed read arrives as off and not ready.
	const oauthState = oauth;
	// Whether the sign-in state has arrived: the agent is set up only then,
	// because the path it takes depends on it.
	const oauthSettled = null !== oauth;
	// Sign-in was off while this agent's setup showed: the switch stays in
	// the step once the owner turns it on, so the change is seen.
	const [ askedSignIn, setAskedSignIn ] = useState( false );

	// Which path the owner prefers this session. null = not chosen: follow
	// `connectPath`. "Use a key instead" and "Use the address instead" set it.
	const [ preferAddress, setPreferAddress ] = useState( null );

	const modeFor = ( meta, prefer = preferAddress ) =>
		connectPath( meta || null, {
			signIn: oauthState,
			offer: true,
			local: IS_LOCAL,
			prefer,
		} );

	const activeApp = APPS.find( ( a ) => a.key === app );
	const mode = modeFor( activeApp );
	const byAddress = 'address' === mode;
	const unreachable = unreachableHere( activeApp, IS_LOCAL );
	const signInOff = byAddress && !! oauthState && ! oauthState.enabled;

	useEffect( () => {
		if ( signInOff ) {
			setAskedSignIn( true );
		}
	}, [ signInOff ] );

	/* ----- the key, made the moment the agent's key setup opens ----- */

	const adopt = ( key ) => ( res ) => {
		if ( res ) {
			setApp( key );
			setDuplicateOf( null );
			setStep( 1 );
		}
	};

	const createFresh = ( key ) => {
		const chosen = APPS.find( ( a ) => a.key === key );
		keys.make( chosen.label ).then( adopt( key ) );
	};

	// Rotate the older key in place: it stops working the moment the new one
	// is issued, so no stale credential lingers.
	const replaceExisting = () => {
		const { key, existing } = duplicateOf;
		keys.replace( existing.uuid ).then( adopt( key ) );
	};

	const pickByKey = ( key ) => {
		if ( 'other' !== key ) {
			const existing = clients
				.filter(
					( c ) =>
						c.uuid !== keys.stale &&
						appKeyFromLabel( c.label || c.name ) === key
				)
				.sort( ( a, b ) => ( b.created || 0 ) - ( a.created || 0 ) );
			if ( existing.length ) {
				setDuplicateOf( { key, existing: existing[ 0 ] } );
				return;
			}
		}
		createFresh( key );
	};

	const pick = ( key ) => {
		const chosen = APPS.find( ( a ) => a.key === key );
		// The address path mints nothing: the agent signs in through Saddle's
		// consent screen, and a key would only be an unused credential.
		if ( 'address' === modeFor( chosen ) ) {
			setApp( key );
			setDuplicateOf( null );
			setStep( 1 );
			return;
		}
		pickByKey( key );
	};

	// Open the chosen agent's setup once the sign-in state is known.
	const presetDone = useRef( false );
	useEffect( () => {
		if (
			presetApp &&
			oauthSettled &&
			! presetDone.current &&
			APPS.some( ( a ) => a.key === presetApp )
		) {
			presetDone.current = true;
			pick( presetApp );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- once, when sign-in state is known.
	}, [ presetApp, oauthSettled ] );

	/* ----- leaving ----- */

	const exit = () => {
		keys.discard();
		onExit();
	};

	const backToPick = () => {
		keys.discard();
		setApp( null );
		setDuplicateOf( null );
		setStep( 0 );
		if ( onBack ) {
			onBack();
		}
	};

	// The waiting line saw the app.
	const markConnected = () => {
		keys.keep();
		setStep( 3 );
		if ( onClientsChanged ) {
			onClientsChanged();
		}
	};

	useEffect( () => {
		if ( 3 === step && onConnected ) {
			onConnected( activeApp );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- once, on arrival.
	}, [ step ] );

	/* ----- switching paths ----- */

	// "Use a key instead": make a key for the same agent and show its setup.
	// The getting-ready step waits while the key is made, and is where an
	// older key for the agent offers replace or add.
	const switchToKey = () => {
		setPreferAddress( false );
		setPatienceUp( false );
		setStep( 0 );
		pickByKey( app );
	};

	// "Use the address instead": drop an uncopied key and show the address.
	const switchToAddress = () => {
		keys.discard();
		setPatienceUp( false );
		setPreferAddress( true );
	};

	// Cancel on "already has a key": back to the address the owner came
	// from, or to the agent choice.
	const cancelDuplicate = () => {
		setDuplicateOf( null );
		if ( app ) {
			setPreferAddress( null );
			setStep( 1 );
			return;
		}
		backToPick();
	};

	let config = '';
	let links = [];
	if ( activeApp && byAddress ) {
		config = buildConfig( app, null, 'address' );
		links = installLinks( app, null, 'address' );
	} else if ( activeApp && cred ) {
		config = buildConfig( app, cred.password, 'key' );
		links = installLinks( app, cred.password, 'key' );
	}

	// Getting ready: the sign-in state, and the key on the key path. An error
	// or an older key draws its own choice below instead.
	if ( presetApp && 0 === step && ! keys.error && ! duplicateOf ) {
		return (
			<div className="saddle-wizard saddle-wizard--embedded">
				<Spinner />
			</div>
		);
	}

	// The agent's own name, as the drawer says it, not "Claude Code 2".
	const duplicateLabel = duplicateOf
		? ( APPS.find( ( a ) => a.key === duplicateOf.key ) || {} ).label
		: '';

	return (
		<div className="saddle-wizard saddle-wizard--embedded">
			{ keys.error && (
				<Notice tone="danger" onDismiss={ keys.clearError }>
					{ keys.error }
				</Notice>
			) }

			{ /* ---------- An older key, or an error: no agent picker ---------- */ }
			{ 0 === step && (
				<div className="saddle-wizard__step" key="ready">
					{ duplicateOf && (
						<p className="saddle-wizard__lead">
							{ sprintf(
								/* translators: %s: agent name, such as Claude Code. */
								__( '%s already has a key.', 'saddle' ),
								duplicateLabel
							) }{ ' ' }
							{ duplicateOf.existing.last_used
								? __(
										'That connection has been used. Replacing its key stops the old one at once, then you paste the new setup into the agent. Add a separate connection only for a second computer.',
										'saddle'
								  )
								: __(
										'That connection was never used, so its setup probably didn’t finish. Replace its key to try again without leaving an extra key behind.',
										'saddle'
								  ) }
						</p>
					) }
					<div className="saddle-wizard__actions saddle-wizard__actions--start">
						{ duplicateOf && (
							<>
								<Button
									variant="primary"
									onClick={ replaceExisting }
									loading={ keys.busy }
									disabled={ keys.busy }
								>
									{ __(
										'Replace its key (recommended)',
										'saddle'
									) }
								</Button>
								<Button
									variant="secondary"
									onClick={ () =>
										createFresh( duplicateOf.key )
									}
									disabled={ keys.busy }
								>
									{ __( 'Add another connection', 'saddle' ) }
								</Button>
								<Button
									variant="ghost"
									onClick={ cancelDuplicate }
									disabled={ keys.busy }
								>
									{ __( 'Cancel', 'saddle' ) }
								</Button>
							</>
						) }
						{ ! duplicateOf && keys.error && (
							<>
								<Button
									variant="secondary"
									onClick={ () => {
										keys.clearError();
										pickByKey( app || presetApp );
									} }
								>
									{ __( 'Try again', 'saddle' ) }
								</Button>
								<Button variant="ghost" onClick={ backToPick }>
									{ __( 'Back', 'saddle' ) }
								</Button>
							</>
						) }
					</div>
				</div>
			) }

			{ /* ---------- A web agent can't reach this computer (P7) ---------- */ }
			{ 1 === step && activeApp && unreachable && ! activeApp.viaKey && (
				<div className="saddle-wizard__step" key="unreachable">
					<p className="saddle-wizard__lead">
						{ sprintf(
							/* translators: %s: agent name, such as ChatGPT. */
							__(
								'%s runs on its own servers, so it can’t reach a site on this computer. Try Claude Code, Cursor or Codex here, or connect once the site is online.',
								'saddle'
							),
							activeApp.label
						) }
					</p>
					<div className="saddle-wizard__actions">
						<Button variant="ghost" onClick={ backToPick }>
							{ __( 'Back', 'saddle' ) }
						</Button>
					</div>
				</div>
			) }

			{ /* ---------- The setup ---------- */ }
			{ 1 === step &&
				activeApp &&
				( cred || byAddress ) &&
				! ( unreachable && ! activeApp.viaKey ) && (
					<div className="saddle-wizard__step" key="setup">
						{ unreachable && (
							<p className="saddle-wizard__lead">
								{ sprintf(
									/* translators: %s: agent name, such as Claude. */
									__(
										'%s runs on its own servers, so it can’t reach a site on this computer.',
										'saddle'
									),
									activeApp.label
								) }{ ' ' }
								{ sprintf(
									/* translators: %s: agent name, such as Claude. */
									__(
										'The %s desktop app can reach it through a small bridge.',
										'saddle'
									),
									activeApp.label
								) }
							</p>
						) }
						{ /* The address path: this site's address, and while
						     sign-in is off (or was, here) the switch, the same
						     two as Agent setup's Connect directly. The agent's
						     own steps follow. */ }
						{ byAddress && oauthState && (
							<div className="saddle-wizard__direct">
								<SiteAddress />
								{ signInOff && oauthState.ready && (
									<p>
										{ sprintf(
											/* translators: %s: the agent name. */
											__(
												'%s signs in through your WordPress instead of a pasted key, and that sign-in is off. Turn it on, and the agent gets no access until you approve it here.',
												'saddle'
											),
											activeApp.label
										) }
									</p>
								) }
								{ ( signInOff || askedSignIn ) && (
									<SignInCard
										oauth={ oauthState }
										save={ onSignIn }
										advanced={ false }
									/>
								) }
							</div>
						) }
						<p className="saddle-wizard__lead">
							{ howFor( activeApp, mode, IS_LOCAL ) }
						</p>

						<div className="saddle-wizard__config">
							<CodeBlock
								dark
								copy={ false }
								label={
									byAddress
										? __(
												'Your connection address',
												'saddle'
										  )
										: sprintf(
												/* translators: %s: the connection label. */
												__(
													'Made for “%s” just now',
													'saddle'
												),
												cred.label
										  )
								}
								code={ config }
								// The owner's own copy of the text counts too.
								onCopy={ keys.keep }
							/>
							<Button
								variant="primary"
								className="saddle-wizard__copy"
								onClick={ () => {
									copyConfig( config );
									keys.keep();
								} }
							>
								{ configCopied
									? __( 'Copied', 'saddle' )
									: __( 'Copy setup', 'saddle' ) }
							</Button>
						</div>

						{ /* One click instead of a paste, for agents that install a
						     server from a link. Opening a link counts as copying:
						     the setup has left this page either way. */ }
						{ links.length > 0 && (
							<div className="saddle-wizard__install">
								<p className="saddle-wizard__hint">
									{ sprintf(
										/* translators: %s: the agent name. */
										__(
											'Or open %s with the server filled in, and confirm it there.',
											'saddle'
										),
										activeApp.label
									) }
								</p>
								{ links.map( ( link ) => (
									<Button
										key={ link.key }
										variant="secondary"
										size="sm"
										href={ link.href }
										onClick={ keys.keep }
									>
										{ link.label }
									</Button>
								) ) }
							</div>
						) }

						{ byAddress && activeApp.viaKey && (
							<p className="saddle-wizard__hint">
								{ __(
									'A key also works, including from a script.',
									'saddle'
								) }{ ' ' }
								<Button
									variant="link"
									onClick={ switchToKey }
									disabled={ keys.busy }
								>
									{ __( 'Use a key instead', 'saddle' ) }
								</Button>
							</p>
						) }
						{ ! byAddress &&
							activeApp.viaAddress &&
							'address' === modeFor( activeApp, true ) && (
								<p className="saddle-wizard__hint">
									{ __(
										'This agent can also connect with the address and a sign-in screen.',
										'saddle'
									) }{ ' ' }
									<Button
										variant="link"
										onClick={ switchToAddress }
									>
										{ __(
											'Use the address instead',
											'saddle'
										) }
									</Button>
								</p>
							) }

						{ IS_LOCAL && ! unreachable && (
							<p className="saddle-wizard__hint">
								{ __(
									'This site runs on a local address, so the agent must run on this same computer to reach it.',
									'saddle'
								) }
							</p>
						) }

						{ renderWaiting &&
							( ! byAddress || oauthState?.enabled ) &&
							renderWaiting( {
								app,
								appLabel: activeApp.label,
								keyId: cred ? `key:${ cred.uuid }` : null,
								connected: markConnected,
								onSlow: () => setPatienceUp( true ),
							} ) }

						{ /* Troubleshooting, once the wait has run long: only
						     the checks that matter for this path (R2). */ }
						{ patienceUp && (
							<SelfCheck
								app={ app }
								path={ mode }
								ssl={
									oauthState
										? !! oauthState.ssl
										: !! saddleData.ssl
								}
								local={ IS_LOCAL }
								permalinks={
									oauthState ? oauthState.permalinks : true
								}
								onUseKey={
									byAddress && activeApp.viaKey
										? switchToKey
										: null
								}
								onSkip={ exit }
							/>
						) }

						<div className="saddle-wizard__actions">
							<Button variant="ghost" onClick={ backToPick }>
								{ __( 'Back', 'saddle' ) }
							</Button>
						</div>
					</div>
				) }
		</div>
	);
}
