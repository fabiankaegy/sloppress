import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { ComponentType, ReactNode } from 'react';
import { showMessage } from './messages';
import { refreshScreen } from './navigation';
import { waitForScripts } from './page';
import type { HeaderAction } from './screen';

/** An action that a plugin registered for the header. See `wp_admin_app_get_header_actions()`. */
export interface PluginAction {
	id: string;
	label: string;
	/** The markup of an icon of WordPress. */
	icon?: string;
	/** For a link. Otherwise, its script modules can run it. */
	href?: string;
	modules?: string[];
	isPrimary?: boolean;
	disabled?: boolean;
	modalHeader?: string;
	hideModalHeader?: boolean;
	modalSize?: 'small' | 'medium' | 'large' | 'fill';
	modalFocusOnMount?: boolean | 'firstElement';
}

const NONE: PluginAction[] = [];

/** What the script module of a plugin has for an action. */
type Parts = Record< string, any >;

interface Dialog extends Omit< PluginAction, 'modalHeader' > {
	modalHeader?: string | ( ( items: [] ) => string );
	RenderModal: ComponentType< {
		items: [];
		closeModal: () => void;
		onActionPerformed: () => void;
	} >;
}

/** The scripts of WordPress that are only on the page when a plugin needs them, so nothing here can import them. */
const getScripts = () =>
	(
		window as unknown as {
			wp: {
				data: Record< string, ( store: string ) => any > & {
					subscribe: ( listener: () => void ) => () => void;
				};
				components: { Modal: ComponentType< any > };
			};
		}
	 ).wp;

/**
 * Shows the messages that plugins put into the store for notices.
 *
 * @param onMessage Gets a message.
 * @return Stops it.
 */
export function watchNotices( onMessage: ( message: string ) => void ) {
	const { subscribe, select, dispatch } = getScripts().data;
	return subscribe( () => {
		for ( const { id, type, content } of select(
			'core/notices'
		).getNotices() ) {
			if ( type === 'snackbar' ) {
				void dispatch( 'core/notices' ).removeNotice( id );
				onMessage( content );
			}
		}
	} );
}

/**
 * Returns an icon from PHP. Its own element is in the one that a button gets, because it has what draws the lines.
 *
 * @param markup The markup.
 */
const getIcon = ( markup: string ) => (
	<svg viewBox="0 0 24 24" dangerouslySetInnerHTML={ { __html: markup } } />
);

/**
 * Returns what plugins add to the header of a screen. The code of an action only loads when someone uses it.
 *
 * @param configs What the server knows about the actions.
 * @return The actions, and the dialog of one.
 */
export function usePluginActions( configs: PluginAction[] = NONE ): {
	actions: HeaderAction[];
	dialog: ReactNode;
} {
	const [ dialog, setDialog ] = useState< Dialog >();
	/** Stops to listen to the messages of plugins. */
	const stopRef = useRef< () => void >( undefined );
	useEffect( () => () => stopRef.current?.(), [] );

	const actions = useMemo( () => {
		const run = async ( config: PluginAction ) => {
			try {
				// The import map is at the end of the page.
				await waitForScripts();
				const modules = await Promise.all(
					config.modules!.map(
						( id ) =>
							import(
								/* webpackIgnore: true */ /* @vite-ignore */ id
							)
					)
				);
				const parts: Parts = Object.assign(
					{},
					...modules.map(
						( module ) => module.default?.[ config.id ]
					)
				);
				stopRef.current ??= watchNotices( showMessage );
				if ( parts.RenderModal ) {
					setDialog( { ...config, ...parts } as Dialog );
				} else {
					await parts.callback( [], {
						registry: getScripts().data,
						onActionPerformed: refreshScreen,
					} );
				}
			} catch ( error ) {
				// eslint-disable-next-line no-console
				console.error( error );
				showMessage(
					sprintf(
						/* translators: %s: The label of a button. */
						__( '“%s” did not work. Try again.' ),
						config.label
					)
				);
			}
		};
		return configs.map( ( config ): HeaderAction => ( {
			id: config.id,
			label: config.label,
			href: config.href,
			isPrimary: config.isPrimary,
			disabled: config.disabled,
			icon: config.icon ? getIcon( config.icon ) : undefined,
			onClick: () => {
				if ( ! config.href ) {
					void run( config );
				}
			},
		} ) );
	}, [ configs ] );

	if ( ! dialog ) {
		return { actions, dialog: null };
	}
	const { Modal } = getScripts().components;
	const { RenderModal, modalHeader = dialog.label } = dialog;
	const close = () => setDialog( undefined );
	return {
		actions,
		dialog: (
			<Modal
				title={
					typeof modalHeader === 'function'
						? modalHeader( [] )
						: modalHeader
				}
				__experimentalHideHeader={ !! dialog.hideModalHeader }
				focusOnMount={ dialog.modalFocusOnMount ?? true }
				size={ dialog.modalSize ?? 'medium' }
				onRequestClose={ close }
			>
				<RenderModal
					items={ [] }
					closeModal={ close }
					onActionPerformed={ refreshScreen }
				/>
			</Modal>
		),
	};
}
