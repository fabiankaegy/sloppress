import { Modal } from '@wordpress/components';
import { useLayoutEffect, useRef } from '@wordpress/element';

/**
 * Opens a topic of the help. WordPress only listens to the topics of the first screen.
 *
 * @param event The click.
 */
function openTopic( event: MouseEvent ) {
	const link = ( event.target as Element ).closest< HTMLAnchorElement >(
		'.contextual-help-tabs a'
	);
	if ( ! link || event.defaultPrevented ) {
		return;
	}
	event.preventDefault();
	const panel = event.currentTarget as Element;
	const topic = panel.querySelector( link.hash );
	panel
		.querySelectorAll( '.contextual-help-tabs li, .help-tab-content' )
		.forEach( ( element ) =>
			element.classList.toggle(
				'active',
				element === topic || element.contains( link )
			)
		);
}

export interface Panel {
	/** The ID of the element that WordPress prints. */
	id: string;
	label: string;
}

/**
 * Shows the screen options or the help. The dialog borrows the elements that WordPress
 * and plugins fill, because their scripts have listeners on them.
 *
 * @param props
 * @param props.panel    The panel.
 * @param props.onClose  Closes the dialog.
 * @param props.onSubmit Gets the form of the options.
 */
export function PanelModal( {
	panel: { id, label },
	onClose,
	onSubmit,
}: {
	panel: Panel;
	onClose: () => void;
	onSubmit: ( form: HTMLFormElement ) => void;
} ) {
	const ref = useRef< HTMLDivElement >( null );
	useLayoutEffect( () => {
		const element = document.getElementById( id );
		const parent = element?.parentElement;
		if ( ! element || ! parent ) {
			return undefined;
		}
		const trigger = ( event: string ) =>
			( window as any ).jQuery?.( document ).trigger( event );

		element.classList.remove( 'hidden' );
		ref.current?.append( element );
		element.addEventListener( 'click', openTopic );
		trigger( 'screen:options:open' );
		return () => {
			element.removeEventListener( 'click', openTopic );
			element.remove();
			element.classList.add( 'hidden' );
			// The next screen can have its own by now.
			if ( ! document.getElementById( id ) ) {
				parent.append( element );
			}
			trigger( 'screen:options:close' );
		};
	}, [ id ] );
	return (
		<Modal
			title={ label }
			size={ id === 'contextual-help-wrap' ? 'large' : 'medium' }
			onRequestClose={ onClose }
		>
			<div
				ref={ ref }
				className="admin-app__dialog"
				onSubmit={ ( event ) => {
					if ( ! event.defaultPrevented ) {
						event.preventDefault();
						onSubmit( event.target as HTMLFormElement );
					}
				} }
			/>
		</Modal>
	);
}
