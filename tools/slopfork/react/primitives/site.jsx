/** `@wordpress/block-primitives` on the site, where primitives are only HTML. `editor.jsx` has the ones of the editor. */

import { Fragment, isValidElement } from 'react';
import { formatDate, forPosts, getPages } from '@wordpress/react-server';
import { Attributes, useAttributes, useIcon } from './attributes';
import { iconProps } from './icon-props';
import { imageStyle } from './image-style';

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
export function Image( { attribute, value, onChange, label, size, placeholder, className, style, alt, focalPoint, resizable, ...props } ) {
	const image = useValue( { attribute, value } );
	if ( ! image?.url ) {
		return null;
	}
	const classes = [ className, image.id && `wp-image-${ image.id }` ].filter( Boolean ).join( ' ' );
	return <img src={ image.url } width={ image.width } height={ image.height } { ...props } style={ imageStyle( image, style, focalPoint ) } alt={ alt ?? image.alt ?? '' } className={ classes || undefined } suppressHydrationWarning />;
}

function Player( { tagName: Tag, attribute, value, onChange, label, size, ...props } ) {
	const url = useValue( { attribute, value } )?.url;
	return url ? <Tag { ...props } src={ url } /> : null;
}

export const Video = ( props ) => <Player { ...props } tagName="video" />;

export const Audio = ( props ) => <Player { ...props } tagName="audio" />;

/** A link around anything. If that is only a text, there is no link without it. Without a URL, an `optional` one is only its content. */
export function Link( { attribute, value, onChange, label, optional, children, ...props } ) {
	const link = useValue( { attribute, value } );
	if ( isValidElement( children ) && children.type === RichText && ! useValue( children.props ) ) {
		return null;
	}
	if ( optional && ! link?.url ) {
		return children;
	}
	return (
		<a href={ link?.url || undefined } { ...( link?.opensInNewTab && { target: '_blank', rel: 'noopener' } ) } { ...props }>
			{ children }
		</a>
	);
}

/** An icon of the icon library of WordPress, by its name. */
export function Icon( { attribute, value, onChange, label, size = 24, ...props } ) {
	const svg = useIcon( useValue( { attribute, value } ) );
	return svg ? <span { ...iconProps( svg, size, props ) } /> : null;
}

/** A date in the format and the language of the site. The browser keeps what PHP rendered. */
export function DateTime( { attribute, value, onChange, label, placeholder, format, ...props } ) {
	const date = useValue( { attribute, value } );
	return date ? (
		<time { ...props } dateTime={ formatDate( date, 'c' ) } suppressHydrationWarning>
			{ formatDate( date, format ) }
		</time>
	) : null;
}

/**
 * Renders its children for each item of a list. In there, `attribute` is the name of a property of the item.
 *
 * With a `tagName`, there is an element around the items, but not without any.
 */
export function Repeat( { attribute, value, onChange, label, orientation, optional, tagName: Tag, children, ...props } ) {
	const items = ( useValue( { attribute, value } ) ?? [] ).map( ( item, index ) => (
		<Attributes key={ index } value={ item }>
			{ children( item, index ) }
		</Attributes>
	) );
	return Tag && items.length ? <Tag { ...props }>{ items }</Tag> : items;
}

/** Renders its children for each post, with the post and the inner blocks for it. It only works in server components. */
export const Query = ( { attribute, value, children } ) => forPosts( useValue( { attribute, value } ), ( post, blocks ) => <Fragment key={ post.id }>{ children( post, blocks ) }</Fragment> );

/** What `Pagination` gives the components in it. Server components have no context, but attributes. */
const PAGES = 'wp:pages';

/** The navigation between the pages of a `Query`, if there is more than one. It only works in server components. */
export function Pagination( { attribute, value, clientNavigation, children, ...props } ) {
	const pages = getPages( useValue( { attribute, value } ), clientNavigation );
	return pages.total > 1 ? (
		<nav aria-label={ pages.label } { ...props } data-wp-router-region={ pages.region }>
			<Attributes value={ { ...useAttributes(), [ PAGES ]: pages } }>{ children }</Attributes>
		</nav>
	) : null;
}

/** Without a text, WordPress has one for it. */
function PageLink( { page: { link, text }, attribute, value, onChange, placeholder, children, isNext, ...props } ) {
	const label = <span dangerouslySetInnerHTML={ { __html: useValue( { attribute, value } ) || text } } />;
	return link ? (
		<a { ...props } { ...link }>
			{ ! isNext && children }
			{ label }
			{ isNext && children }
		</a>
	) : null;
}

export const PreviousPage = ( props ) => <PageLink { ...props } page={ useAttributes()[ PAGES ].previous } />;

export const NextPage = ( props ) => <PageLink { ...props } page={ useAttributes()[ PAGES ].next } isNext />;

/** The numbers of the pages. `midSize` is how many there are next to the current one. */
export const PageNumbers = ( { midSize = 2, tagName: Tag = 'div', ...props } ) => <Tag { ...props } dangerouslySetInnerHTML={ { __html: useAttributes()[ PAGES ].numbers( midSize ) } } />;
