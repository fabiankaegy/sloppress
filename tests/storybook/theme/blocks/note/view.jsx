import { Image, RichText } from '@wordpress/block-primitives';
import { Counter } from './counter';
import './style.css';

export default function Note( { attributes, blockProps, children } ) {
	return (
		<section { ...blockProps } data-size={ attributes.size } data-moved={ attributes.isMoved }>
			<RichText attribute="title" tagName="h2" placeholder="Title" />
			<Image attribute="image" />
			{ children }
			{ attributes.isNew && <Counter /> }
		</section>
	);
}
