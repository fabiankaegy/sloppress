import type { Field } from '@wordpress/dataviews';
import { ContentControl } from './content-control';
import type { Values } from './types';

/**
 * Adds to a field of posts what only JavaScript can have. The forms of a post use it,
 * and quick edit.
 *
 * @param field The field, from PHP.
 * @return The field.
 */
export function getPostField( field: Field< Values > ): Field< Values > {
	const { id, type, elements } = field;
	if ( id === 'content' ) {
		return { ...field, Edit: ContentControl };
	}
	if ( id === 'ping_status' ) {
		return {
			...field,
			getValue: ( { item } ) => item.ping_status === 'open',
			setValue: ( { value } ) => ( {
				ping_status: value ? 'open' : 'closed',
			} ),
		};
	}
	if ( id === 'featured_media' ) {
		return {
			...field,
			// The API has no image as 0.
			getValue: ( { item } ) => item.featured_media || undefined,
			setValue: ( { value } ) => ( { featured_media: value ?? 0 } ),
		};
	}
	if ( type === 'array' && elements && ! id.startsWith( 'meta.' ) ) {
		// The control only accepts strings, and terms have numbers.
		const getValue = ( { item }: { item: Values } ): string[] =>
			( item[ id ] ?? [] ).map( String );
		return {
			...field,
			elements: elements.map( ( { value, label } ) => ( {
				value: String( value ),
				label,
			} ) ),
			getValue,
			setValue: ( { value } ) => ( { [ id ]: value.map( Number ) } ),
			render: ( { item } ) => {
				const value = getValue( { item } );
				return elements
					.filter( ( element ) =>
						value.includes( String( element.value ) )
					)
					.map( ( { label } ) => label )
					.join( ', ' );
			},
		};
	}
	return field;
}
