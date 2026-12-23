/** `@wordpress/block-primitives` on the site, where primitives are only HTML. `editor.jsx` has the ones of the editor. */

import { isValidElement } from 'react';
import { useAttributes } from './attributes';

const useValue = ( { attribute, value } ) => ( attribute === undefined ? value : useAttributes()[ attribute ] );

/**
 * Text that people edit in place. Without any, there is no element.
 *
 * The props of the editor stop here. All others are for the element.
 */
export function RichText( {
	attribute,
	value,
	tagName: Tag = 'div',
	onChange,
	placeholder,
	allowedFormats,
	disableLineBreaks,
	withoutInteractiveFormatting,
	preserveWhiteSpace,
	inlineToolbar,
	autocompleters,
	identifier,
	isSelected,
	readOnly,
	onMerge,
	onRemove,
	onReplace,
	onSplit,
	...props
} ) {
	const html = String( useValue( { attribute, value } ) ?? '' );
	return html ? <Tag { ...props } dangerouslySetInnerHTML={ { __html: html } } /> : null;
}

/**
 * An image from the media library, or from a URL.
 *
 * WordPress finds images in the HTML by their class, and adds `srcset`, `loading` and more, as it
 * does for its own blocks. React does not know about that.
 */
export function Image( { attribute, value, onChange, label, size, className, alt, ...props } ) {
	const image = useValue( { attribute, value } );
	if ( ! image?.url ) {
		return null;
	}
	const classes = [ className, image.id && `wp-image-${ image.id }` ].filter( Boolean ).join( ' ' );
	return <img src={ image.url } width={ image.width } height={ image.height } { ...props } alt={ alt ?? image.alt ?? '' } className={ classes || undefined } suppressHydrationWarning />;
}

function Player( { tagName: Tag, attribute, value, onChange, label, size, ...props } ) {
	const url = useValue( { attribute, value } )?.url;
	return url ? <Tag { ...props } src={ url } /> : null;
}

export const Video = ( props ) => <Player { ...props } tagName="video" />;

export const Audio = ( props ) => <Player { ...props } tagName="audio" />;

/** A link around anything. If that is only a text, there is no link without it. */
export function Link( { attribute, value, onChange, label, children, ...props } ) {
	const link = useValue( { attribute, value } );
	if ( isValidElement( children ) && children.type === RichText && ! useValue( children.props ) ) {
		return null;
	}
	return (
		<a href={ link?.url } { ...( link?.opensInNewTab && { target: '_blank', rel: 'noopener' } ) } { ...props }>
			{ children }
		</a>
	);
}
