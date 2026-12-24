import { useId, useMemo } from '@wordpress/element';

const instanceMap = new WeakMap< object, number >();

/** The ids of what the server rendered, by the object and the id from React. */
const hydratedMap = new WeakMap< object, Map< string, number > >();

/**
 * What `useId()` returns for HTML from the server has an uppercase R, such as `_R_1il_`,
 * after the prefix of the root.
 */
const HYDRATED_ID = /R_?[0-9a-v]*(H[0-9a-v]+)?[_:]$/;

/**
 * Creates a new id for a given object.
 *
 * React can start again while it hydrates the HTML of the server, for example when
 * someone clicks. A component has to get the same id then.
 *
 * @param object  Object reference to create an id for.
 * @param reactId The id from React, which stays the same while it hydrates.
 * @return The instance id (index).
 */
function createId( object: object, reactId: string ): number {
	const known = hydratedMap.get( object )?.get( reactId );
	if ( known !== undefined ) {
		return known;
	}
	const instances = instanceMap.get( object ) || 0;
	instanceMap.set( object, instances + 1 );
	if ( HYDRATED_ID.test( reactId ) ) {
		const ids = hydratedMap.get( object ) ?? new Map();
		hydratedMap.set( object, ids.set( reactId, instances ) );
	}
	return instances;
}

/**
 * Specify the useInstanceId *function* signatures.
 *
 * More accurately, useInstanceId distinguishes between three different
 * signatures:
 *
 * 1. When only object is given, the returned value is a number
 * 2. When object and prefix is given, the returned value is a string
 * 3. When preferredId is given, the returned value is the type of preferredId
 *
 * @param object Object reference to create an id for.
 */
function useInstanceId( object: object ): number;
function useInstanceId( object: object, prefix: string ): string;
function useInstanceId< T extends string | number >(
	object: object,
	prefix: string,
	preferredId?: T
): T;

/**
 * Provides a unique instance ID.
 *
 * @param object        Object reference to create an id for.
 * @param [prefix]      Prefix for the unique id.
 * @param [preferredId] Default ID to use.
 * @return The unique instance id.
 */
function useInstanceId(
	object: object,
	prefix?: string,
	preferredId?: string | number
): string | number {
	const reactId = useId();
	return useMemo( () => {
		if ( preferredId ) {
			return preferredId;
		}
		const id = createId( object, reactId );

		return prefix ? `${ prefix }-${ id }` : id;
	}, [ object, preferredId, prefix, reactId ] );
}

export default useInstanceId;
