import { isPlainObject, setImmutably } from '../../utils/object';
import { cleanEmptyObject } from '../../hooks/utils';

export type Attributes = Record< string, unknown >;

/**
 * What changed in the look of a block: the settings, each with all places where
 * it can be stored. An undefined value was not there, or was removed.
 */
export type StyleChange = {
	path: string[];
	before: unknown;
	value: unknown;
}[][];

// Attributes for the look of a block. All others are left alone, because they
// can be content, a link, or an ID.
const STYLE_ATTRIBUTES = [
	'align',
	'aspectRatio',
	'backgroundColor',
	'borderColor',
	'contentPosition',
	'customGradient',
	'customOverlayColor',
	'dimRatio',
	'fitText',
	'fontFamily',
	'fontSize',
	'gradient',
	'height',
	'layout',
	'minHeight',
	'minHeightUnit',
	'overlayColor',
	'scale',
	'style',
	'textAlign',
	'textColor',
	'textShadow',
	'verticalAlignment',
	'width',
];

// An image is content, and a place in a grid belongs to one block.
const IGNORED_STYLES = [
	'background.backgroundImage',
	'layout.columnStart',
	'layout.rowStart',
];

// The same setting can be stored in several places: a preset in an attribute,
// and a custom value in `style`. Only one of them can be there.
const SETTINGS = [
	[ 'textColor', 'style.color.text' ],
	[
		'backgroundColor',
		'gradient',
		'style.color.background',
		'style.color.gradient',
		'style.background.gradient',
	],
	[ 'overlayColor', 'customOverlayColor', 'gradient', 'customGradient' ],
	[ 'borderColor', 'style.border.color' ],
	[ 'fontSize', 'fitText', 'style.typography.fontSize' ],
	[ 'fontFamily', 'style.typography.fontFamily' ],
	[ 'textShadow', 'style.typography.textShadow' ],
	[ 'minHeight', 'minHeightUnit' ],
].map( ( paths ) => paths.map( ( path ) => path.split( '.' ) ) );

const BLOCK_STYLE = /(^|\s)is-style-\S+/g;

/**
 * Whether an attribute is about the look of a block.
 *
 * @param name Name of the attribute.
 * @return Whether it is a style.
 */
export function isStyleAttribute( name: string ) {
	return name === 'className' || STYLE_ATTRIBUTES.includes( name );
}

const getValue = ( object: unknown, path: string[] ) =>
	path.reduce< unknown >(
		( value, key ) => ( isPlainObject( value ) ? value[ key ] : undefined ),
		object
	);

const isEqual = ( a: unknown, b: unknown ) =>
	a === b || JSON.stringify( a ) === JSON.stringify( b );

// The default style of a block, such as "fill" for a button, is the same as none.
const getBlockStyles = ( className: unknown, defaultStyle = 'default' ) =>
	( typeof className === 'string' &&
		className
			.match( BLOCK_STYLE )
			?.map( ( style ) => style.trim() )
			.filter(
				( style ) =>
					style !== 'is-style-default' &&
					style !== `is-style-${ defaultStyle }`
			)
			.join( ' ' ) ) ||
	undefined;

// Styles for a screen size or a state, such as `@mobile`, `:hover` or `-open`,
// have the same shape as the ones around them.
const splitState = ( path: string[] ) => {
	let length = path[ 0 ] === 'style' ? 1 : 0;
	while ( length && /^[@:-]/.test( path[ length ] ?? '' ) ) {
		length++;
	}
	return length > 1
		? {
				state: path.slice( 0, length ),
				rest: [ 'style', ...path.slice( length ) ],
			}
		: { state: [], rest: path };
};

const startsWith = ( path: string[], start: string[] ) =>
	start.every( ( key, index ) => path[ index ] === key );

function getChangedPaths(
	before: unknown,
	after: unknown,
	path: string[]
): string[][] {
	if ( isEqual( before, after ) ) {
		return [];
	}
	if (
		( ! isPlainObject( before ) && before !== undefined ) ||
		( ! isPlainObject( after ) && after !== undefined ) ||
		// An object with nothing in it is a value, too.
		! Object.keys( { ...before, ...after } ).length
	) {
		return [ path ];
	}
	return Object.keys( { ...before, ...after } ).flatMap( ( key ) =>
		getChangedPaths( before?.[ key ], after?.[ key ], [ ...path, key ] )
	);
}

/**
 * Returns all places where the same setting can be stored, for the same screen
 * size and state.
 *
 * @param path One of the places.
 * @return The places, with this one.
 */
function getPlaces( path: string[] ): string[][] {
	const { state, rest } = splitState( path );
	const others = SETTINGS.filter( ( setting ) =>
		setting.some( ( start ) => startsWith( rest, start ) )
	)
		.flat()
		.filter( ( other ) => ! startsWith( rest, other ) );
	return [
		path,
		...( state.length
			? others
					.filter( ( [ name ] ) => name === 'style' )
					.map( ( other ) => [ ...state, ...other.slice( 1 ) ] )
			: others ),
	];
}

/**
 * Returns what changed in the look of a block.
 *
 * @param before       Attributes before the change.
 * @param after        Attributes after the change.
 * @param defaultStyle Name of the default style of the block.
 * @return The change, which is empty when the block looks the same.
 */
export function getStyleChange(
	before: Attributes,
	after: Attributes,
	defaultStyle?: string
): StyleChange {
	const styles = {
		path: [ 'className' ],
		before: getBlockStyles( before.className, defaultStyle ),
		value: getBlockStyles( after.className, defaultStyle ),
	};
	const settings = STYLE_ATTRIBUTES.flatMap( ( name ) =>
		getChangedPaths( before[ name ], after[ name ], [ name ] )
	)
		.filter( ( path ) => {
			const { rest } = splitState( path );
			return ! IGNORED_STYLES.some( ( ignored ) =>
				startsWith( rest, [ 'style', ...ignored.split( '.' ) ] )
			);
		} )
		.map( ( path ) =>
			getPlaces( path ).map( ( place ) => ( {
				path: place,
				before: getValue( before, place ),
				value: getValue( after, place ),
			} ) )
		);
	return styles.before === styles.value
		? settings
		: [ [ styles ], ...settings ];
}

/**
 * Whether a block had the same value for a setting as the changed block. If it
 * had another one, somebody made it different on purpose.
 *
 * @param attributes   Attributes of the block.
 * @param setting      The setting that changed.
 * @param defaultStyle Name of the default style of the block.
 * @return Whether the value is the same.
 */
const hadSameValue = (
	attributes: Attributes,
	setting: StyleChange[ number ],
	defaultStyle?: string
) =>
	setting.every( ( { path, before } ) => {
		if ( path[ 0 ] === 'className' ) {
			return (
				getBlockStyles( attributes.className, defaultStyle ) === before
			);
		}
		// One value for all sides is another one than that of a single side.
		const hasShorthand = path.some( ( _, index ) => {
			const parent = getValue( attributes, path.slice( 0, index ) );
			return parent !== undefined && ! isPlainObject( parent );
		} );
		return (
			! hasShorthand &&
			isEqual(
				cleanEmptyObject( getValue( attributes, path ) ),
				cleanEmptyObject( before )
			)
		);
	} );

const isColor = ( setting: StyleChange[ number ] ) =>
	setting.some( ( { path } ) => /color|gradient/i.test( path.join( '.' ) ) );

/**
 * Returns the attributes that give a block a change.
 *
 * @param attributes            Attributes of the block.
 * @param change                The change.
 * @param options
 * @param options.defaultStyle  Name of the default style of the block.
 * @param options.isOnSameColor Whether the containers around both blocks have
 *                              the same colors. Black text on a white card can
 *                              not be read on a black one.
 * @return The attributes that are different, or undefined if there are none.
 */
export function applyStyleChange(
	attributes: Attributes,
	change: StyleChange,
	{
		defaultStyle,
		isOnSameColor = true,
	}: { defaultStyle?: string; isOnSameColor?: boolean } = {}
): Attributes | undefined {
	let updated = attributes;
	for ( const setting of change ) {
		if (
			! hadSameValue( attributes, setting, defaultStyle ) ||
			( ! isOnSameColor && isColor( setting ) )
		) {
			continue;
		}
		for ( const { path, value } of setting ) {
			if ( path[ 0 ] === 'className' ) {
				const others = String( attributes.className ?? '' ).replace(
					BLOCK_STYLE,
					''
				);
				updated = {
					...updated,
					className:
						`${ others } ${ value ?? '' }`.trim() || undefined,
				};
			} else if ( ! isEqual( getValue( updated, path ), value ) ) {
				updated = setImmutably( updated, path, value );
			}
		}
	}

	const changed = Object.fromEntries(
		Object.keys( updated )
			.map( ( name ) => [ name, cleanEmptyObject( updated[ name ] ) ] )
			.filter(
				( [ name, value ] ) =>
					! isEqual(
						value,
						cleanEmptyObject( attributes[ name as string ] )
					)
			)
	);
	return Object.keys( changed ).length ? changed : undefined;
}

/**
 * Describes the colors that a container gives to what is in it.
 *
 * @param attributes Attributes of the container.
 * @return The colors, which are the same text for the same colors.
 */
export function describeColors( attributes: Attributes | null ) {
	const style = attributes?.style as Attributes | undefined;
	return JSON.stringify( [
		attributes?.textColor,
		attributes?.backgroundColor,
		attributes?.gradient,
		attributes?.overlayColor,
		attributes?.customOverlayColor,
		cleanEmptyObject( style?.color ),
		cleanEmptyObject( style?.background ),
		// The style of a section has colors, too.
		getBlockStyles( attributes?.className ),
	] );
}

/**
 * Whether a change is about the room that a block gets next to the ones around
 * it. They share it, so the same change makes no sense for them.
 *
 * @param change The change.
 * @return Whether it only makes sense for blocks in other containers.
 */
export function isSharedWithSiblings( change: StyleChange ) {
	return change
		.flat()
		.some(
			( { path } ) =>
				path[ 0 ] === 'width' ||
				startsWith( splitState( path ).rest, [ 'style', 'layout' ] )
		);
}
