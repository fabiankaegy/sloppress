#!/usr/bin/env node

/** Builds the script `wp-react-server`, which continues in the browser what PHP rendered, and the one that waits for it. */

const path = require( 'path' );

const rootDir = path.resolve( __dirname, '../../..' );
const globals = {
	react: 'React',
	'react-dom': 'ReactDOM',
	'react-dom/client': 'ReactDOM',
};

async function build( input, name ) {
	const { rolldown } = await import( path.join( rootDir, 'gutenberg/packages/wp-build/node_modules/rolldown/dist/index.mjs' ) );
	const bundle = await rolldown( {
		input: path.join( __dirname, input ),
		platform: 'browser',
		logLevel: 'warn',
		transform: {
			define: {
				'process.env.NODE_ENV': '"production"',
				__webpack_require__: 'window.__wpReactRequire',
				__webpack_chunk_load__: 'window.__wpReactLoad',
			},
		},
		plugins: [
			{
				name: 'globals',
				resolveId: ( source ) => ( globals[ source ] ? `\0${ source }` : null ),
				load: ( id ) => ( id.startsWith( '\0' ) && globals[ id.slice( 1 ) ] ? { code: `module.exports = window.${ globals[ id.slice( 1 ) ] };`, moduleType: 'js' } : null ),
			},
		],
	} );
	for ( const minify of [ false, true ] ) {
		await bundle.write( {
			format: 'iife',
			name: 'wp.reactServer',
			extend: true,
			minify,
			file: path.join( rootDir, `src/wp-includes/js/dist/${ name }${ minify ? '.min' : '' }.js` ),
		} );
	}
	await bundle.close();
}

Promise.all( [ build( 'runtime.js', 'react-server' ), build( 'events.js', 'react-server-events' ) ] ).catch( ( error ) => {
	console.error( error );
	process.exit( 1 );
} );
