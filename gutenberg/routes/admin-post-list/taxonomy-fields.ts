import apiFetch from '@wordpress/api-fetch';
import { resolveSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import type { Post, Taxonomy, Term } from '@wordpress/core-data';
import type { Field } from '@wordpress/dataviews';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { addQueryArgs } from '@wordpress/url';
import type { ScreenData, TermNames } from './screen-data';

/** The names that a list has loaded, to show them right away the next time. */
const loadedNames = new Map< string, TermNames >();

/**
 * Returns the terms of the posts whose names are not known.
 *
 * @param posts      The posts.
 * @param taxonomies The taxonomies that have a column.
 * @param names      The known names.
 * @return The IDs of the terms, keyed by the REST base of their taxonomy.
 */
export function getMissingTerms(
	posts: Post[],
	taxonomies: Taxonomy[],
	names: TermNames
): Record< string, number[] > {
	const missing: Record< string, number[] > = {};
	for ( const { rest_base: base } of taxonomies ) {
		const ids = new Set(
			posts.flatMap(
				( post ) => ( post as unknown as TermIds )[ base ] ?? []
			)
		);
		const unknown = [ ...ids ].filter(
			( id ) => names[ base ]?.[ id ] === undefined
		);
		if ( unknown.length ) {
			missing[ base ] = unknown;
		}
	}
	return missing;
}

type TermIds = Record< string, number[] | undefined >;

/** The most items that the REST API returns at once. */
const MAX_PER_PAGE = 100;

async function requestNames(
	{ rest_base: base, rest_namespace: namespace }: Taxonomy,
	ids: number[]
) {
	const names: Record< number, string > = {};
	for ( let i = 0; i < ids.length; i += MAX_PER_PAGE ) {
		const include = ids.slice( i, i + MAX_PER_PAGE );
		// A term without a name would be requested again and again.
		include.forEach( ( id ) => ( names[ id ] = '' ) );
		const terms = await apiFetch< Pick< Term, 'id' | 'name' >[] >( {
			path: addQueryArgs( `/${ namespace }/${ base }`, {
				include: include.join(),
				per_page: MAX_PER_PAGE,
				_fields: 'id,name',
			} ),
		} ).catch( () => [] );
		terms.forEach( ( { id, name } ) => ( names[ id ] = name ) );
	}
	return names;
}

/**
 * Loads the names of the posts' terms.
 *
 * The posts only have the IDs of their terms. The REST API can embed the terms,
 * but it makes a query for each post and taxonomy to do so. The screen comes
 * with the names of the first posts, and most other posts have the same terms.
 *
 * @param screen     The data of the screen.
 * @param posts      The posts.
 * @param taxonomies The taxonomies that have a column.
 * @return The names, and whether they are all loaded.
 */
export function useTermNames(
	screen: ScreenData,
	posts: Post[] | null,
	taxonomies: Taxonomy[]
): { names: TermNames; hasNames: boolean } {
	const [ names, setNames ] = useState(
		() => loadedNames.get( screen.postType ) ?? screen.terms
	);
	const missing = useMemo(
		() => getMissingTerms( posts ?? [], taxonomies, names ),
		[ posts, taxonomies, names ]
	);
	const hasNames = Object.keys( missing ).length === 0;

	useEffect( () => {
		if ( hasNames ) {
			return;
		}
		let isCurrent = true;
		void Promise.all(
			taxonomies.map( async ( taxonomy ) => {
				const base = taxonomy.rest_base;
				return [
					base,
					{
						...names[ base ],
						...( missing[ base ] &&
							( await requestNames(
								taxonomy,
								missing[ base ]
							) ) ),
					},
				];
			} )
		).then( ( entries ) => {
			if ( isCurrent ) {
				const newNames: TermNames = Object.fromEntries( entries );
				loadedNames.set( screen.postType, newNames );
				setNames( newNames );
			}
		} );
		return () => {
			isCurrent = false;
		};
	}, [ screen, taxonomies, names, missing, hasNames ] );

	return { names, hasNames };
}

/**
 * Returns the fields for the taxonomies that have a column in the list. The ID of
 * a field is the REST base of the taxonomy, which `viewToQuery()` filters by.
 *
 * @param taxonomies The taxonomies.
 * @param names      The names of the terms.
 * @param filters    The REST bases of the taxonomies to filter by.
 * @return The fields.
 */
export function getTaxonomyFields(
	taxonomies: Taxonomy[],
	names: TermNames,
	filters: string[]
): Field< Post >[] {
	return taxonomies.map( ( { slug, name, rest_base: id } ) => ( {
		id,
		label: decodeEntities( name ),
		type: 'array',
		enableSorting: false,
		filterBy: filters.includes( id )
			? { operators: [ 'isAny', 'isAll', 'isNone' ] }
			: false,
		getElements: async () => {
			const terms = await resolveSelect(
				coreStore
			).getEntityRecords< Term >( 'taxonomy', slug, {
				per_page: -1,
				_fields: 'id,name',
			} );
			return ( terms ?? [] ).map( ( term ) => ( {
				value: term.id,
				label: decodeEntities( term.name ),
			} ) );
		},
		getValue: ( { item } ) => ( item as unknown as TermIds )[ id ] ?? [],
		render: ( { item } ) =>
			( ( item as unknown as TermIds )[ id ] ?? [] )
				.map( ( term ) =>
					decodeEntities( names[ id ]?.[ term ] ?? '' )
				)
				.filter( Boolean )
				.sort( ( a, b ) => a.localeCompare( b ) )
				.join( ', ' ),
	} ) );
}
