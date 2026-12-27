import { RichTextToolbarButton } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';
import { replace } from '@wordpress/icons';
import { registerFormatType, type RichTextValue } from '@wordpress/rich-text';
import { addQueryArgs } from '@wordpress/url';

/** The server does not take a longer one. */
const MAX_LENGTH = 200;

/**
 * Returns the selected text when it can be a value: one line, without anything that is not text.
 *
 * @param value       The text of the block.
 * @param value.text
 * @param value.start
 * @param value.end
 */
export function getSelectedValue( { text, start, end }: RichTextValue ) {
	const selected = text.slice( start ?? 0, end ?? 0 ).trim();
	return selected.length <= MAX_LENGTH &&
		! /[\n\u2028\uFFFC]/.test( selected )
		? selected
		: '';
}

/**
 * Leads from a selected text, such as an old price, to all of its places. It is no format, and never in the content: the
 * toolbar only has a place for formats.
 */
registerFormatType( 'core/change-value', {
	title: __( 'Change everywhere' ),
	tagName: 'span',
	className: 'wp-change-value',
	edit( { value }: { value: RichTextValue } ) {
		const find = getSelectedValue( value );
		return find ? (
			<RichTextToolbarButton
				name="change-value"
				icon={ replace }
				title={ __( 'Change everywhere' ) }
				onClick={ () => {
					// The browser asks first when something is not saved.
					window.location.assign(
						addQueryArgs( 'admin.php', {
							page: 'change-value',
							find,
						} )
					);
				} }
			/>
		) : null;
	},
} as unknown as Parameters< typeof registerFormatType >[ 1 ] );
