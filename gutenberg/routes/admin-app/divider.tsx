import { useReducer, useRef } from '@wordpress/element';
import { __, isRTL, sprintf } from '@wordpress/i18n';
import type { KeyboardEvent, PointerEvent } from 'react';

/** How wide a list next to a preview is, in pixels. The styles have the same default and minimum. */
export const LIST_WIDTH = { default: 420, min: 320, max: 800 };

/** The preview always has the rest of the room. The styles have the same number. */
const MAX_SHARE = 0.6;

const KEYBOARD_STEP = 20;

type UserSettings = {
	setUserSetting?: ( name: string, value: number ) => void;
	deleteUserSetting?: ( name: string ) => void;
};

/** The widths that changed on this page. A screen that was open before still has the old one. */
const changedWidths = new Map< string, number >();

/**
 * Returns how wide the list of a screen is, and a function to change it.
 *
 * It is one of the settings of the user that WordPress keeps in a cookie, so the server knows
 * it for the first HTML.
 *
 * @param setting       The setting.
 * @param setting.name  Its name.
 * @param setting.value What the server has. It is 0 when the user did not change it.
 */
export function useListWidth( {
	name,
	value,
}: {
	name: string;
	value: number;
} ) {
	const [ , update ] = useReducer( ( count: number ) => count + 1, 0 );
	const setWidth = ( width: number ) => {
		const { setUserSetting, deleteUserSetting } =
			window as unknown as UserSettings;
		if ( width ) {
			setUserSetting?.( name, width );
		} else {
			deleteUserSetting?.( name );
		}
		changedWidths.set( name, width );
		update();
	};
	return [ changedWidths.get( name ) ?? value, setWidth ] as const;
}

const clamp = ( width: number, max: number ) =>
	Math.round( Math.max( LIST_WIDTH.min, Math.min( width, max ) ) );

/**
 * The line between a list and its preview. It follows the pointer, and the panels change their
 * width once, at the end, because the page in the preview can take long for that.
 *
 * @param props
 * @param props.width    How wide the list is, or 0 for the default.
 * @param props.onChange Called with the new width.
 */
export function Divider( {
	width,
	onChange,
}: {
	width: number;
	onChange: ( width: number ) => void;
} ) {
	const ref = useRef< HTMLDivElement >( null );
	const dragRef = useRef< {
		x: number;
		width: number;
		max: number;
		next: number;
	} >( null );

	/** How wide the list is now, which can be less than what the user chose. */
	const measure = () => {
		const { previousElementSibling, parentElement } = ref.current!;
		return {
			width: previousElementSibling!.getBoundingClientRect().width,
			max: Math.min(
				LIST_WIDTH.max,
				parentElement!.clientWidth * MAX_SHARE
			),
		};
	};
	const direction = () => ( isRTL() ? -1 : 1 );

	const stop = () => {
		const drag = dragRef.current;
		dragRef.current = null;
		ref.current!.style.transform = '';
		ref.current!.classList.remove( 'is-dragging' );
		return drag;
	};

	const onPointerDown = ( event: PointerEvent< HTMLDivElement > ) => {
		if ( event.button !== 0 || ! event.isPrimary ) {
			return;
		}
		const now = measure();
		dragRef.current = { ...now, x: event.clientX, next: now.width };
		// The page in the preview would get the events otherwise.
		event.currentTarget.setPointerCapture( event.pointerId );
		event.currentTarget.classList.add( 'is-dragging' );
	};

	const onPointerMove = ( { clientX }: PointerEvent ) => {
		const drag = dragRef.current;
		if ( drag ) {
			drag.next = clamp(
				drag.width + ( clientX - drag.x ) * direction(),
				drag.max
			);
			ref.current!.style.transform = `translateX(${
				( drag.next - drag.width ) * direction()
			}px)`;
		}
	};

	const onPointerUp = ( { clientX }: PointerEvent ) => {
		const drag = stop();
		// A click is not a change, also when the list has less room than it could have.
		if ( drag && clientX !== drag.x && drag.next !== drag.width ) {
			onChange( drag.next );
		}
	};

	const onKeyDown = ( event: KeyboardEvent ) => {
		if ( event.key === 'Escape' && dragRef.current ) {
			event.stopPropagation();
			stop();
			return;
		}
		const now = measure();
		const next = {
			ArrowLeft: now.width - KEYBOARD_STEP * direction(),
			ArrowRight: now.width + KEYBOARD_STEP * direction(),
			Home: LIST_WIDTH.min,
			End: now.max,
		}[ event.key ];
		if ( next !== undefined && ! dragRef.current ) {
			event.preventDefault();
			onChange( clamp( next, now.max ) );
		}
	};

	const value = width || LIST_WIDTH.default;
	return (
		// eslint-disable-next-line jsx-a11y/no-noninteractive-element-interactions -- One with a value that can get the focus is a control.
		<div
			ref={ ref }
			className="admin-app__divider"
			role="separator"

			tabIndex={ 0 }
			aria-orientation="vertical"
			aria-label={ __( 'Width of the list' ) }
			aria-valuenow={ value }
			aria-valuemin={ LIST_WIDTH.min }
			aria-valuemax={ LIST_WIDTH.max }
			aria-valuetext={ sprintf(
				/* translators: %d: Number of pixels. */
				__( '%d pixels' ),
				value
			) }
			title={ __( 'Drag to resize, double-click to reset' ) }
			onPointerDown={ onPointerDown }
			onPointerMove={ onPointerMove }
			onPointerUp={ onPointerUp }
			onPointerCancel={ stop }
			onDoubleClick={ () => onChange( 0 ) }
			onKeyDown={ onKeyDown }
		/>
	);
}
