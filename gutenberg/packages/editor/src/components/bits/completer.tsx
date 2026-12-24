import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import { select } from '@wordpress/data';
import type { SelectFunction } from '@wordpress/data';
import { useContext, useMemo } from '@wordpress/element';
import { selectFallback } from './select-value';
import { useBitOptions } from './use-bit-options';
import type { BitOption } from './use-bit-options';
import { BIT_FORMAT_NAME, getBitAttributes } from './utils';
import type { BlockContext as Context } from './utils';
import { unlock } from '../../lock-unlock';

const { BlockContext } = unlock( blockEditorPrivateApis );

const getWords = ( text: string ) =>
	text
		.normalize( 'NFD' )
		.replace( /\p{M}/gu, '' )
		.toLowerCase()
		.split( /\s+/ )
		.filter( Boolean );

/**
 * Lists the bits when the writer types `//`.
 */
export const bitCompleter = {
	name: 'bits',
	className: 'editor-autocompleters__bit',
	triggerPrefix: '//',
	formatName: BIT_FORMAT_NAME,

	// Not in an address such as `https://example.com`.
	allowContext( before: string ) {
		return /(^|[\s(\[{"'“‘«„¿¡–—])$/.test( before );
	},

	useItems( filterValue: string ) {
		const context: Context = useContext( BlockContext );
		const options = useBitOptions( context );
		const items = useMemo( () => {
			const query = getWords( filterValue );
			return (
				options
					.filter( ( { label, group } ) => {
						const words = getWords( `${ label } ${ group }` );
						return query.every( ( part ) =>
							words.some( ( word ) => word.startsWith( part ) )
						);
					} )
					// As many as the block inserter lists.
					.slice( 0, 9 )
					.map( ( option ) => ( {
						key: option.key,
						value: { ...option, context },
						label: (
							<>
								<span className="editor-autocompleters__bit-label">
									{ option.label }
								</span>
								<span
									className="editor-autocompleters__bit-preview"
									dir="auto"
								>
									{ option.preview ?? option.group }
								</span>
							</>
						),
						isDisabled: false,
					} ) )
			);
		}, [ options, filterValue, context ] );
		return [ items ] as const;
	},

	getOptionCompletion( { bit, context }: BitOption & { context: Context } ) {
		return (
			<data className="wp-bit" { ...getBitAttributes( bit ) }>
				{ selectFallback( select as SelectFunction, bit, context ) }
			</data>
		);
	},
};
