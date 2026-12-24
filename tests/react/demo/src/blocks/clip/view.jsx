import { __ } from '@wordpress/i18n';
import { Audio, RichText, Video } from '@wordpress/block-primitives';
import './style.css';

export default function Clip( { blockProps } ) {
	return (
		<figure { ...blockProps }>
			<Video attribute="video" controls playsInline label={ __( 'Video' ) } />
			<Audio attribute="audio" controls label={ __( 'Audio version' ) } />
			<RichText attribute="caption" tagName="figcaption" placeholder={ __( 'Add caption' ) } />
		</figure>
	);
}
