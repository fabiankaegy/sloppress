import { createContext, use } from 'react';

/** The block around a component in the editor: `attributes`, `setAttributes`, `postId`, `isSelected`, its `children` and its element in `root`. */
export const Block = createContext( null );

/** Returns what a primitive edits, and a function to change it. */
export function useValue( { attribute, value, onChange } ) {
	const { attributes, setAttributes } = use( Block );
	return attribute === undefined ? [ value, onChange ] : [ attributes[ attribute ], ( next ) => setAttributes( { [ attribute ]: next } ) ];
}
