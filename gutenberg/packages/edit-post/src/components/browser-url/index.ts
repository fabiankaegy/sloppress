import { useEffect, useRef, useState } from '@wordpress/element';
import { useSelect, useDispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { addQueryArgs, getQueryArg } from '@wordpress/url';
import { store as editorStore } from '@wordpress/editor';
import { unlock } from '../../lock-unlock';
import useClassicRevisionRedirect from './use-classic-revision-redirect';

/**
 * Safari throws when rapid revision changes trigger more than 100 History API
 * calls in 30 seconds.
 */
const URL_WRITE_DEBOUNCE_MS = 300;

/**
 * Returns the Post's Edit URL.
 *
 * @param postId     Post ID.
 * @param revisionId Revision being previewed, if any.
 *
 * @return Post edit URL.
 */
export function getPostEditURL( postId: number, revisionId?: number | null ) {
	const args: Record< string, string | number > = {
		post: postId,
		action: 'edit',
	};
	if ( revisionId ) {
		args.revision = revisionId;
	}
	return addQueryArgs( 'post.php', args );
}

/**
 * Keeps the URL of the editor up to date.
 *
 * @param props
 * @param props.isRevisionRestored Whether the server has just restored the revision in the URL.
 */
export default function BrowserURL( {
	isRevisionRestored = false,
}: {
	isRevisionRestored?: boolean;
} ) {
	useClassicRevisionRedirect();

	// Read the initial revision once, before URL sync can overwrite it.
	const [ initialRevisionId ] = useState( () => {
		const revision = Number(
			getQueryArg( window.location.href, 'revision' )
		);
		return Number.isInteger( revision ) && revision > 0 ? revision : null;
	} );
	const hasHandledInitialRevisionRef = useRef( false );

	const { postId, postStatus, currentRevisionId, isTemplate } = useSelect(
		( select ) => {
			const { getCurrentPost } = select( editorStore );
			const { getCurrentRevisionId } = unlock( select( editorStore ) );
			const post = getCurrentPost();
			const { id, status, type } = post;
			const _isTemplate = [ 'wp_template', 'wp_template_part' ].includes(
				type!
			);

			return {
				postId: id as number | undefined,
				postStatus: status,
				isTemplate: _isTemplate,
				// `post.php` rejects templates because `show_ui` is false. Adding
				// their revision ID to this URL would create a dead link.
				currentRevisionId: _isTemplate ? null : getCurrentRevisionId(),
			};
		},
		[]
	);
	const { openRevision } = unlock( useDispatch( editorStore ) );
	const { createSuccessNotice } = useDispatch( noticesStore );

	const lastURLWriteTimeRef = useRef< number | null >( null );
	const lastPostIdRef = useRef< number | null >( null );

	useEffect( () => {
		if ( ! postId || isTemplate ) {
			return;
		}
		if ( initialRevisionId && ! hasHandledInitialRevisionRef.current ) {
			hasHandledInitialRevisionRef.current = true;
			if ( ! isRevisionRestored ) {
				openRevision( initialRevisionId );
				return;
			}
			createSuccessNotice( __( 'Revision restored.' ), {
				type: 'snackbar',
				id: 'editor-revision-restored',
			} );
		}
		if ( postStatus === 'auto-draft' ) {
			return;
		}
		const previousPostId = lastPostIdRef.current;
		lastPostIdRef.current = postId;
		const url = getPostEditURL( postId, currentRevisionId );
		const write = () => {
			lastURLWriteTimeRef.current = Date.now();
			try {
				window.history.replaceState(
					{ id: postId },
					'Post ' + postId,
					url
				);
			} catch {
				// Leave the URL unchanged. The effect can try again on the next
				// state change.
			}
		};
		if ( previousPostId !== null && previousPostId !== postId ) {
			write();
			return;
		}
		if ( lastURLWriteTimeRef.current === null ) {
			write();
			return;
		}
		if (
			Date.now() - lastURLWriteTimeRef.current >=
			URL_WRITE_DEBOUNCE_MS
		) {
			write();
			return;
		}
		const timeoutId = setTimeout( write, URL_WRITE_DEBOUNCE_MS );
		return () => clearTimeout( timeoutId );
	}, [
		postId,
		postStatus,
		currentRevisionId,
		isTemplate,
		initialRevisionId,
		openRevision,
		isRevisionRestored,
		createSuccessNotice,
	] );

	return null;
}
