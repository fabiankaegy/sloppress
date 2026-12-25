/**
 * Adds changes to the values of a post. Meta is an object, and a change has only what
 * is different in it.
 *
 * @param values  The values.
 * @param changes The changes.
 */
export function mergeValues< T extends Record< string, any > >(
	values: T,
	changes: Record< string, any >
): T {
	return {
		...values,
		...changes,
		...( changes.meta && { meta: { ...values.meta, ...changes.meta } } ),
	};
}
