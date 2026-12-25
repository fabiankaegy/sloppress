import { createHigherOrderComponent } from '@wordpress/compose';
import { addFilter } from '@wordpress/hooks';
import type { ComponentType } from 'react';
import FeaturedImageCrops from '../components/post-featured-image/crops';

/*
 * Shows the crops of the theme below the featured image. All controls for the featured image in
 * the editor use this filter, so there is only one place for them.
 */
addFilter(
	'editor.PostFeaturedImage',
	'core/editor/featured-image-crops',
	createHigherOrderComponent(
		( Control: ComponentType< object > ) => ( props: object ) => (
			<>
				<Control { ...props } />
				<FeaturedImageCrops />
			</>
		),
		'withFeaturedImageCrops'
	)
);
