import type getControlParts from '@wordpress/core-fields/controls';
import type { Field } from '@wordpress/dataviews';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { loadEditorAssets } from './use-editor-assets';

/**
 * Gives fields that name a control of `@wordpress/core-fields/controls` its
 * components, on a screen that does not load the editor. The editor, and the
 * lists and forms of posts, do this for registered fields.
 *
 * Use it only when there is such a field, because it loads the editor.
 *
 * @param fields The fields.
 * @return The fields, or undefined while the controls load.
 */
export function useFieldControls< Item >(
	fields: Field< Item >[]
): Field< Item >[] | undefined {
	const [ getParts, setGetParts ] = useState< typeof getControlParts >();

	useEffect( () => {
		loadEditorAssets()
			.then( () => import( '@wordpress/core-fields/controls' ) )
			.then( ( controls ) => setGetParts( () => controls.default ) )
			.catch( ( error: Error ) => {
				// eslint-disable-next-line no-console
				console.error( 'Failed to load the field controls:', error );
			} );
	}, [] );

	return useMemo(
		() =>
			getParts &&
			fields.map(
				( field ) =>
					( {
						...field,
						...getParts( field as Field< any > ),
					} ) as Field< Item >
			),
		[ fields, getParts ]
	);
}
