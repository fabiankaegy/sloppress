import { speak } from '@wordpress/a11y';
import {
	Button as WCButton,
	Popover as WCPopover,
} from '@wordpress/components';
import { useViewportMatch } from '@wordpress/compose';
import { useSelect } from '@wordpress/data';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { caution } from '@wordpress/icons';
import { InlineNotices, store as noticesStore } from '@wordpress/notices';

type Notice = { id: string; status: string };

/**
 * Checks whether a notice says that the post could not be saved. The snackbar after
 * saving has the same ID.
 *
 * @param notice        The notice.
 * @param notice.id     Its ID.
 * @param notice.status Its status.
 */
export const isSaveError = ( { id, status }: Notice ) =>
	status === 'error' && [ 'editor-save', 'editor-autosave' ].includes( id );

export const isNoSaveError = ( notice: Notice ) => ! isSaveError( notice );

/**
 * Says that the post could not be saved, next to the button that saves it. The notice
 * itself stays in the store, where others look for it and remove it.
 *
 * Closing it only hides it. The post is still not saved, so a button stays to open it again.
 *
 * @param props
 * @param props.isInline Whether the notice shows in its place, and not below a button.
 */
export default function SaveError( { isInline }: { isInline?: boolean } ) {
	const isLargeViewport = useViewportMatch( 'medium' );
	const error = useSelect(
		( select ) => select( noticesStore ).getNotices().find( isSaveError ),
		[]
	);
	const [ isClosed, setIsClosed ] = useState( false );
	const [ anchor, setAnchor ] = useState< HTMLElement | null >( null );
	const { content } = error ?? {};
	// An autosave runs again and again, so only another reason is news. Saving by hand has an answer each time.
	const news =
		error?.id === 'editor-autosave'
			? `${ content } ${ error.details }`
			: error;

	useEffect( () => {
		setIsClosed( false );
		if ( content && ! isInline ) {
			speak( content, 'assertive' );
		}
	}, [ news, content, isInline ] );

	if ( ! error ) {
		return null;
	}

	const notices = (
		<InlineNotices
			filter={ isSaveError }
			onRemove={ () => setIsClosed( true ) }
		/>
	);

	if ( isInline ) {
		return isClosed ? null : (
			<div className="editor-save-error__inline">{ notices }</div>
		);
	}

	return (
		<>
			<WCButton
				ref={ setAnchor }
				className="editor-save-error"
				isDestructive
				size="compact"
				icon={ caution }
				label={ __( 'Not saved' ) }
				showTooltip={ ! isLargeViewport }
				aria-expanded={ ! isClosed }
				onClick={ () => setIsClosed( ! isClosed ) }
			>
				{ isLargeViewport && __( 'Not saved' ) }
			</WCButton>
			{ ! isClosed && anchor && (
				<WCPopover
					className="editor-save-error__popover"
					anchor={ anchor }
					placement="bottom-end"
					offset={ 20 }
					variant="unstyled"
					resize={ false }
					shift
					focusOnMount={ false }
					onClose={ () => setIsClosed( true ) }
					// It stays while the user goes on writing.
					onFocusOutside={ () => {} }
				>
					{ notices }
				</WCPopover>
			) }
		</>
	);
}
