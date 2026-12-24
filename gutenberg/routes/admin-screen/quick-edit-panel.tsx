import {
	useEffect,
	useLayoutEffect,
	useState,
	type RefObject,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	AdminPanel,
	showMessage,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import { ServerHtml } from './server-html';
import type { Screen } from './types';

const getForm = ( container: HTMLElement | null ) =>
	container?.querySelector< HTMLElement >( '.inline-editor' );

/**
 * The classic table of posts, which stays in the page for the scripts of plugins. It shows as
 * a panel while its form for quick edit is open, with everything that plugins add to that.
 *
 * `inline-edit-post.js` opens, fills and saves the form.
 *
 * @param props
 * @param props.ref    The element with the table.
 * @param props.screen The data of the screen.
 * @param props.admin  What `useAdminScreen()` returned.
 */
export function QuickEditPanel( {
	ref,
	screen,
	admin: { submit },
}: {
	ref: RefObject< HTMLDivElement | null >;
	screen: Screen;
	admin: AdminScreenState;
} ) {
	const [ title, setTitle ] = useState( '' );
	const isOpen = title !== '';

	useEffect( () => {
		const container = ref.current!;
		let row: Element | null = null;
		let isChanged = false;
		const onInput = () => ( isChanged = true );
		const onSubmit = () => ( isChanged = false );
		const onBeforeUnload = ( event: Event ) => {
			if ( isChanged ) {
				event.preventDefault();
			}
		};
		const observer = new MutationObserver( () => {
			const form = getForm( container );
			if ( form ) {
				row ??= document.getElementById(
					form.id.replace( 'edit-', 'post-' )
				);
				setTitle(
					form.querySelector( '.inline-edit-legend' )?.textContent ||
						__( 'Quick edit' )
				);
				return;
			}
			setTitle( '' );
			isChanged = false;
			// Saving replaces the row, and closing the form does not.
			const isSaved = row && ! row.isConnected;
			row = null;
			if ( isSaved ) {
				void submit( ( send ) => send( window.location.href ) );
				// Sending removes the messages from before.
				showMessage( __( 'Changes saved.' ) );
			}
		} );
		observer.observe( container, { childList: true, subtree: true } );
		container.addEventListener( 'input', onInput );
		container.addEventListener( 'submit', onSubmit );
		window.addEventListener( 'beforeunload', onBeforeUnload );
		return () => {
			observer.disconnect();
			container.removeEventListener( 'input', onInput );
			container.removeEventListener( 'submit', onSubmit );
			window.removeEventListener( 'beforeunload', onBeforeUnload );
		};
	}, [ ref, screen, submit ] );

	// The script does this too, but the form does not show yet then.
	useLayoutEffect( () => {
		if ( isOpen ) {
			getForm( ref.current )
				?.querySelector< HTMLElement >(
					'input:not([type="hidden"]), select, textarea'
				)
				?.focus();
		}
	}, [ ref, isOpen ] );

	return (
		<AdminPanel
			title={ title || __( 'Quick edit' ) }
			width="details"
			hasPadding
			canClose
			isOpen={ isOpen }
			onClose={ () =>
				getForm( ref.current )
					?.querySelector< HTMLElement >( '.cancel' )
					?.click()
			}
		>
			<div ref={ ref } className="admin-app__quick-edit">
				<ServerHtml html={ screen.html } />
			</div>
		</AdminPanel>
	);
}
