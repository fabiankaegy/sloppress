'use client';

import { useState } from 'react';
import { __ } from '@wordpress/i18n';
import { Image, RichText } from '@wordpress/block-primitives';
import './style.css';

/** Two images have a label, so that people know which one a control is for. */
export default function Compare( { blockProps } ) {
	const [ split, setSplit ] = useState( 50 );
	return (
		<figure { ...blockProps }>
			<div className="react-demo-compare__images">
				<Image attribute="before" label={ __( 'Before' ) } />
				<Image attribute="after" label={ __( 'After' ) } style={ { clipPath: `inset(0 0 0 ${ split }%)` } } />
			</div>
			<input type="range" aria-label={ __( 'Compare' ) } value={ split } onChange={ ( event ) => setSplit( Number( event.target.value ) ) } />
			<RichText attribute="caption" tagName="figcaption" placeholder={ __( 'Add caption' ) } />
		</figure>
	);
}
