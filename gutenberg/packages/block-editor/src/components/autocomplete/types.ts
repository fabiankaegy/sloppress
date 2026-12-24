import type { ComponentProps } from 'react';
import type { Block } from '@wordpress/blocks';
import type {
	Autocomplete as WCAutocomplete,
	__unstableUseAutocompleteProps,
} from '@wordpress/components';

// Completers in the editor replace the field with blocks.
type UseAutocompletePropsOptions = Parameters<
	typeof __unstableUseAutocompleteProps< Block | Block[] >
>[ 0 ];

// `@wordpress/components` does not export the completer type.
export type Completer =
	UseAutocompletePropsOptions[ 'completers' ][ number ] & {
		/**
		 * The format that the completer inserts. It does not show in a field
		 * that does not allow that format.
		 */
		formatName?: string;
	};

export type UseBlockEditorAutocompletePropsOptions = Omit<
	UseAutocompletePropsOptions,
	'completers' | 'onReplace'
> & {
	completers?: Completer[];
	formatTypes?: { name: string }[];
	onReplace?: UseAutocompletePropsOptions[ 'onReplace' ];
};

export type BlockEditorAutocompleteProps = Omit<
	ComponentProps< typeof WCAutocomplete< Block | Block[] > >,
	'completers'
> & {
	completers?: Completer[];
};
