import {
	getViewportBreakpoints,
	getViewportBreakpointValueInPixels,
} from './utils/viewport';
import {
	getResponsiveMediaQueries,
	getContainerQuery,
	getContainerRules,
	getContainerSizes,
	getQueryUpTo,
	getViewportSizes,
} from './utils/viewport-sizes';
import {
	getDuotoneFilter,
	getDuotoneStylesheet,
	getDuotoneUnsetStylesheet,
} from './utils/duotone';
import { transformToStylesWithTextClipBase } from './core/render';
import { resolveStyle } from './resolve-style';
import { getVariationStyle } from './variation';
import { getBlockCustomStates } from './utils/custom-states';
import { isZeroRotation } from './utils/transform';
import { lock } from './lock-unlock';

export const privateApis = {};
lock( privateApis, {
	getResponsiveMediaQueries,
	getViewportBreakpoints,
	getViewportBreakpointValueInPixels,
	getContainerQuery,
	getContainerRules,
	getContainerSizes,
	getQueryUpTo,
	getViewportSizes,
	getDuotoneFilter,
	getDuotoneStylesheet,
	getDuotoneUnsetStylesheet,
	resolveStyle,
	getVariationStyle,
	transformToStylesWithTextClipBase,
	isZeroRotation,
	getBlockCustomStates,
} );
