import { __ } from '@wordpress/i18n';
import { Image, Link, RichText } from '@wordpress/block-primitives';
import './style.css';

/** The site loads no JavaScript for this. */
export default function Story( { attributes, blockProps, children } ) {
	return (
		<article { ...blockProps }>
			<Image attribute="photo" className="react-demo-story__photo" />
			<div>
				<RichText attribute="title" tagName={ `h${ attributes.level }` } placeholder={ __( 'Title' ) } />
				{ children }
				<Link attribute="link" className="react-demo-story__link wp-element-button">
					<RichText attribute="linkText" tagName="span" placeholder={ __( 'Add text…' ) } />
				</Link>
			</div>
		</article>
	);
}
