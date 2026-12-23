import { __ } from '@wordpress/i18n';
import { RichText } from '@wordpress/block-primitives';
import './style.css';

/** This component runs in PHP for the site, and in the browser for the editor. The site loads no JavaScript for it. */
export default function Card( { attributes, blockProps, children } ) {
	return (
		<div { ...blockProps }>
			{ attributes.isFeatured && <p className="react-demo-card__label">{ __( 'Featured' ) }</p> }
			<RichText attribute="title" tagName={ `h${ attributes.level }` } className="react-demo-card__title" placeholder={ __( 'Title' ) } />
			{ children }
		</div>
	);
}
