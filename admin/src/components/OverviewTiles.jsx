/**
 * Overview's tiles (#511, Fahim's pick C on 2026-12-16): Agents, then one per
 * add-on. Each is a white block with its name and one action on top, its main
 * number big, a small chart, and one line at its foot.
 *
 * An add-on's tile draws what it gave through `saddle_addons`: a number and
 * its label, or a score as a ring; its last days as a line; a note. An older
 * add-on that gave only its status line gets that line alone.
 */
import { Button, Skeleton, StatusDot } from '@plugpress/ui';
import { __, _n, sprintf } from '@wordpress/i18n';
import { shortWhen } from '../activity-format';
import { dayCounts, dayNames, linePoints } from '../home-logic';
import { AppLogo, appKeyFromLabel } from './icons';

// A module's state, when it asks for the owner, as words beside a dot.
const STATE_WORD = {
	'needs-setup': __( 'Set up', 'saddle' ),
	attention: __( 'Check', 'saddle' ),
	off: __( 'Off', 'saddle' ),
};

// The most agents the Agents tile names; the rest are a count.
const AGENTS_SHOWN = 3;

/**
 * A tile: its name, an optional action on the right, then its parts.
 *
 * @param {Object} props
 * @param {string} props.title     The tile's name.
 * @param {*}      props.action    Optional action beside the name.
 * @param {string} props.className Optional extra class.
 * @param {*}      props.children  The tile's parts.
 */
export function Tile( { title, action, className = '', children } ) {
	return (
		<section className={ `saddle-home-tile ${ className }`.trim() }>
			<div className="saddle-home-tile__head">
				<h2 className="saddle-home-tile__title">{ title }</h2>
				{ action }
			</div>
			{ children }
		</section>
	);
}

/**
 * A big number with its label beside it.
 *
 * @param {Object} props
 * @param {number} props.value The number.
 * @param {string} props.label What it counts.
 */
function Figure( { value, label } ) {
	return (
		<p className="saddle-home-tile__figure">
			<span className="saddle-home-tile__number">
				{ value.toLocaleString() }
			</span>
			{ label && (
				<span className="saddle-home-tile__label">{ label }</span>
			) }
		</p>
	);
}

/**
 * A score out of 100 as a ring, with the score in words and a label.
 *
 * @param {Object} props
 * @param {number} props.score From 0 to 100.
 * @param {string} props.label One short line under the score.
 */
function Score( { score, label } ) {
	const r = 26;
	const around = 2 * Math.PI * r;
	return (
		<div className="saddle-home-tile__score">
			<svg
				width="64"
				height="64"
				viewBox="0 0 64 64"
				className="saddle-home-tile__ring"
				aria-hidden="true"
			>
				<circle
					cx="32"
					cy="32"
					r={ r }
					className="saddle-ring__track"
				/>
				<circle
					cx="32"
					cy="32"
					r={ r }
					className="saddle-ring__value"
					strokeDasharray={ `${ ( ( score / 100 ) * around ).toFixed(
						1
					) } ${ around.toFixed( 1 ) }` }
					transform="rotate(-90 32 32)"
				/>
				<text x="32" y="37" textAnchor="middle">
					{ score }
				</text>
			</svg>
			<span className="saddle-home-tile__score-text">
				<strong>
					{ sprintf(
						/* translators: %s: a score, such as 69. */
						__( 'Score %s of 100', 'saddle' ),
						score.toLocaleString()
					) }
				</strong>
				{ label && <span>{ label }</span> }
			</span>
		</div>
	);
}

/**
 * The last days as a line with a soft area under it.
 *
 * @param {Object}   props
 * @param {number[]} props.trend The values, oldest first.
 */
function Line( { trend } ) {
	const points = linePoints( trend, 220, 56 );
	if ( ! points ) {
		return null;
	}
	return (
		<svg
			className="saddle-home-tile__line"
			viewBox="0 0 220 56"
			preserveAspectRatio="none"
			role="img"
			aria-label={ sprintf(
				/* translators: 1: how many days, 2: the values, oldest first, such as "3, 0, 12". */
				__( 'The last %1$s days: %2$s', 'saddle' ),
				trend.length.toLocaleString(),
				trend.map( ( v ) => v.toLocaleString() ).join( ', ' )
			) }
		>
			<polygon
				className="saddle-line__area"
				points={ `0,56 ${ points } 220,56` }
			/>
			<polyline className="saddle-line__stroke" points={ points } />
		</svg>
	);
}

/**
 * One bar per day for the last seven days, today last. Each bar's tooltip
 * says its day and count; the whole reads as one sentence to a screen reader.
 *
 * @param {Object}   props
 * @param {number[]} props.counts Seven counts, oldest first.
 */
function Bars( { counts } ) {
	const names = dayNames();
	const max = Math.max( 1, ...counts );
	const said = counts.map( ( n, i ) =>
		sprintf(
			/* translators: 1: a day, such as Mon or Today, 2: how many changes agents made that day. */
			_n( '%1$s: %2$s change', '%1$s: %2$s changes', n, 'saddle' ),
			names[ i ],
			n.toLocaleString()
		)
	);
	return (
		<div
			className="saddle-home-tile__bars"
			role="img"
			aria-label={ said.join( ', ' ) }
		>
			{ counts.map( ( n, i ) => (
				<span
					key={ i }
					title={ said[ i ] }
					className={ n ? 'is-on' : '' }
					style={ {
						height: n
							? `${ Math.max(
									8,
									Math.round( ( n / max ) * 100 )
							  ) }%`
							: undefined,
					} }
				/>
			) ) }
		</div>
	);
}

/**
 * The Agents tile: the changes agents made this week, a bar per day, then
 * who worked here and when. While nothing is connected, the way to connect
 * an agent. Agents that work through the Saddle account are not listed one
 * by one: the account's line stands for them.
 *
 * @param {Object}   props
 * @param {boolean}  props.connected Whether any agent or the account is
 *                                   connected.
 * @param {Array}    props.agents    From agentsByLastWork().
 * @param {?Object}  props.week      `{ changes, blocked, times }`, null while
 *                                   it loads.
 * @param {boolean}  props.account   Whether the Saddle account is connected.
 * @param {Function} props.onManage  Opens Agent setup.
 * @param {Function} props.onConnect Opens Agent setup's steps.
 */
export function AgentsTile( {
	connected,
	agents,
	week,
	account,
	onManage,
	onConnect,
} ) {
	const title = __( 'Agents', 'saddle' );

	if ( ! connected ) {
		return (
			<Tile title={ title }>
				<p className="saddle-home-tile__fact">
					{ __( 'No agent is connected yet.', 'saddle' ) }
				</p>
				<div className="saddle-home-tile__foot">
					<Button variant="primary" size="sm" onClick={ onConnect }>
						{ __( 'Connect an agent', 'saddle' ) }
					</Button>
				</div>
			</Tile>
		);
	}

	const counted =
		week &&
		Number.isInteger( week.changes ) &&
		Number.isInteger( week.blocked );
	const more = agents.length - AGENTS_SHOWN;

	return (
		<Tile
			title={ title }
			action={
				<Button variant="link" size="sm" onClick={ onManage }>
					{ __( 'Manage', 'saddle' ) }
				</Button>
			}
		>
			{ null === week && <Skeleton height={ 34 } width={ 180 } /> }
			{ counted && (
				<>
					<Figure
						value={ week.changes }
						label={ [
							_n(
								'change this week',
								'changes this week',
								week.changes,
								'saddle'
							),
							sprintf(
								/* translators: %s: how many attempts Saddle blocked in the last 7 days. */
								__( '%s blocked', 'saddle' ),
								week.blocked.toLocaleString()
							),
						].join( ' · ' ) }
					/>
					<Bars counts={ dayCounts( week.times ) } />
				</>
			) }
			{ agents.length > 0 && (
				<ul className="saddle-home-tile__agents">
					{ agents.slice( 0, AGENTS_SHOWN ).map( ( agent ) => (
						<li key={ agent.id || agent.name }>
							<AppLogo
								app={
									agent.app || appKeyFromLabel( agent.name )
								}
							/>
							<span className="saddle-home-tile__agent">
								{ agent.name }
							</span>
							{ agent.last > 0 && (
								<span className="saddle-home-tile__when">
									{ shortWhen(
										new Date( agent.last * 1000 )
									) }
								</span>
							) }
						</li>
					) ) }
					{ more > 0 && (
						<li className="saddle-home-tile__more">
							{ sprintf(
								/* translators: %s: how many more agents are connected. */
								_n(
									'and %s more',
									'and %s more',
									more,
									'saddle'
								),
								more.toLocaleString()
							) }
						</li>
					) }
				</ul>
			) }
			{ account && (
				<p className="saddle-home-tile__note">
					<StatusDot tone="success" />
					{ __( 'Your Saddle account is connected.', 'saddle' ) }
				</p>
			) }
		</Tile>
	);
}

/**
 * An add-on's tile: what it gave through `saddle_addons`, and Open.
 *
 * @param {Object} props
 * @param {Object} props.addon From addonRows().
 */
export function AddonCard( { addon } ) {
	const state = STATE_WORD[ addon.state ];
	const hasScore = Number.isInteger( addon.score );
	const hasNumber = ! hasScore && Number.isInteger( addon.number );

	return (
		<Tile
			title={ addon.title }
			action={
				addon.url ? (
					<Button
						variant="link"
						size="sm"
						href={ addon.url }
						aria-label={ sprintf(
							/* translators: %s: an add-on's name, such as "Analytics". */
							__( 'Open %s', 'saddle' ),
							addon.title
						) }
					>
						{ __( 'Open', 'saddle' ) }
					</Button>
				) : undefined
			}
		>
			{ state && (
				<span className="saddle-home-tile__state">
					<StatusDot
						tone={ 'off' === addon.state ? 'neutral' : 'warning' }
					/>
					{ state }
				</span>
			) }
			{ hasScore && (
				<Score score={ addon.score } label={ addon.label } />
			) }
			{ hasNumber && (
				<Figure value={ addon.number } label={ addon.label } />
			) }
			{ ! hasScore && ! hasNumber && addon.line && (
				<p className="saddle-home-tile__fact">{ addon.line }</p>
			) }
			{ addon.trend && <Line trend={ addon.trend } /> }
			{ addon.note && (
				<p className="saddle-home-tile__foot saddle-home-tile__note">
					{ addon.note }
				</p>
			) }
		</Tile>
	);
}
