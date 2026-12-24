import { getDeleteTitle, UsesOfItem } from '@wordpress/admin-ui';
import { Button as WCButton, Modal } from '@wordpress/components';
import {
	DataForm,
	type Action,
	type Field,
	type Form,
} from '@wordpress/dataviews';
import {
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { closeSmall, external } from '@wordpress/icons';
import { AdminPanel, type AdminScreenState } from '@wordpress/routes-admin-app';
import { Text } from '@wordpress/ui';
import type { Row } from '../admin-screen/types';
import { Facts } from './facts';
import { FileUrl } from './file-url';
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
 * @param props.file        The file.
 * @param props.isEditable  Whether to link to its own screen.
 * @param props.onEditImage Opens the image editor.
 */
export function FileLinks( {
	file: { url, link, editUrl, imageEditor },
	isEditable,
	onEditImage,
}: {
	file: FileData;
	isEditable?: boolean;
	onEditImage?: () => void;
} ) {
	return (
		<div className="admin-app__file-links">
			<WCButton variant="secondary" size="compact" href={ url } download>
				{ __( 'Download' ) }
			</WCButton>
			{ imageEditor && onEditImage && (
				<WCButton
					variant="secondary"
					size="compact"
					onClick={ onEditImage }
				>
					{ __( 'Edit image' ) }
				</WCButton>
			) }
			{ isEditable && editUrl && (
				<WCButton variant="secondary" size="compact" href={ editUrl }>
					{ __( 'Edit' ) }
				</WCButton>
			) }
			<WCButton
				variant="tertiary"
				size="compact"
				icon={ external }
				label={ __( 'View' ) }
				href={ link }
				target="_blank"
			/>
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
					title={ getDeleteTitle( [ item ] ) }
					size="medium"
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
 * @param props.file           The file, if one is open.
 * @param props.item           The same file in the list, unless it is on another page.
 * @param props.actions        The actions of the list.
 * @param props.status         Whether the changes are saved.
 * @param props.hasFields      Whether plugins can have fields for it.
 * @param props.isOpen         Whether the panel shows.
 * @param props.onEditImage    Opens the image editor.
 * @param props.onChange       Gets the changes.
 * @param props.onChangeFields Saves the fields of plugins. See `change` of `useAdminScreen()`.
 * @param props.onClose        Closes the panel.
 */
export function DetailsPanel( {
	file,
	item,
	actions,
	status,
	hasFields,
	isOpen,
	onEditImage,
	onChange,
	onChangeFields,
	onClose,
}: {
	file: FileData | null;
	item?: Row;
	actions: Action< Row >[];
	status: SaveStatus;
	hasFields: boolean;
	isOpen: boolean;
	onEditImage: () => void;
	onChange: ( values: Partial< FileValues > ) => void;
	onChangeFields: AdminScreenState[ 'change' ];
	onClose: () => void;
} ) {
	const id = file?.id;
	const ref = useRef< HTMLDivElement >( null );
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

	// Another file starts at the top.
	useLayoutEffect( () => {
		ref.current?.parentElement?.scrollTo( 0, 0 );
	}, [ id ] );

	const remove =
		item &&
		actions.find(
			( action ) =>
				[ 'trash', 'delete' ].includes( action.id ) &&
				( action.isEligible?.( item ) ?? true )
		);
	return (
		<AdminPanel
			title={ file ? file.title || file.filename : __( 'Details' ) }
			width="details"
			// Without a file, there is only a hint, for which small windows have no room.
			isOpen={ isOpen && !! file }
			canClose={ ! isOpen || !! file }
			onClose={ onClose }
			actions={
				! file && (
					<WCButton
						icon={ closeSmall }
						label={ __( 'Close' ) }
						size="compact"
						onClick={ onClose }
					/>
				)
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
			<div ref={ ref } data-details={ isReady ? 'ready' : '' }>
				{ file ? (
					<>
						<Preview file={ file } />
						<div className="admin-app__details">
							<FileUrl url={ file.url } />
							<FileLinks
								file={ file }
								isEditable
								onEditImage={ onEditImage }
							/>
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
									change={ onChangeFields }
								/>
							) }
							<Facts
								facts={ [
									{
										label: __( 'File name' ),
										value: file.filename,
									},
									{
										label: __( 'File size' ),
										value: file.size,
									},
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
							<div className="admin-app__file-uses">
								<UsesOfItem type="attachment" id={ file.id } />
							</div>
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
			</div>
		</AdminPanel>
	);
}
