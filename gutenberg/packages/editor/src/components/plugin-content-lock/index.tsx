import { useInstanceId } from '@wordpress/compose';
import { useDispatch } from '@wordpress/data';
import { useEffect } from '@wordpress/element';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';

interface PluginContentLockProps {
	children: string;
}

/**
 * Locks the title, the blocks, and the settings of the post while it is
 * rendered, for example during a review. People can still read the post and
 * select blocks, and the controls of plugins keep working.
 *
 * It only changes the interface, and does not lock saving or publishing. See
 * the action `lockPostSaving()` for that.
 *
 * @param {Object} props          Component properties.
 * @param {string} props.children One sentence that tells people why they can't edit, and who can unlock the post. The editor shows it above the canvas.
 *
 * @example
 * ```jsx
 * import { __ } from '@wordpress/i18n';
 * import { PluginContentLock } from '@wordpress/editor';
 *
 * const ReviewLock = ( { isInReview } ) =>
 * 	isInReview && (
 * 		<PluginContentLock>
 * 			{ __( 'Alex is reviewing this post. To edit it, ask Alex to end the review.' ) }
 * 		</PluginContentLock>
 * 	);
 * ```
 *
 * @return Nothing. The editor shows the sentence.
 */
export default function PluginContentLock( {
	children,
}: PluginContentLockProps ) {
	const name = useInstanceId( PluginContentLock, 'plugin-content-lock' );
	const { lockPostContent, unlockPostContent } = unlock(
		useDispatch( editorStore )
	);
	useEffect( () => {
		lockPostContent( name, children );
	}, [ children, lockPostContent, name ] );
	// Its own effect, so that a new sentence does not unlock the post.
	useEffect(
		() => () => unlockPostContent( name ),
		[ name, unlockPostContent ]
	);
	return null;
}
