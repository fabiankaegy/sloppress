import { NAVIGATION_OVERLAY_TEMPLATE_PART_AREA } from './navigation/constants';
import { NavigationLinkUI } from './navigation/edit/navigation-link-ui';
import { AddSubmenuItem } from './navigation/edit/leaf-more-menu';
import { PatternOptionsControl } from './block/pattern-options-control';
import { getFeaturedImageCrop } from './post-featured-image/crop';
import { lock } from './lock-unlock';

/**
 * @private
 */
export const privateApis = {};
lock( privateApis, {
	NAVIGATION_OVERLAY_TEMPLATE_PART_AREA,
	NavigationLinkUI,
	AddSubmenuItem,
	PatternOptionsControl,
	getFeaturedImageCrop,
} );
