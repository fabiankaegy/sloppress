/** The project that Storybook shows: its build, its PHP, and what is in it. All parts of Storybook share one. */

const fs = require( 'fs' );
const path = require( 'path' );
const { parseArgs } = require( 'util' );
const { build } = require( '../react/build' );
const { findProject, startPhp } = require( './php' );
const { createBlockStories, createPatternStories } = require( './stories' );

const BASE = '/wordpress';

/** Reads which apps the project has from the script that builds them, so that nobody has to say it twice. */
function findApps( root ) {
	const file = path.join( root, 'package.json' );
	const script = fs.existsSync( file ) ? JSON.parse( fs.readFileSync( file, 'utf8' ) ).scripts?.build ?? '' : '';
	return script
		.split( /&&|;/ )
		.filter( ( command ) => /react\/build\.js|build:react-app/.test( command ) )
		.map( ( command ) => {
			const { positionals, values } = parseArgs( { args: command.trim().split( /\s+/ ).slice( 2 ).filter( ( part ) => part !== '--' ), allowPositionals: true, strict: false, options: { out: { type: 'string' }, name: { type: 'string' } } } );
			return { entry: path.join( root, positionals[ 0 ] ), out: path.join( root, values.out ), name: values.name, minify: false };
		} );
}

async function createProject( directory ) {
	const project = findProject( directory );
	const apps = findApps( project.root ).map( ( options ) => ( { options: { ...options, cache: new Map() } } ) );
	const listeners = new Set();
	const state = { error: null, version: 0 };

	const buildAll = async ( changed ) => {
		await Promise.all(
			apps
				.filter( ( { result } ) => ! changed || ! result || result.files.includes( changed ) || /block\.json$|theme\.json$/.test( changed ) )
				.map( async ( app ) => {
					app.result = await build( app.options );
				} )
		);
	};
	await buildAll();
	const php = await startPhp( project, BASE );
	const render = async ( view, story, headers = {} ) => php.request( { method: 'POST', url: `${ BASE }/@story/${ view }`, headers: { ...headers, 'content-type': 'application/json' }, body: JSON.stringify( story ) } );

	let catalog;
	const loadCatalog = async () => {
		const { status, body } = await render( 'catalog', {} );
		if ( status !== 200 ) {
			throw new Error( `WordPress could not list the blocks of ${ project.slug }. The reason is in ${ php.config.log }.` );
		}
		catalog = JSON.parse( body );
		for ( const { metadata, uses, file } of getBlocks() ) {
			const type = catalog.blocks[ metadata.name ];
			if ( type ) {
				Object.assign( type, { uses, hasChildren: hasChildren( file ) } );
			}
		}
	};
	const hasChildren = ( file ) => /\bchildren\b/.test( fs.readFileSync( file, 'utf8' ) );
	const getBlocks = () => apps.flatMap( ( { result } ) => result?.blocks ?? [] ).filter( ( { type } ) => type === 'component' );
	await loadCatalog();

	/** Returns the stories of a `block.json` or of the file of a pattern, or null if it has none. */
	const getStories = ( file ) => {
		if ( ! file.endsWith( '.php' ) ) {
			const block = getBlocks().find( ( { source } ) => source === file );
			// A block that only works in another one is in the stories of that one.
			return block?.metadata.title && ! block.metadata.parent ? createBlockStories( { ...block, hasChildren: hasChildren( block.file ) }, catalog ) : null;
		}
		const [ , slug ] = fs.readFileSync( file, 'utf8' ).match( /^[ \t/*#@]*Slug:\s*(\S+)/m ) ?? [];
		const pattern = catalog.patterns.find( ( { name } ) => name === slug );
		return pattern ? createPatternStories( pattern ) : null;
	};

	/** Returns the files that can have stories: those of blocks and patterns. */
	const getSources = () => {
		const patterns = path.join( project.root, 'patterns' );
		return [ ...getBlocks().map( ( { source } ) => source ), ...( fs.existsSync( patterns ) ? fs.readdirSync( patterns, { recursive: true } ).filter( ( file ) => file.endsWith( '.php' ) ).map( ( file ) => path.join( patterns, file ) ) : [] ) ];
	};

	/** Returns the generated stories of the component that a file with stories belongs to. */
	const getStoriesNextTo = ( file ) => {
		const directory = path.dirname( file );
		const name = path.basename( file ).replace( /\.stories\..*$/, '' );
		return [ `${ name }.php`, 'block.json' ].map( ( candidate ) => path.join( directory, candidate ) ).filter( fs.existsSync ).map( getStories ).find( Boolean );
	};

	/** The other way around. A pattern has them next to its file, too. */
	const findStoriesFile = ( source ) => {
		const directory = path.dirname( source );
		const isBlock = path.basename( source ) === 'block.json';
		const name = isBlock ? null : path.basename( source ).replace( /\.\w+$/, '' );
		const file = fs.readdirSync( directory ).find( ( candidate ) => ( isBlock ? /\.stories\.[jt]sx?$/.test( candidate ) : new RegExp( `^${ name }\\.stories\\.[jt]sx?$` ).test( candidate ) ) );
		return file ? path.join( directory, file ) : null;
	};

	let timeout, running;
	/** Builds again after a change, and tells the preview. */
	const update = ( file ) => {
		clearTimeout( timeout );
		timeout = setTimeout( async () => {
			await running;
			const start = performance.now();
			running = buildAll( file )
				.then( async () => {
					state.error = null;
					if ( /block\.json$|\.php$|theme\.json$/.test( file ) ) {
						await loadCatalog();
					}
				} )
				.catch( ( error ) => ( state.error = error.message ) )
				.then( () => {
					state.version++;
					listeners.forEach( ( listener ) => listener( { file, error: state.error, version: state.version, time: Math.round( performance.now() - start ) } ) );
				} );
		}, 20 );
	};

	return {
		...project,
		base: BASE,
		php,
		render,
		getSources,
		getStories,
		getComponentFile: ( source ) => getBlocks().find( ( block ) => block.source === source )?.file ?? source,
		getStoriesNextTo,
		findStoriesFile,
		getBlockOf: ( file ) => getBlocks().find( ( block ) => block.file === file ),
		getCatalog: () => catalog,
		isSource: ( file ) => ! apps.some( ( { options } ) => file.startsWith( options.out + path.sep ) ) && ( apps.some( ( { result } ) => result?.files.includes( file ) ) || /(block|theme)\.json$|\/(patterns|styles)\/|\.php$/.test( file ) ) && ! /\.stories\./.test( file ),
		onUpdate: ( listener ) => listeners.add( listener ),
		update,
	};
}

/** Storybook loads its configuration several times in one process. */
const getProject = () => ( globalThis.__wordpressStorybook ??= createProject( process.env.WP_STORYBOOK_PROJECT ?? process.cwd() ) );

module.exports = { getProject };
