/**
 * The components of a theme or plugin as data, so that an agent uses one that exists instead of writing another.
 *
 * `cli.js list` prints them. Storybook has the same at `manifests/components.json`, in its own format.
 */

const fs = require( 'fs' );
const path = require( 'path' );
const { toExport } = require( './stories' );

/** Returns the block markup of a story. */
async function getMarkup( project, { meta }, args ) {
	const [ { createElement }, { reference, toBlocks } ] = await Promise.all( [ import( 'react' ), import( './preview/reference.mjs' ) ] );
	const { block, pattern, content } = meta.parameters.wordpress;
	const { body } = await project.render( 'markup', { canGuess: true, blocks: toBlocks( createElement( reference( pattern ? 'core/block' : block ?? null, pattern, meta, content ), args ) ) } );
	const { error, markup, needsEditor } = JSON.parse( body );
	return needsEditor ? '<!-- Only the editor can write the HTML of this block. Copy it from the story. -->' : markup ?? error;
}

/** Returns the names of the stories that someone wrote for a component. */
function getWrittenStories( title, file ) {
	const { loadCsf } = require( 'storybook/internal/csf-tools' );
	return file ? loadCsf( fs.readFileSync( file, 'utf8' ), { fileName: file, makeTitle: () => title } ).parse().stories.map( ( { name } ) => name ) : [];
}

function toProp( [ name, { name: label, description, options, table } ], args ) {
	const values = options?.filter( ( value ) => value !== undefined ).map( ( value ) => JSON.stringify( value ) );
	return {
		name,
		label,
		category: table.category.toLowerCase(),
		type: values ? values.join( ' | ' ) : table.type?.summary ?? 'string',
		// Storybook shows the label of an option, and here it is what to write.
		default: table.category === 'Options' ? JSON.stringify( args[ name ] ) : table.defaultValue?.summary,
		description,
	};
}

/**
 * Returns the components, without those whose title and name do not have the `filter` in them.
 *
 * @param {Object}  project      See `project.js`.
 * @param {Object}  options
 * @param {string}  options.filter
 * @param {boolean} options.hasMarkup Whether to also return the block markup of each story.
 */
async function getComponents( project, { filter = '', hasMarkup = false } = {} ) {
	const { sanitize, storyNameFromExport, toId } = require( 'storybook/internal/csf' );
	const components = [];
	for ( const file of project.getSources() ) {
		const component = project.getStories( file );
		// Agents find a component without a block in the code, because it has no block markup.
		if ( ! component || component.component ) {
			continue;
		}
		const { meta, stories } = component;
		const { block, pattern, content, template, error } = meta.parameters.wordpress;
		const type = block ? 'block' : template?.slug ? template.kind : pattern || content ? 'pattern' : null;
		// Styles of blocks are props of these, and what does not work yet cannot be used.
		if ( ! type || error ) {
			continue;
		}
		const name = block ?? pattern ?? template?.slug ?? content.pattern;
		const title = meta.title.replace( /(^|\/)Components\//, '$1' );
		if ( ! `${ title } ${ name }`.toLowerCase().includes( filter.toLowerCase() ) ) {
			continue;
		}
		components.push( {
			id: sanitize( meta.title ),
			title,
			name,
			type,
			description: meta.parameters.docs.description.component,
			path: path.relative( project.root, file ),
			props: Object.entries( meta.argTypes ).map( ( argType ) => toProp( argType, meta.args ) ),
			stories: [
				...( await Promise.all( stories.map( async ( { name, args } ) => ( { id: toId( meta.title, storyNameFromExport( toExport( name ) ) ), name, ...( hasMarkup && { markup: await getMarkup( project, component, { ...meta.args, ...args } ) } ) } ) ) ) ),
				...getWrittenStories( meta.title, project.findStoriesFile( file ) ).map( ( name ) => ( { id: toId( meta.title, name ), name, isWritten: true } ) ),
			],
		} );
	}
	return components.sort( ( a, b ) => ( a.title < b.title ? -1 : 1 ) );
}

/** Says why a component is not in the list, such as when nobody has built the project yet. */
const getProblems = ( project ) =>
	project
		.getSources()
		.map( ( file ) => project.getStories( file )?.meta )
		.filter( ( meta ) => meta?.parameters.wordpress?.error )
		.map( ( { title, parameters } ) => `${ title.replace( /(^|\/)Components\//, '$1' ) }: ${ parameters.wordpress.error.split( '\n' )[ 0 ] }` );

const describeProp = ( { name, label, type, default: initial, description } ) => `- \`${ name }\`: ${ type }${ initial ? `, default ${ initial }` : '' }${ label && label.toLowerCase() !== name.toLowerCase() ? ` (${ label })` : '' }${ description ? `. ${ description }` : '' }`;

/** Writes the components as Markdown: one line for each, or everything about them. */
function toText( components, hasDetails ) {
	if ( ! hasDetails ) {
		return components.map( ( { title, name, description, path: file, props } ) => `- **${ title }** (\`${ name }\`, ${ file })${ description ? `: ${ description }` : '' }${ props.length ? ` Props: ${ props.filter( ( { category } ) => category !== 'design' ).map( ( prop ) => prop.name ).join( ', ' ) }` : '' }` ).join( '\n' );
	}
	return components
		.map( ( { title, name, description, path: file, props, stories } ) =>
			[
				`# ${ title }`,
				description,
				`\`${ name }\` in \`${ file }\``,
				props.length > 0 && `## Props\n\n${ props.map( describeProp ).join( '\n' ) }`,
				// The default, and one with an option.
				`## Block markup\n\n${ stories.filter( ( { isWritten } ) => ! isWritten ).slice( 0, 2 ).map( ( story ) => `${ story.name }:\n\n\`\`\`html\n${ story.markup }\n\`\`\`` ).join( '\n\n' ) }`,
				`## Stories\n\n${ stories.map( ( story ) => story.name ).join( ', ' ) }`,
			]
				.filter( Boolean )
				.join( '\n\n' )
		)
		.join( '\n\n' );
}

/** Returns the components in the format of Storybook, for the agents and tools that read that. */
async function toManifest( project ) {
	const components = await getComponents( project, { hasMarkup: true } );
	return {
		v: 1,
		components: Object.fromEntries(
			components.map( ( { id, title, name, description, path: file, props, stories } ) => [
				id,
				{
					id,
					name: title,
					path: file,
					description,
					jsDocTags: { block: [ name ] },
					stories: stories.map( ( { id: story, name: storyName, markup } ) => ( { id: story, name: storyName, snippet: markup } ) ),
					reactComponentMeta: {
						displayName: title,
						description,
						props: Object.fromEntries( props.map( ( prop ) => [ prop.name, { required: false, type: { name: prop.type }, description: prop.label, defaultValue: prop.default ? { value: prop.default } : null } ] ) ),
					},
				},
			] )
		),
	};
}

module.exports = { getComponents, getProblems, toManifest, toText };
