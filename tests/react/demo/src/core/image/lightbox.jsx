'use client';

import { useRef } from 'react';
import { __ } from '@wordpress/i18n';
import { fullscreen, Icon } from '@wordpress/icons';
import './style.css';

export function Lightbox( { src, alt, children } ) {
	const dialog = useRef( null );
	return (
		<div className="react-core-lightbox">
			{ children }
			{ src && (
				<button type="button" aria-label={ __( 'Enlarge' ) } onClick={ () => dialog.current.showModal() }>
					<Icon icon={ fullscreen } />
				</button>
			) }
			{ /* eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-noninteractive-element-interactions */ }
			<dialog ref={ dialog } aria-label={ alt || __( 'Enlarged image' ) } onClick={ () => dialog.current.close() }>
				<img src={ src } alt={ alt } loading="lazy" />
				<button type="button">{ __( 'Close' ) }</button>
			</dialog>
		</div>
	);
}
