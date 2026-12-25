import { useEffect, useRef, useState } from '@wordpress/element';
import { useSelect, useDispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { getQueryArg } from '@wordpress/url';
import { store as editorStore } from '@wordpress/editor';
import { unlock } from '../../lock-unlock';
import { getPostEditURL, isTemplatePostType } from '../../utils/post-urls';
import useClassicRevisionRedirect from './use-classic-revision-redirect';

/**
 * Safari throws when rapid revision changes trigger more than 100 History API
 * calls in 30 seconds.
 */
const URL_WRITE_DEBOUNCE_MS = 300;

export { getPostEditURL };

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
	// The editor opens it after this has run for the first time.
	const waitsForProposalRef = useRef(
		!! getQueryArg( window.location.href, 'proposal' )
	);

	// The template of a post keeps the address of that post, so that loading the
	// page again leads back to the post.
	const [ isOpenedWithTemplate ] = useState(
		() => !! getQueryArg( window.location.href, 'template' )
	);

	const {
		postId,
		postType,
		postStatus,
		currentRevisionId,
		isTemplate,
		isViewingProposal,
	} = useSelect(
		( select ) => {
			const { getCurrentPost } = select( editorStore );
			const { getCurrentRevisionId, getBrowserBackup } = unlock(
				select( editorStore )
			);
			const post = getCurrentPost();
			const { id, status, type } = post;
			const _isTemplate = isTemplatePostType( type );

			return {
				postId: id as number | string | undefined,
				postType: type,
				postStatus: status,
				isTemplate: _isTemplate,
				// It keeps its address, so that loading the page again shows it.
				isViewingProposal: !! getBrowserBackup()?.proposal,
				currentRevisionId:
					_isTemplate && ! isOpenedWithTemplate
						? null
						: getCurrentRevisionId(),
			};
		},
		[ isOpenedWithTemplate ]
	);
	const { openRevision } = unlock( useDispatch( editorStore ) );
	const { createSuccessNotice } = useDispatch( noticesStore );

	const lastURLWriteTimeRef = useRef< number | null >( null );
	const lastPostIdRef = useRef< number | string | null >( null );

	useEffect( () => {
		if ( isViewingProposal ) {
			waitsForProposalRef.current = false;
			return;
		}
		if ( waitsForProposalRef.current ) {
			return;
		}
		if ( ! postId || ( isTemplate && ! isOpenedWithTemplate ) ) {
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
		const url = getPostEditURL( postId, currentRevisionId, postType );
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
		isViewingProposal,
		postId,
		postType,
		postStatus,
		currentRevisionId,
		isTemplate,
		isOpenedWithTemplate,
		initialRevisionId,
		openRevision,
		isRevisionRestored,
		createSuccessNotice,
	] );

	return null;
}
