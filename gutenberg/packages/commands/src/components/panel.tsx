import type { ReactNode } from 'react';
import clsx from 'clsx';
import {
	useConstrainedTabbing,
	useFocusReturn,
	useMergeRefs,
	__experimentalUseFocusOutside as useFocusOutside,
} from '@wordpress/compose';
import { createPortal } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * The panel of the palette, which has the same place on every screen, and a slight backdrop. A click
 * on the backdrop only closes the palette, and does not reach the page.
 *
 * @param props
 * @param props.isByPointer Whether someone opened it with a click. With the keys, it is there at once.
 * @param props.onClose     Closes the palette.
 * @param props.children    The palette.
 */
export function Panel( {
	isByPointer,
	onClose,
	children,
}: {
	isByPointer: boolean;
	onClose: () => void;
	children: ReactNode;
} ) {
	const ref = useMergeRefs( [ useConstrainedTabbing(), useFocusReturn() ] );
	return createPortal(
		<>
			<div
				className={ clsx( 'commands-command-menu__backdrop', {
					'is-by-pointer': isByPointer,
				} ) }
				// The focus stays in the palette until it closes.
				onMouseDown={ ( event ) => event.preventDefault() }
				onClick={ onClose }
				aria-hidden
			/>
			<div
				ref={ ref }
				className={ clsx( 'commands-command-menu', {
					'is-by-pointer': isByPointer,
				} ) }
				role="dialog"
				aria-modal
				aria-label={ __( 'Command palette' ) }
				tabIndex={ -1 }
				{ ...useFocusOutside( onClose ) }
			>
				{ children }
			</div>
		</>,
		document.body
	);
}
