import { Button as WCButton, Modal } from '@wordpress/components';
import {
	DataForm,
	type Action,
	type Field,
	type Form,
} from '@wordpress/dataviews';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	chevronLeft,
	closeSmall,
	download,
	external,
	pencil,
} from '@wordpress/icons';
import { Text } from '@wordpress/ui';
import type { Row } from '../admin-screen/types';
import { Facts } from './facts';
import { FileUrl } from './file-url';
import { Panel } from './panel';
import { PluginFields } from './plugin-fields';
import { Preview } from './preview';
import type { FileData, FileValues } from './types';
import type { SaveStatus } from './use-file-changes';

const FORM: Form = { layout: { type: 'regular', labelPosition: 'top' } };

function getFields( { type, nonce }: FileData ): Field< FileData >[] {
	const textarea = { control: 'textarea' as const, rows: 2 };
	const fields: Field< FileData >[] = [
		{ id: 'title', label: __( 'Title' ), type: 'text' },
		{
			id: 'alt',
			label: __( 'Alternative text' ),
			type: 'text',
			description: __(
				'Describe the purpose of the image. Leave empty if the image is purely decorative.'
			),
			Edit: textarea,
		},
		{
			id: 'caption',
			label: __( 'Caption' ),
			type: 'text',
			Edit: textarea,
		},
		{
			id: 'description',
			label: __( 'Description' ),
			type: 'text',
			Edit: textarea,
		},
	];
	return fields
		.filter( ( { id } ) => id !== 'alt' || type === 'image' )
		.map( ( field ) => ( { ...field, readOnly: ! nonce } ) );
}

/**
 * The links of a file.
 *
 * @param props
 * @param props.file       The file.
 * @param props.isEditable Whether to link to its own screen.
 */
export function FileLinks( {
	file: { type, url, link, editUrl },
	isEditable,
}: {
	file: FileData;
	isEditable?: boolean;
} ) {
	const isImage = type === 'image';
	return (
		<div className="admin-app__file-links">
			<WCButton
				variant="secondary"
				size="compact"
				icon={ download }
				href={ url }
				download
			>
				{ __( 'Download' ) }
			</WCButton>
			{ isEditable && editUrl && (
				<WCButton
					variant="secondary"
					size="compact"
					icon={ pencil }
					href={ isImage ? `${ editUrl }&image-editor` : editUrl }
				>
					{ isImage ? __( 'Edit image' ) : __( 'Edit' ) }
				</WCButton>
			) }
			<WCButton
				variant="tertiary"
				size="compact"
				icon={ external }
				href={ link }
				target="_blank"
			>
				{ __( 'View' ) }
			</WCButton>
		</div>
	);
}

/**
 * The button that deletes a file, or moves it to the trash.
 *
 * @param props
 * @param props.item   The file in the list.
 * @param props.action The action of the list.
 */
function RemoveButton( {
	item,
	action,
}: {
	item: Row;
	action: Action< Row >;
} ) {
	const [ isAsking, setIsAsking ] = useState( false );
	const label = action.label as string;
	return (
		<>
			<WCButton
				variant="tertiary"
				size="compact"
				isDestructive
				onClick={ () => {
					if ( 'callback' in action ) {
						action.callback( [ item ], {
							registry: undefined,
							onActionPerformed: undefined,
						} );
					} else {
						setIsAsking( true );
					}
				} }
			>
				{ label }
			</WCButton>
			{ isAsking && 'RenderModal' in action && (
				<Modal
					title={ label }
					size="small"
					onRequestClose={ () => setIsAsking( false ) }
				>
					<action.RenderModal
						items={ [ item ] }
						closeModal={ () => setIsAsking( false ) }
					/>
				</Modal>
			) }
		</>
	);
}

/**
 * The details of a file, next to the library. Changes save by themselves.
 *
 * @param props
 * @param props.file      The file, if one is open.
 * @param props.item      The same file in the list, unless it is on another page.
 * @param props.actions   The actions of the list.
 * @param props.status    Whether the changes are saved.
 * @param props.hasFields Whether plugins can have fields for it.
 * @param props.isOpen    Whether the panel shows.
 * @param props.onChange  Gets the changes.
 * @param props.onMessage Shows a message.
 * @param props.onBack    Closes the file.
 * @param props.onClose   Closes the panel.
 */
export function DetailsPanel( {
	file,
	item,
	actions,
	status,
	hasFields,
	isOpen,
	onChange,
	onMessage,
	onBack,
	onClose,
}: {
	file: FileData | null;
	item?: Row;
	actions: Action< Row >[];
	status: SaveStatus;
	hasFields: boolean;
	isOpen: boolean;
	onChange: ( values: Partial< FileValues > ) => void;
	onMessage: ( text: string ) => void;
	onBack: () => void;
	onClose: () => void;
} ) {
	const id = file?.id;
	const ref = useRef< HTMLElement >( null );
	const fields = useMemo(
		() => ( file ? getFields( file ) : [] ),
		// eslint-disable-next-line react-hooks/exhaustive-deps -- They are the same for all values.
		[ file?.type, file?.nonce ]
	);
	const form = useMemo(
		() => ( { ...FORM, fields: fields.map( ( field ) => field.id ) } ),
		[ fields ]
	);

	// It only moves when the user opens it.
	const [ isReady, setIsReady ] = useState( false );
	useEffect( () => {
		const frame = window.requestAnimationFrame( () => setIsReady( true ) );
		return () => window.cancelAnimationFrame( frame );
	}, [] );

	// The keyboard goes on in the panel, and back to where it was.
	const openerRef = useRef< Element | null >( null );
	useEffect( () => {
		const panel = ref.current!;
		const { activeElement, body } = panel.ownerDocument;
		if ( id && isOpen ) {
			// Not when the page opens with a file.
			if ( activeElement && activeElement !== body ) {
				openerRef.current = activeElement;
				panel.focus( { preventScroll: true } );
			}
			return;
		}
		const opener = openerRef.current;
		openerRef.current = null;
		if (
			opener instanceof HTMLElement &&
			opener.isConnected &&
			( activeElement === body || panel.contains( activeElement ) )
		) {
			opener.focus();
		}
	}, [ id, isOpen ] );

	const remove =
		item &&
		actions.find(
			( action ) =>
				[ 'trash', 'delete' ].includes( action.id ) &&
				( action.isEligible?.( item ) ?? true )
		);
	return (
		<Panel
			panelRef={ ref }
			title={ file ? file.title || file.filename : __( 'Details' ) }
			isOpen={ isOpen }
			isEmpty={ ! file }
			isReady={ isReady }
			onEscape={ onBack }
			scrollKey={ id }
			back={
				<WCButton
					className="admin-app__panel-back"
					size="compact"
					icon={ chevronLeft }
					label={ __( 'Back to the library' ) }
					onClick={ onBack }
				/>
			}
			actions={
				<WCButton
					className="admin-app__panel-close"
					size="compact"
					icon={ closeSmall }
					label={ __( 'Close details' ) }
					onClick={ onClose }
				/>
			}
			footer={
				remove && (
					<>
						<RemoveButton
							key={ id }
							item={ item }
							action={ remove }
						/>
						<Text className="admin-app__hint" aria-live="polite">
							{ status === 'saving' && __( 'Saving…' ) }
							{ status === 'saved' && __( 'Saved' ) }
						</Text>
					</>
				)
			}
		>
			{ file ? (
				<>
					<Preview file={ file } />
					<div className="admin-app__details">
						<FileUrl url={ file.url } onMessage={ onMessage } />
						<FileLinks file={ file } isEditable />
						<DataForm
							data={ file }
							fields={ fields }
							form={ form }
							onChange={ onChange }
						/>
						{ hasFields && file.nonce && (
							<PluginFields
								key={ id }
								id={ file.id }
								onError={ onMessage }
							/>
						) }
						<Facts
							facts={ [
								{
									label: __( 'File name' ),
									value: file.filename,
								},
								{ label: __( 'File size' ), value: file.size },
								{
									label: __( 'Dimensions' ),
									value: file.dimensions,
								},
								{
									label: __( 'Uploaded on' ),
									value: file.date,
								},
								{
									label: __( 'Uploaded by' ),
									value: file.author,
								},
							] }
						/>
					</div>
				</>
			) : (
				<Text
					render={ <p /> }
					className="admin-app__hint admin-app__details-empty"
				>
					{ __( 'Click a file to see and edit its details.' ) }
				</Text>
			) }
		</Panel>
	);
}
