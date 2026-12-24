import clsx from 'clsx';
import { useResizeObserver } from '@wordpress/compose';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import BlockPreview from '../block-preview';
import { getPreviewStyles } from './groups';
import type { PatternThumbnailProps } from './types';

// The height of previews for each pixel of width. Previews that were on the
// screen before take up the right space from the start, so that cards do not
// move while they load.
const STORAGE_KEY = 'WP_PATTERN_PREVIEW_RATIOS';
let ratios: Record< string, number > = {};
try {
	ratios = JSON.parse( window.localStorage.getItem( STORAGE_KEY )! ) ?? {};
} catch {}

function setRatio( name: string, value: number ) {
	const ratio = Math.round( value * 1000 ) / 1000;
	if ( ratios[ name ] === ratio ) {
		return;
	}
	ratios[ name ] = ratio;
	try {
		window.localStorage.setItem( STORAGE_KEY, JSON.stringify( ratios ) );
	} catch {}
}

const DEFAULT_RATIO = 0.6;
// As in the stylesheet, which cuts off what is taller. A lone button or heading
// still gets a card that looks like one.
const MAX_RATIO = 1.35;
const MIN_RATIO = 0.25;

/**
 * Returns how tall the preview of a pattern is for its width. It is a guess
 * until the preview was on the screen once.
 *
 * @param pattern
 * @param pattern.name Name of the pattern.
 */
export const getRatio = ( { name }: { name: string } ) =>
	Math.max(
		MIN_RATIO,
		Math.min( MAX_RATIO, ratios[ name ] ?? DEFAULT_RATIO )
	);

// Enough to skip what someone only scrolls past.
const DELAY = 100;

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
 * @param props.width         How wide the thumbnail is.
 * @param props.viewportWidth How wide the blocks are laid out.
 */
export function PatternThumbnail( {
	name,
	blocks,
	width,
	viewportWidth,
}: PatternThumbnailProps ) {
	const ref = useRef< HTMLDivElement >( null );
	const [ isNear, setIsNear ] = useState( false );
	const [ isReady, setIsReady ] = useState( false );

	useEffect( () => {
		const element = ref.current!;
		let timeout: ReturnType< typeof setTimeout >;
		let delay = 0;
		const observer = new window.IntersectionObserver(
			( entries ) => {
				const { isIntersecting } = entries[ entries.length - 1 ];
				clearTimeout( timeout );
				if ( isIntersecting && ! delay ) {
					// The list just opened.
					setIsNear( true );
				} else if ( isIntersecting ) {
					timeout = setTimeout( () => setIsNear( true ), delay );
				} else {
					setIsNear( false );
					setIsReady( false );
				}
				delay = DELAY;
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

	const additionalStyles = useMemo(
		() => getPreviewStyles( blocks ),
		[ blocks ]
	);
	const contentRef = useResizeObserver( ( [ { contentRect } ] ) => {
		if ( contentRect.height && contentRect.width ) {
			setRatio( name, contentRect.height / contentRect.width );
			setIsReady( true );
		}
	} );

	return (
		<div ref={ ref } className="block-editor-pattern-thumbnail">
			<div
				className={ clsx( 'block-editor-pattern-thumbnail__crop', {
					'is-loading': ! isReady,
				} ) }
				style={
					isReady
						? undefined
						: {
								aspectRatio: `1 / ${ getRatio( {
									name,
								} ) }`,
							}
				}
			>
				{ isNear && (
					<BlockPreview.Async>
						<div ref={ contentRef }>
							<BlockPreview
								blocks={ blocks }
								viewportWidth={ viewportWidth }
								// A minimum counts as a height before the
								// content is there.
								minHeight={
									isReady
										? Math.round( width * MIN_RATIO )
										: undefined
								}
								additionalStyles={ additionalStyles }
							/>
						</div>
					</BlockPreview.Async>
				) }
			</div>
		</div>
	);
}
