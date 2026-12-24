import { forwardRef } from '@wordpress/element';
import { valueToHTMLString } from './content';
import { useValueWithObjectContent } from './object-content';
import type { RichTextProps } from './types';

/**
 * The content of a field that cannot be edited, such as in a block preview.
 */
export const PreviewContent = forwardRef<
	HTMLElement,
	Pick< RichTextProps, 'tagName' | 'value' | 'multiline' >
>( ( { tagName: Tag = 'div', value, multiline, ...props }, ref ) => {
	const shownValue = useValueWithObjectContent( value );
	return (
		<Tag
			ref={ ref }
			{ ...props }
			dangerouslySetInnerHTML={ {
				__html: valueToHTMLString( shownValue, multiline ) || '<br>',
			} }
		/>
	);
} );
