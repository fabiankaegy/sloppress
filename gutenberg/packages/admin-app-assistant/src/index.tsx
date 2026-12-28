import { createRoot } from '@wordpress/element';
import { createAssistant } from './conversation';
import { Panel } from './panel';
import type { Context } from './types';

const ID_KEY = 'wp-assistant';

/**
 * Returns what is open on the screen, for "change this here". The server only gets the ID, and looks at the rights.
 */
function getContext(): Context | null {
	const { pagenow } = window as any;
	const editor = ( window as any ).wp?.data?.select?.( 'core/editor' );
	const id = editor?.getCurrentPostId?.();
	if ( id ) {
		return {
			screen: 'editor',
			type: editor.getCurrentPostType(),
			id,
			title: editor.getEditedPostAttribute( 'title' ) ?? '',
		};
	}
	const title = document.querySelector( 'h1' )?.textContent?.trim() ?? '';
	return pagenow ? { screen: pagenow, title } : null;
}

/**
 * Shows the assistant. `assistant.js` calls it when somebody opens the panel for the first time.
 *
 * @param element     The panel.
 * @param stage       The element for a page next to it.
 * @param onClose     Closes the panel.
 * @param suggestions Questions to start with.
 * @return What opens and closes it.
 */
export function mount(
	element: HTMLElement,
	stage: HTMLElement,
	onClose: () => void,
	suggestions: string[] = []
) {
	const assistant = createAssistant( ( id ) =>
		// The next page has the same one, and another tab does not.
		window.sessionStorage.setItem( ID_KEY, id )
	);
	const root = createRoot( element );
	const render = ( isOpen: boolean ) =>
		root.render(
			<Panel
				assistant={ assistant }
				suggestions={ suggestions }
				stage={ stage }
				isOpen={ isOpen }
				getContext={ getContext }
				onClose={ onClose }
			/>
		);
	const id = window.sessionStorage.getItem( ID_KEY );
	if ( id ) {
		assistant.open( id );
	}
	return { setOpen: render, assistant };
}
