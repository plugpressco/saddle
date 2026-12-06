/**
 * The logic behind Agent setup → What agents may do → Change tools, kept
 * apart from the markup so it can be tested on its own: which tools match a
 * search, how they group by area, what switching one changes, and the
 * counts on the Tools row.
 *
 * A tool is one entry of `GET capabilities`: `{ short, label, description,
 * category, ... }`.
 */

/**
 * Whether a tool matches a free-text search over its name, id and
 * description. An empty search matches every tool.
 *
 * @param {Object} tool  Tool.
 * @param {string} query Search text.
 * @return {boolean} Whether it matches.
 */
export function toolMatches( tool, query ) {
	const q = String( query || '' )
		.trim()
		.toLowerCase();
	if ( ! q ) {
		return true;
	}
	return [ tool.label, tool.short, tool.description ].some( ( text ) =>
		String( text || '' )
			.toLowerCase()
			.includes( q )
	);
}

/**
 * The tools that match a search, grouped by area. Areas sort by name with
 * `fallback` (tools with no area) last; tools sort by label inside an area.
 *
 * @param {Array}  tools    All tools.
 * @param {string} query    Search text.
 * @param {string} fallback Name for tools that have no area.
 * @return {Array<{category: string, tools: Array}>} Non-empty groups.
 */
export function groupTools( tools, query, fallback = 'Other' ) {
	const map = new Map();
	( tools || [] )
		.filter( ( t ) => toolMatches( t, query ) )
		.forEach( ( t ) => {
			const key = t.category || fallback;
			if ( ! map.has( key ) ) {
				map.set( key, [] );
			}
			map.get( key ).push( t );
		} );

	return [ ...map.entries() ]
		.map( ( [ category, list ] ) => ( {
			category,
			tools: [ ...list ].sort( ( a, b ) =>
				String( a.label ).localeCompare( String( b.label ) )
			),
		} ) )
		.sort( ( a, b ) => {
			if ( a.category === fallback || b.category === fallback ) {
				return a.category === fallback ? 1 : -1;
			}
			return a.category.localeCompare( b.category );
		} );
}

/**
 * The short names of the tools the owner has switched off.
 *
 * @param {Array} tools All tools.
 * @return {Set<string>} Short names.
 */
export const disabledSet = ( tools ) =>
	new Set(
		( tools || [] )
			.filter( ( t ) => false === t.enabled )
			.map( ( t ) => t.short )
	);

/**
 * The set after switching one tool, without touching the original.
 *
 * @param {Set<string>} set   Switched-off short names.
 * @param {string}      short Tool to flip.
 * @return {Set<string>} New set.
 */
export function flipTool( set, short ) {
	const next = new Set( set );
	if ( next.has( short ) ) {
		next.delete( short );
	} else {
		next.add( short );
	}
	return next;
}

/**
 * What each tool may do (#364): Allow, Ask first or Off.
 */
export const MODES = [ 'allow', 'ask', 'off' ];

/**
 * The modes a tool can take. Ask first is offered only for a tool that
 * changes something; a read tool is Allow or Off.
 *
 * @param {Object} tool Tool.
 * @return {string[]} Mode keys, in the order the menu lists them.
 */
export const modesFor = ( tool ) =>
	tool && tool.askable ? MODES : [ 'allow', 'off' ];

/**
 * A tool's mode as the server sent it. An older Core sends only `enabled`.
 *
 * @param {Object} tool Tool.
 * @return {string} Mode key.
 */
export function modeOf( tool ) {
	if ( tool && MODES.includes( tool.mode ) ) {
		return tool.mode;
	}
	return tool && false === tool.enabled ? 'off' : 'allow';
}

/**
 * Every tool's mode, by short name.
 *
 * @param {Array} tools All tools.
 * @return {Map<string,string>} Short name to mode.
 */
export const modeMap = ( tools ) =>
	new Map( ( tools || [] ).map( ( t ) => [ t.short, modeOf( t ) ] ) );

/**
 * The map after setting one tool, without touching the original.
 *
 * @param {Map<string,string>} map   Modes.
 * @param {string}             short Tool.
 * @param {string}             mode  New mode.
 * @return {Map<string,string>} New map.
 */
export function withMode( map, short, mode ) {
	const next = new Map( map );
	next.set( short, mode );
	return next;
}

/**
 * How many of the listed tools ask the owner first.
 *
 * @param {Array}              tools Listed tools.
 * @param {Map<string,string>} map   Modes.
 * @return {number} Count.
 */
export const askingCount = ( tools, map ) =>
	( tools || [] ).filter( ( t ) => 'ask' === map.get( t.short ) ).length;

/**
 * How many of the listed tools are on each mode, for the Tools row on Agent
 * setup ("Ask first: 12. Off: 3.").
 *
 * @param {Array} tools Listed tools (runnableTools()).
 * @return {{allow: number, ask: number, off: number}} Counts.
 */
export function modeCounts( tools ) {
	const counts = { allow: 0, ask: 0, off: 0 };
	( tools || [] ).forEach( ( t ) => {
		counts[ modeOf( t ) ] += 1;
	} );
	return counts;
}
