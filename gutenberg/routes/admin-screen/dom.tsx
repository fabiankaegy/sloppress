import { useLayoutEffect, useRef } from '@wordpress/element';

const NO_TEXT = '.screen-reader-text, script, style';

/**
 * Returns the text that sighted users see of an element.
 *
 * @param node The element, or a text.
 * @return The text.
 */
export function getText( node: Node | null | undefined ): string {
	if ( ! node || ( node instanceof Element && node.matches( NO_TEXT ) ) ) {
		return '';
	}
	const copy = node.cloneNode( true );
	if ( copy instanceof Element ) {
		copy.querySelectorAll( NO_TEXT ).forEach( ( hidden ) =>
			hidden.remove()
		);
	}
	return copy.textContent?.replace( /\s+/g, ' ' ).trim() ?? '';
}

/**
 * Moves what is in an element to a new one, for `DomContent`.
 *
 * @param source    The element.
 * @param className The class name of the new element.
 * @return The new element.
 */
export function takeChildren( source: Element, className = '' ): HTMLElement {
	const holder = document.createElement( 'div' );
	holder.className = className;
	holder.append( ...Array.from( source.childNodes ) );
	return holder;
}

/**
 * Shows an element that the server rendered. It is the element itself, not a
 * copy, so the scripts of WordPress and plugins that listen to it keep working.
 *
 * @param props
 * @param props.element   The element.
 * @param props.className The class name of the element around it.
 */
export function DomContent( {
	element,
	className,
}: {
	element: HTMLElement;
	className?: string;
} ) {
	const ref = useRef< HTMLDivElement >( null );
	useLayoutEffect( () => {
		const parent = element.parentElement;
		ref.current?.replaceChildren( element );
		// It can be a part of a form that still needs it.
		return () => parent?.append( element );
	}, [ element ] );
	return <div ref={ ref } className={ className } />;
}
