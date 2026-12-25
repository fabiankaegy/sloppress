/*
 * The colors and the fonts that a theme offers, as two lists. Picking from one keeps the other.
 *
 * The admin app shows the lists before the editor is there, so this file has no imports.
 */

/** What this needs of a `theme.json`, a variation of it, or the changes of the user. */
export interface StylesConfig {
	settings?: object;
	styles?: object;
	title?: string;
}

export type ChoiceKind = 'colors' | 'fonts';

export interface Choice {
	/** The name, or null for what the theme has without any variation. */
	title: string | null;
	/** The first colors, for the list of colors. */
	swatches: string[];
	/** The CSS font families of headings and text, for the list of fonts. */
	fonts: string[];
	/** The part of the variation that it changes. */
	config: StylesConfig;
}

type Tree = Record< string, unknown >;

type Test = ( name: string, value: unknown ) => boolean;

/** Every kind is a key that can be at any level of a `theme.json`. */
const IS_KIND: Record< ChoiceKind, Test > = {
	colors: ( name ) => name === 'color',
	fonts: ( name ) => name === 'typography',
};

/**
 * The colors and fonts that someone added to the site. Posts can use them, so they always stay.
 * @param name
 * @param value
 */
const isAdded: Test = ( name, value ) =>
	name === 'custom' && Array.isArray( value );

const isTree = ( value: unknown ): value is Tree =>
	typeof value === 'object' && value !== null && ! Array.isArray( value );

/**
 * PHP has an empty object as an empty list.
 * @param value
 */
const isEmpty = ( value: unknown ) =>
	value === undefined ||
	( typeof value === 'object' &&
		value !== null &&
		! Object.keys( value ).length );

/**
 * Splits a tree into what a test finds, and the rest. Both keep their place, without empty objects.
 *
 * @param tree      The tree.
 * @param test      Whether to find something.
 * @param isWithout Whether to return the rest.
 */
function pick( tree: unknown, test: Test, isWithout = false ): Tree {
	const result: Tree = {};
	for ( const [ name, value ] of Object.entries( tree ?? {} ) ) {
		let part = value;
		if ( test( name, value ) ) {
			part = isWithout ? undefined : value;
		} else if ( isTree( value ) ) {
			part = pick( value, test, isWithout );
		} else if ( ! isWithout ) {
			part = undefined;
		}
		if ( ! isEmpty( part ) ) {
			result[ name ] = part;
		}
	}
	return result;
}

function merge( first: unknown, second: unknown ): unknown {
	if ( ! isTree( first ) || ! isTree( second ) ) {
		return second === undefined ? first : second;
	}
	const result = { ...first };
	for ( const [ name, value ] of Object.entries( second ) ) {
		result[ name ] = merge( result[ name ], value );
	}
	return result;
}

function isSame( first: unknown, second: unknown ): boolean {
	if ( first === second || ( isEmpty( first ) && isEmpty( second ) ) ) {
		return true;
	}
	if (
		typeof first !== 'object' ||
		typeof second !== 'object' ||
		! first ||
		! second
	) {
		return false;
	}
	const names = new Set( [
		...Object.keys( first ),
		...Object.keys( second ),
	] );
	return [ ...names ].every( ( name ) =>
		isSame( ( first as Tree )[ name ], ( second as Tree )[ name ] )
	);
}

const getPart = ( config: StylesConfig, kind: ChoiceKind ): StylesConfig => ( {
	settings: pick( pick( config.settings, IS_KIND[ kind ] ), isAdded, true ),
	styles: pick( config.styles, IS_KIND[ kind ] ),
} );

const hasPart = ( { settings, styles }: StylesConfig ) =>
	! isEmpty( settings ) || ! isEmpty( styles );

function get( tree: unknown, path: string ): any {
	return path
		.split( '.' )
		.reduce< unknown >(
			( value, name ) => ( value as Tree | undefined )?.[ name ],
			tree
		);
}

/**
 * Returns the presets that a theme has, without those of WordPress.
 *
 * @param presets A list, or lists by who added them.
 */
function getPresets( presets: any ): Record< string, string >[] {
	return Array.isArray( presets )
		? presets
		: [ ...( presets?.theme ?? [] ), ...( presets?.custom ?? [] ) ];
}

/**
 * Finds the value of a preset, such as `var:preset|color|base`.
 *
 * @param value   A reference to a preset, or a CSS value.
 * @param presets The presets.
 * @param name    The property with the value.
 */
function resolve(
	value: unknown,
	presets: Record< string, string >[],
	name: string
): string | undefined {
	if ( typeof value !== 'string' ) {
		return undefined;
	}
	const slug = value.match(
		/^var(?::preset\|[\w-]+\||\(--wp--preset--(?:color|font-family)--)([\w-]+)\)?$/
	)?.[ 1 ];
	const resolved = slug
		? presets.find( ( preset ) => preset.slug === slug )?.[ name ]
		: value;
	// The admin does not have the custom properties of the theme.
	return resolved?.includes( 'var(' ) ? undefined : resolved;
}

function getSwatches( config: StylesConfig ) {
	const palette = getPresets( get( config, 'settings.color.palette' ) );
	const colors = [
		resolve( get( config, 'styles.color.background' ), palette, 'color' ),
		resolve( get( config, 'styles.color.text' ), palette, 'color' ),
		...palette.map( ( { color } ) => resolve( color, [], 'color' ) ),
	].filter( ( value ) => value !== undefined );
	return [ ...new Set( colors ) ].slice( 0, 5 );
}

function getFonts( config: StylesConfig ) {
	const families = getPresets(
		get( config, 'settings.typography.fontFamilies' )
	);
	const text = resolve(
		get( config, 'styles.typography.fontFamily' ),
		families,
		'fontFamily'
	);
	const heading = resolve(
		get( config, 'styles.elements.heading.typography.fontFamily' ),
		families,
		'fontFamily'
	);
	return [ heading ?? text, text ].filter( ( value ) => value !== undefined );
}

/**
 * Returns what someone can pick. The first choice is the theme without a variation.
 *
 * @param kind       What the list is for.
 * @param variations The variations of the theme.
 * @param theme      The styles of the theme.
 * @return The choices, or an empty list when there is only one.
 */
export function getChoices(
	kind: ChoiceKind,
	variations: StylesConfig[],
	theme: StylesConfig
): Choice[] {
	const all = variations
		.map( ( variation ) => ( {
			variation,
			part: getPart( variation, kind ),
		} ) )
		.filter( ( { part } ) => hasPart( part ) );
	// Many themes have variations for only the colors. In others, this takes the colors of whole ones.
	const own = all.filter(
		( { variation, part } ) =>
			isEmpty( pick( variation.settings, IS_KIND[ kind ], true ) ) &&
			isEmpty( pick( variation.styles, IS_KIND[ kind ], true ) ) &&
			hasPart( part )
	);
	const choices: Choice[] = [];
	const add = ( title: string | null, config: StylesConfig ) => {
		if ( choices.some( ( choice ) => isSame( choice.config, config ) ) ) {
			return;
		}
		const merged = merge( theme, config ) as StylesConfig;
		choices.push( {
			title,
			swatches: kind === 'colors' ? getSwatches( merged ) : [],
			fonts: kind === 'fonts' ? getFonts( merged ) : [],
			config,
		} );
	};
	add( null, {} );
	for ( const { variation, part } of own.length ? own : all ) {
		add( variation.title ?? '', part );
	}
	return choices.length > 1 ? choices : [];
}

/**
 * Returns which choice the site has.
 *
 * @param kind    What the list is for.
 * @param choices The choices.
 * @param user    The changes of the user.
 * @return The index, or -1 when someone changed more than that.
 */
export function getCurrentChoice(
	kind: ChoiceKind,
	choices: Choice[],
	user: StylesConfig
): number {
	const part = getPart( user, kind );
	return choices.findIndex(
		( { config } ) =>
			isSame( config.settings, part.settings ) &&
			isSame( config.styles, part.styles )
	);
}

/**
 * Returns the changes of the user with another choice, and everything else as it is.
 *
 * @param kind          What the list is for.
 * @param choice        The choice.
 * @param choice.config
 * @param user          The changes of the user.
 */
export function applyChoice(
	kind: ChoiceKind,
	{ config }: Choice,
	user: StylesConfig
): StylesConfig {
	const replace = ( name: 'settings' | 'styles' ) =>
		merge(
			pick( user[ name ], IS_KIND[ kind ], true ),
			config[ name ] ?? {}
		) as object;
	return {
		...user,
		settings: merge(
			replace( 'settings' ),
			pick( user.settings, isAdded )
		) as object,
		styles: replace( 'styles' ),
	};
}
