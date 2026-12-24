import { useCallback, useEffect, useRef } from '@wordpress/element';
import { SiteFrame } from '../site-frame';
import type { Item } from './types';

type Version = 'before' | 'after';

/**
 * The page before and after the site draft. Both are there, so that switching is
 * instant and stays at the same place.
 *
 * @param props
 * @param props.item         What changes.
 * @param props.version      The one that shows.
 * @param props.hasMarks     Whether the changed blocks are marked.
 * @param props.active       The part that someone looks at.
 * @param props.active.mark  Its mark on the page.
 * @param props.active.count Is another one each time, also for the same part.
 */
export function Comparison( {
	item,
	version,
	hasMarks,
	active,
}: {
	item: Item;
	version: Version;
	hasMarks: boolean;
	active?: { mark: string; count: number };
} ) {
	const framesRef = useRef<
		Partial< Record< Version, HTMLIFrameElement | null > >
	>( {} );
	const setBefore = useCallback( ( frame: HTMLIFrameElement | null ) => {
		framesRef.current.before = frame;
	}, [] );
	const setAfter = useCallback( ( frame: HTMLIFrameElement | null ) => {
		framesRef.current.after = frame;
	}, [] );

	const showMarks = useCallback(
		( doc: Document ) =>
			doc.documentElement.toggleAttribute(
				'data-wp-hide-marks',
				! hasMarks
			),
		[ hasMarks ]
	);
	useEffect( () => {
		for ( const frame of Object.values( framesRef.current ) ) {
			if ( frame?.contentDocument ) {
				showMarks( frame.contentDocument );
			}
		}
	}, [ showMarks ] );

	const activeMark = active?.mark;
	const showActive = useCallback(
		( doc: Document ) => {
			doc.querySelector( '[data-wp-site-draft-active]' )?.removeAttribute(
				'data-wp-site-draft-active'
			);
			const mark =
				activeMark &&
				doc.querySelector(
					`[data-wp-site-draft-change="${ activeMark }"]`
				);
			if ( ! mark ) {
				return;
			}
			mark.setAttribute( 'data-wp-site-draft-active', '' );
			// Keys come faster than an animation.
			mark.scrollIntoView( { block: 'center', behavior: 'instant' } );
		},
		[ activeMark ]
	);

	const lastVersionRef = useRef( version );
	useEffect( () => {
		const frames = framesRef.current;
		const from = frames[ lastVersionRef.current ]?.contentWindow;
		const to = frames[ version ];
		if ( lastVersionRef.current !== version ) {
			to?.contentWindow?.scrollTo( {
				top: from?.scrollY ?? 0,
				behavior: 'instant',
			} );
			lastVersionRef.current = version;
		}
	}, [ version ] );
	// After the one above, because the place of a change is more important than where the other version was.
	useEffect( () => {
		for ( const frame of Object.values( framesRef.current ) ) {
			if ( frame?.contentDocument ) {
				showActive( frame.contentDocument );
			}
		}
	}, [ active, showActive ] );

	// A page that opens for a change shows it as soon as it is there.
	const latestRef = useRef( { showMarks, showActive } );
	useEffect( () => {
		latestRef.current = { showMarks, showActive };
	}, [ showMarks, showActive ] );
	const onLoad = useCallback( ( doc: Document ) => {
		latestRef.current.showMarks( doc );
		latestRef.current.showActive( doc );
	}, [] );

	return (
		<div
			className="admin-app__canvas admin-app__site-draft-comparison"
			data-device="desktop"
		>
			{ item.before && (
				<SiteFrame
					url={ item.before }
					hidden={ version !== 'before' }
					setFrame={ setBefore }
					onLoad={ onLoad }
				/>
			) }
			<SiteFrame
				url={ item.after }
				hidden={ !! item.before && version !== 'after' }
				setFrame={ setAfter }
				onLoad={ onLoad }
			/>
		</div>
	);
}
