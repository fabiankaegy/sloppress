'use client';

import { speak } from '@wordpress/a11y';
import { Button as WCButton, Modal } from '@wordpress/components';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { plus } from '@wordpress/icons';
import {
	AdminScreen,
	postAjax,
	useAdminScreen,
	useOptimisticState,
} from '@wordpress/routes-admin-app';
import { Text } from '@wordpress/ui';
import { ActionDialog } from '../action-dialog';
import { PluginSections, Section } from '../tools/section';
import type { ToolProps } from '../tools/types';
import { AddWidgetDialog } from './add-widget-dialog';
import {
	changeWidgets,
	getOrderRequest,
	getPlace,
	type WidgetsChange,
} from './changes';
import { dragWidget } from './drag-widget';
import type { AvailableWidget, WidgetArea, Widgets } from './types';
import { WidgetCard, type WidgetAction } from './widget-card';
import {
	announce,
	createWidget,
	getSaveRequest,
	setOpen,
	showSavedForm,
} from './widget-element';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import '../content.css';
import '../forms.css';
import '../tools/style.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

const INACTIVE = 'wp_inactive_widgets';

/** What someone has to confirm. */
type Question = { type: 'delete'; id: string } | { type: 'clear' };

/**
 * The widgets of a theme that has no blocks for them. The app draws the areas, and the
 * settings of a widget are the form that WordPress printed.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   The areas and the widgets.
 */
export function WidgetsScreen( { screen, tool }: ToolProps< Widgets > ) {
	const admin = useAdminScreen( screen );
	const { change, showMessage } = admin;
	const [ state, changeState ] = useOptimisticState(
		admin,
		tool as Widgets,
		changeWidgets< Widgets >
	);
	const { areas, widgets } = state;
	// What the next request saves, before React has shown the last change.
	const latestRef = useRef( state );
	useEffect( () => {
		latestRef.current = state;
	}, [ state ] );

	const board = useRef< HTMLDivElement >( null );
	const [ elements ] = useState( () => new Map< string, HTMLElement >() );
	const [ openIds, setOpenIds ] = useState< string[] >( [] );
	const [ changedIds, setChangedIds ] = useState< string[] >( [] );
	const [ busyIds, setBusyIds ] = useState< string[] >( [] );
	const [ addingTo, setAddingTo ] = useState< WidgetArea >();
	const [ question, setQuestion ] = useState< Question >();
	const [ newId, setNewId ] = useState< string >();
	/** The numbers of the next widgets, and those that there can only be one of. */
	const [ added, setAdded ] = useState< Record< string, number > >( {} );

	// The server can send new ones, such as when the user comes back.
	const getElement = ( id: string ) => {
		let element = elements.get( id );
		if ( ! element?.isConnected ) {
			element =
				board.current!.querySelector< HTMLElement >(
					`[data-widget="${ CSS.escape( id ) }"] .widget`
				) ?? undefined;
			if ( element ) {
				elements.set( id, element );
			}
		}
		return element;
	};
	const getLabel = ( id: string ) => {
		const { name, title } = widgets[ id ];
		return title ? `${ name }: ${ title }` : name;
	};
	const without = ( ids: string[], id: string ) =>
		ids.filter( ( other ) => other !== id );

	const toggle = ( id: string, isOpen: boolean ) => {
		const element = getElement( id );
		if ( ! element ) {
			// Someone came back, and the new version of the screen is on its way.
			return;
		}
		setOpenIds( ( ids ) =>
			isOpen ? [ ...without( ids, id ), id ] : without( ids, id )
		);
		setOpen( element, isOpen );
	};

	/**
	 * Changes where a widget is, and saves the order of all.
	 *
	 * @param widgetsChange The change.
	 * @param options
	 * @param options.first What has to happen before that.
	 * @param options.done  Returns what to say then.
	 */
	const save = (
		widgetsChange: WidgetsChange,
		{
			first,
			done,
		}: {
			first?: () => Promise< unknown >;
			done?: () => Parameters< typeof showMessage >[ 0 ];
		} = {}
	) => {
		latestRef.current = changeWidgets( latestRef.current, widgetsChange );
		const request = getOrderRequest( latestRef.current.areas, tool.nonce );
		changeState( widgetsChange, async () => {
			await first?.();
			await postAjax( request );
			const message = done?.();
			if ( message ) {
				showMessage( message );
			}
		} );
	};

	const move = ( id: string, areaId: string, index: number ) => {
		const from = getPlace( latestRef.current, id );
		if ( ! from || ( from.areaId === areaId && from.index === index ) ) {
			return;
		}
		// It goes along to the other area.
		getElement( id );
		save( { type: 'place', id, areaId, index } );
		speak(
			sprintf(
				/* translators: 1: The name of a widget. 2: The name of a widget area. 3: The place in the area. */
				__( '%1$s is in %2$s now, at place %3$d.' ),
				getLabel( id ),
				areas.find( ( area ) => area.id === areaId )!.name,
				index + 1
			)
		);
	};

	const deactivate = ( id: string ) => {
		const from = getPlace( latestRef.current, id )!;
		toggle( id, false );
		save(
			{ type: 'place', id, areaId: INACTIVE, index: 0 },
			{
				done: () => ( {
					content: sprintf(
						/* translators: %s: The name of a widget. */
						__( 'Deactivated %s. It keeps its settings.' ),
						getLabel( id )
					),
					actions: [
						{
							label: __( 'Undo' ),
							onClick: () => move( id, from.areaId, from.index ),
						},
					],
				} ),
			}
		);
	};

	const add = ( widget: AvailableWidget, area: WidgetArea ) => {
		const number =
			widget.number === null
				? null
				: ( added[ widget.id ] ?? widget.number );
		const { id, element } = createWidget( { ...widget, number } );
		elements.set( id, element );
		setAdded( { ...added, [ widget.id ]: ( number ?? 0 ) + 1 } );
		setAddingTo( undefined );
		setNewId( id );
		const { name, title, hasOptions } = widget;
		const { length } = latestRef.current.areas.find(
			( other ) => other.id === area.id
		)!.widgets;
		save(
			{
				type: 'place',
				id,
				areaId: area.id,
				index: length,
				info: { name, title, hasOptions },
			},
			{
				first: async () => {
					await postAjax(
						getSaveRequest( element, area.id, tool.nonce )
					);
					element.querySelector< HTMLInputElement >(
						'.add_new'
					)!.value = '';
				},
			}
		);
	};
	// Its scripts need it on the page.
	const isNewThere = !! newId && !! getPlace( state, newId );
	useEffect( () => {
		if ( ! isNewThere ) {
			return;
		}
		const element = elements.get( newId )!;
		announce( 'widget-added', element );
		setOpenIds( ( ids ) => [ ...ids, newId ] );
		setOpen( element, true );
		setNewId( undefined );
		window.requestAnimationFrame( () => {
			element
				.closest( '[data-widget]' )
				?.scrollIntoView( { block: 'nearest', behavior: 'smooth' } );
			element
				.querySelector< HTMLElement >(
					'.widget-content :is(input:not([type="hidden"]), select, textarea, button)'
				)
				?.focus( { preventScroll: true } );
		} );
	}, [ isNewThere, newId, elements ] );

	const saveSettings = ( id: string ) => {
		const element = getElement( id )!;
		if ( ! element.querySelector( 'form' )!.reportValidity() ) {
			return;
		}
		const { areaId } = getPlace( latestRef.current, id )!;
		const request = getSaveRequest( element, areaId, tool.nonce );
		setBusyIds( ( ids ) => [ ...ids, id ] );
		change( async () => {
			try {
				const html = await postAjax( request );
				const title = showSavedForm( element, html );
				setChangedIds( ( ids ) => without( ids, id ) );
				if ( title !== latestRef.current.widgets[ id ].title ) {
					changeState(
						{ type: 'rename', id, title },
						async () => {}
					);
				}
			} finally {
				setBusyIds( ( ids ) => without( ids, id ) );
			}
			return __( 'Widget saved.' );
		} );
	};

	const remove = ( ids: string[], request: () => Promise< unknown > ) => {
		ids.forEach( ( id ) => {
			setOpenIds( ( open ) => without( open, id ) );
			setChangedIds( ( changed ) => without( changed, id ) );
		} );
		save( { type: 'remove', ids }, { first: request } );
	};

	// The scripts of widgets change fields too, and say it with these events.
	useEffect( () => {
		const element = board.current!;
		const onInput = ( { target }: Event ) => {
			const widget =
				( target as Element ).closest( '.widget-inside' ) &&
				( target as Element ).closest< HTMLElement >( '[data-widget]' );
			if ( widget ) {
				const id = widget.dataset.widget!;
				setChangedIds( ( ids ) =>
					ids.includes( id ) ? ids : [ ...ids, id ]
				);
			}
		};
		// jQuery does not send events of its own to other listeners.
		const $ = ( window as any ).jQuery?.( element );
		$?.on( 'input change', onInput );
		return () => $?.off( 'input change', onInput );
	}, [] );
	useEffect( () => {
		if ( ! changedIds.length ) {
			return undefined;
		}
		const onBeforeUnload = ( event: Event ) => event.preventDefault();
		window.addEventListener( 'beforeunload', onBeforeUnload );
		return () =>
			window.removeEventListener( 'beforeunload', onBeforeUnload );
	}, [ changedIds ] );

	const targets = useMemo(
		() => areas.filter( ( { kind } ) => kind === 'theme' ),
		[ areas ]
	);
	const getGroups = ( id: string, area: WidgetArea, index: number ) => {
		const others = targets.filter( ( other ) => other.id !== area.id );
		const last: WidgetAction[] = [];
		if ( area.kind !== 'inactive' ) {
			last.push( {
				label: __( 'Deactivate' ),
				onClick: () => deactivate( id ),
			} );
		}
		last.push( {
			label: __( 'Delete' ),
			isDestructive: true,
			onClick: () => setQuestion( { type: 'delete', id } ),
		} );
		return [
			{
				actions: [
					{
						label: __( 'Move up' ),
						isDisabled: index === 0,
						onClick: () => move( id, area.id, index - 1 ),
					},
					{
						label: __( 'Move down' ),
						isDisabled: index === area.widgets.length - 1,
						onClick: () => move( id, area.id, index + 1 ),
					},
				],
			},
			...( others.length
				? [
						{
							label: __( 'Move to' ),
							actions: others.map( ( other ) => ( {
								label: other.name,
								onClick: () =>
									move( id, other.id, other.widgets.length ),
							} ) ),
						},
					]
				: [] ),
			{ actions: last },
		];
	};

	const inactive = areas.find( ( { kind } ) => kind === 'inactive' );
	return (
		<AdminScreen admin={ admin }>
			<div ref={ board } className="admin-app__sections">
				{ areas.map( ( area ) => (
					<Section
						key={ area.id }
						title={ area.name }
						description={
							area.description && (
								<span
									dangerouslySetInnerHTML={ {
										__html: area.description,
									} }
								/>
							)
						}
					>
						{ /* The scripts of widgets look for these classes. */ }
						<div
							className={ `widgets-holder-wrap admin-app__widget-area ${
								area.kind === 'inactive'
									? 'inactive-sidebar'
									: ''
							}`.trim() }
						>
							<div
								id={ area.id }
								className="widgets-sortables"
								data-closed={
									area.kind === 'orphaned' ? '' : undefined
								}
							>
								{ area.widgets.map( ( id, index ) => (
									<WidgetCard
										key={ id }
										id={ id }
										info={ widgets[ id ] }
										html={
											screen.parts?.[
												`widget-${ id }`
											] ?? ''
										}
										elements={ elements }
										isOpen={ openIds.includes( id ) }
										isChanged={ changedIds.includes( id ) }
										isBusy={ busyIds.includes( id ) }
										getGroups={ () =>
											getGroups( id, area, index )
										}
										onToggle={ () =>
											toggle(
												id,
												! openIds.includes( id )
											)
										}
										onSave={ () => saveSettings( id ) }
										onDragStart={ ( event ) => {
											const target =
												event.target as Element;
											if (
												event.button === 0 &&
												! target.closest(
													'.components-dropdown'
												) &&
												// A finger on the title scrolls.
												( event.pointerType ===
													'mouse' ||
													target.closest(
														'.admin-app__widget-handle'
													) )
											) {
												dragWidget(
													event.nativeEvent,
													board.current!,
													( areaId, place ) =>
														move(
															id,
															areaId,
															place
														)
												);
											}
										} }
									/>
								) ) }
							</div>
							{ ! area.widgets.length && (
								<Text
									render={ <p /> }
									className="admin-app__hint"
								>
									{ area.kind === 'theme'
										? __( 'No widgets yet.' )
										: __( 'Nothing is here.' ) }
								</Text>
							) }
							{ area.kind === 'theme' && (
								<WCButton
									variant="secondary"
									size="compact"
									icon={ plus }
									aria-label={ sprintf(
										/* translators: %s: The name of a widget area. */
										__( 'Add a widget to %s' ),
										area.name
									) }
									onClick={ () => setAddingTo( area ) }
								>
									{ __( 'Add widget' ) }
								</WCButton>
							) }
							{ area.kind === 'inactive' &&
								area.widgets.length > 0 && (
									<WCButton
										variant="tertiary"
										size="compact"
										isDestructive
										onClick={ () =>
											setQuestion( { type: 'clear' } )
										}
									>
										{ __( 'Delete all' ) }
									</WCButton>
								) }
						</div>
					</Section>
				) ) }
				<PluginSections screen={ screen } sections={ tool.sections } />
			</div>
			{ addingTo && (
				<AddWidgetDialog
					areaName={ addingTo.name }
					available={ tool.available.filter(
						( { id, number, isUsed } ) =>
							number !== null ||
							! ( isUsed || getPlace( state, id ) )
					) }
					onAdd={ ( widget ) => add( widget, addingTo ) }
					onClose={ () => setAddingTo( undefined ) }
				/>
			) }
			{ question && (
				<Modal
					title={
						question.type === 'delete'
							? sprintf(
									/* translators: %s: The name of a widget. */
									__( 'Delete %s?' ),
									getLabel( question.id )
								)
							: __( 'Delete all inactive widgets?' )
					}
					size="small"
					onRequestClose={ () => setQuestion( undefined ) }
				>
					<ActionDialog
						label={ __( 'Delete' ) }
						isDestructive
						closeModal={ () => setQuestion( undefined ) }
						onConfirm={ () => {
							if ( question.type === 'clear' ) {
								remove( inactive!.widgets, () =>
									postAjax( {
										action: 'delete-inactive-widgets',
										removeinactivewidgets:
											tool.inactiveNonce,
									} )
								);
								return;
							}
							const { id } = question;
							const request = {
								action: 'save-widget',
								savewidgets: tool.nonce,
								delete_widget: 1,
								sidebar: getPlace( state, id )!.areaId,
								'widget-id': id,
								id_base:
									getElement(
										id
									)?.querySelector< HTMLInputElement >(
										'.id_base'
									)?.value ?? id.replace( /-\d+$/, '' ),
							};
							remove( [ id ], () => postAjax( request ) );
						} }
					>
						<Text>
							{ __(
								'The settings are deleted too. This cannot be undone.'
							) }
						</Text>
					</ActionDialog>
				</Modal>
			) }
		</AdminScreen>
	);
}
