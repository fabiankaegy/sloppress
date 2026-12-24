import clsx from 'clsx';
import { useMergeRefs, useResizeObserver } from '@wordpress/compose';
import {
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import BlockPreview from '../block-preview';
import { estimateRatio } from './estimate';
import { getContentBlocks, getPreviewStyles } from './groups';
import type { ParsedBlockPattern } from '../../store/types';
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

// What is taller gets cut off. A lone button or heading still gets a card that
// looks like one.
const MAX_RATIO = 1.35;
const MIN_RATIO = 0.25;

const clampRatio = ( ratio: number ) =>
	Math.max( MIN_RATIO, Math.min( MAX_RATIO, ratio ) );

/**
 * Returns how tall the preview of a pattern is for its width. It is an estimate
 * until the preview was on the screen once.
 *
 * @param pattern The pattern.
 */
export function getRatio( pattern: ParsedBlockPattern ) {
	const { name, viewportWidth } = pattern;
	ratios[ name ] ??= estimateRatio(
		getContentBlocks( pattern ),
		viewportWidth as number | undefined
	);
	return clampRatio( ratios[ name ] );
}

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
 * A preview of a pattern in its own shape. Very tall ones are cut off.
 *
 * The frame has its height before the preview loads, and keeps it while someone
 * can see it, so that nothing on the screen moves.
 *
 * Each preview is an iframe, so there is only one while the thumbnail is on the
 * screen or close to it.
 *
 * @param props
 * @param props.pattern       The pattern, to remember its size.
 * @param props.blocks        The blocks to show.
 * @param props.options       The options that the blocks have.
 * @param props.isReplacement Whether the blocks have other content than the pattern.
 */
export function PatternThumbnail( {
	pattern,
	blocks,
	options,
	isReplacement,
}: PatternThumbnailProps ) {
	const ref = useRef< HTMLDivElement >( null );
	const [ isNear, setIsNear ] = useState( false );
	const [ isReady, setIsReady ] = useState( false );
	const [ width, setWidth ] = useState( 0 );
	const [ ratio, setFrameRatio ] = useState( () => getRatio( pattern ) );
	const measuredRatioRef = useRef( ratio );
	const [ initialOptions ] = useState( options );

	useEffect( () => {
		const element = ref.current!;
		let timeout: ReturnType< typeof setTimeout >;
		let delay = 0;
		const observer = new window.IntersectionObserver(
			( entries ) => {
				const { isIntersecting, boundingClientRect, rootBounds } =
					entries[ entries.length - 1 ];
				clearTimeout( timeout );
				if ( isIntersecting && ! delay ) {
					// The list just opened.
					setIsNear( true );
				} else if ( isIntersecting ) {
					timeout = setTimeout( () => setIsNear( true ), delay );
				} else {
					setIsNear( false );
					setIsReady( false );
					// Far below what is on the screen, nobody sees a card grow.
					// Above it, all cards that follow would move.
					if (
						rootBounds &&
						boundingClientRect.top >= rootBounds.bottom
					) {
						setFrameRatio( measuredRatioRef.current );
					}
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

	// `BlockPreview.Async` waits until the browser is idle. Chromium only reports
	// that after a frame, so without one the preview would stay empty until
	// something else on the page changes, for example when the mouse moves.
	useEffect( () => {
		if ( isNear ) {
			window.requestAnimationFrame( () => {} );
		}
	}, [ isNear ] );

	const additionalStyles = useMemo(
		() => getPreviewStyles( pattern ),
		[ pattern ]
	);
	const onResize = useCallback(
		( value: number ) => {
			const newRatio = clampRatio( value );
			setIsReady( true );
			measuredRatioRef.current = newRatio;
			if ( ! options && ! isReplacement ) {
				setRatio( pattern.name, newRatio );
			}
			const element = ref.current!;
			const bottom =
				getScrollRoot( element )?.getBoundingClientRect().bottom ??
				window.innerHeight;
			// Someone who picks another option expects a change.
			if (
				options !== initialOptions ||
				element.getBoundingClientRect().top >= bottom
			) {
				setFrameRatio( newRatio );
			}
		},
		[ pattern.name, options, initialOptions, isReplacement ]
	);

	return (
		<div
			ref={ useMergeRefs( [
				ref,
				useResizeObserver( ( [ { contentRect } ] ) =>
					setWidth( contentRect.width )
				),
			] ) }
			className={ clsx( 'block-editor-pattern-thumbnail', {
				'is-loading': ! isReady,
			} ) }
			style={ { aspectRatio: 1 / ratio } }
		>
			{ isNear && (
				<BlockPreview.Async>
					<BlockPreview
						blocks={ blocks }
						viewportWidth={
							pattern.viewportWidth as number | undefined
						}
						minHeight={ Math.ceil( width * ratio ) }
						additionalStyles={ additionalStyles }
						onResize={ onResize }
					/>
				</BlockPreview.Async>
			) }
		</div>
	);
}
