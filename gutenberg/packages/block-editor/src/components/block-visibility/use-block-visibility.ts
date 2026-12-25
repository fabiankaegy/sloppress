import { useCallback, useMemo, useSyncExternalStore } from '@wordpress/element';
import { privateApis as globalStylesEnginePrivateApis } from '@wordpress/global-styles-engine';
import type { BlockVisibilityViewport } from './constants';
import { unlock } from '../../lock-unlock';

/**
 * The setting `viewport` of the theme: a width for `mobile` and `tablet`, and the
 * sizes that the theme adds. Desktop is what is left.
 */
export type ViewportBreakpoints = Record<
	string,
	| string
	| { label?: string; max?: string; min?: string; container?: boolean }
	| undefined
>;

/**
 * Block visibility metadata: `false` hides the block on all viewports,
 * per-viewport `false` flags hide it on specific viewports, and `whenEmpty:
 * false` hides it when all the fields it shows are empty. `states` hides it while
 * a block around it is in a state.
 */
export type BlockVisibility =
	| boolean
	| {
			viewport?: Partial< Record< BlockVisibilityViewport, boolean > >;
			whenEmpty?: boolean;
			/** States of blocks around this one, by the name of the block type. */
			states?: Record< string, Record< string, boolean > >;
	  };

const { getViewportSizes } = unlock< {
	getViewportSizes: (
		viewportSettings?: ViewportBreakpoints
	) => { name: string; label: string; query: string }[];
} >( globalStylesEnginePrivateApis );

type UseBlockVisibilityOptions = {
	blockVisibility?: BlockVisibility;
	deviceType?: BlockVisibilityViewport;
	viewportSettings?: ViewportBreakpoints;
	view?: Window;
};

/**
 * Returns the viewport the block visibility rules apply to.
 *
 * @param options                  Parameters to avoid extra store subscriptions.
 * @param options.deviceType       Current device type.
 * @param options.viewportSettings Viewport breakpoint settings.
 * @param options.view             Window instance in which to perform viewport matching.
 * @return The current viewport.
 */
export function useCurrentViewport( {
	deviceType = 'desktop',
	viewportSettings,
	view = window,
}: Omit<
	UseBlockVisibilityOptions,
	'blockVisibility'
> = {} ): BlockVisibilityViewport {
	const sizes = useMemo(
		() => getViewportSizes( viewportSettings ),
		[ viewportSettings ]
	);
	const queries = useMemo(
		() =>
			view?.matchMedia
				? sizes.map( ( { name, query } ) => ( {
						name,
						list: view.matchMedia( query ),
					} ) )
				: [],
		[ sizes, view ]
	);
	const current = useSyncExternalStore(
		useCallback(
			( onChange ) => {
				queries.forEach( ( { list } ) =>
					list?.addEventListener?.( 'change', onChange )
				);
				return () =>
					queries.forEach( ( { list } ) =>
						list?.removeEventListener?.( 'change', onChange )
					);
			},
			[ queries ]
		),
		() => queries.find( ( { list } ) => list?.matches )?.name ?? 'desktop',
		() => 'desktop'
	);

	// The size that someone chose for the preview comes before the one of the window.
	return deviceType !== 'desktop' &&
		sizes.some( ( { name } ) => name === deviceType )
		? deviceType
		: current;
}

/**
 * Returns whether a block is hidden in the given viewport.
 *
 * @param blockVisibility Block visibility metadata.
 * @param currentViewport The current viewport.
 * @return Whether the block is hidden.
 */
export function isBlockHidden(
	blockVisibility: BlockVisibility | undefined,
	currentViewport: BlockVisibilityViewport
): boolean {
	return (
		blockVisibility === false ||
		( typeof blockVisibility === 'object' &&
			blockVisibility?.viewport?.[ currentViewport ] === false )
	);
}

/**
 * Returns information about the current block visibility state.
 *
 * @param options                  Parameters to avoid extra store subscriptions.
 * @param options.blockVisibility  Block visibility metadata.
 * @param options.deviceType       Current device type.
 * @param options.viewportSettings Viewport breakpoint settings.
 * @param options.view             Window instance in which to perform viewport matching.
 * @return Object with `isBlockCurrentlyHidden` and `currentViewport` properties.
 */
export default function useBlockVisibility( {
	blockVisibility,
	...options
}: UseBlockVisibilityOptions = {} ): {
	isBlockCurrentlyHidden: boolean;
	currentViewport: BlockVisibilityViewport;
} {
	const currentViewport = useCurrentViewport( options );
	return {
		isBlockCurrentlyHidden: isBlockHidden(
			blockVisibility,
			currentViewport
		),
		currentViewport,
	};
}
