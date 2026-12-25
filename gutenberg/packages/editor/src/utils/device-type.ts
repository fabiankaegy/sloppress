import { privateApis as globalStylesEnginePrivateApis } from '@wordpress/global-styles-engine';
import { __, sprintf } from '@wordpress/i18n';
import { desktop, mobile, monitor, tablet } from '@wordpress/icons';
import { unlock } from '../lock-unlock';
import type { DeviceType, ViewportSettings } from './types';

const { getViewportSizes, getViewportBreakpointValueInPixels } = unlock(
	globalStylesEnginePrivateApis
) as {
	getViewportSizes: ( settings?: ViewportSettings ) => {
		name: string;
		label: string;
		min?: number;
		max?: number;
	}[];
	getViewportBreakpointValueInPixels: (
		value: number | string | undefined
	) => number | undefined;
};

const DESKTOP_DEVICE_TYPE = 'Desktop';
const DEVICE_PREVIEW_WIDTH_OFFSET = 1;

/** The sizes that every theme has. The device type of others is their name. */
const DEVICE_TYPES: Record< string, DeviceType > = {
	desktop: 'Desktop',
	tablet: 'Tablet',
	mobile: 'Mobile',
};

const ICONS = { Desktop: desktop, Tablet: tablet, Mobile: mobile };

interface Device {
	/** The device type, such as `Tablet`, or the name of a size of the theme. */
	type: DeviceType;
	label: string;
	icon: typeof desktop;
	/** The state in styles, such as `@tablet`. */
	viewportState: string;
	/** The widths that belong to it, for people. */
	range: string;
	/** The first and the last of these widths in pixels. */
	first?: number;
	last?: number;
	min?: number;
	max?: number;
}

/**
 * Says which widths belong to a size.
 *
 * @param first The smallest width in pixels, if there is one.
 * @param last  The largest width in pixels, if there is one.
 * @return The widths, for people.
 */
export function getRange(
	first: number | undefined,
	last: number | undefined
) {
	if ( first === undefined ) {
		/* translators: %d: Width of a screen in pixels. */
		return sprintf( __( 'Up to %d px' ), last! );
	}
	if ( last === undefined ) {
		/* translators: %d: Width of a screen in pixels. */
		return sprintf( __( 'From %d px' ), first );
	}
	/* translators: 1: Smallest width of a screen in pixels. 2: Largest width. */
	return sprintf( __( '%1$d to %2$d px' ), first, last );
}

/**
 * Returns the screen sizes that the canvas can show, from large to small.
 *
 * @param viewportSettings Optional viewport settings.
 * @return The devices.
 */
export function getDevices( viewportSettings?: ViewportSettings ): Device[] {
	const sizes = getViewportSizes( viewportSettings );
	const desktopIndex = sizes.findIndex( ( { name } ) => name === 'desktop' );
	return sizes
		.map( ( { name, label, min, max }, index ) => {
			// The limit between two sizes belongs to the smaller one up to the
			// desktop, and to the larger one above it.
			const first =
				min &&
				( index > desktopIndex
					? Math.ceil( min )
					: Math.floor( min ) + 1 );
			const last =
				max &&
				( index < desktopIndex
					? Math.floor( max )
					: Math.ceil( max ) - 1 );
			return {
				type: DEVICE_TYPES[ name ] ?? name,
				label,
				icon:
					ICONS[ DEVICE_TYPES[ name ] as keyof typeof ICONS ] ??
					( index > desktopIndex ? monitor : tablet ),
				viewportState: name === 'desktop' ? 'default' : `@${ name }`,
				range: getRange( first, last ),
				first,
				last,
				min,
				max,
			};
		} )
		.reverse();
}

/**
 * Returns the device for a device type.
 *
 * @param deviceType       The device type.
 * @param viewportSettings Optional viewport settings.
 * @return The device, or the desktop when there is none with this type.
 */
export function getDevice(
	deviceType: DeviceType,
	viewportSettings?: ViewportSettings
): Device {
	const devices = getDevices( viewportSettings );
	return (
		devices.find( ( { type } ) => type === deviceType ) ??
		devices.find( ( { type } ) => type === DESKTOP_DEVICE_TYPE )!
	);
}

/**
 * Gets the most appropriate device type based on the canvas width.
 *
 * @param canvasWidth      The canvas width.
 * @param viewportSettings Optional viewport breakpoint settings.
 * @return The device type.
 */
export function getDeviceTypeByCanvasWidth(
	canvasWidth: number | string | undefined,
	viewportSettings?: ViewportSettings
): DeviceType {
	const width = getViewportBreakpointValueInPixels( canvasWidth );
	if ( ! width ) {
		return DESKTOP_DEVICE_TYPE;
	}
	const sizes = getDevices( viewportSettings ).reverse();
	const desktopIndex = sizes.findIndex(
		( { type } ) => type === DESKTOP_DEVICE_TYPE
	);
	return (
		sizes.find( ( { max }, index ) => {
			// The limit belongs to the smaller size below the desktop, and to the larger one above.
			return (
				max === undefined ||
				( index < desktopIndex ? width <= max : width < max )
			);
		} )?.type ?? DESKTOP_DEVICE_TYPE
	);
}

/**
 * Gets the canvas width for a device preview. The preview is inset from its
 * breakpoint to avoid browser zoom rounding the iframe viewport outside the
 * intended media query.
 *
 * @param deviceType       The device type.
 * @param viewportSettings Optional viewport breakpoint settings.
 * @return The device preview width in pixels.
 */
export function getCanvasWidthByDeviceType(
	deviceType: DeviceType,
	viewportSettings?: ViewportSettings
): number | undefined {
	const { type, min = 0, max } = getDevice( deviceType, viewportSettings );
	if ( type === DESKTOP_DEVICE_TYPE ) {
		return undefined;
	}
	const desktopDevice = getDevice( DESKTOP_DEVICE_TYPE, viewportSettings );
	if ( min >= ( desktopDevice.max ?? Infinity ) ) {
		return min + DEVICE_PREVIEW_WIDTH_OFFSET;
	}
	return max! - Math.min( DEVICE_PREVIEW_WIDTH_OFFSET, ( max! - min ) / 2 );
}
