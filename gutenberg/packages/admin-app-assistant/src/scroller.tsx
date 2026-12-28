import {
	useLayoutEffect,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Button } from '@wordpress/ui';
import type { ReactNode } from 'react';

/** So close to the end, somebody wants to see what comes. */
const NEAR = 32;

/**
 * Keeps the end in view while it is written, until somebody scrolls up.
 *
 * @param props
 * @param props.children The text.
 * @param props.id       Another one starts at its end.
 * @param props.last     The newest turn. With a new one, the end is in view again.
 */
export function Scroller( {
	children,
	id,
	last: lastTurn,
}: {
	children: ReactNode;
	id: string;
	last: string;
} ) {
	const ref = useRef< HTMLDivElement >( null );
	const followsRef = useRef( true );
	const lastRef = useRef( { top: 0, height: 0 } );
	const [ isAway, setIsAway ] = useState( false );

	useLayoutEffect( () => {
		const element = ref.current!;
		followsRef.current = true;
		element.scrollTop = element.scrollHeight;
	}, [ id, lastTurn ] );

	useEffect( () => {
		const element = ref.current!;
		const getRest = () =>
			element.scrollHeight - element.scrollTop - element.clientHeight;
		const observer = new window.ResizeObserver( () => {
			if ( followsRef.current ) {
				element.scrollTop = element.scrollHeight;
			}
			setIsAway( ! followsRef.current && getRest() > NEAR );
		} );
		observer.observe( element );
		observer.observe( element.firstElementChild! );
		const onScroll = () => {
			const { scrollTop: top, scrollHeight: height } = element;
			if ( getRest() < NEAR ) {
				followsRef.current = true;
			} else if (
				top < lastRef.current.top &&
				height >= lastRef.current.height
			) {
				// Not when the text got shorter.
				followsRef.current = false;
			}
			lastRef.current = { top, height };
			setIsAway( ! followsRef.current && getRest() > NEAR );
		};
		element.addEventListener( 'scroll', onScroll, { passive: true } );
		return () => {
			observer.disconnect();
			element.removeEventListener( 'scroll', onScroll );
		};
	}, [] );

	return (
		<div className="assistant__scroll">
			<div ref={ ref } className="assistant__scroller">
				<div className="assistant__content">{ children }</div>
			</div>
			{ isAway && (
				<Button
					className="assistant__down"
					size="compact"
					variant="outline"
					tone="neutral"
					onClick={ () => {
						followsRef.current = true;
						ref.current!.scrollTop = ref.current!.scrollHeight;
					} }
				>
					{ __( 'To the end' ) }
				</Button>
			) }
		</div>
	);
}
