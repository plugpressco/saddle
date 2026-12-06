/**
 * Settings — one page, no tabs (#285). What Saddle works with and the
 * plumbing; every control over agents is on Agent setup since #481.
 *
 * - Integrations: what Saddle found on this site (a plugin or add-on whose
 *   tools agents can use, with its tool count), Accounts (outside services
 *   with a key, such as Unsplash; #369, the Services page until then) and
 *   the plugins that add tools (only when another developer's is
 *   installed). `&section=services` (the old Services page's address)
 *   brings Accounts into view.
 * - The add-ons' sections (`saddle.admin.settingsCards`, v1 tabs).
 * - Advanced, folded: memory limits, recent changes, the connection check.
 *   The connection check runs only once opened: it calls the site back,
 *   which on a one-request-at-a-time server would hold the rest of the page.
 */
import { useState, useEffect } from '@wordpress/element';
import { Collapsible, Row, RowList } from '@plugpress/ui';
import { __, sprintf } from '@wordpress/i18n';
import { worksWith } from '../home-logic';
import { toolCount } from '../services-logic';
import SectionHeader from './SectionHeader';
import SettingsForm from './SettingsForm';
import ConnectionHealth from './ConnectionHealth';
import McpDiagnostics from './McpDiagnostics';
import { Accounts, AddonSwitches, switchable, useServices } from './Services';

/**
 * Whether the address asks for a section (`&section=services`).
 *
 * @param {string} name Section name.
 * @return {boolean} True when `section` names it.
 */
const wantsSection = ( name ) =>
	name === new URLSearchParams( window.location.search ).get( 'section' );

// The memory limits and the recent-changes list, from the settings schema.
const MEMORY_KEYS = [ 'memory_max_entries', 'memory_core_budget' ];
const RECENT_KEYS = [ 'memory_recent_changes', 'memory_recent_limit' ];

/**
 * @param {Object} props
 * @param {*}      props.children Sections other plugins add, before Advanced.
 */
export default function SettingsPage( { children } ) {
	const [ servicesAsked ] = useState( () => wantsSection( 'services' ) );
	const services = useServices();
	const addons = switchable( services.records );
	// A plugin with a switch is listed under its switch, not twice.
	const found = worksWith(
		services.records,
		addons.map( ( r ) => r.key )
	);
	// The connection check mounts when first opened and stays after.
	const [ checkOpened, setCheckOpened ] = useState( false );

	// Bring Accounts into view. The add-ons' sections load their own data
	// and grow, so the jump repeats as the page settles, as Agent does for an
	// anchor.
	useEffect( () => {
		if ( ! servicesAsked ) {
			return undefined;
		}
		const timers = [ 0, 400, 1200 ].map( ( delay ) =>
			setTimeout( () => {
				const el = document.getElementById( 'accounts' );
				if ( el ) {
					el.scrollIntoView( { block: 'start' } );
				}
			}, delay )
		);
		return () => timers.forEach( clearTimeout );
	}, [ servicesAsked ] );

	return (
		<>
			<section className="saddle-section saddle-integrations">
				<SectionHeader title={ __( 'Integrations', 'saddle' ) } />
				{ found.length > 0 && (
					<div className="saddle-integrations__group">
						<h3 className="saddle-integrations__title">
							{ __( 'Found on this site', 'saddle' ) }
						</h3>
						<RowList>
							{ found.map( ( r ) => (
								<Row
									key={ r.key }
									title={ r.name }
									description={ toolCount( r ) }
								/>
							) ) }
						</RowList>
					</div>
				) }
				<Accounts
					records={ services.records }
					onChanged={ services.update }
				/>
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
			</section>

			{ children }

			<section className="saddle-section">
				<SectionHeader title={ __( 'Advanced', 'saddle' ) } />
				<div className="saddle-adv">
					<Collapsible trigger={ __( 'Memory limits', 'saddle' ) }>
						<SettingsForm
							scope="saddle"
							screen="settings/general"
							keys={ MEMORY_KEYS }
							bare
						/>
					</Collapsible>
					<Collapsible trigger={ __( 'Recent changes', 'saddle' ) }>
						<SettingsForm
							scope="saddle"
							screen="settings/general"
							keys={ RECENT_KEYS }
							bare
						/>
					</Collapsible>
					<Collapsible
						trigger={ __( 'Connection check', 'saddle' ) }
						onOpenChange={ ( open ) =>
							open && setCheckOpened( true )
						}
					>
						{ checkOpened && (
							<div className="saddle-adv__check">
								<ConnectionHealth />
								<McpDiagnostics />
							</div>
						) }
					</Collapsible>
				</div>
			</section>
		</>
	);
}
