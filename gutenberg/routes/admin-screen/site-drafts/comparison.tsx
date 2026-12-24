import { useCallback, useEffect, useRef } from '@wordpress/element';
import { SiteFrame } from '../site-frame';
import type { Item } from './types';

type Version = 'before' | 'after';

/**
 * The page before and after the site draft. Both are there, so that switching is
 * instant and stays at the same place.
 *
 * @param props
 * @param props.item     What changes.
 * @param props.version  The one that shows.
 * @param props.hasMarks Whether the changed blocks are marked.
 */
export function Comparison( {
	item,
	version,
	hasMarks,
}: {
	item: Item;
	version: Version;
	hasMarks: boolean;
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

	const lastVersionRef = useRef( version );
	useEffect( () => {
		if ( lastVersionRef.current !== version ) {
			const from =
				framesRef.current[ lastVersionRef.current ]?.contentWindow;
			framesRef.current[ version ]?.contentWindow?.scrollTo( {
				top: from?.scrollY ?? 0,
				behavior: 'instant',
			} );
			lastVersionRef.current = version;
		}
	}, [ version ] );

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
					onLoad={ showMarks }
				/>
			) }
			<SiteFrame
				url={ item.after }
				hidden={ !! item.before && version !== 'after' }
				setFrame={ setAfter }
				onLoad={ showMarks }
			/>
		</div>
	);
}
