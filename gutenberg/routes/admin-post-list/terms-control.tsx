import apiFetch from '@wordpress/api-fetch';
import { FormTokenField } from '@wordpress/components';
import { useDebounce } from '@wordpress/compose';
import type { DataFormControlProps } from '@wordpress/dataviews';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { getText } from './get-text';

/** A term of a post. A new one has no ID yet. */
export interface Term {
	id?: number;
	name: string;
}

/** What someone changes in the terms of a post, as PHP expects it. */
export interface TermChanges {
	add: ( number | string )[];
	remove: number[];
}

/** The most that the REST API returns at once. */
const PER_PAGE = 100;

/**
 * Compares the terms in the form with those that were there before.
 *
 * @param terms  The terms.
 * @param before The ones before.
 */
export function getTermChanges(
	terms: Term[],
	before: Term[] = []
): TermChanges {
	const has = ( list: Term[], id?: number ) =>
		list.some( ( term ) => term.id === id );
	return {
		add: terms
			.filter( ( { id } ) => id === undefined || ! has( before, id ) )
			.map( ( { id, name } ) => id ?? name ),
		remove: before.flatMap( ( { id } ) =>
			id === undefined || has( terms, id ) ? [] : id
		),
	};
}

/**
 * Gives each term a name of its own. Two categories can have the same, below different parents.
 *
 * @param terms The terms.
 */
function getNames( terms: Term[] ) {
	const names = new Map< string, Term >();
	for ( const term of terms ) {
		names.set(
			names.has( term.name )
				? `${ term.name } (${ term.id })`
				: term.name,
			term
		);
	}
	return names;
}

/**
 * The terms of one or several posts. It starts with the ones that are used most, and searches the
 * others on the server, so it works for a taxonomy of any size.
 *
 * @param props
 * @param props.data                The values of the form.
 * @param props.field               The field. Its value is a list of terms.
 * @param props.onChange            Changes the values.
 * @param props.hideLabelFromVision Whether the label is somewhere else.
 * @param props.searchPath          The route of the REST API for the terms.
 * @param props.canCreate           Whether people can add a term that does not exist.
 */
export function TermsControl< Item >( {
	data,
	field,
	onChange,
	hideLabelFromVision,
	searchPath,
	canCreate,
}: DataFormControlProps< Item > & {
	searchPath: string;
	canCreate?: boolean;
} ) {
	const terms: Term[] = field.getValue( { item: data } ) ?? [];
	const [ found, setFound ] = useState< Term[] >( [] );
	const [ hasAll, setHasAll ] = useState( false );
	const [ message, setMessage ] = useState< string >();

	const search = useCallback(
		async ( text: string ) => {
			const query = new URLSearchParams( {
				_fields: 'id,name',
				per_page: String( PER_PAGE ),
				orderby: 'count',
				order: 'desc',
				...( text && { search: text } ),
			} );
			setMessage( __( 'Searching…' ) );
			try {
				const response = await apiFetch< Response, false >( {
					path: `${ searchPath }?${ query }`,
					parse: false,
				} );
				const results: Required< Term >[] = await response.json();
				// What it found before stays, so an old answer that comes late does no harm.
				setFound( ( current ) => [
					...current,
					...results
						.filter( ( { id } ) =>
							current.every( ( term ) => term.id !== id )
						)
						.map( ( { id, name } ) => ( {
							id,
							name: getText( name ),
						} ) ),
				] );
				if ( ! text ) {
					setHasAll(
						Number( response.headers.get( 'X-WP-Total' ) ) <=
							results.length
					);
				}
				setMessage( undefined );
			} catch {
				setMessage( __( 'The search did not work. Try again.' ) );
			}
		},
		[ searchPath ]
	);
	const searchLater = useDebounce( search, 200 );
	useEffect( () => void search( '' ), [ search ] );

	const options = getNames( [
		...terms,
		...found.filter( ( { id } ) =>
			terms.every( ( term ) => term.id !== id )
		),
	] );
	const names = Array.from( options.keys() );
	const findTerm = ( name: string ) =>
		options.get( name ) ??
		options.get(
			names.find(
				( other ) => other.toLowerCase() === name.toLowerCase()
			) ?? ''
		);

	return (
		<FormTokenField
			// In a filter, it is the name of the button.
			label={ hideLabelFromVision ? undefined : field.label }
			value={ names.slice( 0, terms.length ) }
			suggestions={ names }
			onChange={ ( tokens ) =>
				onChange(
					field.setValue( {
						item: data,
						value: Array.from(
							new Set(
								( tokens as string[] ).map(
									( name ) => findTerm( name ) ?? { name }
								)
							)
						),
					} )
				)
			}
			onInputChange={ ( text ) => {
				if ( ! hasAll && text.trim() ) {
					searchLater( text.trim() );
				}
			} }
			// Without a text, it would explain how to separate them.
			help={ message ?? field.description ?? '' }
			// Enter takes the first match, or creates a term.
			__experimentalAutoSelectFirstMatch={ ! canCreate }
			__experimentalValidateInput={ ( name: string ) =>
				canCreate || !! findTerm( name )
			}
			__experimentalExpandOnFocus
		/>
	);
}
