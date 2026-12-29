/**
 * Settings' sidebar as plain logic (#517): which sections it lists and which
 * one is open. No React, no network.
 *
 * Settings shows one section at a time beside a white panel, the one a
 * module page has: Saddle's own sections, with each add-on's section (a
 * settings card, or a v1 tab) after the first, in the add-ons' order. The
 * open section is in the address as `&section=`.
 */

// Old addresses for what is now Integrations: Services was a page of its
// own until #369, and `&section=services` brought its accounts into view.
const ALIASES = { services: 'integrations', accounts: 'integrations' };

/**
 * A section key from an add-on's id: lower case letters, digits, `-` and
 * `_`, as an address argument keeps it.
 *
 * @param {*} id The id.
 * @return {string} The key, or ''.
 */
const keyOf = ( id ) =>
	String( id || '' )
		.toLowerCase()
		.replace( /[^a-z0-9_-]/g, '' );

/**
 * A name for an add-on's section that gives none, from its id: `license`
 * reads "License". Cards needed no name before Settings had a sidebar, so an
 * older add-on would otherwise lose its section.
 *
 * @param {*} id The id.
 * @return {string} The name, or ''.
 */
const nameOf = ( id ) => {
	const words = keyOf( id ).replace( /[-_]+/g, ' ' ).trim();
	return words.charAt( 0 ).toUpperCase() + words.slice( 1 );
};

/**
 * The sidebar's items.
 *
 * @param {Array} core  Saddle's sections, in order: `[ { key, label, icon } ]`.
 *                      The first stays first; the add-ons come after it.
 * @param {Array} cards Add-on sections from `saddle.admin.settingsCards`. A
 *                      card's key is its `section` (the name the address
 *                      uses), or its `id`.
 * @param {Array} tabs  Add-on sections from `saddle.admin.tabs` (v1), keyed
 *                      the same way.
 * @return {Array} `[ { key, label, icon, kind, source } ]`; `kind` is `core`,
 *         `card` or `tab`, `source` the add-on's entry. A key is used once.
 */
export function settingsSections( core, cards, tabs ) {
	const list = Array.isArray( core ) ? core.filter( Boolean ) : [];
	const added = [
		...( Array.isArray( cards ) ? cards : [] ).map( ( c ) => ( {
			key: keyOf( c && ( c.section || c.id ) ),
			label: ( c && ( c.title || c.label || nameOf( c.id ) ) ) || '',
			icon: ( c && c.icon ) || 'settings',
			kind: 'card',
			source: c,
		} ) ),
		...( Array.isArray( tabs ) ? tabs : [] ).map( ( t ) => ( {
			key: keyOf( t && ( t.section || t.id ) ),
			label: ( t && t.label ) || '',
			icon: ( t && t.icon ) || 'settings',
			kind: 'tab',
			source: t,
		} ) ),
	];
	const ordered = [
		...list.slice( 0, 1 ).map( ( s ) => ( { ...s, kind: 'core' } ) ),
		...added,
		...list.slice( 1 ).map( ( s ) => ( { ...s, kind: 'core' } ) ),
	];
	const seen = new Set();
	return ordered.filter( ( s ) => {
		if ( ! s.key || ! s.label || seen.has( s.key ) ) {
			return false;
		}
		seen.add( s.key );
		return true;
	} );
}

/**
 * The open section: the one the address names, an old name for one, or the
 * first.
 *
 * @param {Array}  sections From settingsSections().
 * @param {string} wanted   `&section=` from the address.
 * @return {string} A key from the list, or '' when it is empty.
 */
export function openSection( sections, wanted ) {
	const list = Array.isArray( sections ) ? sections : [];
	const raw = keyOf( wanted );
	const key = Object.prototype.hasOwnProperty.call( ALIASES, raw )
		? ALIASES[ raw ]
		: raw;
	if ( list.some( ( s ) => s.key === key ) ) {
		return key;
	}
	return list.length ? list[ 0 ].key : '';
}
