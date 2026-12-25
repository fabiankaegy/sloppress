/** The configuration of Storybook for every theme and plugin. `cli.js` starts it. */

import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import path from 'node:path';
import { storyNameFromExport, toId } from 'storybook/internal/csf';
import { loadCsf } from 'storybook/internal/csf-tools';
import { mergeConfig } from 'vite';

const require = createRequire( import.meta.url );
const { getProject } = require( '../project' );
const { toManifest } = require( '../list' );
const { saveStory } = require( '../save' );
const { toExport } = require( '../stories' );

const packageDir = ( name ) => path.dirname( require.resolve( `${ name }/package.json` ) );

const project = await getProject();
let channel;

/** Lists the stories that `stories.js` creates. */
const indexer = {
	test: /(block\.json|\/patterns\/.*\.php|\/(parts|templates)\/.*\.html|\/style\.css|(?<!\.(stories|story|test|spec))\.tsx)$/,
	async createIndex( file ) {
		await project.waitFor( file );
		const { meta, stories } = project.getStories( file ) ?? { stories: [] };
		const written = stories.length ? project.findStoriesFile( file ) : null;
		// Shared tags are such as `!test`, for a component that cannot pass. Storybook would read these files as
		// JavaScript for its manifest, and `list.js` writes that.
		const shared = written ? loadCsf( readFileSync( written, 'utf8' ), { fileName: written, makeTitle: () => meta.title } ).parse().meta.tags ?? [] : [];
		return stories.map( ( { name, tags = [] } ) => ( { type: 'story', importPath: file, exportName: toExport( name ), name, title: meta.title, tags: [ 'autodocs', '!manifest', ...shared, ...tags ] } ) );
	},
};

/** Stories that someone wrote are next to those of their component, without a `title`. */
const writtenIndexer = {
	test: /\.stories\.[jt]sx?$/,
	createIndex: async ( file, { makeTitle } ) => {
		await project.waitFor( file );
		const { meta } = project.getStoriesNextTo( file ) ?? {};
		return loadCsf( readFileSync( file, 'utf8' ), { fileName: file, makeTitle: ( title ) => ( title || ! meta ? project.getOwnTitle( file, makeTitle( title ) ) : meta.title ) } ).parse().indexInputs;
	},
};

export default {
	core: { disableTelemetry: true, disableWhatsNewNotifications: true },
	framework: packageDir( '@storybook/react-vite' ),
	// Storybook does not look into `node_modules`, but only as long as no pattern has that word.
	stories: project.sources.flatMap( ( { root, type } ) => [
		'!(vendor)/**/block.json',
		'patterns/**/*.php',
		'!(build|dist|vendor)/**/*.stories.@(js|jsx|ts|tsx)',
		'!(build|dist|vendor)/**/!(*.stories|*.story|*.test|*.spec).tsx',
		...( type === 'theme' ? [ '@(parts|templates)/**/*.html', 'style.css' ] : [] ),
	].map( ( files ) => ( { directory: root, files, titlePrefix: '' } ) ) ),
	// Stories can also change when another file does, for example when a build is done or a plugin works again.
	storyIndexGenerator: async ( promise ) => {
		const generator = await promise;
		// Storybook reads files as MDX when they change while it lists them. So one thing happens after the other.
		let queue = Promise.resolve();
		for ( const name of [ 'getIndexAndStats', 'invalidate', 'invalidateAll' ] ) {
			const run = generator[ name ].bind( generator );
			generator[ name ] = ( ...args ) => {
				const result = queue.then( () => run( ...args ) );
				queue = result.catch( () => {} );
				return result;
			};
		}
		// Listing the stories waits for updates, so an update cannot wait for the list.
		project.onUpdate( ( { isDefinition } ) => {
			if ( isDefinition ) {
				generator.invalidateAll().then( () => channel?.emit( 'storyIndexInvalidated' ) );
			}
		} );
		return generator;
	},
	experimental_serverChannel: ( current ) => {
		channel = current;
		channel.on( 'wordpress/save-story', async ( { id, importPath, name, args } ) => {
			try {
				const { file, exportName } = saveStory( project, { file: path.resolve( process.cwd(), importPath ), name, args } );
				channel.emit( 'wordpress/saved-story', { id, file, storyId: toId( id.split( '--' )[ 0 ], storyNameFromExport( exportName ) ) } );
			} catch ( { message } ) {
				channel.emit( 'wordpress/saved-story', { id, error: message } );
			}
		} );
		return channel;
	},
	experimental_indexers: ( existing = [] ) => [ indexer, writtenIndexer, ...existing ],
	addons: [ packageDir( '@storybook/addon-docs' ), packageDir( '@storybook/addon-a11y' ) ],
	managerHead: ( head, { configType } ) => `${ head }<script>window.wordpressProject = ${ JSON.stringify( { title: project.title, isStatic: configType === 'PRODUCTION' } ) };</script>`,
	previewHead: ( head ) => `${ head }<script>${ readFileSync( new URL( '../preview/loading.js', import.meta.url ), 'utf8' ) }</script>`,
	typescript: { reactDocgen: false },
	features: { backgrounds: false, componentsManifest: true, sidebarOnboardingChecklist: false },
	// For agents. Storybook only knows components that a file with stories imports.
	experimental_manifests: async ( existing ) => ( { ...existing, components: await toManifest( project ) } ),
	async viteFinal( config ) {
		const { wordpress } = require( '../vite' );
		return mergeConfig( config, {
			plugins: [ wordpress( project ) ],
			server: { fs: { strict: false } },
		} );
	},
};
