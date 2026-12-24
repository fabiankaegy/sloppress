import { useCallback, useRef } from '@wordpress/element';

/**
 * Lets the user choose files.
 *
 * @param onChoose Gets the files.
 * @return The element for the page, and the function that opens the dialog of the browser.
 */
export function useFileInput( onChoose: ( files: File[] ) => void ) {
	const ref = useRef< HTMLInputElement >( null );
	return {
		openFiles: useCallback( () => ref.current?.click(), [] ),
		fileInput: (
			<input
				ref={ ref }
				type="file"
				multiple
				hidden
				onChange={ ( { currentTarget } ) => {
					onChoose( Array.from( currentTarget.files ?? [] ) );
					// Choosing the same file again is a change too.
					currentTarget.value = '';
				} }
			/>
		),
	};
}
