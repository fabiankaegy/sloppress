import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/** Someone who goes through a list with the keyboard only waits for the last post. */
const DELAY = 150;

/**
 * How a post looks on the site. A click opens the editor.
 *
 * It fills the panel, and scrolls on its own. The last post stays until the next one is
 * there, so the panel is never empty in between.
 *
 * @param props
 * @param props.postType The post type.
 * @param props.postId   The ID of the post, or 0 for a homepage that is not a post.
 * @param props.editUrl  The address of the editor. Without it, a click does nothing.
 * @param props.onOpen   Opens the editor.
 */
export function PreviewCanvas( {
	postType,
	postId,
	editUrl,
	onOpen,
}: {
	postType: string;
	postId: number;
	editUrl?: string;
	onOpen: () => void;
} ) {
	const frameRef = useRef< HTMLIFrameElement >( null );
	const lastChangeRef = useRef( -DELAY );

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
		const timer = setTimeout(
			() => {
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
				frameRef.current?.contentWindow?.location.replace(
					new URL( `../?${ query }`, document.baseURI )
				);
			},
			isFast ? DELAY : 0
		);
		return () => clearTimeout( timer );
	}, [ postType, postId, isVisible ] );

	return (
		<iframe
			ref={ frameRef }
			className="admin-post-list__preview"
			title={ __( 'Preview' ) }
			// The editor grows out of it.
			data-admin-app-editor={ editUrl }
			// The editor is also in the actions of the post.
			tabIndex={ -1 }
			onLoad={ ( { currentTarget } ) =>
				currentTarget.contentDocument?.addEventListener(
					'click',
					( event ) => {
						event.preventDefault();
						event.stopPropagation();
						if ( ! editUrl ) {
							return;
						}
						if ( event.metaKey || event.ctrlKey ) {
							window.open( editUrl );
						} else {
							onOpen();
						}
					},
					true
				)
			}
		/>
	);
}
