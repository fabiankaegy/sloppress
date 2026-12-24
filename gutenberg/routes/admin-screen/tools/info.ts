import type { InfoGroup } from './types';

/** What the REST API knows about the folders, by the name of the field. */
export type Sizes = Record< string, { size?: string; debug?: string } >;

/**
 * Returns the text for a support request, with the sizes that were missing before.
 *
 * @param text  The text of the server.
 * @param sizes The sizes.
 */
export const getCopyText = ( text: string, sizes: Sizes ): string =>
	Object.entries( sizes ).reduce(
		( result, [ name, { debug, size } ] ) =>
			result.replace(
				`${ name }: loading...`,
				() => `${ name }: ${ debug || size || 'loading...' }`
			),
		text
	);

/**
 * Returns the groups that have a text, and in them only the details with it.
 *
 * @param groups The groups.
 * @param search The text.
 */
export function searchGroups( groups: InfoGroup[], search: string ) {
	const text = search.trim().toLowerCase();
	if ( ! text ) {
		return groups;
	}
	const isMatch = ( value: string ) => value.toLowerCase().includes( text );
	return groups.flatMap( ( group ) => {
		const fields = isMatch( group.label )
			? group.fields
			: group.fields.filter( ( { label, values } ) =>
					[ label, ...values ].some( isMatch )
				);
		return fields.length ? [ { ...group, fields } ] : [];
	} );
}
