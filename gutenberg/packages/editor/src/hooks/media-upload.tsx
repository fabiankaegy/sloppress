import { Component } from '@wordpress/element';
import { addFilter } from '@wordpress/hooks';
import { select as selectFrom, useSelect } from '@wordpress/data';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { store as coreStore } from '@wordpress/core-data';
import {
	MediaUpload,
	privateApis as mediaUtilsPrivateApis,
} from '@wordpress/media-utils';
import { unlock } from '../lock-unlock';
import { store as editorStore } from '../store';
import mediaUpload from '../utils/media-upload';
import type { MediaUploadArgs } from '../utils/types';
import type {
	MediaUploadModalWrapperProps,
	MediaUploadModalWrapperState,
} from './types';

declare global {
	interface Window {
		__experimentalDataViewsMediaModal?: boolean;
	}
}

const { MediaUploadModal: MediaUploadModalComponent } = unlock(
	mediaUtilsPrivateApis
);

const EMPTY_FIELDS: unknown[] = [];

/**
 * Uploads files as blocks do, which can make their sizes in the browser.
 *
 * @param args The files, and functions for what happens to them.
 */
function uploadFiles( args: MediaUploadArgs ) {
	const settings = selectFrom( blockEditorStore ).getSettings();
	const upload = ( settings.mediaUpload ??
		mediaUpload ) as typeof mediaUpload;
	upload( args );
}

/**
 * Supplies the modal with the post it was opened from, so that its "Attached to"
 * filter can offer media uploaded to that post, labelled with the post type's
 * own wording. `media-utils` has no editor dependency, so the post is injected
 * here.
 *
 * The post is only passed on when media can actually belong to it. Templates and
 * the like have no front end of their own, so an image can't be uploaded to one —
 * the same reasoning, and the same `viewable` check, as attaching media on save.
 * Their entity ID is a slug rather than a number besides, which the media query
 * has no use for.
 *
 * It also supplies the fields registered for attachments on the server, so
 * that a plugin's fields show in the modal as columns and filters. They are
 * requested the first time the modal opens rather than wherever a media
 * placeholder renders.
 *
 * @param props Props passed through to the modal.
 */
function MediaUploadModalWithPostContext(
	props: Omit< MediaUploadModalWrapperProps, 'render' | 'multiple' > & {
		multiple?: boolean;
		isOpen: boolean;
	}
) {
	const { postId, postType } = useSelect( ( select ) => {
		const { getCurrentPostId, getCurrentPostType } = select( editorStore );
		const currentPostId = getCurrentPostId();
		const currentPostType = getCurrentPostType();
		const postTypeObject = currentPostType
			? ( select( coreStore ).getPostType( currentPostType ) as
					{ viewable?: boolean } | undefined )
			: undefined;

		if ( typeof currentPostId !== 'number' || ! postTypeObject?.viewable ) {
			return {};
		}

		return { postId: currentPostId, postType: currentPostType };
	}, [] );

	const fields = useSelect(
		( select ) =>
			props.isOpen
				? unlock( select( editorStore ) ).getEntityFields(
						'postType',
						'attachment'
					)
				: EMPTY_FIELDS,
		[ props.isOpen ]
	);

	return (
		<MediaUploadModalComponent
			{ ...props }
			postId={ postId }
			postType={ postType }
			fields={ fields }
			onUpload={ uploadFiles }
		/>
	);
}

/**
 * Finds the block with the focus.
 *
 * @return The element of the block, or null when something else has the focus.
 */
function getFocusedBlock(): HTMLElement | null {
	const { activeElement } = document;
	const source =
		( activeElement as HTMLIFrameElement | null )?.contentDocument ??
		document;
	return (
		source.activeElement?.closest< HTMLElement >( '[data-block]' ) ?? null
	);
}

/**
 * Gives the focus to a block when nothing has it, because the button that opened the dialog
 * goes away when the block has its file.
 *
 * @param block The element of the block.
 */
function focusBlock( block: HTMLElement ) {
	const { body } = block.ownerDocument;
	let frames = 0;
	const check = () => {
		if ( block.isConnected && body === body.ownerDocument.activeElement ) {
			block.focus( { preventScroll: true } );
		} else if ( ++frames < 30 ) {
			window.requestAnimationFrame( check );
		}
	};
	check();
}

/**
 * Class component wrapper for MediaUploadModal to maintain compatibility
 * with the stable MediaUpload component API (render prop pattern).
 */
class MediaUploadModalWrapper extends Component<
	MediaUploadModalWrapperProps,
	MediaUploadModalWrapperState
> {
	block: HTMLElement | null = null;

	constructor( props: MediaUploadModalWrapperProps ) {
		super( props );
		this.state = {
			isOpen: false,
		};
		this.openModal = this.openModal.bind( this );
		this.closeModal = this.closeModal.bind( this );
	}

	openModal() {
		this.block = getFocusedBlock();
		this.setState( { isOpen: true } );
	}

	closeModal() {
		this.setState( { isOpen: false } );
		this.props.onClose?.();
	}

	render() {
		const {
			allowedTypes,
			multiple,
			value,
			onSelect,
			title,
			modalClass,
			render,
			gallery,
			featuredImageFlow,
		} = this.props;
		const { isOpen } = this.state;

		return (
			<>
				{ render( { open: this.openModal } ) }
				<MediaUploadModalWithPostContext
					allowedTypes={ allowedTypes }
					// Callers may pass the legacy frame's `'add'` mode; the modal takes a boolean.
					multiple={ !! multiple }
					value={ value }
					onSelect={ ( media: unknown ) => {
						onSelect( media );
						this.closeModal();
						if ( this.block ) {
							focusBlock( this.block );
						}
					} }
					onClose={ this.closeModal }
					title={ title }
					gallery={ gallery }
					featuredImageFlow={ featuredImageFlow }
					isOpen={ isOpen }
					modalClass={ modalClass }
				/>
			</>
		);
	}
}

addFilter( 'editor.MediaUpload', 'core/editor/components/media-upload', () =>
	// The page can set the flag after this script.
	window.__experimentalDataViewsMediaModal
		? MediaUploadModalWrapper
		: MediaUpload
);
