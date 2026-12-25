import {
	getContext,
	getElement,
	store,
	withSyncEvent,
} from '@wordpress/interactivity';

interface Context {
	/** The form of the block: `list`, or `dropdown` where it has less space. */
	form: '' | 'list' | 'dropdown';
	isOpen: boolean;
}

store(
	'core/table-of-contents',
	{
		state: {
			get isHidden(): string | null {
				const { form, isOpen } = getContext< Context >();
				if ( ! form ) {
					// Leave what the script after the block has closed.
					const { attributes } = getElement();
					return (
						( attributes?.hidden as unknown as string ) || null
					);
				}
				// The browser still finds text in it.
				return form === 'dropdown' && ! isOpen ? 'until-found' : null;
			},
		},
		actions: {
			toggle() {
				const context = getContext< Context >();
				context.isOpen = ! context.isOpen;
			},
			open() {
				getContext< Context >().isOpen = true;
			},
			closeAfterPick( event: MouseEvent ) {
				const context = getContext< Context >();
				if (
					context.form === 'dropdown' &&
					( event.target as Element ).closest( 'a' )
				) {
					// At once, so that the browser goes to where the heading is after that.
					getElement().ref!.hidden = true;
					context.isOpen = false;
				}
			},
			closeWithEscape: withSyncEvent( ( event: KeyboardEvent ) => {
				const context = getContext< Context >();
				if (
					event.key === 'Escape' &&
					context.form === 'dropdown' &&
					context.isOpen
				) {
					event.preventDefault();
					context.isOpen = false;
					getElement().ref!.querySelector( 'button' )!.focus();
				}
			} ),
		},
		callbacks: {
			initForm() {
				const ref = getElement().ref!;
				const context = getContext< Context >();
				context.form = ( ref.dataset.displayAs ??
					'' ) as Context[ 'form' ];
				// The browser can have opened it already, for text that someone looks for.
				context.isOpen =
					context.form === 'dropdown' &&
					ref.querySelector< HTMLElement >( 'ol, ul' )?.hidden ===
						false;
				ref.dataset.displayAsReady = '';
			},
			changeForm( event: CustomEvent< Context[ 'form' ] > ) {
				const context = getContext< Context >();
				context.form = event.detail;
				// Whoever is in the list stays there.
				context.isOpen =
					event.detail === 'dropdown' &&
					!! getElement()
						.ref!.querySelector( 'ol, ul' )
						?.contains( document.activeElement );
			},
		},
	},
	{ lock: true }
);
