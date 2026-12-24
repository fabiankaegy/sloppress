import { BlockEditorProvider } from '@wordpress/block-editor';
import { __experimentalFetchLinkSuggestions as fetchLinkSuggestions } from '@wordpress/core-data';
import { __unstableStripHTML as stripHTML } from '@wordpress/dom';
import { privateApis as editorPrivateApis } from '@wordpress/editor';
import { unlock } from '../lock-unlock';
import type { ConfigOf, Control } from './types';
import { getProblem } from './validated';

const { RichTextControl } = unlock( editorPrivateApis );

const EDITOR_SETTINGS = {
	__experimentalFetchLinkSuggestions: fetchLinkSuggestions,
};
const FORMATS = [ 'core/bold', 'core/italic', 'core/link' ];

/**
 * Text with bold, italic and links.
 */
export const richText: Control< ConfigOf< 'richText' > > = {
	Edit( {
		data,
		field,
		onChange,
		hideLabelFromVision,
		markWhenOptional,
		validity,
	} ) {
		return (
			<BlockEditorProvider settings={ EDITOR_SETTINGS }>
				<RichTextControl
					label={ field.label }
					hideLabelFromVision={ hideLabelFromVision }
					help={ field.description }
					placeholder={ field.placeholder }
					disabled={ field.isDisabled( { item: data, field } ) }
					required={ !! field.isValid.required }
					markWhenOptional={ markWhenOptional }
					customValidity={ getProblem( validity ) }
					value={ field.getValue( { item: data } ) ?? '' }
					onChange={ ( value: string ) =>
						onChange( field.setValue( { item: data, value } ) )
					}
					allowedFormats={ FORMATS }
					hasToolbar
				/>
			</BlockEditorProvider>
		);
	},
	render( { item, field } ) {
		return stripHTML( field.getValue( { item } ) ?? '' );
	},
};
