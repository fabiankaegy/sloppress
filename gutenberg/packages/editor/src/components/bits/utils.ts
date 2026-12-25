import {
	getBlockBindingsSource,
	getBlockBindingsSources,
} from '@wordpress/blocks';
import type {
	BlockBindingsSource,
	BlockBindingsSourceField,
	BlockBindingsSourceFieldSetting,
} from '@wordpress/blocks';
import type { RichTextFormat } from '@wordpress/rich-text';
import type { ItemContext } from '../../bindings/item';

export const BIT_FORMAT_NAME = 'core/bit';

export type BlockContext = Record< string, unknown >;

export type BitArgs = Record< string, string | number | boolean | null >;

/**
 * A bit that is not saved yet, or was read from the saved attributes.
 */
export type Bit = {
	/**
	 * The name of the block bindings source.
	 */
	name: string;
	/**
	 * The context that the source needs.
	 */
	usesContext: string[];
	field: BlockBindingsSourceField;
	/**
	 * The arguments of the field and its settings.
	 */
	args: BitArgs;
};

type SavedObject = RichTextFormat & {
	unregisteredAttributes?: Record< string, string >;
};

const getWords = ( text: string ) =>
	text
		.normalize( 'NFD' )
		.replace( /\p{M}/gu, '' )
		.toLowerCase()
		.split( /\s+/ )
		.filter( Boolean );

/**
 * Returns the attribute that saves an argument. `startYear` is
 * `data-start-year`, as in `dataset`.
 *
 * @param name The name of the argument.
 */
function getAttributeName( name: string ) {
	return `data-${ name.replace(
		/[A-Z]/g,
		( letter ) => `-${ letter.toLowerCase() }`
	) }`;
}

/**
 * Returns the attributes of the element, from an object in rich text.
 *
 * @param object The object.
 */
export function getSavedAttributes(
	object: RichTextFormat
): Record< string, string > {
	return {
		...( object as SavedObject ).unregisteredAttributes,
		...object.attributes,
	};
}

function parseSetting(
	{ type = 'string', elements, ...setting }: BlockBindingsSourceFieldSetting,
	saved: string | undefined
) {
	const defaultValue = setting.default ?? null;
	if (
		saved === undefined ||
		( elements &&
			! elements.some( ( { value } ) => String( value ) === saved ) )
	) {
		return defaultValue;
	}
	if ( type === 'boolean' ) {
		return [ 'true', '1' ].includes( saved );
	}
	if ( type === 'integer' || type === 'number' ) {
		const number = saved === '' ? NaN : Number( saved );
		const isValid =
			type === 'integer'
				? Number.isInteger( number )
				: Number.isFinite( number );
		return isValid ? number : defaultValue;
	}
	return saved;
}

/**
 * Returns the values that a source has in a place.
 *
 * @param source  The source.
 * @param context The context of the block that holds the text.
 */
function getFields(
	source: Omit< BlockBindingsSource, 'name' > | undefined,
	context?: BlockContext
) {
	// The items of each list have other parts.
	const item = source?.usesContext?.includes( 'repeat/item' )
		? ( context?.[ 'repeat/item' ] as ItemContext | undefined )
		: undefined;
	return item?.fields ?? source?.fields ?? [];
}

/**
 * Finds the field that saved attributes refer to, and reads its arguments. The
 * server does the same in `_wp_parse_bit()`.
 *
 * @param object  The object in rich text.
 * @param context The context of the block that holds the text.
 *
 * @return The bit, or nothing when its source does not offer it.
 */
export function parseBit(
	object: RichTextFormat,
	context?: BlockContext
): Bit | undefined {
	const saved = getSavedAttributes( object );
	const source = getBlockBindingsSource( saved.value );
	const field = getFields( source, context ).find( ( { args } ) =>
		Object.entries( args ).every(
			( [ name, value ] ) =>
				saved[ getAttributeName( name ) ] === String( value )
		)
	);
	if ( ! field ) {
		return;
	}
	const args: BitArgs = { ...field.args };
	for ( const [ name, setting ] of Object.entries( field.settings ) ) {
		args[ name ] = parseSetting(
			setting,
			saved[ getAttributeName( name ) ]
		);
	}
	return {
		name: saved.value,
		usesContext: source!.usesContext ?? [],
		field,
		args,
	};
}

/**
 * Returns the attributes that save a bit. A setting with its default is left
 * out.
 *
 * @param bit The bit.
 */
export function getBitAttributes( bit: Bit ) {
	const { name, field, args } = bit;
	const attributes: Record< string, string > = { value: name };
	for ( const [ key, value ] of Object.entries( args ) ) {
		const isDefault =
			key in field.settings &&
			( value ?? '' ) === ( field.settings[ key ].default ?? '' );
		if ( ! isDefault && value !== null && value !== undefined ) {
			attributes[ getAttributeName( key ) ] = String( value );
		}
	}
	return attributes;
}

/**
 * Whether a bit is what the writer searches for.
 *
 * @param search The search.
 * @param texts  What the writer sees of the bit.
 */
export function isMatch( search: string, ...texts: string[] ) {
	const words = getWords( texts.join( ' ' ) );
	return getWords( search ).every( ( part ) =>
		words.some( ( word ) => word.startsWith( part ) )
	);
}

/**
 * Returns the arguments of a field, with the defaults of its settings.
 *
 * @param field The field.
 */
export function getDefaultArgs( field: BlockBindingsSourceField ): BitArgs {
	return {
		...field.args,
		...Object.fromEntries(
			Object.entries( field.settings ).map( ( [ key, setting ] ) => [
				key,
				setting.default ?? null,
			] )
		),
	};
}

/**
 * Returns the bits that a writer can choose from.
 *
 * @param context The context of the block that holds the text.
 * @param types   The types that can be used in this place.
 */
export function getAvailableBits(
	context: BlockContext,
	types: BlockBindingsSourceField[ 'type' ][] = [ 'string', 'date' ]
): Bit[] {
	return Object.entries( getBlockBindingsSources() ).flatMap(
		( [ name, source ] ) => {
			const { usesContext = [] } = source;
			// Unlike a post, a term is never known later: a template is for
			// posts, unless a block around the text lists terms.
			if ( usesContext.includes( 'termId' ) && ! context.termId ) {
				return [];
			}
			if (
				usesContext.includes( 'repeat/item' ) &&
				! context[ 'repeat/item' ]
			) {
				return [];
			}
			return getFields( source, context )
				.filter(
					( { type, post_types: postTypes, removed } ) =>
						! removed &&
						types.includes( type ) &&
						( ! postTypes?.length ||
							! context.postType ||
							postTypes.includes( context.postType as string ) )
				)
				.map( ( field ) => ( {
					name,
					usesContext,
					field,
					args: getDefaultArgs( field ),
				} ) );
		}
	);
}
