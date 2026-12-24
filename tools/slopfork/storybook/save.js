/** Saves what someone changed in a story as a story of its own, in a file next to the component. */

const fs = require( 'fs' );
const path = require( 'path' );
const { toExport } = require( './stories' );

/** Writes data as people write it in JavaScript. */
function toCode( value, indent = '\t' ) {
	if ( Array.isArray( value ) || ( value && typeof value === 'object' ) ) {
		const items = Array.isArray( value ) ? value.map( ( item ) => toCode( item, `${ indent }\t` ) ) : Object.entries( value ).filter( ( [ , item ] ) => item !== undefined ).map( ( [ key, item ] ) => `${ /^[A-Za-z_$][\w$]*$/.test( key ) ? key : toCode( key ) }: ${ toCode( item, `${ indent }\t` ) }` );
		const [ start, end ] = Array.isArray( value ) ? '[]' : '{}';
		const line = items.length ? `${ start } ${ items.join( ', ' ) } ${ end }` : start + end;
		return line.length < 80 && ! line.includes( '\n' ) ? line : `${ start }\n${ items.map( ( item ) => `${ indent }\t${ item },\n` ).join( '' ) }${ indent }${ end }`;
	}
	return typeof value === 'string' ? `'${ JSON.stringify( value ).slice( 1, -1 ).replaceAll( '\\"', '"' ).replaceAll( "'", "\\'" ) }'` : JSON.stringify( value );
}

/**
 * @param {Object} project See `project.js`.
 * @param {Object} story
 * @param {string} story.file The file that the story is from, which can also be one with stories.
 * @param {string} story.name The name of the new one.
 * @param {Object} story.args All arguments. Only those that someone changed are saved.
 * @return {{file: string, exportName: string}} Where the story is.
 */
function saveStory( project, { file, name, args } ) {
	const { loadCsf } = require( 'storybook/internal/csf-tools' );
	const isWritten = /\.stories\.[jt]sx?$/.test( file );
	const source = isWritten ? project.findSourceNextTo( file ) : file;
	const { meta, stories } = ( source && project.getStories( source ) ) ?? {};
	const { block, pattern } = meta?.parameters.wordpress ?? {};
	if ( ! project.isInProject( file ) || ( ! block && ! pattern ) ) {
		throw new Error( 'Only blocks and synced patterns can have more stories.' );
	}
	const exportName = toExport( name.trim() ).replace( /^./, ( letter ) => letter.toUpperCase() );
	if ( ! exportName ) {
		throw new Error( 'The name needs a letter or a number.' );
	}
	const component = project.getComponentFile( source );
	const directory = path.dirname( source );
	const isPattern = source.endsWith( '.php' );
	const target = isWritten ? file : project.findStoriesFile( source ) ?? path.join( directory, `${ isPattern ? path.basename( source, '.php' ) : path.basename( directory ) }.stories.${ component.endsWith( '.tsx' ) ? 'tsx' : 'jsx' }` );
	const code = fs.existsSync( target ) ? fs.readFileSync( target, 'utf8' ) : null;
	const written = code === null ? null : loadCsf( code, { fileName: target, makeTitle: () => meta.title } ).parse();
	const names = [ ...stories.map( ( story ) => toExport( story.name ) ), ...Object.keys( written?._stories ?? {} ) ];
	if ( names.some( ( other ) => other.toLowerCase() === exportName.toLowerCase() ) ) {
		throw new Error( `There is a story "${ name.trim() }" already.` );
	}
	const changed = Object.fromEntries( Object.entries( args ).filter( ( [ key, value ] ) => JSON.stringify( value ) !== JSON.stringify( meta.args[ key ] ) ) );
	const title = name.trim() === exportName.replace( /([a-z0-9])([A-Z])/g, '$1 $2' ) ? '' : `\n\tname: ${ toCode( name.trim() ) },`;
	const story = `export const ${ exportName } = {${ title }\n\targs: ${ toCode( changed ) },\n};\n`;
	const imported = path.relative( directory, component ).split( path.sep ).join( '/' ).replace( /\.[jt]sx?$/, '' );
	fs.writeFileSync( target, code === null ? `import component from './${ imported }';\n\nexport default { component };\n\n${ story }` : `${ code.trimEnd() }\n\n${ story }` );
	return { file: path.relative( project.root, target ), exportName };
}

module.exports = { saveStory };
