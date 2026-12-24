import { createContext, use } from 'react';
import { RichTextData } from '@wordpress/rich-text';

/** The block around a component in the editor: `attributes`, `setAttributes`, `postId`, `isSelected`, its `children` and its element in `root`. */
export const Block = createContext( null );

/** Returns the new value for a file. Uploads report the same one several times, and what people wrote about it in the meantime stays. */
export const updateFile = ( previous, next ) => ( next.id && previous?.id === next.id ? { ...previous, ...next, alt: next.alt || previous.alt } : next );

/** Returns what a primitive edits, and a function to change it. */
export function useValue( { attribute, value, onChange } ) {
	const { attributes, setAttributes } = use( Block );
	return attribute === undefined ? [ value, onChange ] : [ attributes[ attribute ], ( next ) => setAttributes( { [ attribute ]: next } ) ];
}

/** Whether there is nothing in a value that people edit, also in lists of items and in files. */
export const isEmpty = ( value ) => value === undefined || value === null || value === '' || value === false || ( typeof value === 'object' && ( value instanceof RichTextData ? ! value.length : Object.values( value ).every( isEmpty ) ) );
