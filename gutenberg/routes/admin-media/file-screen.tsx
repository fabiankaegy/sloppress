'use client';

import { Button as WCButton } from '@wordpress/components';
import {
	RecordForm,
	useRecordForm,
	type Field,
	type Form,
} from '@wordpress/dataviews';
import {
	lazy,
	Suspense,
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { drawerRight, pencil } from '@wordpress/icons';
import {
	AdminPanel,
	AdminScreen,
	replaceAddress,
	useAdminScreen,
	type HeaderAction,
} from '@wordpress/routes-admin-app';
import { ServerHtml } from '../admin-screen/server-html';
import type { Screen } from '../admin-screen/types';
import { useForms } from '../admin-screen/use-forms';
import { changeImage } from './change-image';
import { ConfirmDialog } from './confirm-dialog';
import { FileLinks } from './details-panel';
import { Facts } from './facts';
import { FileUrl } from './file-url';
import { getDeleteText } from './media-actions';
import { Preview } from './preview';
import type { FileForm, FormField } from './types';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../admin-screen/content.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

const ImageEditor = lazy( () => import( './image-editor' ) );

type Values = Record< string, string >;

function getField( { id, label, type, elements }: FormField ): Field< Values > {
	const base = { id, label };
	if ( type === 'checkbox' ) {
		return {
			...base,
			type: 'boolean',
			Edit: 'toggle',
			getValue: ( { item } ) => item[ id ] !== '',
			setValue: ( { value } ) => ( { [ id ]: value ? 'open' : '' } ),
		};
	}
	return {
		...base,
		type: 'text',
		elements,
		Edit:
			type === 'textarea' ? { control: 'textarea', rows: 3 } : undefined,
		description:
			id === '_wp_attachment_image_alt'
				? __(
						'Describe the purpose of the image. Leave empty if the image is purely decorative.'
					)
				: undefined,
	};
}

/**
 * The screen of one file. The controls are ours, and the classic form sends their values,
 * together with the fields and the meta boxes of plugins.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.media  The file and its form.
 */
export function FileScreen( {
	screen,
	media,
}: {
	screen: Screen;
	media: FileForm;
} ) {
	const { file, delete: remove, imageEditor } = media;
	const [ isEditing, setIsEditing ] = useState( false );
	const [ hasDetails, setHasDetails ] = useState( false );
	const admin = useAdminScreen(
		useMemo(
			() => ( {
				...screen,
				title: isEditing
					? __( 'Edit image' )
					: file.title || __( '(no title)' ),
				// The menu has the link to the screen for uploads.
				links: [],
			} ),
			[ screen, file, isEditing ]
		)
	);
	const { submit, showMessage } = admin;
	// The classic form. It is not around ours, because `useForms()` resets it.
	const ref = useRef< HTMLDivElement >( null );

	const [ edits, setEdits ] = useState< Values >( {} );
	const data = useMemo(
		(): Values => ( {
			...Object.fromEntries(
				media.fields.map( ( { id, value } ) => [ id, value ] )
			),
			...edits,
		} ),
		[ media, edits ]
	);
	const fields = useMemo( () => media.fields.map( getField ), [ media ] );
	const form = useMemo(
		(): Form => ( {
			layout: { type: 'regular', labelPosition: 'top' },
			fields: fields.map( ( { id } ) => id ),
		} ),
		[ fields ]
	);
	const { formProps } = useRecordForm( {
		data,
		fields,
		form,
		onChange: ( changes: Partial< Values > ) =>
			setEdits( ( old ) => ( { ...old, ...changes } ) as Values ),
	} );

	// Before `useForms()` removes the mark. After any other request, such as a changed image,
	// the edits are not saved yet.
	const isChangedRef = useRef( false );
	const [ isChanged, setIsChanged ] = useState( false );
	useLayoutEffect( () => {
		if ( ref.current?.dataset.isSent ) {
			isChangedRef.current = false;
			setIsChanged( false );
			setEdits( {} );
			// The message is next to the file.
			setHasDetails( false );
		}
	}, [ screen ] );
	useForms( ref, screen, admin );
	useEffect( () => {
		const container = ref.current!;
		const onChange = ( { target }: Event ) => {
			if ( ( target as HTMLInputElement ).form ) {
				isChangedRef.current = true;
				setIsChanged( true );
			}
		};
		container.addEventListener( 'input', onChange );
		container.addEventListener( 'change', onChange );
		if ( isChangedRef.current ) {
			// So that `useForms()` knows that this version of the screen has changes too.
			container
				.querySelector( '[data-admin-app-field]' )
				?.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
		return () => {
			container.removeEventListener( 'input', onChange );
			container.removeEventListener( 'change', onChange );
		};
	}, [ screen ] );

	// The hidden fields of the classic form have the values.
	useEffect( () => {
		for ( const [ id, value ] of Object.entries( data ) ) {
			const input = ref.current?.querySelector< HTMLInputElement >(
				`[data-admin-app-field="${ CSS.escape( id ) }"]`
			);
			if ( input && input.value !== value ) {
				input.value = value;
				// A checkbox that is off sends nothing.
				input.disabled =
					! value &&
					media.fields.some(
						( field ) =>
							field.id === id && field.type === 'checkbox'
					);
				input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		}
	}, [ data, media, screen ] );
	const save = () =>
		ref.current
			?.querySelector< HTMLFormElement >( 'form#post' )
			?.requestSubmit();

	const [ dialog, setDialog ] = useState< 'delete' | 'restore' >();
	// The editor needs the browser.
	useEffect( () => {
		setIsEditing( 'image-editor' in screen.args );
	}, [ screen.args ] );
	const removeEditorFromUrl = () => {
		const url = new URL( window.location.href );
		url.searchParams.delete( 'image-editor' );
		replaceAddress( url.href );
	};
	/**
	 * Shows the image that the server has changed.
	 *
	 * @param message What it did.
	 */
	const showImage = async ( message: string ) => {
		removeEditorFromUrl();
		await submit( async ( send ) => {
			await send( window.location.href );
			showMessage( message );
		} );
		setIsEditing( false );
	};

	const actions: HeaderAction[] = [
		{
			id: 'details',
			label: __( 'Details' ),
			icon: drawerRight,
			opensPanel: true,
			onClick: () => setHasDetails( true ),
		},
	];
	if ( imageEditor && ! isEditing ) {
		if ( imageEditor.canRestore ) {
			actions.push( {
				id: 'restore',
				label: __( 'Restore original' ),
				onClick: () => setDialog( 'restore' ),
			} );
		}
		actions.push( {
			id: 'edit-image',
			label: __( 'Edit image' ),
			icon: pencil,
			isPrimary: true,
			onClick: () => setIsEditing( true ),
		} );
	}
	const runDelete = () =>
		void submit( ( send ) =>
			send( new URL( remove!.url, window.location.href ).href )
		);

	return (
		<AdminScreen
			admin={ admin }
			actions={ actions }
			count={ [ file.format.toUpperCase(), file.dimensions ]
				.filter( Boolean )
				.join( ' · ' ) }
			panels={
				<AdminPanel
					title={ __( 'Details' ) }
					width="details"
					isOpen={ hasDetails }
					onClose={ () => setHasDetails( false ) }
					actions={
						<WCButton
							variant="tertiary"
							size="compact"
							href="upload.php"
						>
							{ __( 'Go to the library' ) }
						</WCButton>
					}
					footer={
						<>
							{ remove && (
								<WCButton
									variant="tertiary"
									size="compact"
									isDestructive
									onClick={ () =>
										remove.url.includes( 'action=delete' )
											? setDialog( 'delete' )
											: runDelete()
									}
								>
									{ remove.label }
								</WCButton>
							) }
							<WCButton
								variant="primary"
								size="compact"
								// Scripts of plugins can change their fields without an event.
								disabled={ ! isChanged && ! media.hasMore }
								accessibleWhenDisabled
								onClick={ save }
							>
								{ __( 'Update' ) }
							</WCButton>
						</>
					}
				>
					<div className="admin-app__details">
						<FileUrl url={ file.url } />
						<FileLinks file={ file } />
						<RecordForm
							{ ...formProps }
							label={ __( 'Details' ) }
							onSubmit={ save }
						/>
						<div
							ref={ ref }
							className="admin-app__file-more"
							hidden={ ! media.hasMore }
						>
							<ServerHtml html={ screen.html } />
						</div>
						<Facts facts={ media.facts } />
					</div>
				</AdminPanel>
			}
		>
			{ isEditing && imageEditor ? (
				<Suspense fallback={ <div className="admin-app__stage" /> }>
					<ImageEditor
						file={ media }
						onCancel={ () => {
							removeEditorFromUrl();
							setIsEditing( false );
						} }
						onSave={ showImage }
					/>
				</Suspense>
			) : (
				<div className="admin-app__stage">
					<Preview file={ file } />
				</div>
			) }
			{ dialog === 'delete' && remove && (
				<ConfirmDialog
					title={ remove.label }
					text={ getDeleteText( 1 ) }
					onClose={ () => setDialog( undefined ) }
					onConfirm={ runDelete }
				/>
			) }
			{ dialog === 'restore' && imageEditor && (
				<ConfirmDialog
					title={ __( 'Restore original' ) }
					text={ __(
						'The image goes back to how it was uploaded. Your changes to it are lost.'
					) }
					onClose={ () => setDialog( undefined ) }
					onConfirm={ () => {
						changeImage( file.id, imageEditor, { do: 'restore' } )
							.then( () =>
								showImage( __( 'Original image restored.' ) )
							)
							.catch( ( { message } ) => showMessage( message ) );
					} }
				/>
			) }
		</AdminScreen>
	);
}
