import type { MouseEvent, RefObject } from 'react';
import clsx from 'clsx';
import { speak } from '@wordpress/a11y';
import { useCommand } from '@wordpress/commands';
import { Button as WCButton } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import {
	createPortal,
	useEffect,
	useLayoutEffect,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { closeSmall, styles as stylesIcon } from '@wordpress/icons';
import {
	store as keyboardShortcutsStore,
	__unstableUseShortcutEventMatch as useShortcutEventMatch,
} from '@wordpress/keyboard-shortcuts';
import { findPlace } from './find-place';
import type { Place } from './find-place';
import useMatchingStyles from './use-matching-styles';

// The focus stays where the change was made.
const keepFocus = ( event: MouseEvent ) => event.preventDefault();

const SHORTCUT = 'core/block-editor/apply-to-matching-blocks';

/**
 * Offers to give a change of the look of a block to the blocks that match it,
 * such as the buttons of the other cards. It marks these blocks on the canvas.
 *
 * @param props
 * @param props.contentRef Ref of the content in the canvas.
 */
export default function MatchingStyles( {
	contentRef,
}: {
	contentRef?: RefObject< HTMLElement | null >;
} ) {
	const { offer, isPending, apply, dismiss, preview } = useMatchingStyles();
	const [ place, setPlace ] = useState< Place | null >( null );
	const isMatch = useShortcutEventMatch();
	const shortcut = useSelect(
		( select ) =>
			select( keyboardShortcutsStore ).getShortcutRepresentation(
				SHORTCUT
			),
		[]
	);
	const clientIds = Object.keys( offer?.updates ?? {} );
	const count = clientIds.length;
	const isVisible = count > 0 && ! offer?.isQuiet;

	const onApply = () => {
		const changed = apply();
		if ( changed ) {
			speak(
				sprintf(
					/* translators: %d: Number of blocks. */
					_n( '%d block changed.', '%d blocks changed.', changed ),
					changed
				)
			);
		}
		return changed;
	};

	useCommand( {
		name: SHORTCUT,
		label: __( 'Apply style change to matching blocks' ),
		icon: stylesIcon,
		category: 'command',
		disabled: ! count,
		callback: ( { close: closePalette } ) => {
			closePalette();
			onApply();
		},
	} );

	// The keys work wherever the change was made: in the sidebar, in a popover,
	// or in the canvas, where they come before what the block does with Enter.
	useEffect( () => {
		if ( ! isPending || offer?.isQuiet ) {
			return;
		}
		const onKeyDown = ( event: KeyboardEvent ) => {
			if ( event.defaultPrevented || event.isComposing ) {
				return;
			}
			if ( isMatch( SHORTCUT, event ) ) {
				if ( onApply() ) {
					event.preventDefault();
					event.stopPropagation();
				}
			} else if (
				event.key === 'Escape' &&
				isVisible &&
				// It closes one thing at a time.
				! ( event.target as Element ).closest?.(
					'.components-popover, [role="dialog"]'
				)
			) {
				event.preventDefault();
				event.stopPropagation();
				dismiss();
			}
		};
		// The text in a block listens on the document already.
		const windows = new Set( [
			window,
			contentRef?.current?.ownerDocument.defaultView ?? window,
		] );
		windows.forEach( ( view ) =>
			view.addEventListener( 'keydown', onKeyDown, true )
		);
		return () =>
			windows.forEach( ( view ) =>
				view.removeEventListener( 'keydown', onKeyDown, true )
			);
	} );

	// Decided once for each offer, because it should not move after that.
	useLayoutEffect( () => {
		setPlace(
			isVisible
				? findPlace( contentRef?.current, offer!.clientId, clientIds )
				: null
		);
		// A new offer for the same blocks stays where it is.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ isVisible, offer?.clientId, count ] );

	// The panel can go away while the offer is there, for example when someone
	// closes the sidebar or quick styles. Then it moves to the canvas.
	useEffect( () => {
		if ( ! place?.panel ) {
			return;
		}
		const observer = new window.ResizeObserver( () => {
			if ( ! place.panel?.isConnected ) {
				setPlace( { ...place, panel: undefined } );
			}
		} );
		observer.observe( place.panel );
		return () => observer.disconnect();
	}, [ place ] );

	const offeredClientId = isVisible ? offer?.clientId : undefined;
	useEffect( () => {
		if ( offeredClientId ) {
			speak(
				sprintf(
					/* translators: 1: Number of blocks. 2: Keyboard shortcut. */
					_n(
						'%1$d matching block. Press %2$s to apply the change to it.',
						'%1$d matching blocks. Press %2$s to apply the change to them.',
						count
					),
					count,
					shortcut ?? ''
				)
			);
		}
	}, [ offeredClientId, count, shortcut ] );

	if ( ! isVisible || ! place ) {
		return null;
	}

	const label = sprintf(
		/* translators: %d: Number of blocks. */
		_n(
			'Apply to %d matching block',
			'Apply to %d matching blocks',
			count
		),
		count
	);
	const outside = place.outside
		? sprintf(
				/* translators: %d: Number of blocks that are not visible without scrolling. */
				_n( '%d out of view', '%d out of view', place.outside ),
				place.outside
			)
		: '';
	const controls = (
		<div
			className={ clsx( 'block-editor-matching-styles', {
				'is-in-panel': place.panel,
			} ) }
			data-place={ place.panel ? undefined : place.position }
			role="group"
			aria-label={ __( 'Matching blocks' ) }
		>
			<WCButton
				className="block-editor-matching-styles__apply"
				onClick={ onApply }
				onMouseDown={ keepFocus }
				onMouseEnter={ () => preview( true ) }
				onMouseLeave={ () => preview( false ) }
				onFocus={ () => preview( true ) }
				onBlur={ () => preview( false ) }
				size={ place.panel ? 'small' : 'compact' }
				variant={ place.panel ? 'tertiary' : undefined }
				label={
					place.panel
						? [ label, outside ].filter( Boolean ).join( ', ' )
						: undefined
				}
				showTooltip={ !! place.panel }
			>
				<span>
					{ place.panel
						? sprintf(
								/* translators: %d: Number of blocks. */
								_n( 'Apply to %d', 'Apply to %d', count ),
								count
							)
						: label }
				</span>
				{ ! place.panel && outside && (
					<span className="block-editor-matching-styles__outside">
						{ outside }
					</span>
				) }
				<kbd aria-hidden="true" dir="ltr">
					{ shortcut }
				</kbd>
			</WCButton>
			{ ! place.panel && (
				<WCButton
					icon={ closeSmall }
					label={ __( 'Dismiss' ) }
					onClick={ dismiss }
					onMouseDown={ keepFocus }
					size="small"
				/>
			) }
		</div>
	);
	return (
		<>
			{ place.head &&
				createPortal(
					<style>
						{ `${ clientIds
							.map( ( id ) => `#block-${ id }` )
							.join(
								','
							) }{outline:1.5px dashed var(--wp-admin-theme-color)!important;outline-offset:3px!important}` }
					</style>,
					place.head
				) }
			{ place.panel ? createPortal( controls, place.panel ) : controls }
		</>
	);
}
