import { Breadcrumbs, Page } from '@wordpress/admin-ui';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import type { Action } from '@wordpress/dataviews';
import { privateApis as editorPrivateApis } from '@wordpress/editor';
import { useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { Media } from '@wordpress/media-editor';
import { privateApis as routePrivateApis, useNavigate } from '@wordpress/route';
import { unlock } from '@wordpress/routes-lock-unlock';
import type { KeyboardEvent, ReactNode } from 'react';
import { AdminNotices, getPanels } from '../admin-screen/header';
import { PanelModal, type Panel } from '../admin-screen/panel-modal';
import type { AdminScreen } from '../admin-screen/types';
import { ClassicFormProvider, getClassicForm } from './classic-fields';
import { getTitle, useAttachment } from './use-attachment';

const { MediaEditor, usePostActions } = unlock( editorPrivateApis );
const { useCanGoBack } = unlock( routePrivateApis );

const LIBRARY = '/upload.php';

// The first copies the attachment without its file, and the second one also saves the
// other changes.
const EXCLUDED_ACTIONS = [ 'duplicate-post', 'rename-post' ];

interface FrameProps {
	children: ReactNode;
	mediaType: string | null;
	layout: 'wide' | 'narrow';
	onKeyDown: ( event: KeyboardEvent< HTMLElement > ) => void;
}

/**
 * The screen of one file: the editor for images or a preview, and the details. What only
 * the classic form has, such as the meta boxes of plugins, is in a panel of its own.
 *
 * @param props
 * @param props.id     The ID of the attachment.
 * @param props.screen The screen.
 */
export function EditMedia( {
	id,
	screen,
}: {
	id: number;
	screen: AdminScreen;
} ) {
	const { media, fields, form } = useAttachment( id );
	const navigate = useNavigate();
	const canGoBack = useCanGoBack();
	const [ openPanel, setOpenPanel ] = useState< Panel >();
	const classicForm = useMemo(
		() => getClassicForm( screen, id ),
		[ screen, id ]
	);

	const permissions = useSelect(
		( select ) =>
			unlock( select( coreStore ) ).getEntityRecordPermissions(
				'postType',
				'attachment',
				id
			),
		[ id ]
	);
	const actionItem = useMemo(
		() => ( media ? { ...media, permissions } : undefined ),
		[ media, permissions ]
	);
	const postActions: Action< Media >[] = usePostActions( {
		postType: 'attachment',
		onActionPerformed: ( actionId: string ) => {
			if (
				[ 'move-to-trash', 'permanently-delete' ].includes( actionId )
			) {
				void navigate( { to: LIBRARY, replace: true } );
			}
		},
	} );
	const actions = useMemo(
		(): Action< Media >[] => [
			...postActions.filter(
				( action ) => ! EXCLUDED_ACTIONS.includes( action.id )
			),
			...getPanels().map( ( panel ) => ( {
				id: panel.id,
				label: panel.label,
				callback: () => setOpenPanel( panel ),
			} ) ),
			{
				id: 'classic-screen',
				label: __( 'Switch to the classic screen' ),
				callback: () =>
					window.location.assign( screen.data.classicUrl ),
			},
		],
		[ postActions, screen ]
	);
	const open = ( newId: number ) =>
		navigate( {
			to: '/post.php',
			search: {
				post: newId,
				action: 'edit',
				post_type: 'attachment',
			} as any,
			replace: true,
		} );

	const title =
		( media
			? getTitle( media )
			: // The classic form has it before the record of the file loads.
				screen.content.querySelector< HTMLInputElement >( '#title' )
					?.value ) || __( '(no title)' );

	return (
		<ClassicFormProvider value={ classicForm }>
			<MediaEditor
				id={ id }
				fields={ fields }
				form={ form }
				onClose={ () => {
					if ( canGoBack ) {
						window.history.back();
					} else {
						void navigate( { to: LIBRARY } );
					}
				} }
				onSaved={ ( { id: savedId }: { id: number } ) => {
					// A changed image is a new file.
					if ( savedId !== id ) {
						void open( savedId );
					}
				} }
				onEditOriginal={ open }
				renderFrame={ ( {
					children,
					mediaType,
					layout,
					onKeyDown,
				}: FrameProps ) => (
					// The buttons for undo and redo are in the header, and their shortcuts
					// need to work there too.
					// eslint-disable-next-line jsx-a11y/no-static-element-interactions
					<div
						className="media-editor-route__shortcut-scope"
						onKeyDown={ onKeyDown }
					>
						<Page
							className="media-editor-route"
							ariaLabel={ title }
							breadcrumbs={
								<Breadcrumbs
									items={ [
										{
											label: __( 'Media Library' ),
											to: LIBRARY,
										},
										{ label: title },
									] }
								/>
							}
							actions={
								<>
									{ layout === 'wide' && (
										<MediaEditor.HistoryActions />
									) }
									<MediaEditor.PanelToggle />
									<MediaEditor.SaveActions size="compact" />
									<MediaEditor.MoreMenu
										actions={ actions }
										item={ actionItem }
									/>
								</>
							}
						>
							<AdminNotices notices={ screen.notices } />
							<div className="media-editor-route__content">
								{ children }
							</div>
							{ layout === 'narrow' && mediaType === 'image' && (
								<div className="media-editor-route__toolbar">
									<MediaEditor.HistoryActions />
								</div>
							) }
						</Page>
					</div>
				) }
			/>
			{ openPanel && (
				<PanelModal
					panel={ openPanel }
					onClose={ () => setOpenPanel( undefined ) }
				/>
			) }
		</ClassicFormProvider>
	);
}
