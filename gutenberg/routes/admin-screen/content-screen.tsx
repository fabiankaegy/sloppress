import { useEffect, useRef } from '@wordpress/element';
import {
	AdminScreen,
	canShowAgain,
	getRegisteredBundle,
	isActionLink,
	loadBundle,
	useAdminScreen,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';
import { PluginLinks } from './directory/plugin-links';
import { ServerHtml } from './server-html';
import { getNavigation } from './tabs';
import type { Screen } from './types';
import type { attachForms, FormsState } from './use-forms';

/**
 * Loads `wp-admin-app-forms` on first interaction with a classic screen, keeping
 * `useForms` and `watchChanges` out of the blocking shell. PHP already sets the
 * initial `hidden` state of `[data-visible-when]` rows and `aria-disabled="true"`
 * on `[data-admin-app-save]`.
 *
 * @param ref            The element with the forms.
 * @param screen         The screen.
 * @param admin          What `useAdminScreen()` returned.
 * @param admin.submit
 * @param admin.navigate
 */
function useDeferredForms(
	ref: React.RefObject< HTMLElement | null >,
	screen: Screen,
	{ submit, navigate }: AdminScreenState
) {
	const stateRef = useRef< FormsState >( {
		isSending: false,
		needsNonces: false,
	} );

	useEffect( () => {
		const container = ref.current;
		if ( ! container ) {
			return undefined;
		}
		let stopForms: ( () => void ) | undefined;
		let isCancelled = false;

		const attach = ( run: typeof attachForms ) => {
			if ( isCancelled || stopForms ) {
				return;
			}
			removeListeners();
			stopForms = run(
				container,
				screen,
				{ submit, navigate },
				stateRef.current
			);
		};

		const existing = getRegisteredBundle( 'forms' ) as unknown as
			typeof attachForms | undefined;
		if ( existing ) {
			stopForms = existing(
				container,
				screen,
				{ submit, navigate },
				stateRef.current
			);
			return () => stopForms?.();
		}

		const load = () =>
			loadBundle( 'forms' ).then( ( loaded ) =>
				attach( loaded as unknown as typeof attachForms )
			);

		const onInteract = () => {
			void load().catch( () => {} );
		};
		const onSubmit = ( event: SubmitEvent ) => {
			const form = event.target as HTMLFormElement;
			if ( event.defaultPrevented || ! container.contains( form ) ) {
				return;
			}
			event.preventDefault();
			const { submitter } = event;
			void load()
				.then( () => form.requestSubmit( submitter ) )
				.catch( () => form.submit() );
		};
		const onClick = ( event: MouseEvent ) => {
			const target = event.target as Element | null;
			if (
				target?.matches?.(
					'[data-admin-app-save][aria-disabled="true"]'
				)
			) {
				event.preventDefault();
				event.stopImmediatePropagation();
				return;
			}
			const link = target?.closest?.( 'a' );
			if (
				link &&
				container.contains( link ) &&
				! event.defaultPrevented &&
				event.button === 0 &&
				! ( event.metaKey || event.ctrlKey || event.shiftKey ) &&
				isActionLink( link ) &&
				canShowAgain()
			) {
				event.preventDefault();
				void submit( ( send ) => send( link.href ) );
			}
		};

		const interactEvents = [ 'pointerdown', 'keydown', 'input', 'change' ];
		const removeListeners = () => {
			interactEvents.forEach( ( name ) =>
				container.removeEventListener( name, onInteract, true )
			);
			window.removeEventListener( 'submit', onSubmit );
			window.removeEventListener( 'click', onClick, true );
		};
		interactEvents.forEach( ( name ) =>
			container.addEventListener( name, onInteract, true )
		);
		window.addEventListener( 'submit', onSubmit );
		window.addEventListener( 'click', onClick, true );

		return () => {
			isCancelled = true;
			removeListeners();
			stopForms?.();
		};
	}, [ ref, screen, submit, navigate ] );
}

/**
 * A screen without a list, such as a form. PHP has put its fields into sections.
 *
 * @param props
 * @param props.screen The data of the screen.
 */
export function ContentScreen( { screen }: { screen: Screen } ) {
	const admin = useAdminScreen( screen );
	const ref = useRef< HTMLDivElement >( null );
	useDeferredForms( ref, screen, admin );

	// The next step of a form, such as cropping an image, starts at the top.
	const titleRef = useRef( screen.title );
	useEffect( () => {
		if ( titleRef.current !== screen.title ) {
			titleRef.current = screen.title;
			ref.current?.closest( '.admin-app__page' )?.scrollTo( 0, 0 );
		}
	}, [ screen.title ] );

	return (
		<AdminScreen admin={ admin } navigation={ getNavigation( screen ) }>
			<div
				ref={ ref }
				className={ `admin-app__content is-${ screen.kind }` }
			>
				<ServerHtml html={ screen.html } />
			</div>
			<PluginLinks admin={ admin } />
		</AdminScreen>
	);
}
