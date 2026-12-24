/** The project that Storybook shows: its builds, its PHP, and what is in it. All parts of Storybook share one. */

const { createRequire } = require( 'module' );
const fs = require( 'fs' );
const path = require( 'path' );
const { parseArgs } = require( 'util' );
const { startPhp } = require( './php' );
const { findProject, readJson } = require( './sources' );
const { watchBuild } = require( './watch-build' );
const { createBlockStories, createErrorStories, createPatternStories, createStyleStories, createTemplateStories, toExport, toTitle } = require( './stories' );

const BASE = '/wordpress';
const IS_IGNORED = /[\\/](node_modules|vendor|\.git)[\\/]/;
const IS_BUILT = /[\\/](build|dist)[\\/]/;
const EMPTY_CATALOG = { blocks: {}, colors: [], icons: [], images: [], parts: [], patterns: [], styles: [], templates: [], variations: {} };

/** Loads a file of the build for React components. It is next to this folder, or a package that the project has installed. */
function requireReact( directory, file ) {
	const own = path.join( __dirname, '../react' );
	return require( fs.existsSync( path.join( own, 'build.js' ) ) ? path.join( own, file ) : createRequire( path.join( directory, 'package.json' ) ).resolve( `@sloppress/react/${ file }.js` ) );
}

/**
 * Finds the apps with React components that render in PHP, in the script that builds them, so that nobody has to say
 * it twice. Other builds of a project are its own: this only uses their result.
 */
function findApps( directory ) {
	return ( readJson( path.join( directory, 'package.json' ) ).scripts?.build ?? '' )
		.split( /&&|;/ )
		.filter( ( command ) => /react\/build\.js|build:react-app|wp-react build/.test( command ) )
		.map( ( command ) => {
			if ( /wp-react/.test( command ) ) {
				const { entry, out, name } = requireReact( directory, 'cli' ).toBuildOptions( command.trim().split( /\s+/ ).slice( 2 ), directory );
				return { options: { entry, out, name, minify: false, cache: new Map() } };
			}
			const { positionals, values } = parseArgs( { args: command.trim().split( /\s+/ ).slice( 2 ).filter( ( part ) => part !== '--' ), allowPositionals: true, strict: false, options: { out: { type: 'string' }, name: { type: 'string' } } } );
			return { options: { entry: path.join( directory, positionals[ 0 ] ), out: path.join( directory, values.out ), name: values.name, minify: false, cache: new Map() } };
		} );
}

const findFiles = ( directory, pattern ) =>
	fs.existsSync( directory )
		? fs
				.readdirSync( directory, { recursive: true } )
				.map( ( file ) => path.join( directory, file ) )
				.filter( ( file ) => pattern.test( file ) && ! IS_IGNORED.test( file ) )
				.sort()
		: [];

async function createProject( directory ) {
	const project = findProject( directory );
	const apps = [ ...new Set( [ project.root, ...project.sources.map( ( { root } ) => root ) ] ) ].flatMap( findApps );
	const listeners = new Set();
	/** What is wrong with the build or with PHP. Every story shows it. */
	const errors = { build: null, ownBuild: null, php: null };
	const getError = () => errors.build ?? errors.ownBuild ?? errors.php;
	let catalog = EMPTY_CATALOG;
	let blockFiles = new Map();
	let version = 0;
	/** How often each title is there. */
	let titles = new Map();
	let loadedAt = 0;

	const buildApps = async ( changed ) => {
		if ( ! apps.length ) {
			return;
		}
		const { build } = requireReact( project.root, 'build' );
		try {
			await Promise.all(
				apps
					.filter( ( { result } ) => ! changed || errors.build || ! result || result.files.includes( changed ) || /(block|theme)\.json$/.test( changed ) )
					.map( async ( app ) => {
						app.result = await build( app.options );
					} )
			);
			errors.build = null;
		} catch ( { message } ) {
			errors.build = message;
		}
	};
	const getComponents = () => apps.flatMap( ( { result } ) => result?.blocks ?? [] ).filter( ( { type } ) => type === 'component' );
	const getSource = ( file ) => project.sources.find( ( { root } ) => file.startsWith( root + path.sep ) );

	/** Returns the `block.json` of each block. A build copies them, so the original comes first. */
	const findBlockFiles = () => {
		const found = new Map();
		const files = project.sources.flatMap( ( { root } ) => findFiles( root, /[\\/]block\.json$/ ) ).filter( ( file ) => ! apps.some( ( { options } ) => file.startsWith( options.out + path.sep ) ) );
		for ( const file of [ ...files.filter( ( name ) => ! IS_BUILT.test( name ) ), ...files.filter( ( name ) => IS_BUILT.test( name ) ) ] ) {
			try {
				const { name } = JSON.parse( fs.readFileSync( file, 'utf8' ) );
				if ( ! found.has( name ?? file ) ) {
					found.set( name ?? file, file );
				}
			} catch {
				// Its story says what is wrong with it.
				found.set( file, file );
			}
		}
		return found;
	};

	await buildApps();
	const php = await startPhp( project, BASE );
	if ( apps.length && ! fs.existsSync( path.join( php.config.core, 'wp-includes/react.php' ) ) ) {
		php.stop();
		throw new Error( 'PHP renders the React components of this project, and only the WordPress of SlopPress can do that. Add it as "wordpress" to "storybook" in the package.json: a folder, a ZIP file, or its URL.' );
	}
	const render = async ( view, story, headers = {} ) => php.request( { method: 'POST', url: `${ BASE }/@story/${ view }`, headers: { ...headers, 'content-type': 'application/json' }, body: JSON.stringify( story ) } );

	const loadCatalog = async () => {
		loadedAt = Date.now();
		blockFiles = findBlockFiles();
		const { body } = await render( 'catalog', {} );
		try {
			catalog = JSON.parse( body );
			errors.php = null;
		} catch {
			errors.php = body.toString().match( /<pre[^>]*>([\s\S]*?)<\/pre>/ )?.[ 1 ].replace( /&(lt|gt|amp|quot|#0?39);/g, ( _, name ) => ( { lt: '<', gt: '>', amp: '&', quot: '"' } )[ name ] ?? "'" ) ?? `PHP fails. The reason is in ${ php.config.log }.`;
		}
		for ( const { metadata, uses, file } of getComponents() ) {
			Object.assign( catalog.blocks[ metadata.name ] ?? {}, { uses, hasChildren: hasChildren( file ) } );
		}
		titles = new Map();
		for ( const file of getSources() ) {
			const { meta } = createStories( file ) ?? {};
			if ( meta ) {
				titles.set( toKey( meta.title ), ( titles.get( toKey( meta.title ) ) ?? 0 ) + 1 );
			}
		}
	};
	const hasChildren = ( file ) => /\bchildren\b|InnerBlocks/.test( fs.readFileSync( file, 'utf8' ) );
	const isSingle = project.sources.length === 1;
	/** Several themes and plugins are groups of their own. */
	const getGroup = ( file, kind ) => `${ isSingle ? '' : `${ getSource( file ).title }/` }${ kind }`;

	/** The first block that another one can be in. */
	const getParent = ( { ancestor, name, parent } ) => [ ...( parent ?? [] ), ...( ancestor ?? [] ) ].filter( ( candidate ) => candidate !== name && candidate !== 'core/post-content' ).sort( ( a, b ) => blockFiles.has( b ) - blockFiles.has( a ) )[ 0 ];
	/** Blocks of WordPress can only be in some others, too. */
	const getOuterBlocks = ( name ) => ( { 'core/column': [ { name: 'core/columns' } ], 'core/button': [ { name: 'core/buttons' } ], 'core/list-item': [ { name: 'core/list' } ] } )[ name ] ?? [];
	const blocksInProgress = new Set();
	const getBlockStories = ( file ) => {
		const directory = path.basename( path.dirname( file ) );
		const fail = ( message, title = toTitle( directory ) ) => createErrorStories( { title: `${ getGroup( file, 'Components' ) }/${ title }`, message } );
		const code = fs.readFileSync( file, 'utf8' );
		let metadata;
		try {
			metadata = JSON.parse( code );
		} catch ( { message } ) {
			return IS_BUILT.test( file ) ? null : fail( code.trim() ? `${ path.relative( project.root, file ) } is not valid JSON: ${ message }` : `${ path.relative( project.root, file ) } is empty. A block needs at least a name and a title:\n\n{\n\t"apiVersion": 3,\n\t"name": "${ getSource( file ).slug }/${ directory }",\n\t"title": "${ toTitle( directory ) }"\n}` );
		}
		const { name, title } = metadata;
		if ( name && blockFiles.get( name ) !== file && blockFiles.has( name ) ) {
			return null;
		}
		const component = getComponents().find( ( { source } ) => source === file );
		if ( ( component && ! title ) || /^core\//.test( name ) ) {
			return null;
		}
		if ( ! name || ! title ) {
			return fail( `${ path.relative( project.root, file ) } needs a "name" and a "title".`, title );
		}
		const type = catalog.blocks[ name ];
		if ( ! type ) {
			return fail( errors.php || errors.build ? 'WordPress cannot start.' : `WordPress does not know the block "${ name }". Does the plugin or theme register it, and did its build run?`, title );
		}
		// A block that only works in another one is shown in that one, and listed below it.
		const parent = getParent( metadata );
		const seen = blocksInProgress;
		if ( parent && ! seen.has( parent ) ) {
			seen.add( name );
			const outer = blockFiles.has( parent ) ? getBlockStories( blockFiles.get( parent ) ) : null;
			seen.delete( name );
			const inParent = createStoriesOf( file, metadata, component );
			const { children, ...args } = outer?.meta.args ?? {};
			const { defaults } = outer?.meta.parameters.wordpress ?? {};
			const attributes = Object.fromEntries( Object.entries( args ).filter( ( [ key, value ] ) => value !== null && value !== defaults[ key ] ) );
			inParent.meta.parameters.wordpress.inside = [ ...( outer?.meta.parameters.wordpress.inside ?? getOuterBlocks( parent ) ), { name: parent, attributes } ];
			return outer ? { ...inParent, meta: { ...inParent.meta, title: `${ outer.meta.title }/${ title }` } } : inParent;
		}
		return createStoriesOf( file, metadata, component );
	};
	const createStoriesOf = ( file, metadata, component ) => {
		const files = findFiles( path.dirname( file ), /\.([cm]?[jt]sx?|php)$/ );
		return createBlockStories( { group: getGroup( file, 'Components' ), metadata, settings: component?.settings ?? {}, uses: component?.uses ?? {}, hasChildren: component ? hasChildren( component.file ) : files.some( ( name ) => hasChildren( name ) ) }, catalog );
	};

	const getPatternStories = ( file ) => {
		const code = fs.readFileSync( file, 'utf8' );
		const slug = code.match( /^[ \t/*#@]*Slug:\s*(\S+)/m )?.[ 1 ];
		const pattern = slug && catalog.patterns.find( ( { name } ) => name === slug );
		if ( pattern ) {
			return createPatternStories( pattern, getGroup( file, pattern.synced ? 'Components' : 'Patterns' ) );
		}
		// Plugins register patterns themselves, and can have other files next to them.
		if ( getSource( file ).type === 'plugin' || ( slug && ! errors.php && catalog.themeRoot !== getSource( file ).root ) ) {
			return null;
		}
		const name = path.basename( file, '.php' );
		return createErrorStories( {
			title: `${ getGroup( file, 'Patterns' ) }/${ code.match( /^[ \t/*#@]*Title:\s*(.+)$/m )?.[ 1 ].trim() ?? toTitle( name ) }`,
			message: slug ? `The ${ getSource( file ).type } does not register this pattern. Does it need another plugin? Then add its folder to "needs" in "storybook" in the package.json.` : `${ path.relative( project.root, file ) } needs a comment that says what it is:\n\n<?php\n/**\n * Title: ${ toTitle( name ) }\n * Slug: ${ getSource( file ).slug }/${ name }\n */\n?>`,
		} );
	};

	/** Several patterns of a theme can have the same title, but Storybook stops when two stories have the same address. */
	const toKey = ( text ) => text.toLowerCase().replace( /[^\p{L}\p{N}]+/gu, '-' );
	const nameUniquely = ( { meta, stories }, file ) => {
		const { block, content, template } = meta.parameters.wordpress;
		const names = new Map();
		return {
			meta: { ...meta, title: ( titles.get( toKey( meta.title ) ) ?? 0 ) > 1 ? `${ meta.title } (${ block ?? content?.pattern ?? template?.slug ?? path.basename( file, '.php' ) })` : meta.title },
			stories: stories.map( ( story ) => {
				const key = toExport( story.name ).toLowerCase();
				const count = ( names.get( key ) ?? 0 ) + 1;
				names.set( key, count );
				return count > 1 ? { ...story, name: `${ story.name } ${ count }` } : story;
			} ),
		};
	};

	/** Returns the stories of a file, or null if it has none. */
	const getStories = ( file ) => {
		const stories = createStories( file );
		return stories && nameUniquely( stories, file );
	};
	const createStories = ( file ) => {
		if ( ! fs.existsSync( file ) || ! getSource( file ) ) {
			return null;
		}
		const name = path.basename( file );
		if ( name === 'block.json' ) {
			return getBlockStories( file );
		}
		if ( name === 'style.css' ) {
			return catalog.themeRoot === path.dirname( file ) && catalog.styles.length ? createStyleStories( catalog.styles, getGroup( file, 'Block styles' ) ) : null;
		}
		if ( name.endsWith( '.html' ) ) {
			const isPart = path.relative( getSource( file ).root, file ).startsWith( 'parts' );
			return catalog.themeRoot === getSource( file ).root ? createTemplateStories( name.slice( 0, -5 ), isPart, catalog, getGroup( file, isPart ? 'Template parts' : 'Templates' ) ) : null;
		}
		return getPatternStories( file );
	};

	/** Returns the files that can have stories. */
	const getSources = () =>
		project.sources.flatMap( ( { root, type } ) => [
			...[ ...blockFiles.values() ].filter( ( file ) => file.startsWith( root + path.sep ) ),
			...findFiles( path.join( root, 'patterns' ), /\.php$/ ),
			...( type === 'theme' ? [ ...[ 'parts', 'templates' ].flatMap( ( directory ) => findFiles( path.join( root, directory ), /\.html$/ ) ), path.join( root, 'style.css' ) ] : [] ),
		] );

	/** Returns the generated stories of the component that a file with stories belongs to. */
	const getStoriesNextTo = ( file ) => {
		const source = findSourceNextTo( file );
		return source && getStories( source );
	};
	const findSourceNextTo = ( file ) => {
		const name = path.basename( file ).replace( /\.stories\..*$/, '' );
		return [ `${ name }.php`, 'block.json' ].map( ( candidate ) => path.join( path.dirname( file ), candidate ) ).find( ( candidate ) => fs.existsSync( candidate ) && getStories( candidate ) );
	};

	/** The other way around. A pattern has them next to its file, too. */
	const findStoriesFile = ( source ) => {
		const directory = path.dirname( source );
		if ( path.basename( source ) === 'style.css' ) {
			return null;
		}
		const isBlock = path.basename( source ) === 'block.json';
		const name = isBlock ? null : path.basename( source ).replace( /\.\w+$/, '' );
		const file = fs.readdirSync( directory ).find( ( candidate ) => ( isBlock ? /\.stories\.[jt]sx?$/.test( candidate ) : new RegExp( `^${ name }\\.stories\\.[jt]sx?$` ).test( candidate ) ) );
		return file ? path.join( directory, file ) : null;
	};

	await loadCatalog();

	let timeout;
	let running = Promise.resolve();
	const run = ( file ) => {
		running = running.then( async () => {
			const start = performance.now();
			const before = JSON.stringify( [ catalog, errors ] );
			await buildApps( file );
			// Other builds write PHP files next to their scripts.
			const isDefinition = ! file || /\.(php|json|html)$|[\\/]style\.css$/.test( file );
			if ( isDefinition || errors.php ) {
				await loadCatalog();
			}
			version++;
			const change = { file, error: getError(), version, time: Math.round( performance.now() - start ), isDefinition: isDefinition && before !== JSON.stringify( [ catalog, errors ] ) };
			await Promise.all( [ ...listeners ].map( ( listener ) => listener( change ) ) );
		} );
		return running;
	};
	/** Does everything again that a changed file needs, and tells the preview. */
	const update = ( file ) => {
		clearTimeout( timeout );
		timeout = setTimeout( () => run( file ), 20 );
	};

	// `list` and `test` only need the result.
	if ( project.settings.start && process.env.WP_STORYBOOK_START ) {
		const stop = watchBuild( project.settings.start, project.root, ( message ) => {
			errors.ownBuild = message;
			run();
		} );
		process.once( 'exit', stop );
	}

	const hasOwnBuild = ( root ) => fs.existsSync( path.join( root, 'build' ) ) || fs.existsSync( path.join( root, 'dist' ) );
	/** Whether a change to a file can change what stories look like. */
	const isSource = ( file ) => {
		const source = getSource( file );
		if ( ! source || IS_IGNORED.test( file ) || /\.stories\./.test( file ) || apps.some( ( { options } ) => file.startsWith( options.out + path.sep ) ) ) {
			return false;
		}
		if ( apps.some( ( { result } ) => result?.files.includes( file ) ) || /\.(php|json|html)$/.test( file ) ) {
			return true;
		}
		// The build of the project makes something else from these.
		return /\.(css|js|mjs|svg)$/.test( file ) && ( IS_BUILT.test( file ) || ! hasOwnBuild( source.root ) || ! /[\\/](src|assets|blocks|includes)[\\/]/.test( file ) );
	};
	return {
		...project,
		base: BASE,
		php,
		render,
		getSources,
		getStories,
		getStoriesNextTo,
		findSourceNextTo,
		isInProject: ( file ) => Boolean( getSource( file ) ) && ! IS_IGNORED.test( file ),
		/** Stories that someone wrote for something else than a block, such as a shared button, are with the other components. */
		getOwnTitle: ( file, title ) => getGroup( file, `Components/${ title.replace( /^Components\//, '' ) }` ),
		findStoriesFile,
		getComponentFile: ( source ) => getComponents().find( ( block ) => block.source === source )?.file ?? source,
		getBlockOf: ( file ) => getComponents().find( ( block ) => block.file === file ),
		getCatalog: () => catalog,
		getError,
		/** The languages that the project has translations for. */
		getLanguages: () => {
			const locales = project.sources.flatMap( ( { root } ) => findFiles( path.join( root, 'languages' ), /\.(mo|l10n\.php)$/ ) ).map( ( file ) => path.basename( file ).match( /(?:^|-)([a-z]{2,3}(?:_[A-Z]{2})?(?:_[a-z0-9]+)?)\.(?:mo|l10n\.php)$/ )?.[ 1 ] ).filter( Boolean );
			return Object.fromEntries( [ ...new Set( locales ) ].sort().map( ( locale ) => [ locale, new Intl.DisplayNames( [ 'en' ], { type: 'language' } ).of( locale.split( '_' ).slice( 0, 2 ).join( '-' ) ) ] ) );
		},
		/** Storybook can ask for the stories of a new file before this has seen it. */
		waitFor: async ( file ) => {
			if ( isSource( file ) && fs.existsSync( file ) && fs.statSync( file ).mtimeMs > loadedAt ) {
				await run( file );
			}
			await running;
		},
		isSource,
		onUpdate: ( listener ) => listeners.add( listener ),
		update,
	};
}

/** Storybook loads its configuration several times in one process. */
const getProject = () => ( globalThis.__wordpressStorybook ??= createProject( process.env.WP_STORYBOOK_PROJECT ?? process.cwd() ) );

module.exports = { getProject };
