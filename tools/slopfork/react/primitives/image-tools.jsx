/** What the image block of WordPress has to change an image: handles for its size, and the media editor. */

import { use, useEffect, useLayoutEffect, useState } from 'react';
import { InspectorControls, privateApis, store as blockEditorStore, useBlockEditContext, useBlockEditingMode, useSettings } from '@wordpress/block-editor';
import { ResizableBox, ToolbarButton, __experimentalToolsPanelItem as ToolsPanelItem, __experimentalUnitControl as UnitControl } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useRegistry, useSelect } from '@wordpress/data';
import { __, isRTL, sprintf } from '@wordpress/i18n';
import { crop } from '@wordpress/icons';
import { __dangerousOptInToUnstableAPIsOnlyForCoreModules as optIn } from '@wordpress/private-apis';
import { Block } from './block';
import { ItemControls } from './item';

const { unlock } = optIn( 'I acknowledge private features are not for use in themes or plugins and doing so will break in the next version of WordPress.', '@wordpress/block-primitives' );
const { openMediaEditorModalKey } = unlock( privateApis );

/** Opens the media editor, to crop, rotate and flip. It saves a new image. */
export function EditImage( { label, media, onUpdate, onUndo } ) {
	const { resolveSelect } = useRegistry();
	const { [ openMediaEditorModalKey ]: open, imageEditing, mediaUpload } = useSelect( ( select ) => select( blockEditorStore ).getSettings(), [] );
	const isEditable = useBlockEditingMode() === 'default';
	// Without `mediaUpload`, people are not allowed to add files.
	if ( ! open || ! imageEditing || ! mediaUpload || ! isEditable || ! media?.id ) {
		return null;
	}
	const handleClick = () =>
		open( {
			id: media.id,
			async onUpdate( { id } ) {
				const file = id !== media.id && ( await resolveSelect( coreStore ).getEntityRecord( 'postType', 'attachment', id ) );
				if ( file ) {
					onUpdate( { ...file, url: file.source_url, alt: media.alt } );
				}
			},
			onUndo: () => onUndo( media ),
		} );
	return (
		<ItemControls group="block">
			<ToolbarButton icon={ crop } label={ label ? sprintf( /* translators: %s: Name of the image, such as "Before". */ __( 'Edit image: %s' ), label ) : __( 'Edit image' ) } aria-haspopup="dialog" onClick={ handleClick } />
		</ItemControls>
	);
}

const withWidth = ( style, width ) => ( { ...style, dimensions: { ...style?.dimensions, width } } );

/** The same field that the block gets from its support, for themes that turn it off. Without it, people would need a mouse. */
export function WidthField() {
	const { attributes, setAttributes } = use( Block );
	const { clientId } = useBlockEditContext();
	const [ hasField ] = useSettings( 'dimensions.width' );
	const width = attributes.style?.dimensions?.width;
	const change = ( next ) => setAttributes( { style: withWidth( attributes.style, next || undefined ) } );
	return (
		! hasField && (
			<InspectorControls group="dimensions">
				<ToolsPanelItem label={ __( 'Width' ) } hasValue={ () => !! width } onDeselect={ () => change() } resetAllFilter={ ( { style } ) => ( { style: withWidth( style ) } ) } isShownByDefault panelId={ clientId }>
					<UnitControl label={ __( 'Width' ) } value={ width ?? '' } placeholder={ __( 'Auto' ) } min={ 0 } onChange={ change } />
				</ToolsPanelItem>
			</InspectorControls>
		)
	);
}

/** Below this, the handles would be on top of each other. */
const MIN_WIDTH = 20;

const KEYS = [ 'offsetLeft', 'offsetTop', 'offsetWidth', 'offsetHeight' ];

/**
 * Handles on an image, to change its width.
 *
 * The width is the one of the block, like in `WidthField`. `onResize` gets it while people drag.
 */
export function ResizeHandles( { image, onResize } ) {
	const { root, isSelected, attributes, setAttributes } = use( Block );
	const { align, style } = attributes;
	const { toggleSelection } = useDispatch( blockEditorStore );
	const isEditable = useBlockEditingMode() === 'default' && align !== 'wide' && align !== 'full';
	const [ box, setBox ] = useState();
	const [ limits, setLimits ] = useState( {} );
	const measure = () => setBox( ( current ) => ( KEYS.every( ( key ) => current?.[ key ] === image?.[ key ] ) ? current : image && Object.fromEntries( KEYS.map( ( key ) => [ key, image[ key ] ] ) ) ) );
	// The image can also move when something else in the block changes.
	useLayoutEffect( measure );
	useEffect( () => {
		if ( image ) {
			const observer = new image.ownerDocument.defaultView.ResizeObserver( measure );
			observer.observe( image );
			return () => observer.disconnect();
		}
	}, [ image ] );
	if ( ! box?.offsetHeight || ! isSelected || ! isEditable ) {
		return null;
	}
	const getWidthWith = ( width ) => {
		const { width: previous } = image.style;
		image.style.width = width;
		const { offsetWidth } = image;
		image.style.width = previous;
		return offsetWidth;
	};
	const isCenter = align === 'center';
	const isLeft = align === 'right' || ( isRTL() && align !== 'left' );
	return (
		<ResizableBox
			style={ { position: 'absolute', left: box.offsetLeft, top: box.offsetTop } }
			size={ { width: box.offsetWidth, height: box.offsetHeight } }
			minWidth={ MIN_WIDTH }
			maxWidth={ limits.max }
			lockAspectRatio
			resizeRatio={ isCenter ? 2 : 1 }
			enable={ { right: isCenter || ! isLeft, bottom: true, left: isCenter || isLeft } }
			onResizeStart={ () => {
				toggleSelection( false );
				setLimits( { full: getWidthWith( '' ), max: Math.min( getWidthWith( '99999px' ), root.current.parentElement.clientWidth ) } );
			} }
			onResize={ ( event, direction, { offsetWidth } ) => onResize( offsetWidth ) }
			onResizeStop={ ( event, direction, { offsetWidth } ) => {
				toggleSelection( true );
				onResize( undefined );
				// Close to the size that it has without a width, it does not need one.
				const width = Math.abs( offsetWidth - limits.full ) < 10 ? undefined : `${ offsetWidth }px`;
				setAttributes( { style: withWidth( style, width ) } );
			} }
		/>
	);
}
