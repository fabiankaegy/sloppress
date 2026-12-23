import apiFetch from '@wordpress/api-fetch';
import {
	Button as WCButton,
	__experimentalConfirmDialog as ConfirmDialog,
} from '@wordpress/components';
import { useEvent } from '@wordpress/compose';
import { store as coreStore } from '@wordpress/core-data';
import {
	dispatch,
	resolveSelect,
	select,
	useDispatch,
	useSelect,
} from '@wordpress/data';
import { PostLockedModal, store as editorStore } from '@wordpress/editor';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { fullscreen } from '@wordpress/icons';
import { SnackbarNotices } from '@wordpress/notices';
import {
	// It has its own layer below, so that it works with the other components.
	// eslint-disable-next-line @wordpress/use-recommended-components
	Drawer,
	Spinner,
} from '@wordpress/ui';
import { addQueryArgs } from '@wordpress/url';
import type { ComponentProps } from 'react';
import type { ScreenData } from '../post-form/screen-data';
import { useEditedPost, usePostForm } from '../post-form/use-post-form';
import styles from './style.module.css';

/**
 * Returns the URL of the page that edits a post.
 *
 * @param postType The post type.
 * @param postId   The ID of the post, or `new`.
 */
function getPostUrl( postType: string, postId: string ) {
	return postId === 'new'
		? addQueryArgs( 'post-new.php', { post_type: postType } )
		: addQueryArgs( 'post.php', { post: postId, action: 'edit' } );
}

/**
 * Requests what the page of a post would start with. This also locks the post,
 * and creates it when it is new.
 *
 * @param postType The post type.
 * @param postId   The ID of the post, or `new`.
 */
async function loadPost( postType: string, postId: string ) {
	const { preload, ...screen } = await apiFetch<
		ScreenData & { preload: Record< string, unknown > }
	>( {
		url: addQueryArgs( getPostUrl( postType, postId ), {
			admin_app: 'form',
		} ),
	} );
	apiFetch.use( apiFetch.createPreloadingMiddleware( preload ) );

	// Somebody may have changed the post since the list was loaded.
	const args = [ 'postType', postType, screen.postId ] as const;
	await dispatch( coreStore ).invalidateResolution( 'getEntityRecord', [
		...args,
	] );
	await Promise.all( [
		resolveSelect( coreStore ).getEntityRecord( ...args ),
		resolveSelect( coreStore ).getViewConfig( 'postType', postType, {
			fields: 'form',
		} ),
	] );
	return screen as ScreenData;
}

/**
 * Lets others edit the post. The dialog of the post lock only does this when the
 * page closes.
 *
 * @param screen The data of the post's screen.
 * @param lock   The current lock of the post, if the user has it.
 */
function releasePostLock( screen: ScreenData, lock?: string ) {
	const { postId, postLockUtils } = screen;
	if ( ! lock ) {
		return;
	}
	const data = new window.FormData();
	data.append( 'action', 'wp-remove-post-lock' );
	data.append( '_wpnonce', postLockUtils.unlockNonce );
	data.append( 'post_ID', String( postId ) );
	data.append( 'active_post_lock', lock );
	window.navigator.sendBeacon( postLockUtils.ajaxUrl, data );
}

function PostDrawerForm( {
	screen,
	onSave,
}: {
	screen: ScreenData;
	onSave: ( isFirstSave: boolean ) => void;
} ) {
	const { heading, badge, actions, form } = usePostForm( screen, { onSave } );

	// The button that had the focus is gone with the loading state.
	const contentRef = useRef< HTMLDivElement >( null );
	useEffect( () => {
		contentRef.current
			?.querySelector< HTMLElement >( 'input, textarea, select, button' )
			?.focus();
	}, [] );

	return (
		<>
			<Drawer.Header>
				<div className={ styles.heading }>
					<Drawer.Title>{ heading }</Drawer.Title>
					{ badge }
				</div>
				<WCButton
					size="small"
					icon={ fullscreen }
					label={ __( 'Open as a page' ) }
					href={ screen.editUrl }
				/>
				<Drawer.CloseIconButton />
			</Drawer.Header>
			<Drawer.Content ref={ contentRef }>{ form }</Drawer.Content>
			<Drawer.Footer>{ actions }</Drawer.Footer>
			<PostLockedModal />
		</>
	);
}

function EditedPost( props: ComponentProps< typeof PostDrawerForm > ) {
	return useEditedPost( props.screen ) && <PostDrawerForm { ...props } />;
}

interface PostDrawerProps {
	postType: string;
	/** The ID of the open post, or `new`. */
	postId?: string;
	/** Opens another post, or closes the drawer without an ID. */
	onOpenPost: ( postId?: string, options?: { replace: boolean } ) => void;
	/** Called after the post was saved. */
	onSave: () => void;
}

/**
 * The form of a post, over the list that the post is in.
 *
 * @param props
 * @param props.postType
 * @param props.postId
 * @param props.onOpenPost
 * @param props.onSave
 */
export default function PostDrawer( {
	postType,
	postId,
	onOpenPost,
	onSave,
}: PostDrawerProps ) {
	// It stays while the drawer closes, so that its content does not vanish.
	const [ screen, setScreen ] = useState< ScreenData >();
	const [ isClosing, setIsClosing ] = useState( false );
	const { clearEntityRecordEdits } = useDispatch( coreStore );
	const { labels, hasEdits, isSaving } = useSelect(
		( selectStore ) => {
			const {
				getPostType,
				hasEditsForEntityRecord,
				isSavingEntityRecord,
			} = selectStore( coreStore );
			const args = [ 'postType', postType, screen?.postId ?? 0 ] as const;
			return {
				labels: getPostType( postType )?.labels,
				hasEdits: hasEditsForEntityRecord( ...args ),
				isSaving: isSavingEntityRecord( ...args ),
			};
		},
		[ postType, screen ]
	);

	// A new post gets its ID in the URL when it is saved, and stays open.
	const isLoaded = !! screen && postId === String( screen.postId );
	const screenRef = useRef< ScreenData >( undefined );
	const show = useCallback( ( next?: ScreenData ) => {
		if ( screenRef.current ) {
			releasePostLock(
				screenRef.current,
				select( editorStore ).getActivePostLock() as string | undefined
			);
		}
		screenRef.current = next;
		setScreen( next );
	}, [] );
	useEffect( () => {
		if ( ! postId || isLoaded ) {
			return;
		}
		let isCurrent = true;
		show();
		loadPost( postType, postId ).then(
			( loaded ) => {
				if ( isCurrent ) {
					show( loaded );
				} else {
					releasePostLock( loaded, loaded.postLock.activePostLock );
				}
			},
			// The page shows the error, or the classic screen if this post has it.
			() => {
				if ( isCurrent ) {
					window.location.href = getPostUrl( postType, postId );
				}
			}
		);
		return () => {
			isCurrent = false;
		};
	}, [ postType, postId, isLoaded, show ] );

	// Closing waits until a save is done, and asks when there are changes left.
	const canClose = isClosing && !! postId && ! hasEdits && ! isSaving;
	const close = useEvent( () => onOpenPost() );
	useEffect( () => {
		if ( canClose ) {
			close();
		}
	}, [ canClose, close ] );

	const onFormSave = useEvent( ( isFirstSave: boolean ) => {
		if ( isFirstSave && screen && ! isClosing ) {
			onOpenPost( String( screen.postId ), { replace: true } );
		}
		onSave();
	} );

	return (
		<Drawer.Root
			open={ !! postId }
			swipeDirection="right"
			onOpenChange={ ( isOpen ) => setIsClosing( ! isOpen ) }
			onOpenChangeComplete={ ( isOpen ) => {
				if ( ! isOpen ) {
					show();
					setIsClosing( false );
				}
			} }
		>
			<Drawer.Popup
				size="large"
				portal={
					// Outside of the layer for overlays, which would cover the
					// media library and the dialogs that open from the form.
					<Drawer.Portal
						container={ document.body }
						className={ styles.drawer }
					/>
				}
			>
				{ screen ? (
					<EditedPost
						key={ screen.postId }
						screen={ screen }
						onSave={ onFormSave }
					/>
				) : (
					<>
						<Drawer.Header>
							<Drawer.Title>
								{ postId === 'new'
									? labels?.add_new_item
									: labels?.edit_item }
							</Drawer.Title>
							<Drawer.CloseIconButton />
						</Drawer.Header>
						<Drawer.Content className={ styles.loading }>
							<Spinner />
						</Drawer.Content>
					</>
				) }
				<SnackbarNotices className={ styles.snackbars } />
				<ConfirmDialog
					isOpen={ isClosing && hasEdits && ! isSaving }
					confirmButtonText={ __( 'Discard changes' ) }
					cancelButtonText={ __( 'Keep editing' ) }
					onCancel={ () => setIsClosing( false ) }
					onConfirm={ () =>
						screen &&
						clearEntityRecordEdits(
							'postType',
							postType,
							screen.postId
						)
					}
				>
					{ __( 'This post has changes that are not saved.' ) }
				</ConfirmDialog>
			</Drawer.Popup>
		</Drawer.Root>
	);
}
