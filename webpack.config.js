/**
 * Webpack config for the admin bundle: wp-scripts' default, with one change.
 *
 * React's JSX runtime (`react/jsx-runtime`, imported by @plugpress/ui) is
 * loaded from WordPress's `react-jsx-runtime` script (global
 * `ReactJSXRuntime`, in core since 6.6) instead of being bundled. A bundled
 * copy reads React 18's private internals and breaks when WordPress moves to
 * a newer React; Plugin Check reports it as `inlined_react_jsx_runtime`.
 * wp-scripts 27.9 (dependency extraction 5.9) does not do this on its own,
 * so its DependencyExtractionWebpackPlugin is swapped for one that maps the
 * two runtime requests and leaves every other request to the defaults.
 *
 * wp-scripts uses this file automatically for `npm run build` and
 * `npm run start`. The zip never ships it (Gruntfile.js).
 */
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

const JSX_RUNTIME_REQUESTS = [ 'react/jsx-runtime', 'react/jsx-dev-runtime' ];

const isJsxRuntime = ( request ) => JSX_RUNTIME_REQUESTS.includes( request );

module.exports = {
	...defaultConfig,
	plugins: defaultConfig.plugins.map( ( plugin ) => {
		if ( plugin.constructor.name !== 'DependencyExtractionWebpackPlugin' ) {
			return plugin;
		}
		// Same class and same options as the default instance, plus the
		// two mappings. Returning undefined hands a request to the defaults.
		return new plugin.constructor( {
			...plugin.options,
			requestToExternal: ( request ) =>
				isJsxRuntime( request ) ? 'ReactJSXRuntime' : undefined,
			requestToHandle: ( request ) =>
				isJsxRuntime( request ) ? 'react-jsx-runtime' : undefined,
		} );
	} ),
};
