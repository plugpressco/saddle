/**
 * Settings (#285; a sidebar since #517). What Saddle works with and the
 * plumbing; every control over agents is on Agent setup since #481.
 *
 * One section at a time beside a white panel sidebar, the one a module page
 * has (Fahim picked it, then: "dont add multi section and make clutter
 * free"). Each section is one card, with no heading over it: the sidebar
 * names it. The sections, in order:
 *
 * - Integrations: what Saddle found on this site (a plugin or add-on whose
 *   tools agents can use, with its tool count) and the accounts (outside
 *   services with a key, such as Unsplash; #369, the Services page until
 *   then), in one list. Another developer's plugin that adds tools keeps its
 *   switch under it, drawn only when one is installed.
 * - Each add-on's section (`saddle.admin.settingsCards`, v1 tabs), such as
 *   Saddle Pro's license: screens.jsx draws those.
 * - Memory: the memory limits and the recent-changes list, one form.
 * - Connection check: the server check and the request recording. They run
 *   only while this section is open: the check calls the site back, which on
 *   a one-request-at-a-time server would hold the rest of the page.
 *
 * "Run setup again" is a quiet link at the end of the sidebar.
 */
import { Row, RowList } from '@plugpress/ui';
import { __, sprintf } from '@wordpress/i18n';
import { saddleData } from '../api';
import { worksWith } from '../home-logic';
import { findArea, withArg } from '../routes';
import { toolCount } from '../services-logic';
import { NavIcon } from '../icons/iconoir';
import SettingsForm from './SettingsForm';
import ConnectionHealth from './ConnectionHealth';
import McpDiagnostics from './McpDiagnostics';
import { AccountRow, AddonSwitches, switchable, useServices } from './Services';

// The memory limits and the recent-changes list, from the settings schema.
const MEMORY_KEYS = [
	'memory_max_entries',
	'memory_core_budget',
	'memory_recent_changes',
	'memory_recent_limit',
];

/**
 * Saddle's own sections, in order. The add-ons' sections go after the first
 * (settings-sections.js).
 *
 * @return {Array} `[ { key, label, icon } ]`.
 */
export function coreSettingsSections() {
	return [
		{
			key: 'integrations',
			label: __( 'Integrations', 'saddle' ),
			icon: 'plug-type-a',
		},
		{ key: 'memory', label: __( 'Memory', 'saddle' ), icon: 'brain' },
		{
			key: 'check',
			label: __( 'Connection check', 'saddle' ),
			icon: 'activity',
		},
	];
}

/**
 * The sidebar's last line: first run, opened again on Overview.
 *
 * @return {?Element} The link, or null without an Overview page.
 */
export function SetupAgainLink() {
	const home = findArea( saddleData.areas, 'home' );
	if ( ! home ) {
		return null;
	}
	return (
		<a
			className="saddle-sections__item saddle-sections__item--quiet"
			href={ withArg( home.url, 'setup', '1' ) }
		>
			<NavIcon name="refresh" />
			<span>{ __( 'Run setup again', 'saddle' ) }</span>
		</a>
	);
}

/**
 * Integrations: the plugins Saddle found and the accounts, one list.
 */
function Integrations() {
	const services = useServices();
	if ( null === services.records ) {
		return <RowList loading loadingRows={ 3 } />;
	}
	const addons = switchable( services.records );
	// A plugin with a switch is listed under its switch, not twice.
	const found = worksWith(
		services.records,
		addons.map( ( r ) => r.key )
	);
	const accounts = services.records.filter( ( r ) => 'account' === r.kind );

	return (
		<>
			{ found.length + accounts.length > 0 && (
				<RowList>
					{ found.map( ( r ) => (
						<Row
							key={ r.key }
							title={ r.name }
							description={ toolCount( r ) }
						/>
					) ) }
					{ accounts.map( ( r ) => (
						<AccountRow
							key={ r.key }
							record={ r }
							onSaved={ services.update }
						/>
					) ) }
				</RowList>
			) }
			{ addons.length > 0 && (
				<div className="saddle-integrations__group">
					<h3 className="saddle-integrations__title">
						{ sprintf(
							/* translators: %d: number of plugins. */
							__( 'Plugins that add tools (%d)', 'saddle' ),
							addons.length
						) }
					</h3>
					<AddonSwitches
						records={ addons }
						onChanged={ services.update }
					/>
				</div>
			) }
		</>
	);
}

/**
 * One of Saddle's own sections.
 *
 * @param {Object} props
 * @param {string} props.section `integrations`, `memory` or `check`.
 */
export default function SettingsPage( { section } ) {
	if ( 'memory' === section ) {
		return (
			<SettingsForm
				scope="saddle"
				screen="settings/general"
				keys={ MEMORY_KEYS }
				bare
			/>
		);
	}
	if ( 'check' === section ) {
		return (
			<div className="saddle-adv saddle-adv__check">
				<ConnectionHealth />
				<McpDiagnostics />
			</div>
		);
	}
	return <Integrations />;
}
