/** `Image`, `Video` and `Audio` in the editor. They have the controls of the blocks of WordPress for these. */

import { use, useLayoutEffect, useRef, useState } from 'react';
import { isBlobURL } from '@wordpress/blob';
import { BlockIcon, InspectorControls, MediaPlaceholder, MediaReplaceFlow, useBlockEditingMode } from '@wordpress/block-editor';
import { FocalPointPicker, TextareaControl, __experimentalToolsPanel as ToolsPanel, __experimentalToolsPanelItem as ToolsPanelItem } from '@wordpress/components';
import { useDispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { audio, image, video } from '@wordpress/icons';
import { store as noticesStore } from '@wordpress/notices';
import { prependHTTPS } from '@wordpress/url';
import { Block, updateFile, useValue } from './block';
import { imageStyle } from './image-style';
import { EditImage, ResizeHandles, WidthField } from './image-tools';
import { ItemControls, useItem } from './item';

/** Returns what the block saves. Uploads and the media library describe the sizes of an image differently. */
function toValue( type, size, { id, url, alt, width, height, sizes, media_details: details } ) {
	if ( type !== 'image' ) {
		return { id, url };
	}
	const file = sizes?.[ size ] ?? details?.sizes?.[ size ] ?? { url, width: width ?? details?.width, height: height ?? details?.height };
	return { id, url: file.url ?? file.source_url, alt, width: file.width, height: file.height };
}

/** The settings of an image: its alternative text, and the part of it that always has to be visible. */
function ImageSettings( { label, media, onChange, hasAlt, hasFocalPoint } ) {
	const item = useItem();
	if ( item && ! item.hasControls ) {
		return null;
	}
	const change = ( next ) => onChange( { ...media, ...next } );
	const clearAlt = () => change( { alt: '' } );
	const clearFocalPoint = () => change( { focalPoint: undefined } );
	return (
		<InspectorControls group="content">
			<ToolsPanel label={ label ?? __( 'Media' ) } resetAll={ () => change( { ...( hasAlt && { alt: '' } ), ...( hasFocalPoint && { focalPoint: undefined } ) } ) }>
				{ hasFocalPoint && (
					<ToolsPanelItem label={ __( 'Focal point' ) } isShownByDefault hasValue={ () => !! media.focalPoint } onDeselect={ clearFocalPoint }>
						<FocalPointPicker label={ __( 'Focal point' ) } url={ media.url } value={ media.focalPoint } onChange={ ( focalPoint ) => change( { focalPoint } ) } />
					</ToolsPanelItem>
				) }
				{ hasAlt && (
					<ToolsPanelItem label={ __( 'Alternative text' ) } isShownByDefault hasValue={ () => !! media.alt } onDeselect={ clearAlt }>
						<TextareaControl label={ __( 'Alternative text' ) } value={ media.alt ?? '' } onChange={ ( alt ) => change( { alt } ) } help={ `${ __( 'Describe the purpose of the image.' ) } ${ __( 'Leave empty if decorative.' ) }` } />
					</ToolsPanelItem>
				) }
			</ToolsPanel>
		</InspectorControls>
	);
}

/** Shows the file, or a placeholder to choose one. */
function Media( { type, icon, title, addLabel, attribute, value, onChange, label, size = 'large', placeholder = true, render, ...props } ) {
	const [ media, setMedia ] = useValue( { attribute, value, onChange } );
	const [ upload, setUpload ] = useState();
	// An upload ends later than the render that started it.
	const latest = useRef( media );
	useLayoutEffect( () => {
		latest.current = media;
	}, [ media ] );
	const { createErrorNotice } = useDispatch( noticesStore );
	const isContentOnly = useBlockEditingMode() === 'contentOnly';
	const item = useItem();
	const url = upload ?? media?.url;
	// In a list, each file gets an item.
	const isMultiple = Boolean( item && attribute && ! url );
	const select = {
		allowedTypes: [ type ],
		multiple: isMultiple,
		onSelect( files ) {
			const all = [ files ].flat();
			// While a file uploads, this is its preview. After an error, there is no file.
			const preview = all.find( ( file ) => isBlobURL( file?.url ) );
			setUpload( preview?.url );
			const values = all.filter( ( file ) => file?.url && ! isBlobURL( file.url ) ).map( ( file ) => toValue( type, size, file ) );
			if ( isMultiple ) {
				item.fill( attribute, values );
			} else if ( values.length ) {
				setMedia( updateFile( latest.current, values[ 0 ] ) );
			}
		},
		onSelectURL: ( next ) => next !== media?.url && setMedia( { url: prependHTTPS( next ) } ),
		onError( message ) {
			setUpload( undefined );
			createErrorNotice( message, { type: 'snackbar' } );
		},
	};
	return (
		<>
			<ItemControls group={ isContentOnly ? 'inline' : 'other' }>
				<MediaReplaceFlow { ...select } mediaId={ media?.id } mediaURL={ media?.url } name={ label ?? ( media?.url ? __( 'Replace' ) : addLabel ) } onReset={ () => setMedia( undefined ) } />
			</ItemControls>
			{ type === 'image' && ! upload && <EditImage label={ label } media={ media } onUpdate={ ( file ) => setMedia( toValue( type, size, file ) ) } onUndo={ setMedia } /> }
			{ url && (
				render( { ...props, src: url, onClick: item?.select, 'aria-busy': upload ? true : undefined, style: upload ? { ...props.style, opacity: 0.3 } : props.style }, media, setMedia )
			) }
			{ ! url && placeholder && (
				<MediaPlaceholder { ...select } className={ props.className } icon={ <BlockIcon icon={ icon } /> } labels={ { title: label ?? title } } />
			) }
		</>
	);
}

function ImageElement( { element, media, onChange, label, alt, hasFocalPoint, isResizable } ) {
	const [ image, setImage ] = useState( null );
	const [ width, setWidth ] = useState();
	const isInItem = Boolean( useItem() );
	const style = imageStyle( media, element.style, hasFocalPoint );
	return (
		<>
			<img width={ media?.width } height={ media?.height } { ...element } ref={ setImage } style={ width ? { ...style, width } : style } alt={ alt ?? media?.alt ?? '' } />
			{ isResizable && ! isInItem && (
				<>
					<ResizeHandles image={ image } onResize={ setWidth } />
					<WidthField />
				</>
			) }
			{ media && ( alt === undefined || hasFocalPoint ) && <ImageSettings label={ label } media={ media } onChange={ onChange } hasAlt={ alt === undefined } hasFocalPoint={ hasFocalPoint } /> }
		</>
	);
}

export const Image = ( { alt, focalPoint = false, resizable = false, ...props } ) => (
	<Media
		{ ...props }
		type="image"
		icon={ image }
		title={ __( 'Image' ) }
		addLabel={ __( 'Add image' ) }
		render={ ( element, media, setMedia ) => <ImageElement element={ element } media={ media } onChange={ setMedia } label={ props.label } alt={ alt } hasFocalPoint={ focalPoint } isResizable={ resizable } /> }
	/>
);

/** Clicks select the block first, as in the blocks of WordPress. */
function Player( { tagName: Tag, ...props } ) {
	return <Tag { ...props } inert={ ! use( Block ).isSelected } />;
}

export const Video = ( props ) => <Media { ...props } type="video" icon={ video } title={ __( 'Video' ) } addLabel={ __( 'Add video' ) } render={ ( element ) => <Player { ...element } tagName="video" /> } />;

export const Audio = ( props ) => <Media { ...props } type="audio" icon={ audio } title={ __( 'Audio' ) } addLabel={ __( 'Add audio' ) } render={ ( element ) => <Player { ...element } tagName="audio" /> } />;
