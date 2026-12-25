import { useEffect, useRef, useState } from '@wordpress/element';
import type { CSSProperties, SyntheticEvent } from 'react';
import type { Template } from './types';

/** How wide the page in a preview is, such as on a computer. */
const WIDTH = 1200;

/** The room at each side of what is narrow, such as a sidebar. */
const NARROW_PADDING = 48;

/** With less, the text of a vertical header is far too large. */
const MIN_WIDTH = 360;

/** How far below the screen a preview starts to load, in pixels. */
const DISTANCE = 300;

/** The size of the page that shows all of a template part. */
interface Size {
	width: number;
	height: number;
}

/** The sizes of the previews that were there before, so that their cards do not change again. */
const sizes = new Map< string, Size >();

const isVisible = ( color: string ) => ! /^transparent$|, 0\)$/.test( color );

/**
 * Returns where something is in a page: text, images and colors, without the empty boxes around it.
 *
 * @param doc The page.
 */
function getContentRect( doc: Document ) {
	const { body, defaultView: view } = doc;
	const range = doc.createRange();
	let left = Infinity;
	let right = -Infinity;
	const add = ( rect: DOMRect ) => {
		if ( rect.width && rect.height ) {
			left = Math.min( left, rect.left );
			right = Math.max( right, rect.right );
		}
	};
	for ( const element of body.querySelectorAll( '*' ) ) {
		const style = view!.getComputedStyle( element );
		if (
			element.matches( 'img, svg, video, input, button, hr' ) ||
			isVisible( style.backgroundColor ) ||
			style.backgroundImage !== 'none'
		) {
			add( element.getBoundingClientRect() );
		}
		for ( const node of element.childNodes ) {
			if ( node.nodeType === node.TEXT_NODE && node.nodeValue!.trim() ) {
				range.selectNodeContents( node );
				add( range.getBoundingClientRect() );
			}
		}
	}
	return right > left ? { left, width: right - left } : null;
}

/**
 * Finds the size of a page that shows a template part as large as possible. What is narrow gets a
 * narrow page, and is in the middle of it.
 *
 * @param frame      The frame with the page.
 * @param knownWidth The width of the page, if it is known. Then this only finds the height.
 */
function fitPage( frame: HTMLIFrameElement, knownWidth?: number ): Size | null {
	const doc = frame.contentDocument;
	const content = doc?.querySelector( '.wp-site-blocks' );
	if ( ! doc || ! content ) {
		return null;
	}
	let width = knownWidth ?? WIDTH;
	frame.style.setProperty( '--width', `${ width }px` );
	doc.body.style.translate = '';
	const rect = knownWidth ? null : getContentRect( doc );
	if ( rect && rect.width < WIDTH / 2 ) {
		width = Math.max(
			Math.ceil( rect.width ) + 2 * NARROW_PADDING,
			MIN_WIDTH
		);
		frame.style.setProperty( '--width', `${ width }px` );
		const narrow = getContentRect( doc )!;
		doc.body.style.translate = `${
			( width - narrow.width ) / 2 - narrow.left
		}px`;
	}
	const { height } = content.getBoundingClientRect();
	// The end of what is very long does not show, and what is empty still has a card.
	return {
		width,
		height: Math.min( Math.max( height, width / 8 ), width ),
	};
}

/**
 * Tells once when an element is on the screen, or almost.
 *
 * Browsers start much earlier with `loading="lazy"`. Each preview is a page of the site, so
 * nearly all of them would load before the list shows up.
 */
function useIsNear() {
	const ref = useRef< HTMLSpanElement >( null );
	const [ isNear, setIsNear ] = useState( false );
	useEffect( () => {
		const observer = new window.IntersectionObserver(
			( entries ) => {
				if ( entries.some( ( entry ) => entry.isIntersecting ) ) {
					setIsNear( true );
					observer.disconnect();
				}
			},
			{
				rootMargin: `${ DISTANCE }px`,
				// For a list that scrolls on its own. Browsers without it load what is visible.
				scrollMargin: `${ DISTANCE }px`,
			} as IntersectionObserverInit
		);
		observer.observe( ref.current! );
		return () => observer.disconnect();
	}, [] );
	return [ ref, isNear ] as const;
}

/**
 * Shows a template as the site does, much smaller. The page can not run scripts, and nobody can
 * get into it.
 *
 * @param props
 * @param props.item          The template.
 * @param props.isContentSize Whether the preview is as high as the template, up to a limit.
 * @param props.isCard        Whether the preview is in a card, which has no height of its own.
 * @param props.isWaiting     Whether another page is more important now. A preview that did not load yet waits for it.
 * @param props.size          The size of the page, when that is known before it loads. The preview keeps it then.
 */
export function TemplatePreview( {
	item: { preview, title },
	isContentSize = false,
	isCard = false,
	isWaiting = false,
	size: knownSize,
}: {
	item: Pick< Template, 'preview' | 'title' >;
	isContentSize?: boolean;
	isCard?: boolean;
	isWaiting?: boolean;
	size?: Size;
} ) {
	const [ size, setSize ] = useState< Size | undefined >(
		() => sizes.get( preview ) ?? knownSize
	);
	const ref = useRef< HTMLIFrameElement >( null );
	const [ isHeld, setIsHeld ] = useState( false );
	useEffect( () => {
		const doc = ref.current?.contentDocument;
		const isThere =
			doc?.readyState === 'complete' && doc.URL !== 'about:blank';
		setIsHeld( isWaiting && ! isThere );
	}, [ isWaiting ] );
	const onLoad = ( {
		currentTarget: frame,
	}: SyntheticEvent< HTMLIFrameElement > ) => {
		const update = () => {
			const newSize = fitPage( frame, knownSize?.width );
			if ( ! newSize ) {
				return;
			}
			sizes.set( preview, newSize );
			// Other cards would move. A known size only changes the next time.
			if ( ! knownSize ) {
				setSize( newSize );
			}
		};
		update();
		// Text has another width in the fonts of the theme.
		void frame.contentDocument?.fonts.ready.then( update );
	};
	const [ boxRef, isNear ] = useIsNear();
	let style: CSSProperties | undefined;
	if ( isContentSize ) {
		style = {
			aspectRatio: size ? `${ size.width } / ${ size.height }` : '16 / 9',
			height: 'auto',
			'--width': size && `${ size.width }px`,
		} as CSSProperties;
	} else if ( isCard ) {
		style = { aspectRatio: '4 / 3', height: 'auto' };
	}
	return (
		<span
			ref={ boxRef }
			className="admin-app__template-preview"
			style={ style }
		>
			{ isNear && ! isHeld && (
				<iframe
					key={ preview }
					ref={ ref }
					src={ preview }
					title={ title }
					sandbox="allow-same-origin"
					tabIndex={ -1 }
					inert
					aria-hidden
					onLoad={ isContentSize ? onLoad : undefined }
				/>
			) }
		</span>
	);
}
