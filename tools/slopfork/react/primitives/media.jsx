/** `Image`, `Video` and `Audio` in the editor. They have the controls of the blocks of WordPress for these. */

import { use, useLayoutEffect, useRef, useState } from 'react';
import { isBlobURL } from '@wordpress/blob';
import { BlockControls, BlockIcon, InspectorControls, MediaPlaceholder, MediaReplaceFlow, useBlockEditingMode } from '@wordpress/block-editor';
import { TextareaControl, __experimentalToolsPanel as ToolsPanel, __experimentalToolsPanelItem as ToolsPanelItem } from '@wordpress/components';
import { useDispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { audio, image, video } from '@wordpress/icons';
import { store as noticesStore } from '@wordpress/notices';
import { prependHTTPS } from '@wordpress/url';
import { Block, updateFile, useValue } from './block';

/** Returns what the block saves. Uploads and the media library describe the sizes of an image differently. */
function toValue( type, size, { id, url, alt, width, height, sizes, media_details: details } ) {
	if ( type !== 'image' ) {
		return { id, url };
	}
	const file = sizes?.[ size ] ?? details?.sizes?.[ size ] ?? { url, width: width ?? details?.width, height: height ?? details?.height };
	return { id, url: file.url ?? file.source_url, alt, width: file.width, height: file.height };
}

function AlternativeText( { label, value, onChange } ) {
	const clear = () => onChange( '' );
	return (
		<InspectorControls group="content">
			<ToolsPanel label={ label ?? __( 'Media' ) } resetAll={ clear }>
				<ToolsPanelItem label={ __( 'Alternative text' ) } isShownByDefault hasValue={ () => !! value } onDeselect={ clear }>
					<TextareaControl label={ __( 'Alternative text' ) } value={ value ?? '' } onChange={ onChange } help={ `${ __( 'Describe the purpose of the image.' ) } ${ __( 'Leave empty if decorative.' ) }` } />
				</ToolsPanelItem>
			</ToolsPanel>
		</InspectorControls>
	);
}

/** Shows the file, or a placeholder to choose one. */
function Media( { type, icon, title, addLabel, attribute, value, onChange, label, size = 'large', render, ...props } ) {
	const [ media, setMedia ] = useValue( { attribute, value, onChange } );
	const [ upload, setUpload ] = useState();
	// An upload ends later than the render that started it.
	const latest = useRef( media );
	useLayoutEffect( () => {
		latest.current = media;
	}, [ media ] );
	const { createErrorNotice } = useDispatch( noticesStore );
	const isContentOnly = useBlockEditingMode() === 'contentOnly';
	const url = upload ?? media?.url;
	const select = {
		allowedTypes: [ type ],
		onSelect( file ) {
			// While a file uploads, this is its preview. After an error, there is no file.
			const isPreview = isBlobURL( file?.url );
			setUpload( isPreview ? file.url : undefined );
			if ( file?.url && ! isPreview ) {
				setMedia( updateFile( latest.current, toValue( type, size, file ) ) );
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
			<BlockControls group={ isContentOnly ? 'inline' : 'other' }>
				<MediaReplaceFlow { ...select } mediaId={ media?.id } mediaURL={ media?.url } name={ label ?? ( media?.url ? __( 'Replace' ) : addLabel ) } onReset={ () => setMedia( undefined ) } />
			</BlockControls>
			{ url ? (
				render( { ...props, src: url, 'aria-busy': upload ? true : undefined, style: upload ? { ...props.style, opacity: 0.3 } : props.style }, media, setMedia )
			) : (
				<MediaPlaceholder { ...select } className={ props.className } icon={ <BlockIcon icon={ icon } /> } labels={ { title: label ?? title } } />
			) }
		</>
	);
}

export const Image = ( { alt, ...props } ) => (
	<Media
		{ ...props }
		type="image"
		icon={ image }
		title={ __( 'Image' ) }
		addLabel={ __( 'Add image' ) }
		render={ ( element, media, setMedia ) => (
			<>
				<img width={ media?.width } height={ media?.height } { ...element } alt={ alt ?? media?.alt ?? '' } />
				{ alt === undefined && media && <AlternativeText label={ props.label } value={ media.alt } onChange={ ( next ) => setMedia( { ...media, alt: next } ) } /> }
			</>
		) }
	/>
);

/** Clicks select the block first, as in the blocks of WordPress. */
function Player( { tagName: Tag, ...props } ) {
	return <Tag { ...props } inert={ ! use( Block ).isSelected } />;
}

export const Video = ( props ) => <Media { ...props } type="video" icon={ video } title={ __( 'Video' ) } addLabel={ __( 'Add video' ) } render={ ( element ) => <Player { ...element } tagName="video" /> } />;

export const Audio = ( props ) => <Media { ...props } type="audio" icon={ audio } title={ __( 'Audio' ) } addLabel={ __( 'Add audio' ) } render={ ( element ) => <Player { ...element } tagName="audio" /> } />;
