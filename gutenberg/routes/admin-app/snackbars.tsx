import { speak } from '@wordpress/a11y';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { showMessage, type Message, type ShownMessage } from './messages';

/** How long a message stays, as in `@wordpress/components`. One with a button stays longer. */
const TIMEOUT = 6000;
const TIMEOUT_WITH_ACTIONS = 10000;

/**
 * One message. A click anywhere on it closes it, unless it is about something that still runs.
 *
 * @param props
 * @param props.message  The message.
 * @param props.onRemove Removes it.
 */
function Snackbar( {
	message,
	onRemove,
}: {
	message: Message;
	onRemove: () => void;
} ) {
	const {
		content,
		spokenMessage = content,
		actions = [],
		explicitDismiss,
		hasNoTimeout = explicitDismiss,
	} = message;
	const [ isHovered, setIsHovered ] = useState( false );
	const [ hasFocus, setHasFocus ] = useState( false );
	const isRead = isHovered || hasFocus;
	const onRemoveRef = useRef( onRemove );
	useEffect( () => {
		onRemoveRef.current = onRemove;
	} );

	useEffect( () => speak( spokenMessage ), [ spokenMessage ] );

	const timeout = actions.length ? TIMEOUT_WITH_ACTIONS : TIMEOUT;
	useEffect( () => {
		if ( isRead || hasNoTimeout ) {
			return undefined;
		}
		const timer = window.setTimeout( () => onRemoveRef.current(), timeout );
		return () => window.clearTimeout( timer );
	}, [ isRead, hasNoTimeout, timeout ] );

	return (
		<div className="components-snackbar-list__notice-container">
			{ /* eslint-disable-next-line jsx-a11y/no-static-element-interactions -- It is a button, unless it can not be closed. */ }
			<div
				className="components-snackbar"
				data-testid="snackbar"
				{ ...( ! explicitDismiss && {
					role: 'button',
					tabIndex: 0,
					'aria-label': __( 'Dismiss this notice' ),
					onClick: onRemove,
				} ) }
				onKeyDown={ ( event ) => {
					if (
						event.target === event.currentTarget &&
						[ 'Enter', ' ' ].includes( event.key )
					) {
						event.preventDefault();
						onRemove();
					}
				} }
				onPointerEnter={ () => setIsHovered( true ) }
				onPointerLeave={ () => setIsHovered( false ) }
				onFocus={ () => setHasFocus( true ) }
				onBlur={ () => setHasFocus( false ) }
			>
				<div className="components-snackbar__content">
					{ content }
					{ actions.map( ( { label, url, onClick } ) => {
						const Action = url ? 'a' : 'button';
						return (
							<Action
								key={ label }
								{ ...( url
									? { href: url }
									: { type: 'button' as const } ) }
								className="components-button components-snackbar__action is-link"
								onClick={ async ( event ) => {
									// The action decides about the focus, so it comes last.
									event.stopPropagation();
									onRemove();
									if ( ( await onClick?.() ) === false ) {
										// It is still true, and someone may have to log in first.
										showMessage( {
											...message,
											hasNoTimeout: true,
										} );
									}
								} }
							>
								{ label }
							</Action>
						);
					} ) }
				</div>
			</div>
		</div>
	);
}

/**
 * The messages at the bottom of the screen. `@wordpress/ui` has no such list yet. This has the classes, and
 * with them the look, of `SnackbarList` in `@wordpress/components`, whose script the frame does not load.
 *
 * @param props
 * @param props.messages The messages.
 * @param props.onRemove Removes the one with an ID.
 */
export function Snackbars( {
	messages,
	onRemove,
}: {
	messages: ShownMessage[];
	onRemove: ( id: string ) => void;
} ) {
	const ref = useRef< HTMLDivElement >( null );
	return (
		<div
			ref={ ref }
			className="components-snackbar-list admin-app__snackbars"
			data-testid="snackbar-list"
			tabIndex={ -1 }
		>
			{ messages.map( ( message ) => (
				<Snackbar
					key={ message.id }
					message={ message }
					onRemove={ () => {
						const list = ref.current;
						// What has the focus is about to go away.
						if (
							list?.contains( list.ownerDocument.activeElement )
						) {
							list.focus();
						}
						onRemove( message.id );
					} }
				/>
			) ) }
		</div>
	);
}
