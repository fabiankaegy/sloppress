/** The configuration of Storybook for every theme and plugin. `cli.js` starts it. */

import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import path from 'node:path';
import { loadCsf } from 'storybook/internal/csf-tools';
import { mergeConfig } from 'vite';

const require = createRequire( import.meta.url );
const { getProject } = require( '../project' );
const { toManifest } = require( '../list' );
const { toExport } = require( '../stories' );

const packageDir = ( name ) => path.dirname( require.resolve( `${ name }/package.json` ) );

const project = await getProject();

/** Lists the stories that `stories.js` creates. */
const indexer = {
	test: /(block\.json|\/patterns\/.*\.php)$/,
	async createIndex( file ) {
		const { meta, stories } = project.getStories( file ) ?? { stories: [] };
		const written = project.findStoriesFile( file );
		// Storybook would read these files as JavaScript for its manifest. `list.js` writes that.
		// Shared tags are such as `!test`, for a component that cannot pass.
		const shared = written ? loadCsf( readFileSync( written, 'utf8' ), { fileName: written, makeTitle: () => meta.title } ).parse().meta.tags ?? [] : [];
		return stories.map( ( { name, tags = [] } ) => ( { type: 'story', importPath: file, exportName: toExport( name ), name, title: meta.title, tags: [ 'autodocs', '!manifest', ...shared, ...tags ] } ) );
	},
};

/** Stories that someone wrote are next to those of their component, without a `title`. */
const writtenIndexer = {
	test: /\.stories\.[jt]sx?$/,
	createIndex: async ( file, { makeTitle } ) => loadCsf( readFileSync( file, 'utf8' ), { fileName: file, makeTitle: ( title ) => makeTitle( title ?? project.getStoriesNextTo( file )?.meta.title ) } ).parse().indexInputs,
};

export default {
	core: { disableTelemetry: true, disableWhatsNewNotifications: true },
	framework: packageDir( '@storybook/react-vite' ),
	stories: [ '!(build|node_modules|vendor)/**/block.json', 'patterns/**/*.php', '!(build|node_modules|vendor)/**/*.stories.@(js|jsx|ts|tsx)' ].map( ( files ) => ( { directory: project.root, files, titlePrefix: '' } ) ),
	experimental_indexers: ( existing = [] ) => [ indexer, writtenIndexer, ...existing ],
	addons: [ packageDir( '@storybook/addon-docs' ), packageDir( '@storybook/addon-a11y' ) ],
	managerHead: ( head ) => `${ head }<script>window.wordpressProject = ${ JSON.stringify( { title: project.title } ) };</script>`,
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
