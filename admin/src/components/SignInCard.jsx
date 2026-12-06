/**
 * Sign-in for agents: the one control for OAuth on this site. It lives on
 * Agent setup, under Connect directly (#481; Settings → Advanced until
 * then). On or off, whether the site can do it yet, whether agents can
 * discover it, and the two registration switches all sit here. The
 * welcome's connect step shows the same switch, without the advanced
 * options (#483). Elsewhere only an owner's click turns it on: Connect
 * this site (#432) and the first step of an agent that connects no other
 * way.
 *
 * It draws no heading of its own (#293): what sign-in is sits behind the
 * "?" beside the switch.
 */
import { useState, useEffect, useCallback, useRef } from '@wordpress/element';
import {
	Switch,
	RowList,
	Row,
	Badge,
	HelpTip,
	Collapsible,
	Skeleton,
	Spinner,
	toast,
} from '@plugpress/ui';
import { __ } from '@wordpress/i18n';
import { api } from '../api';

/**
 * The state behind the card, shared with the Apps tab so the hint above the
 * app picker follows the switch.
 *
 * `set` takes settings another control already saved (Connect this site
 * turns sign-in on, #432); `reload` reads them again, as after the owner
 * comes back from Settings → Permalinks.
 *
 * @return {Object} `{ oauth, saving, error, save, set, reload }`.
 */
export function useOauthSettings() {
	const [ oauth, setOauth ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );

	const reload = useCallback( () => {
		api( 'oauth-settings' )
			.then( setOauth )
			.catch( () => setOauth( { enabled: false, ready: false } ) );
	}, [] );

	useEffect( reload, [ reload ] );

	const latest = useRef( null );
	latest.current = oauth;

	// The switch moves at once, like the Safety switches (R9): the
	// answer confirms it with "Saved." or puts it back with the error.
	const save = useCallback( ( changes ) => {
		const before = latest.current;
		setSaving( true );
		setError( '' );
		if ( before ) {
			setOauth( { ...before, ...changes } );
		}
		api( 'oauth-settings', { method: 'POST', data: changes } )
			.then( ( next ) => {
				setOauth( next );
				toast.success( __( 'Saved.', 'saddle' ) );
			} )
			.catch( ( err ) => {
				const message =
					err?.message ||
					__( 'Could not save that setting.', 'saddle' );
				setOauth( before );
				setError( message );
				toast.error( message );
			} )
			.finally( () => setSaving( false ) );
	}, [] );

	return { oauth, saving, error, save, set: setOauth, reload };
}

/**
 * What the discovery probe found, in the owner's language.
 *
 * 'slow' is called out separately because it fails identically to a missing
 * document from the agent's side, but for the opposite reason — the document is
 * there and correct, the site just answers too late — so the subfolder and
 * blocked-path advice below would send the owner chasing the wrong thing.
 *
 * @param {string} state Probe result: 'ok' | 'slow' | 'unreachable' | 'unknown'.
 * @return {string} Description for the Discoverable row.
 */
const DISCOVERY_NOTE = ( state ) => {
	if ( 'ok' === state ) {
		return __(
			'Agents can find this site’s sign-in details on their own.',
			'saddle'
		);
	}

	if ( 'slow' === state ) {
		return __(
			'This site answers too slowly for some agents. The sign-in details are correct, but ChatGPT gives up after a few seconds and reports that the site doesn’t support sign-in. A page cache or a faster host usually fixes it.',
			'saddle'
		);
	}

	return __(
		'Agents may not be able to find the sign-in details automatically. This usually means WordPress lives in a subfolder, or your host blocks addresses starting with a dot. Most agents will still connect; ChatGPT may not.',
		'saddle'
	);
};

const DISCOVERY_BADGE = ( state ) => {
	if ( 'ok' === state ) {
		return __( 'Yes', 'saddle' );
	}

	if ( 'slow' === state ) {
		return __( 'Too slow', 'saddle' );
	}

	return __( 'Maybe not', 'saddle' );
};

/**
 * A row label with its long explanation behind a "?".
 *
 * @param {Object} props
 * @param {*}      props.children The label.
 * @param {*}      props.help     The explanation.
 */
const Labelled = ( { children, help } ) => (
	<span className="saddle-signin__label">
		{ children }
		<HelpTip>{ help }</HelpTip>
	</span>
);

/**
 * @param {Object}   props
 * @param {Object}   props.oauth    The settings from useOauthSettings().
 * @param {Function} props.save     Saves `{ enabled, dcr, cimd }` changes.
 * @param {boolean}  props.advanced Show the advanced options once sign-in
 *                                  is on (Agent setup); the welcome leaves
 *                                  them out.
 */
export default function SignInCard( { oauth, save, advanced = true } ) {
	// Until the setting arrives, the row says nothing it doesn't know: no
	// "Off" and no switch, a placeholder and a spinner instead (R3).
	let state = null;
	if ( ! oauth ) {
		state = <Skeleton height={ 10 } width="40%" />;
	} else if ( ! oauth.ready ) {
		state = oauth.permalinks
			? __( 'Needs HTTPS first.', 'saddle' )
			: __(
					'Needs pretty permalinks: Settings → Permalinks, anything but Plain.',
					'saddle'
			  );
	} else if ( oauth.enabled ) {
		state = __( 'On. You approve each agent.', 'saddle' );
	} else {
		state = __( 'Off', 'saddle' );
	}

	return (
		<div className="saddle-section saddle-signin">
			<RowList>
				<Row
					title={
						<Labelled
							help={ __(
								'With this on, an agent needs only this site’s address. It opens your browser and you approve it here, like “Sign in with Google”. Claude, ChatGPT, Claude Code, Codex, Cursor, VS Code and Gemini CLI connect this way, and ChatGPT connects no other way. Pasted keys keep working.',
								'saddle'
							) }
						>
							{ __( 'Let agents sign in', 'saddle' ) }
						</Labelled>
					}
					description={ state }
					actions={
						oauth ? (
							<Switch
								id="saddle-oauth-switch"
								checked={ !! oauth.enabled }
								disabled={ ! oauth.ready }
								onChange={ () =>
									save( { enabled: ! oauth.enabled } )
								}
								// The visible label, so speech input can say it.
								aria-label={ __(
									'Let agents sign in',
									'saddle'
								) }
							/>
						) : (
							<Spinner label={ __( 'Loading', 'saddle' ) } />
						)
					}
				/>
			</RowList>

			{ advanced && oauth?.enabled && (
				<Collapsible
					className="saddle-signin__advanced"
					trigger={ __( 'Advanced sign-in options', 'saddle' ) }
				>
					<RowList>
						<Row
							title={
								<Labelled
									help={ DISCOVERY_NOTE( oauth.discovery ) }
								>
									{ __( 'Discoverable', 'saddle' ) }
								</Labelled>
							}
							actions={
								<Badge
									tone={
										'ok' === oauth.discovery
											? undefined
											: 'warning'
									}
								>
									{ DISCOVERY_BADGE( oauth.discovery ) }
								</Badge>
							}
						/>
						<Row
							title={
								<Labelled
									help={ __(
										'Needed to connect by address. An agent that registers still cannot do anything until you approve it on screen.',
										'saddle'
									) }
								>
									{ __(
										'Let agents register themselves',
										'saddle'
									) }
								</Labelled>
							}
							actions={
								<Switch
									checked={ !! oauth.dcr }
									onChange={ () =>
										save( { dcr: ! oauth.dcr } )
									}
									aria-label={ __(
										'Let agents register themselves',
										'saddle'
									) }
								/>
							}
						/>
						<Row
							title={
								<Labelled
									help={ __(
										'When an agent identifies itself by web address, SaddleWP fetches that address to confirm it vouches for the agent. Turning this off means every agent shows as unverified.',
										'saddle'
									) }
								>
									{ __( 'Check agent identity', 'saddle' ) }
								</Labelled>
							}
							actions={
								<Switch
									checked={ !! oauth.cimd }
									onChange={ () =>
										save( { cimd: ! oauth.cimd } )
									}
									aria-label={ __(
										'Check agent identity',
										'saddle'
									) }
								/>
							}
						/>
					</RowList>
				</Collapsible>
			) }
		</div>
	);
}
