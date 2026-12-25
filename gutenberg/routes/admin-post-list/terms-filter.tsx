import type { DataFormControlProps, Field } from '@wordpress/dataviews';
import { TermsControl, type Term } from './terms-control';
import type { Item } from './types';

/** The names of the terms that a filter had, by their ID. The filter itself only has the IDs. */
const names = new Map< number, string >();

/** The controls, by the route of their terms. With a new one, the filter would lose its focus. */
const controls = new Map< string, Field< Item >[ 'Edit' ] >();

/**
 * Remembers the names of the terms in the filters, from the server.
 *
 * @param termNames The names, by the ID.
 */
export function rememberTermNames( termNames: Record< string, string > ) {
	for ( const [ id, name ] of Object.entries( termNames ) ) {
		names.set( Number( id ), name );
	}
}

function getControl( searchPath: string ) {
	const control =
		controls.get( searchPath ) ??
		( ( { field, ...props }: DataFormControlProps< Item > ) => (
			<TermsControl
				{ ...props }
				searchPath={ searchPath }
				field={ {
					...field,
					getValue: ( args ): Term[] =>
						( field.getValue( args ) ?? [] ).map(
							( id: number ) => ( {
								id,
								name: names.get( id ) ?? String( id ),
							} )
						),
					setValue: ( { item, value } ) => {
						const terms: Required< Term >[] = value;
						terms.forEach( ( { id, name } ) =>
							names.set( id, name )
						);
						// Without a value, the filter shows that it is not in use.
						return field.setValue( {
							item,
							value: terms.length
								? terms.map( ( { id } ) => id )
								: undefined,
						} );
					},
				} }
			/>
		) );
	controls.set( searchPath, control );
	return control;
}

/**
 * Returns what makes the filter of a taxonomy search the terms, and not list all of them.
 *
 * @param searchPath The route of the REST API for the terms.
 */
export const getTermsFilter = (
	searchPath: string
): Pick< Field< Item >, 'Edit' | 'getValueFormatted' > => ( {
	Edit: getControl( searchPath ),
	// `DataViews` joins several of them with a comma only. HTML does not show the space of the first one.
	getValueFormatted: ( { item, field } ) => {
		const id = field.getValue( { item } );
		return ` ${ names.get( Number( id ) ) ?? id }`;
	},
} );
