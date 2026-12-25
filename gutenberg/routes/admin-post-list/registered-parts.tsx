import { Modal } from '@wordpress/components';
import { useEvent } from '@wordpress/compose';
import type { Action, Field, RenderModalProps } from '@wordpress/dataviews';
import { Component, useEffect, useMemo, useState } from '@wordpress/element';
import { waitForScripts } from '@wordpress/routes-admin-app';
import type { ComponentType, ReactNode } from 'react';
import type { ListField, PostRecord, Screen } from './types';

/** A row of a list, with the item as the REST API has it. */
interface Item {
	record: PostRecord | null;
}

/**
 * The JavaScript of a field or an action, which the script module of a plugin has
 * by its name.
 */
type Parts = Record< string, any >;

type Registry = Record< string, ( store: string ) => any > & {
	subscribe: ( listener: () => void ) => () => void;
};

/** The stores of WordPress. They are only on the page when a plugin needs them. */
const getRegistry = () =>
	( window as unknown as { wp: { data: Registry } } ).wp.data;

class CellBoundary extends Component<
	{ children: ReactNode },
	{ hasError: boolean }
> {
	state = { hasError: false };

	static getDerivedStateFromError() {
		return { hasError: true };
	}

	render() {
		return this.state.hasError ? null : this.props.children;
	}
}

/**
 * Loads the script modules of plugins, after the list is there.
 *
 * @param modules Their IDs.
 * @return The parts by the name of the field or the action, and undefined before they
 *         are there.
 */
function useParts( modules: string[] ): Record< string, Parts > | undefined {
	const [ parts, setParts ] = useState< Record< string, Parts > >();
	const key = modules.join( '\n' );
	useEffect( () => {
		if ( ! key ) {
			return;
		}
		let isCurrent = true;
		void waitForScripts() // The import map is at the end of the page.
			.then( () =>
				Promise.all(
					key.split( '\n' ).map( ( id ) =>
						import(
							/* webpackIgnore: true */ /* @vite-ignore */ id
						).catch( ( error: unknown ) => {
							// eslint-disable-next-line no-console
							console.error( error );
						} )
					)
				)
			)
			.then( ( loaded ) => {
				if ( isCurrent ) {
					// A later module changes the parts of an earlier one.
					const all: Record< string, Parts > = {};
					for ( const module of loaded ) {
						for ( const name in module?.default ) {
							all[ name ] = {
								...all[ name ],
								...module.default[ name ],
							};
						}
					}
					setParts( all );
				}
			} );
		return () => {
			isCurrent = false;
		};
	}, [ key ] );
	return parts;
}

/**
 * Returns the text for the value of a field.
 *
 * @param value    The value.
 * @param elements The names of the values.
 */
function getValueText( value: any, elements: ListField[ 'elements' ] ): string {
	if ( Array.isArray( value ) ) {
		return value
			.map( ( part ) => getValueText( part, elements ) )
			.join( ', ' );
	}
	const text = value?.raw ?? value;
	return String(
		elements?.find( ( element ) => element.value === text )?.label ??
			text ??
			''
	);
}

/**
 * The cell of a field that a plugin registered.
 *
 * @param props
 * @param props.item   The post.
 * @param props.config What the server knows about the field.
 * @param props.parts  Its JavaScript.
 */
function PluginCell( {
	item: { record },
	config,
	parts,
}: {
	item: Item;
	config: ListField;
	parts?: Parts;
} ) {
	if ( ! record ) {
		return null;
	}
	const { registered, ...field } = config;
	const normalized = {
		...field,
		getValue: ( { item }: { item: PostRecord } ) => item[ field.id ],
		...parts,
	};
	if ( parts?.render ) {
		const Render = parts.render as ComponentType< any >;
		return <Render item={ record } field={ normalized } />;
	}
	// The JavaScript may have more to say about the value.
	return parts || ! registered?.length
		? getValueText(
				normalized.getValue( { item: record } ),
				field.elements
			)
		: null;
}

const getRecords = ( items: Item[] ) =>
	items.flatMap( ( { record } ) => record ?? [] );

function isEligible( parts: Parts, { record }: Item ) {
	try {
		return !! record && ( parts.isEligible?.( record ) ?? true );
	} catch ( error ) {
		// eslint-disable-next-line no-console
		console.error( error );
		return false;
	}
}

/**
 * Prepares the fields and actions that plugins register by name. Their script modules
 * load after the list is there, so they do not delay it.
 *
 * @param options
 * @param options.screen    The data of the screen.
 * @param options.onChange  Called when an action may have changed posts.
 * @param options.onMessage Gets the messages that plugins show.
 * @return What the list and its header get from plugins.
 */
export function useRegisteredParts< T extends Item >( {
	screen,
	onChange: onChangeProp,
	onMessage: onMessageProp,
}: {
	screen: Pick< Screen, 'fields' | 'pluginActions' >;
	onChange: () => void;
	onMessage: ( message: string ) => void;
} ) {
	const { fields, pluginActions } = screen;
	const modules = useMemo(
		() => [
			...new Set( [
				...fields.flatMap( ( { registered } ) => registered ?? [] ),
				...pluginActions.flatMap( ( action ) => action.modules ),
			] ),
		],
		[ fields, pluginActions ]
	);
	const parts = useParts( modules );
	const [ headerAction, setHeaderAction ] = useState< string >();
	const onChange = useEvent( onChangeProp );
	const onMessage = useEvent( onMessageProp );

	// Plugins show messages with a store.
	useEffect( () => {
		if ( ! parts ) {
			return;
		}
		const { subscribe, select, dispatch } = getRegistry();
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
	}, [ parts, onMessage ] );

	// The server sends the same ones with each answer. New fields would replace all of their cells.
	const configs = JSON.stringify(
		fields.filter( ( { registered } ) => registered )
	);
	const pluginFields = useMemo(
		() =>
			( JSON.parse( configs ) as ListField[] ).map(
				( config ): Field< T > => ( {
					id: config.id,
					render: ( { item } ) => (
						<CellBoundary>
							<PluginCell
								item={ item }
								config={ config }
								parts={ parts?.[ config.id ] }
							/>
						</CellBoundary>
					),
				} )
			),
		[ configs, parts ]
	);

	const listActions = useMemo( () => {
		const run = async ( action: Parts, items: T[] ) => {
			try {
				await action.callback( getRecords( items ), {
					registry: getRegistry(),
					onActionPerformed: () => {},
				} );
			} catch ( error ) {
				// eslint-disable-next-line no-console
				console.error( error );
			}
			onChange();
		};
		return pluginActions.flatMap( ( config ): Action< T >[] => {
			const { modules: _, context, ...definition } = config;
			const part = parts?.[ config.id ];
			if (
				context === 'page-header' ||
				! ( part?.callback || part?.RenderModal )
			) {
				return [];
			}
			const { RenderModal, callback, label, ...action } = {
				...definition,
				...part,
			} as Parts;
			const base = {
				...action,
				id: config.id,
				label:
					typeof label === 'function'
						? ( items: T[] ) => label( getRecords( items ) )
						: label,
				isEligible: ( item: T ) => isEligible( part, item ),
			};
			return [
				RenderModal
					? {
							...base,
							modalHeader:
								typeof action.modalHeader === 'function'
									? ( items: T[] ) =>
											action.modalHeader(
												getRecords( items )
											)
									: action.modalHeader,
							RenderModal: ( {
								items,
								closeModal,
							}: RenderModalProps< T > ) => (
								<RenderModal
									items={ getRecords( items ) }
									closeModal={ closeModal }
									onActionPerformed={ () => onChange() }
								/>
							),
						}
					: {
							...base,
							callback: ( items: T[] ) => run( part, items ),
						},
			] as Action< T >[];
		} );
	}, [ pluginActions, parts, onChange ] );

	// The buttons are there before their code is.
	const headerActions = pluginActions
		.filter( ( { context } ) => context === 'page-header' )
		.map( ( { id, label, isPrimary } ) => ( {
			id,
			label,
			isPrimary: !! isPrimary,
			disabled: ! parts?.[ id ],
			onClick: () => {
				const part = parts?.[ id ];
				if ( part?.RenderModal ) {
					setHeaderAction( id );
				} else {
					part?.callback?.( [], { registry: getRegistry() } );
				}
			},
		} ) );

	const open = headerAction ? parts?.[ headerAction ] : undefined;
	const close = () => setHeaderAction( undefined );
	const heading =
		open?.modalHeader ??
		pluginActions.find( ( { id } ) => id === headerAction )?.label;
	return {
		fields: pluginFields,
		actions: listActions,
		headerActions,
		modal: open && (
			<Modal
				title={
					typeof heading === 'function' ? heading( [] ) : heading
				}
				__experimentalHideHeader={ !! open.hideModalHeader }
				focusOnMount={ open.modalFocusOnMount ?? true }
				size={ open.modalSize ?? 'medium' }
				onRequestClose={ close }
			>
				<open.RenderModal
					items={ [] }
					closeModal={ close }
					onActionPerformed={ () => onChange() }
				/>
			</Modal>
		),
	};
}
