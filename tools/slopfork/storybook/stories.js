/**
 * Writes the stories of a component that nobody wrote: its default, each choice, each style, and what breaks layouts.
 *
 * The arguments of a story are the attributes of the block. `children` are its inner blocks. For a synced pattern,
 * they are its options, the texts that an instance can change, and its slots.
 */

const { CORE, LONG_PARAGRAPH, LONG_TEXT, LONG_TITLE, PARAGRAPH, isContent, sampleAll } = require( './samples' );

const toTitle = ( name ) => name.replace( /([a-z0-9])([A-Z])/g, '$1 $2' ).replace( /[-_]+/g, ' ' ).toLowerCase().replace( /^./, ( letter ) => letter.toUpperCase() );
const withoutEmpty = ( object ) => Object.fromEntries( Object.entries( object ).filter( ( [ , value ] ) => value !== undefined ) );

/** Returns the control for an attribute. */
function getArgType( name, definition, isContent, colors ) {
	const { control, default: initial, enum: options, label, maximum: max, minimum: min, step, type } = definition;
	const argType = { name: label ?? toTitle( name ), table: { category: isContent ? 'Content' : 'Settings', type: { summary: options ? options.join( ' | ' ) : type }, ...( initial !== undefined && { defaultValue: { summary: JSON.stringify( initial ) } } ) } };
	if ( control === 'color' ) {
		return { ...argType, options: [ undefined, ...colors.map( ( { slug } ) => `var(--wp--preset--color--${ slug })` ) ], control: { type: 'select', labels: Object.fromEntries( colors.map( ( { name: color, slug } ) => [ `var(--wp--preset--color--${ slug })`, color ] ) ) } };
	}
	if ( options ) {
		return { ...argType, options, control: options.length > 4 ? 'select' : 'inline-radio' };
	}
	return { ...argType, control: { boolean: 'boolean', string: 'text', 'rich-text': 'text' }[ type ] ?? ( /^(integer|number)$/.test( type ) ? ( max === undefined ? { type: 'number' } : { type: 'range', min, max, step } ) : 'object' ) };
}

/** What the supports of a block add. The names are those of the attributes in the block editor. */
function getSupportArgTypes( { align, color = {} } = {}, styles, colors ) {
	const table = { category: 'Design' };
	const select = ( name, options, labels ) => ( { name, table, options: [ undefined, ...options ], control: { type: 'select', labels } } );
	const presets = [ colors.map( ( { slug } ) => slug ), Object.fromEntries( colors.map( ( { name, slug } ) => [ slug, name ] ) ) ];
	return withoutEmpty( {
		className: styles.length ? select( 'Style', styles.map( ( { name } ) => `is-style-${ name }` ), Object.fromEntries( styles.map( ( { name, label } ) => [ `is-style-${ name }`, label ?? toTitle( name ) ] ) ) ) : undefined,
		align: align ? select( 'Width', align === true ? [ 'left', 'center', 'right', 'wide', 'full' ] : align ) : undefined,
		backgroundColor: color.background ? select( 'Background', ...presets ) : undefined,
		textColor: color.text ? select( 'Text color', ...presets ) : undefined,
	} );
}

/** @return {Object} `meta` and `stories`, as data. */
function createBlockStories( { group, metadata, settings, uses, hasChildren }, catalog ) {
	const type = catalog.blocks[ metadata.name ] ?? { attributes: {}, styles: [], supports: {} };
	const { styles } = type;
	// Without those that supports add, which have controls of their own.
	const { attributes = {}, example } = metadata;
	const isText = ( name ) => isContent( name, attributes[ name ], uses[ name ] );
	const template = metadata.template ?? settings.template;
	const toBlocks = ( blocks ) => blocks.map( ( block, index ) => {
		const [ name, values = {}, inner = [] ] = Array.isArray( block ) ? block : [ block.name, block.attributes, block.innerBlocks ];
		const child = catalog.blocks[ name ];
		return { name, attributes: { ...CORE[ name ], ...( child && sampleAll( child.attributes, child.uses, catalog, false, index ) ), ...values }, innerBlocks: inner.length || ! child?.hasChildren ? toBlocks( inner ) : [ PARAGRAPH ] };
	} );
	// Blocks that only work in this one say what belongs here.
	const own = Object.keys( catalog.blocks ).filter( ( name ) => name !== metadata.name && catalog.blocks[ name ].parent?.includes( metadata.name ) );
	const allowed = metadata.allowedBlocks?.[ 0 ] ?? own[ 0 ];
	const children = hasChildren || own.length ? toBlocks( example?.innerBlocks ?? template ?? ( allowed ? [ [ allowed ], ...( own.length === 1 ? [ [ allowed ] ] : [] ) ] : [ PARAGRAPH ] ) ) : undefined;
	const samples = withoutEmpty( { ...sampleAll( attributes, uses, catalog ), ...example?.attributes, children } );
	// Storybook shows a button instead of an input for what has no value. `null` is an empty input.
	const defaults = withoutEmpty( Object.fromEntries( Object.entries( attributes ).map( ( [ name, definition ] ) => [ name, definition.default ?? ( definition.enum || ! /^(boolean|integer|number|rich-text|string)$/.test( definition.type ) ? undefined : null ) ] ) ) );
	const args = { ...defaults, ...samples };

	const stories = [ { name: 'Default', args: {} } ];
	for ( const [ name, definition ] of Object.entries( attributes ) ) {
		const label = definition.label ?? toTitle( name );
		if ( definition.type === 'boolean' && ! isText( name ) ) {
			stories.push( { name: definition.default ? `Without ${ label.toLowerCase() }` : label, args: { [ name ]: ! definition.default } } );
		}
		( definition.enum ?? [] ).filter( ( value ) => value !== ( args[ name ] ?? definition.default ) ).forEach( ( value ) => stories.push( { name: `${ label }: ${ value }`, args: { [ name ]: value } } ) );
	}
	styles.filter( ( { isDefault } ) => ! isDefault ).forEach( ( { name, label } ) => stories.push( { name: `Style: ${ label ?? toTitle( name ) }`, args: { className: `is-style-${ name }` } } ) );
	for ( const { name, title, attributes: values = {}, innerBlocks, isDefault } of Array.isArray( type.variations ) ? type.variations : [] ) {
		if ( ! isDefault ) {
			stories.push( { name: `Variation: ${ title ?? toTitle( name ) }`, args: withoutEmpty( { ...values, children: innerBlocks && toBlocks( innerBlocks ) } ) } );
		}
	}
	const contents = Object.keys( samples ).filter( isText );
	if ( contents.length || children ) {
		const isRepeated = template?.length > 1 || metadata.allowedBlocks?.length === 1;
		stories.push( {
			name: 'Too much',
			tags: [ 'worst-case' ],
			args: withoutEmpty( { ...sampleAll( attributes, uses, catalog, true ), children: children && ( isRepeated ? Array.from( { length: 12 }, ( _, index ) => ( { ...children[ index % children.length ], attributes: { ...children[ index % children.length ].attributes, ...( index % 3 === 1 && catalog.blocks[ children[ index % children.length ].name ]?.uses?.title && { title: LONG_TITLE } ) } } ) ) : [ LONG_PARAGRAPH, ...children, LONG_PARAGRAPH ] ) } ),
		} );
		// The editor fills an empty block with its template, so it always has blocks inside.
		const canHaveNoBlocks = children && ! template;
		if ( contents.length || canHaveNoBlocks ) {
			stories.push( { name: 'Empty', tags: [ 'worst-case' ], args: { ...Object.fromEntries( contents.map( ( name ) => [ name, typeof defaults[ name ] === 'string' ? '' : null ] ) ), ...( canHaveNoBlocks && { children: [] } ) } } );
		}
	}
	return {
		meta: {
			title: `${ group }/${ metadata.title }`,
			args,
			argTypes: {
				...Object.fromEntries( Object.entries( attributes ).map( ( [ name, definition ] ) => [ name, getArgType( name, definition, isText( name ), catalog.colors ) ] ) ),
				...getSupportArgTypes( metadata.supports, styles, catalog.colors ),
				...( children && { children: { name: 'Blocks inside', control: 'object', table: { category: 'Content', type: { summary: metadata.allowedBlocks?.join( ', ' ) ?? 'blocks' } } } } ),
			},
			parameters: { controls: { disableSaveFromUI: true }, wordpress: { block: metadata.name, defaults }, docs: { description: { component: metadata.description ?? type.description ?? '' } } },
		},
		stories,
	};
}

function createPatternStories( pattern, group ) {
	if ( ! pattern.synced ) {
		// A copy of it is only blocks, so there is nothing to choose.
		return { meta: { title: `${ group }/${ pattern.title }`, args: {}, argTypes: {}, parameters: { controls: { disable: true }, ...getIntended( pattern.template ), wordpress: { content: { pattern: pattern.name }, template: pattern.template ?? undefined }, docs: { description: { component: pattern.description } } } }, stories: [ { name: 'Default', args: {} } ] };
	}
	const argTypes = {};
	const args = {};
	const stories = [ { name: 'Default', args: {} } ];
	const limits = [];
	const empty = {};
	const long = {};
	for ( const [ name, { label, default: initial, choices } ] of Object.entries( pattern.options ) ) {
		argTypes[ name ] = { name: label, options: Object.keys( choices ), control: { type: Object.keys( choices ).length > 4 ? 'select' : 'inline-radio', labels: choices }, table: { category: 'Options', defaultValue: { summary: choices[ initial ] } } };
		args[ name ] = initial;
		Object.entries( choices ).filter( ( [ value ] ) => value !== initial ).forEach( ( [ value, choice ] ) => stories.push( { name: `${ label }: ${ choice }`, args: { [ name ]: value } } ) );
	}
	for ( const [ name, { block, text } ] of Object.entries( pattern.overrides ) ) {
		const key = `content.${ name }`;
		const hasText = ! /image|video|audio|file/.test( block );
		argTypes[ key ] = { name, control: hasText ? 'text' : 'object', table: { category: 'Content', type: { summary: block } } };
		if ( hasText ) {
			args[ key ] = text;
			long[ key ] = text.length > 40 && block !== 'core/heading' ? LONG_TEXT : LONG_TITLE;
			empty[ key ] = '';
		}
	}
	for ( const { name, min = 1, max, optional, items, allowedBlocks, allowedPatterns, allowedPatternCategories } of pattern.slots ) {
		const key = `slot.${ name }`;
		const repeat = ( length ) => Array.from( { length }, ( _, index ) => ( { markup: items[ index % items.length ] } ) );
		const accepted = [ ...( allowedBlocks ?? [] ), ...( allowedPatterns ?? [] ), ...( allowedPatternCategories ?? [] ).map( ( category ) => `patterns in the category ${ category }` ) ];
		argTypes[ key ] = { name, description: accepted.length ? `Accepts ${ accepted.join( ', ' ) }` : undefined, control: 'object', table: { category: 'Slots', type: { summary: `${ optional ? 0 : min }–${ max ?? '…' } blocks` } } };
		if ( items.length ) {
			long[ key ] = repeat( max ?? 12 );
			const fewest = optional ? 0 : min;
			if ( fewest !== items.length ) {
				limits.push( { name: fewest ? `${ name }: only ${ fewest }` : `Without ${ name.toLowerCase() }`, args: { [ key ]: repeat( fewest ) } } );
			}
		}
	}
	stories.push( ...limits );
	if ( Object.keys( long ).length ) {
		stories.push( { name: 'Too much', tags: [ 'worst-case' ], args: long } );
	}
	if ( Object.keys( empty ).length ) {
		// Blocks of WordPress keep an empty heading, and that is not a mistake of the pattern.
		stories.push( { name: 'Empty', tags: [ 'worst-case' ], args: empty, parameters: { a11y: { options: { rules: { 'empty-heading': { enabled: false } } } } } } );
	}
	return { meta: { title: `${ group }/${ pattern.title }`, args, argTypes, parameters: { controls: { disableSaveFromUI: true }, wordpress: { pattern: pattern.name }, docs: { description: { component: pattern.description } } } }, stories };
}

/** In a template for one page or post, the editor shows examples for its title, content and image. */
const getIntended = ( template ) => ( template?.isSingle ? { siteAndEditor: { intended: 'The site shows a page in this template, and the editor shows examples for its content.' } } : {} );

/** A template, or a part of them, such as the header. */
const createTemplateStories = ( slug, isPart, { parts, templates, theme }, group ) => {
	const { area, description, isSingle, title } = ( isPart ? parts : templates ).find( ( { name } ) => name === slug ) ?? {};
	return {
		meta: {
			title: `${ group }/${ title && title !== slug ? title : toTitle( slug ) }`,
			args: {},
			argTypes: {},
			parameters: {
				controls: { disable: true },
				...getIntended( { isSingle } ),
				wordpress: { template: { kind: isPart ? 'part' : 'template', slug, area }, content: isPart ? { markup: `<!-- wp:template-part ${ JSON.stringify( { slug, theme } ) } /-->` } : { template: slug } },
				docs: { description: { component: description || `The ${ isPart ? 'template part' : 'template' } "${ slug }".` } },
			},
		},
		stories: [ { name: 'Default', args: {} } ],
	};
};

/** The styles that a theme adds to blocks of WordPress, each with the example that the block has for the inserter. */
const createStyleStories = ( styles, group ) => ( {
	meta: { title: group, args: {}, argTypes: {}, parameters: { controls: { disable: true }, wordpress: {}, docs: { description: { component: 'The styles that the theme adds to blocks.' } } } },
	stories: styles.map( ( { block, title, parent, name, label } ) => {
		const styled = { name: block, attributes: { ...CORE[ block ], className: `is-style-${ name }` }, isExample: ! CORE[ block ] };
		return { name: `${ title }: ${ label }`, args: { children: [ parent ? { name: parent, innerBlocks: [ styled ] } : styled ] } };
	} ),
} );

/** A component that cannot have stories yet. Its story says why. */
const createErrorStories = ( { title, message } ) => ( {
	meta: { title, args: {}, argTypes: {}, parameters: { controls: { disable: true }, wordpress: { error: message }, docs: { description: { component: '' } } } },
	stories: [ { name: 'Default', args: {} } ],
} );

/** Names of exports, which cannot have spaces. */
const toExport = ( name ) => name.replace( /[^A-Za-z0-9]+(.)?/g, ( _, letter = '' ) => letter.toUpperCase() ).replace( /^(\d)/, '_$1' );

/**
 * Returns the code of a file with stories.
 *
 * @param {Object}  component The result of one of the functions above.
 * @param {?string} written   The file with the stories that someone wrote. Its default export also applies to these.
 */
function toCsf( { meta, stories }, written ) {
	const { block, pattern, ...other } = meta.parameters.wordpress;
	return `import { extend, reference } from '@sloppress/storybook';
${ written ? `import * as written from ${ JSON.stringify( written ) };` : 'const written = {};' }
const meta = ${ JSON.stringify( meta ) };
export default extend( { ...meta, component: reference( ${ JSON.stringify( pattern ? 'core/block' : block ?? null ) }, ${ JSON.stringify( pattern ?? null ) }, meta, ${ JSON.stringify( other.content ?? null ) } ) }, written.default );
${ stories.map( ( { name, ...story } ) => `export const ${ toExport( name ) } = ${ JSON.stringify( { ...story, name } ) };\n` ).join( '' ) }`;
}

module.exports = { createBlockStories, createErrorStories, createPatternStories, createStyleStories, createTemplateStories, toCsf, toExport, toTitle };
