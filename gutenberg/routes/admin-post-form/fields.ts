import type { Field, Form } from '@wordpress/dataviews';
import { ContentControl } from './content-control';
import { CountLink } from './count-link';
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
	if ( id === 'revisions' || id === 'comments' ) {
		return {
			...field,
			isVisible: ( item ) => !! item[ id ],
			render: CountLink,
		};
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
		// The control searches in the values, so it gets the names of the terms and not their IDs.
		// A taxonomy without a fixed list has names already.
		const hasIds = typeof elements[ 0 ]?.value === 'number';
		const names = new Map< string, string | number >();
		for ( const { value, label } of elements ) {
			names.set(
				names.has( label ) ? `${ label } (${ value })` : label,
				value
			);
		}
		const labels = new Map(
			Array.from( names, ( [ name, value ] ) => [ value, name ] )
		);
		const getValue = ( { item }: { item: Values } ): string[] =>
			( item[ id ] ?? [] ).map(
				( value: string | number ) =>
					labels.get( value ) ?? String( value )
			);
		return {
			...field,
			elements: Array.from( names.keys(), ( name ) => ( {
				value: name,
				label: name,
			} ) ),
			getValue,
			setValue: ( { item, value } ) => ( {
				[ id ]: value.flatMap( ( name: string ) => {
					// A term that the post has already can be missing in the list. Others have to exist.
					const known =
						names.get( name ) ??
						( item[ id ] ?? [] ).find(
							( current: string | number ) =>
								String( current ) === name
						);
					return known ?? ( hasIds ? [] : name );
				} ),
			} ),
			render: ( { item } ) => getValue( { item } ).join( ', ' ),
		};
	}
	return field;
}

/**
 * Takes the heading away when a form has only one section. It says nothing then, and next to the fields
 * is a column with nothing else.
 *
 * @param form     The form. Each of its cards is a section.
 * @param hasBoxes Whether there are boxes of plugins below the fields, which are sections too.
 */
export function withoutOnlyHeading( form: Form, hasBoxes: boolean ): Form {
	const isSection = ( field: NonNullable< Form[ 'fields' ] >[ number ] ) =>
		typeof field !== 'string' && field.layout?.type === 'card';
	const sections = form.fields?.filter( isSection ) ?? [];
	const [ only ] = sections;
	if (
		hasBoxes ||
		sections.length !== 1 ||
		typeof only === 'string' ||
		only.description
	) {
		return form;
	}
	return {
		...form,
		fields: form.fields!.map( ( field ) =>
			field === only
				? { ...only, layout: { type: 'card', withHeader: false } }
				: field
		),
	};
}
