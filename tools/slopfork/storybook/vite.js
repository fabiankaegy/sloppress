/** Connects Vite to WordPress: the requests of stories, the modules of stories that nobody wrote, and changes. */

const { createHash } = require( 'crypto' );
const fs = require( 'fs' );
const path = require( 'path' );
const { toComponentCsf } = require( './components' );
const { toCsf } = require( './stories' );

const TYPES = { css: 'text/css', gif: 'image/gif', html: 'text/html', jpeg: 'image/jpeg', jpg: 'image/jpeg', js: 'text/javascript', json: 'application/json', map: 'application/json', mjs: 'text/javascript', mp3: 'audio/mpeg', mp4: 'video/mp4', png: 'image/png', svg: 'image/svg+xml', ttf: 'font/ttf', webm: 'video/webm', webp: 'image/webp', woff: 'font/woff', woff2: 'font/woff2' };
const PREFIX = '\0story:';
const MISSING = '\0missing:';

/**
 * Whether a request is from Storybook itself. For WordPress, all of them are from an administrator, so other
 * websites in the same browser must not send any, also not with a name that points to this computer.
 */
const isOwn = ( { host = '', 'sec-fetch-site': site } ) => /^(([\w-]+\.)*localhost|\d+(\.\d+){3}|\[[\da-f:]+\])(:\d+)?$/i.test( host ) && ( ! site || site === 'same-origin' || site === 'none' );

const readBody = async ( request ) => {
	const parts = [];
	for await ( const part of request ) {
		parts.push( part );
	}
	return Buffer.concat( parts );
};

/** Finds the file for an address, such as that of a script of WordPress or of an image of the theme. */
function findFile( { base, php: { config } }, address ) {
	const relative = path.posix.normalize( decodeURIComponent( address.slice( base.length ) ) );
	if ( ! TYPES[ path.extname( relative ).slice( 1 ) ] ) {
		return null;
	}
	const [ , place, rest ] = relative.match( /^\/wp-content\/(themes(?=\/)|)\/?(.*)$/ ) ?? [];
	const candidates = place ? config.themes.map( ( root ) => path.join( root, rest ) ) : rest ? [ path.join( config.content, rest ) ] : /^\/wp-(includes|admin)\//.test( relative ) ? [ path.join( config.core, relative ) ] : [];
	return candidates.find( ( file ) => fs.existsSync( file ) ) ?? null;
}

function wordpress( project ) {
	let isStatic = false;
	// The browser gets a story from an address, because a document needs one of its own.
	const stories = new Map();

	const handle = async ( request, response, next ) => {
		const [ address ] = request.url.split( '?' );
		if ( ! address.startsWith( `${ project.base }/` ) ) {
			return next();
		}
		if ( ! isOwn( request.headers ) ) {
			return void response.writeHead( 403 ).end( 'Only Storybook can use this.' );
		}
		try {
			const send = ( { status, headers, body } ) => {
				const { 'transfer-encoding': _, connection, ...rest } = headers;
				response.writeHead( status, rest ).end( body );
			};
			const file = findFile( project, address );
			if ( file ) {
				response.writeHead( 200, { 'Content-Type': TYPES[ path.extname( file ).slice( 1 ) ], 'Cache-Control': /\/wp-(includes|admin)\//.test( address ) ? 'max-age=3600' : 'no-cache' } );
				return void fs.createReadStream( file ).pipe( response );
			}
			const [ , view, id ] = address.match( /\/@story\/(\w+)(?:\/(\w+))?$/ ) ?? [];
			const headers = { host: request.headers.host, 'accept-language': 'en' };
			if ( view === 'add' ) {
				const body = await readBody( request );
				const key = createHash( 'sha256' ).update( body ).digest( 'hex' ).slice( 0, 16 );
				stories.set( key, JSON.parse( body ) );
				return void response.writeHead( 200, { 'Content-Type': 'application/json' } ).end( JSON.stringify( { id: key } ) );
			}
			if ( id ) {
				if ( ! stories.has( id ) ) {
					return void response.writeHead( 404 ).end( 'Load the story again.' );
				}
				return send( await project.render( view, stories.get( id ), headers ) );
			}
			if ( view ) {
				return send( await project.render( view, JSON.parse( await readBody( request ) ), headers ) );
			}
			// Such as a server function, or what the editor asks for.
			send( await project.php.request( { method: request.method, url: request.url, headers: { ...request.headers, 'accept-encoding': 'identity' }, body: request.method === 'GET' ? undefined : await readBody( request ) } ) );
		} catch ( error ) {
			response.writeHead( 500, { 'Content-Type': 'text/plain' } ).end( error.stack );
		}
	};

	return {
		name: 'wordpress-stories',
		enforce: 'pre',
		// Otherwise, Vite answers what the editor asks WordPress with `OPTIONS`: what someone is allowed to do.
		config: () => ( { server: { cors: false } } ),
		configResolved( { command, optimizeDeps } ) {
			isStatic = command === 'build';
			// Components of WordPress import what is not installed, and stories only need their names.
			optimizeDeps.entries = [];
		},
		configureServer( server ) {
			server.middlewares.use( handle );
			server.watcher.add( project.sources.map( ( { root } ) => root ) );
			const onChange = ( file ) => project.isSource( file ) && project.update( file );
			server.watcher.on( 'change', onChange ).on( 'add', onChange ).on( 'unlink', onChange );
			project.onUpdate( ( change ) => {
				for ( const [ id, module ] of server.moduleGraph.idToModuleMap ) {
					if ( ( id.startsWith( PREFIX ) || id === '\0wordpress-catalog' ) && change.isDefinition ) {
						server.moduleGraph.invalidateModule( module );
					}
				}
				server.ws.send( { type: 'custom', event: 'wordpress:change', data: change } );
			} );
		},
		/** The props of a component can be different after a change, and so its stories. */
		handleHotUpdate( { file, server } ) {
			const stories = server.moduleGraph.getModuleById( `${ PREFIX }${ file }.js` );
			if ( stories && file.endsWith( '.tsx' ) ) {
				server.moduleGraph.invalidateModule( stories );
			}
		},
		async resolveId( source, importer, options ) {
			if ( source === '@sloppress/storybook' ) {
				return path.join( __dirname, 'preview/reference.mjs' );
			}
			if ( source === 'virtual:wordpress-catalog' ) {
				return '\0wordpress-catalog';
			}
			if ( /block\.json$|\.(php|html|css)$|(?<!\.stories)\.tsx$/.test( source ) && /storybook-stories/.test( importer ) ) {
				const file = path.isAbsolute( source ) && fs.existsSync( source ) ? source : ( await this.resolve( source, importer, { ...options, skipSelf: true } ) )?.id;
				return file ? `${ PREFIX }${ file }.js` : null;
			}
			// In stories, a component is only a name. WordPress renders it, and the editor has its own copy.
			if ( importer && /\.stories\.[cm]?[jt]sx?$/.test( importer.split( '?' )[ 0 ] ) && source.startsWith( '.' ) ) {
				const target = ( await this.resolve( source, importer, { ...options, skipSelf: true } ) )?.id;
				const block = target && /\.php$|[\\/]block\.json$/.test( target );
				return block ? `\0reference:${ target }.js` : null;
			}
			if ( source === 'virtual:axe' ) {
				return '\0axe';
			}
			// Themes and plugins have not installed any of these.
			if ( /^(storybook|@storybook\/[^/]+|react|react-dom)(\/|$)/.test( source ) && importer?.startsWith( project.root + path.sep ) ) {
				const own = await this.resolve( source, importer, { ...options, skipSelf: true } );
				return own ?? this.resolve( source, path.join( __dirname, 'preview/reference.mjs' ), { ...options, skipSelf: true } );
			}
			// One component that imports what is not installed must not stop the build, or show its error in all others.
			if ( /^[@\w]/.test( source ) && importer?.startsWith( project.root + path.sep ) && ! importer.includes( 'node_modules' ) ) {
				return ( await this.resolve( source, importer, { ...options, skipSelf: true } ) ) ?? `${ MISSING }${ source }:${ importer.split( '?' )[ 0 ] }.js`;
			}
			return null;
		},
		/** Many projects have JSX in files that end in `.js`. */
		async transform( code, id ) {
			const [ file ] = id.split( '?' );
			if ( ! file.endsWith( '.js' ) || file.includes( 'node_modules' ) || ! file.startsWith( project.root + path.sep ) || ! /<[\w>]/.test( code ) ) {
				return null;
			}
			const { transformWithOxc } = await import( 'vite' );
			return transformWithOxc( code, file, { lang: 'jsx', jsx: { runtime: 'automatic' } } );
		},
		load( id ) {
			if ( id === '\0wordpress-catalog' ) {
				const { themeTitle, variations } = project.getCatalog();
				return `export default ${ JSON.stringify( { base: isStatic ? '.' + project.base : project.base, isStatic, hasVariations: Boolean( process.env.WP_STORYBOOK_VARIATIONS ), themeTitle, variations, languages: project.getLanguages(), error: project.getError() } ) };`;
			}
			if ( id === '\0axe' ) {
				const file = require.resolve( 'axe-core/axe.min.js', { paths: [ path.dirname( require.resolve( '@storybook/addon-a11y/package.json' ) ) ] } );
				return `export default ${ JSON.stringify( fs.readFileSync( file, 'utf8' ) ) };`;
			}
			if ( id.startsWith( MISSING ) ) {
				const [ , source, importer ] = id.slice( MISSING.length, -3 ).match( /^([^:]+):(.+)$/ );
				// Without what the file imports, the browser would stop before the error, and not say what is wrong.
				const names = [ ...fs.readFileSync( importer, 'utf8' ).matchAll( /\{([^{}]*)\}\s*from\s*['"]([^'"]+)['"]/g ) ].filter( ( match ) => match[ 2 ] === source ).flatMap( ( match ) => match[ 1 ].split( ',' ) ).map( ( name ) => name.trim().replace( /^type\s+/, '' ).split( /\s/ )[ 0 ] );
				const exported = [ ...new Set( names ) ].filter( ( name ) => name && name !== 'default' ).map( ( name ) => `missing as ${ name }` );
				return `const missing = null;\nexport { ${ [ 'missing as default', ...exported ].join( ', ' ) } };\nthrow new Error( ${ JSON.stringify( `The package ${ source } is not installed. Install it, and start Storybook again.` ) } );`;
			}
			if ( id.startsWith( PREFIX ) ) {
				const file = id.slice( PREFIX.length, -3 );
				const stories = project.getStories( file );
				if ( stories?.component ) {
					return toComponentCsf( stories );
				}
				return stories ? toCsf( stories, project.findStoriesFile( file ) ) : 'export default {};';
			}
			if ( id.startsWith( '\0reference:' ) ) {
				const file = id.slice( 11, -3 );
				const name = path.basename( file ) === 'block.json' ? JSON.parse( fs.readFileSync( file, 'utf8' ) ).name : null;
				const { meta } = project.getStories( file ) ?? {};
				return `import { reference } from '@sloppress/storybook';\nexport default reference( ${ JSON.stringify( name ?? 'core/block' ) }, ${ JSON.stringify( meta?.parameters.wordpress.pattern ?? null ) }, ${ JSON.stringify( meta ) } );`;
			}
			return null;
		},
	};
}

module.exports = { wordpress };
