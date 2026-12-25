import {
	useEffect,
	useRef,
	useState,
	useSyncExternalStore,
} from '@wordpress/element';
import { Button } from '@wordpress/ui';
import type { ComponentProps, RefObject } from 'react';
import { getRegisteredBundle, loadBundle, subscribeBundles } from './bundles';

type Overlays = typeof import( './overlays' );

type Props = Omit< ComponentProps< typeof Button >, 'children' | 'ref' > & {
	icon: ComponentProps< typeof Button.Icon >[ 'icon' ];
	label: string;
};

/** Loads the menu, the dialog and the tooltip of the frame. */
export const loadOverlays = () => loadBundle( 'overlays' );

const preloadOverlays = () => void loadOverlays().catch( () => {} );

/**
 * How a button with an icon looks, before and after it has a tooltip.
 *
 * @param props           Its other props.
 * @param props.className More classes.
 */
export const getButtonProps = < T extends object >( {
	className = '',
	...props
}: T & { className?: string } ) =>
	( {
		...props,
		className: `admin-app__icon-button ${ className }`.trim(),
		variant: 'minimal',
		tone: 'neutral',
		size: 'compact',
	} ) as const;

/** Returns the overlays when they are there, for what does not replace anything. */
export const useLoadedOverlays = () =>
	useSyncExternalStore(
		subscribeBundles,
		() =>
			getRegisteredBundle( 'overlays' ) as unknown as Overlays | undefined
	);

/**
 * Returns the menu, the dialog and the tooltip of the frame, when they can replace a button that is there
 * already. They need more code than the rest of the frame together, so they load in a quiet moment, or when
 * someone points at a button. They wait while someone uses it, because a new element would not have the
 * focus, and a click would get lost.
 *
 * @param ref       The button.
 * @param isClicked Whether someone waits for them.
 */
export function useOverlays(
	ref: RefObject< HTMLButtonElement | null >,
	isClicked = false
) {
	const overlays = useLoadedOverlays();
	const [ isWaiting, setIsWaiting ] = useState( ! overlays );
	useEffect( () => {
		const button = ref.current;
		if ( ! overlays || ! isWaiting || ! button ) {
			return undefined;
		}
		if ( ! button.matches( ':hover, :active, :focus' ) ) {
			setIsWaiting( false );
			return undefined;
		}
		const onLeave = () => setIsWaiting( button.matches( ':focus' ) );
		const onBlur = () => setIsWaiting( button.matches( ':hover' ) );
		button.addEventListener( 'pointerleave', onLeave );
		button.addEventListener( 'blur', onBlur );
		return () => {
			button.removeEventListener( 'pointerleave', onLeave );
			button.removeEventListener( 'blur', onBlur );
		};
	}, [ overlays, isWaiting, ref ] );
	return isWaiting && ! isClicked ? undefined : overlays;
}

/**
 * The button until the overlays are there.
 *
 * @param props
 * @param props.buttonRef Gets the element.
 * @param props.icon      The icon.
 * @param props.label     The name.
 */
export function PlainIconButton( {
	buttonRef,
	icon,
	label,
	...props
}: Props & { buttonRef: RefObject< HTMLButtonElement | null > } ) {
	return (
		<Button
			{ ...getButtonProps( props ) }
			ref={ buttonRef }
			aria-label={ label }
			onPointerEnter={ preloadOverlays }
			onFocus={ preloadOverlays }
		>
			<Button.Icon icon={ icon } />
		</Button>
	);
}

/**
 * A button with only an icon, and its name as a tooltip. That is `IconButton` of `@wordpress/ui`, which always
 * brings the code for its tooltip. Until that has loaded, this is a button without one.
 *
 * @param props What both of them take.
 */
export function FrameIconButton( props: Props ) {
	const ref = useRef< HTMLButtonElement >( null );
	const overlays = useOverlays( ref );
	return overlays ? (
		<overlays.IconButton { ...getButtonProps( props ) } />
	) : (
		<PlainIconButton { ...props } buttonRef={ ref } />
	);
}
