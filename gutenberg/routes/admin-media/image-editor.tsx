'use client';

import {
	Button as WCButton,
	DropdownMenu,
	MenuGroup,
	MenuItemsChoice,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	aspectRatio,
	flipHorizontal,
	flipVertical,
	lineSolid,
	plus,
	rotateLeft,
	rotateRight,
} from '@wordpress/icons';
import {
	createImageEditorState,
	getImageEdit,
	getOutputSize,
	ImageEditorCanvas,
	useImageEditor,
} from '@wordpress/image-editor';
import { Notice, Text } from '@wordpress/ui';
import { changeImage } from './change-image';
import { getHistory } from './image-history';
import { ScaleControl } from './scale-control';
import type { FileForm } from './types';
/* eslint-disable-next-line @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../../packages/image-editor/build-style/style.css';

const RATIOS = [
	{ value: 'free', label: __( 'Free' ) },
	{ value: 'original', label: __( 'Original' ) },
	{ value: '1', label: __( 'Square' ) },
	{ value: String( 16 / 9 ), label: '16:9' },
	{ value: String( 4 / 3 ), label: '4:3' },
	{ value: String( 3 / 2 ), label: '3:2' },
	{ value: String( 9 / 16 ), label: '9:16' },
];

/** How much closer the image gets with each click. */
const ZOOM_FACTOR = 1.2;

/**
 * Crops, turns, flips and scales an image, in the place of its preview.
 *
 * @param props
 * @param props.file     The image and what the request needs.
 * @param props.onCancel Closes the editor.
 * @param props.onSave   Shows the changed image, with a message.
 */
export default function ImageEditor( {
	file: { file, imageEditor },
	onCancel,
	onSave,
}: {
	file: FileForm;
	onCancel: () => void;
	onSave: ( message: string ) => Promise< void >;
} ) {
	const [ state, setState ] = useState( () => createImageEditorState() );
	const editor = useImageEditor( { state, onChange: setState } );
	const [ ratio, setRatio ] = useState( 'free' );
	const [ isBusy, setIsBusy ] = useState( false );
	const [ problem, setProblem ] = useState( '' );
	const { image } = state;
	const output = getOutputSize( state );

	const send = async ( data: Record< string, string >, message: string ) => {
		setIsBusy( true );
		setProblem( '' );
		try {
			await changeImage( file.id, imageEditor!, data );
			await onSave( message );
		} catch ( error ) {
			setProblem( ( error as Error ).message );
			setIsBusy( false );
		}
	};
	const save = () => {
		const edit = getImageEdit( state );
		if ( edit && image ) {
			void send(
				{
					do: 'save',
					history: JSON.stringify(
						getHistory( edit, {
							width: image.naturalWidth,
							height: image.naturalHeight,
						} )
					),
				},
				__( 'Image saved.' )
			);
		}
	};
	const chooseRatio = ( value: string ) => {
		setRatio( value );
		editor.setAspectRatio(
			value === 'original'
				? image!.naturalWidth / image!.naturalHeight
				: Number( value ) || undefined
		);
	};

	const { flip, zoom } = state;
	const zoomBy = ( factor: number ) =>
		editor.setZoom(
			Math.min(
				editor.maxZoom,
				Math.max( editor.minZoom, zoom * factor )
			)
		);
	const isDisabled = ! image || isBusy;
	const renderTool = (
		icon: typeof plus,
		label: string,
		onClick: () => void,
		props: { isPressed?: boolean; disabled?: boolean } = {}
	) => (
		<WCButton
			size="compact"
			icon={ icon }
			label={ label }
			onClick={ onClick }
			isPressed={ props.isPressed }
			disabled={ isDisabled || props.disabled }
			accessibleWhenDisabled
		/>
	);

	return (
		<div className="admin-app__stage admin-app__image-editor">
			<div className="admin-app__image-canvas">
				<ImageEditorCanvas
					src={ file.url }
					controller={ editor }
					showGrid="interactive"
					focusOnMount
					disabled={ isBusy }
					onImageError={ () =>
						setProblem( __( 'The image could not be loaded.' ) )
					}
				/>
				{ problem && (
					<Notice.Root
						intent="error"
						className="admin-app__image-problem"
					>
						<Notice.Description>{ problem }</Notice.Description>
					</Notice.Root>
				) }
			</div>
			<div className="admin-app__image-tools">
				<div>
					<WCButton
						size="compact"
						variant="tertiary"
						disabled={ isBusy }
						accessibleWhenDisabled
						onClick={ onCancel }
					>
						{ __( 'Cancel' ) }
					</WCButton>
					<WCButton
						size="compact"
						variant="tertiary"
						disabled={ isBusy || ! editor.isDirty }
						accessibleWhenDisabled
						onClick={ () => {
							editor.reset();
							setRatio( 'free' );
						} }
					>
						{ __( 'Reset' ) }
					</WCButton>
				</div>
				<div role="group" aria-label={ __( 'Tools' ) }>
					{ renderTool( rotateLeft, __( 'Rotate left' ), () =>
						editor.snapRotate90( -1 )
					) }
					{ renderTool( rotateRight, __( 'Rotate right' ), () =>
						editor.snapRotate90( 1 )
					) }
					{ renderTool(
						flipHorizontal,
						__( 'Flip horizontal' ),
						() => editor.toggleFlip( 'horizontal' ),
						{ isPressed: flip.horizontal }
					) }
					{ renderTool(
						flipVertical,
						__( 'Flip vertical' ),
						() => editor.toggleFlip( 'vertical' ),
						{ isPressed: flip.vertical }
					) }
					<DropdownMenu
						icon={ aspectRatio }
						label={ __( 'Aspect ratio' ) }
						toggleProps={ {
							size: 'compact',
							disabled: isDisabled,
							accessibleWhenDisabled: true,
						} }
						popoverProps={ { placement: 'top' } }
					>
						{ ( { onClose } ) => (
							<MenuGroup label={ __( 'Aspect ratio' ) }>
								<MenuItemsChoice
									choices={ RATIOS }
									value={ ratio }
									onSelect={ ( value ) => {
										chooseRatio( value );
										onClose();
									} }
								/>
							</MenuGroup>
						) }
					</DropdownMenu>
					{ renderTool(
						plus,
						__( 'Zoom in' ),
						() => zoomBy( ZOOM_FACTOR ),
						{ disabled: zoom >= editor.maxZoom }
					) }
					{ renderTool(
						lineSolid,
						__( 'Zoom out' ),
						() => zoomBy( 1 / ZOOM_FACTOR ),
						{ disabled: zoom <= editor.minZoom }
					) }
					{ image && (
						<ScaleControl
							width={ image.naturalWidth }
							height={ image.naturalHeight }
							// WordPress scales the saved image.
							isDisabled={ isBusy || editor.isDirty }
							onScale={ ( { width, height } ) =>
								send(
									{
										do: 'scale',
										fwidth: String( width ),
										fheight: String( height ),
									},
									__( 'Image scaled.' )
								)
							}
						/>
					) }
				</div>
				<div>
					{ output && (
						<Text className="admin-app__hint" aria-live="polite">
							{ sprintf(
								/* translators: 1: Width in pixels, 2: Height in pixels. */
								__( '%1$d × %2$d px' ),
								Math.round( output.width ),
								Math.round( output.height )
							) }
						</Text>
					) }
					<WCButton
						size="compact"
						variant="primary"
						isBusy={ isBusy }
						disabled={ isBusy || ! editor.isDirty }
						accessibleWhenDisabled
						onClick={ save }
					>
						{ __( 'Save image' ) }
					</WCButton>
				</div>
			</div>
		</div>
	);
}
