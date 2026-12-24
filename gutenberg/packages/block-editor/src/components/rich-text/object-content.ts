import { useContext, useMemo } from '@wordpress/element';
import { useRegistry, useSelect } from '@wordpress/data';
import type { SelectFunction } from '@wordpress/data';
import {
	RichTextData,
	create,
	store as richTextStore,
	toHTMLString,
} from '@wordpress/rich-text';
import type { RichTextFormat } from '@wordpress/rich-text';
import BlockContext from '../block-context';
import type { RichTextFieldValue } from './types';

/**
 * Key of a private option of format types that are not editable. The function
 * returns the HTML to show for an object, or `undefined` to show what is saved.
 * It changes nothing in the value.
 */
export const selectObjectContentKey = Symbol( 'selectObjectContent' );

type SelectObjectContent = (
	select: SelectFunction,
	object: RichTextFormat,
	blockContext: Record< string, unknown >
) => string | undefined;

type FormatTypeWithContent = {
	name: string;
	className: string | null;
	[ selectObjectContentKey ]?: SelectObjectContent;
};

const EMPTY_ARRAY: RichTextFormat[] = [];

const getObjectKey = ( {
	type,
	attributes,
	innerHTML,
	unregisteredAttributes,
}: RichTextFormat & { unregisteredAttributes?: object } ) =>
	JSON.stringify( [ type, attributes, unregisteredAttributes, innerHTML ] );

/**
 * Returns the objects of a value that show content from the store. Most values
 * have none, so this has to be cheap for them.
 *
 * @param value The value of the field.
 *
 * @return The objects.
 */
export function useObjectsWithContent( value: unknown ): RichTextFormat[] {
	const registry = useRegistry();
	return useMemo( () => {
		const isData = value instanceof RichTextData;
		if ( ! value || ( ! isData && typeof value !== 'string' ) ) {
			return EMPTY_ARRAY;
		}
		if ( isData && ! value.replacements.some( Boolean ) ) {
			return EMPTY_ARRAY;
		}
		const formatTypes = (
			registry
				.select( richTextStore )
				.getFormatTypes() as unknown as FormatTypeWithContent[]
		 ).filter(
			( formatType ) =>
				formatType[ selectObjectContentKey ] &&
				( isData || value.includes( formatType.className! ) )
		);
		if ( ! formatTypes.length ) {
			return EMPTY_ARRAY;
		}
		const objects = create( { html: value } ).replacements.filter(
			( object ) =>
				formatTypes.some( ( { name } ) => name === object?.type )
		);
		return objects.length ? objects : EMPTY_ARRAY;
	}, [ registry, value ] );
}

/**
 * Selects the content of objects. It is one string, so that a subscription can
 * compare it.
 *
 * @param select       The select function.
 * @param objects      The objects.
 * @param blockContext The context of the block that holds the objects.
 *
 * @return The content, for `createGetObjectContent`.
 */
export function selectObjectContents(
	select: SelectFunction,
	objects: RichTextFormat[],
	blockContext: Record< string, unknown >
): string | undefined {
	if ( ! objects.length ) {
		return;
	}
	const contents: Record< string, string | undefined > = {};
	for ( const object of objects ) {
		const formatType = select( richTextStore ).getFormatType(
			object.type
		) as unknown as FormatTypeWithContent | undefined;
		contents[ getObjectKey( object ) ] = formatType?.[
			selectObjectContentKey
		]?.( select, object, blockContext );
	}
	return JSON.stringify( contents );
}

export function createGetObjectContent( contents: string | undefined ) {
	if ( ! contents ) {
		return;
	}
	const parsed: Record< string, string | undefined > = JSON.parse( contents );
	return ( object: RichTextFormat ) => parsed[ getObjectKey( object ) ];
}

/**
 * Returns a value with the content that its objects show, for a field that is
 * not editable.
 *
 * @param value The value of the field.
 *
 * @return The value, or its HTML when it has such objects.
 */
export function useValueWithObjectContent(
	value: RichTextFieldValue | null | undefined
): RichTextFieldValue | null | undefined {
	const blockContext = useContext( BlockContext );
	const objects = useObjectsWithContent( value );
	const contents = useSelect(
		( select: SelectFunction ) =>
			selectObjectContents( select, objects, blockContext ),
		[ objects, blockContext ]
	);
	return useMemo( () => {
		const getObjectContent = createGetObjectContent( contents );
		if ( ! getObjectContent ) {
			return value;
		}
		const record = create( { html: value as string | RichTextData } );
		return toHTMLString( {
			value: {
				...record,
				replacements: record.replacements.map( ( object ) => ( {
					...object,
					innerHTML: getObjectContent( object ) ?? object.innerHTML,
				} ) ),
			},
		} );
	}, [ value, contents ] );
}
