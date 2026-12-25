import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/** Someone who goes through a list with the keyboard only waits for the last post. */
const DELAY = 150;

/**
 * Opens the editor, in a new tab if someone asks for that.
 *
 * @param event   The click.
 * @param editUrl The URL of the editor.
 */
function openEditor(
	event: Pick<
		MouseEvent,
		'metaKey' | 'ctrlKey' | 'preventDefault' | 'stopPropagation'
	>,
	editUrl: string
) {
	event.preventDefault();
	event.stopPropagation();
	if ( event.metaKey || event.ctrlKey ) {
		window.open( editUrl );
	} else {
		window.location.assign( editUrl );
	}
}

/**
 * How a post looks on the site. A click opens the editor.
 *
 * It fills the panel, and scrolls on its own. The last post stays until the next one is
 * there, so the panel is never empty in between.
 *
 * Until the first post is there, the frame lets clicks through to the element around it.
 * That one is part of the app, which also keeps clicks from before React is ready.
 *
 * @param props
 * @param props.postType The post type.
 * @param props.postId   The ID of the post, or 0 for a homepage that is not a post.
 * @param props.editUrl  The URL of the editor.
 */
export function PreviewCanvas( {
	postType,
	postId,
	editUrl,
}: {
	postType: string;
	postId: number;
	editUrl: string;
} ) {
	const frameRef = useRef< HTMLIFrameElement >( null );
	const lastChangeRef = useRef( -DELAY );
	const [ isReady, setIsReady ] = useState( false );

	// Without room for two panels it is hidden, and does not have to load.
	const [ isVisible, setIsVisible ] = useState( false );
	useEffect( () => {
		const observer = new window.ResizeObserver( ( [ entry ] ) =>
			setIsVisible( entry.contentRect.width > 0 )
		);
		observer.observe( frameRef.current! );
		return () => observer.disconnect();
	}, [] );

	useEffect( () => {
		if ( ! isVisible ) {
			return;
		}
		const now = window.performance.now();
		const isFast = now - lastChangeRef.current < DELAY;
		lastChangeRef.current = now;
		let request = 0;
		const timer = setTimeout(
			() => {
				const frame = frameRef.current!;
				const last = frame.contentDocument;
				const query = new URLSearchParams( {
					...( postId && {
						[ postType === 'page' ? 'page_id' : 'p' ]:
							String( postId ),
						post_type: postType,
						preview: 'true',
					} ),
					wp_site_preview: '1',
				} );
				// The address of the frame would be a step in the history.
				frame.contentWindow?.location.replace(
					new URL( `../?${ query }`, document.baseURI )
				);
				// It shows long before its `load` event, which waits for all of its images.
				const check = () => {
					const page = frame.contentDocument;
					if ( page === last || page?.URL === 'about:blank' ) {
						request = window.requestAnimationFrame( check );
						return;
					}
					page?.addEventListener(
						'click',
						( event ) => openEditor( event, editUrl ),
						true
					);
					setIsReady( true );
				};
				check();
			},
			isFast ? DELAY : 0
		);
		return () => {
			clearTimeout( timer );
			window.cancelAnimationFrame( request );
		};
	}, [ postType, postId, editUrl, isVisible ] );

	return (
		<div
			className="admin-post-list__preview"
			role="presentation"
			onClick={ ( event ) => openEditor( event, editUrl ) }
		>
			<iframe
				ref={ frameRef }
				title={ __( 'Preview' ) }
				// The editor is also in the actions of the post.
				tabIndex={ -1 }
				style={ isReady ? undefined : { pointerEvents: 'none' } }
			/>
		</div>
	);
}
