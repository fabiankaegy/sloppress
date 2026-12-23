import { useResizeObserver } from '@wordpress/compose';
import { useEffect, useRef, useState } from '@wordpress/element';
import BlockPreview from '../block-preview';
import { hasOwnSpace } from './groups';
import type { PatternThumbnailProps } from './types';

// The height of previews for each pixel of width. Previews that were on the
// screen before take up the right space from the start.
const ratios = new Map< string, number >();
const DEFAULT_RATIO = 0.6;
// Enough to skip what someone only scrolls past.
const DELAY = 100;
// Keeps text away from the edge of the card.
const SPACE_STYLES = [ { css: 'body { padding: 2vw 4vw; }' } ];

/**
 * Finds what the element scrolls in, or `null` for the window.
 *
 * `getScrollContainer()` skips containers that have nothing to scroll yet, as
 * is the case while previews load.
 *
 * @param element Any element.
 */
function getScrollRoot( element: HTMLElement ) {
	let parent = element.parentElement;
	while (
		parent &&
		! /auto|scroll/.test( window.getComputedStyle( parent ).overflowY )
	) {
		parent = parent.parentElement;
	}
	return parent;
}

/**
 * A preview of a pattern in its own shape. Very tall ones are cut off by the
 * stylesheet.
 *
 * Each preview is an iframe, so there is only one while the thumbnail is on the
 * screen or close to it.
 *
 * @param props
 * @param props.name          Identifies the content, to remember its size.
 * @param props.blocks        The blocks to show.
 * @param props.viewportWidth How wide the blocks are laid out.
 */
export function PatternThumbnail( {
	name,
	blocks,
	viewportWidth,
}: PatternThumbnailProps ) {
	const ref = useRef< HTMLDivElement >( null );
	const [ isNear, setIsNear ] = useState( false );
	const [ isReady, setIsReady ] = useState( false );

	useEffect( () => {
		const element = ref.current!;
		let timeout: ReturnType< typeof setTimeout >;
		const observer = new window.IntersectionObserver(
			( entries ) => {
				const { isIntersecting } = entries[ entries.length - 1 ];
				clearTimeout( timeout );
				if ( isIntersecting ) {
					timeout = setTimeout( () => setIsNear( true ), DELAY );
				} else {
					setIsNear( false );
					setIsReady( false );
				}
			},
			{
				// Margins only apply to the root, so it has to be what scrolls.
				root: getScrollRoot( element ),
				rootMargin: '100% 0px',
			}
		);
		observer.observe( element );
		return () => {
			clearTimeout( timeout );
			observer.disconnect();
		};
	}, [] );

	const contentRef = useResizeObserver( ( [ { contentRect } ] ) => {
		if ( contentRect.height && contentRect.width ) {
			ratios.set( name, contentRect.height / contentRect.width );
			setIsReady( true );
		}
	} );

	return (
		<div ref={ ref } className="block-editor-pattern-thumbnail">
			<div
				className="block-editor-pattern-thumbnail__crop"
				style={
					isReady
						? undefined
						: {
								aspectRatio: `1 / ${
									ratios.get( name ) ?? DEFAULT_RATIO
								}`,
							}
				}
			>
				{ isNear && (
					<BlockPreview.Async>
						<div ref={ contentRef }>
							<BlockPreview
								blocks={ blocks }
								viewportWidth={ viewportWidth }
								additionalStyles={
									hasOwnSpace( blocks )
										? undefined
										: SPACE_STYLES
								}
							/>
						</div>
					</BlockPreview.Async>
				) }
			</div>
		</div>
	);
}
