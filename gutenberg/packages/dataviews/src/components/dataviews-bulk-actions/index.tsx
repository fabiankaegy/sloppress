import { __, _n, sprintf } from '@wordpress/i18n';
import { useMemo, useState, useContext } from '@wordpress/element';
import { useRegistry } from '@wordpress/data';
import { closeSmall, chevronDown } from '@wordpress/icons';
import { useViewportMatch } from '@wordpress/compose';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components -- Intentional early adoption of Button, pending WordPress/gutenberg#76135.
	Button,
	Checkbox,
	Field,
	// eslint-disable-next-line @wordpress/use-recommended-components -- Intentional early adoption of IconButton, pending WordPress/gutenberg#76135.
	IconButton,
	// eslint-disable-next-line @wordpress/use-recommended-components -- Intentional early adoption of Menu, pending WordPress/gutenberg#76135.
	Menu,
	Stack,
} from '@wordpress/ui';
import DataViewsContext from '../dataviews-context';
import { ActionModal } from '../dataviews-item-actions';
import type { Action, ActionModal as ActionModalType } from '../../types';
import type { SetSelection } from '../../types/private';
import type { ActionTriggerProps } from '../dataviews-item-actions';
import getFooterMessage from '../../utils/get-footer-message';
import getActionLabel from '../../utils/get-action-label';

export function hasAPossibleBulkAction< Item >(
	actions: Action< Item >[],
	item: Item
) {
	return actions.some(
		( action ) =>
			action.supportsBulk &&
			( ! action.isEligible || action.isEligible( item ) )
	);
}

export function useHasAPossibleBulkAction< Item >(
	actions: Action< Item >[],
	item: Item
) {
	return useMemo(
		() => hasAPossibleBulkAction( actions, item ),
		[ actions, item ]
	);
}

export function useSomeItemHasAPossibleBulkAction< Item >(
	actions: Action< Item >[],
	data: Item[]
) {
	return useMemo(
		() => data.some( ( item ) => hasAPossibleBulkAction( actions, item ) ),
		[ actions, data ]
	);
}

interface BulkSelectionCheckboxProps< Item > {
	selection: string[];
	onChangeSelection: SetSelection;
	data: Item[];
	actions: Action< Item >[];
	getItemId: ( item: Item ) => string;
	disableSelectAll?: boolean;
	checkboxRef?: React.Ref< HTMLSpanElement >;
	onClear?: () => void;
	onSelect?: () => void;
}

export function BulkSelectionCheckbox< Item >( {
	selection,
	onChangeSelection,
	data,
	actions,
	getItemId,
	disableSelectAll = false,
	checkboxRef,
	onClear,
	onSelect,
}: BulkSelectionCheckboxProps< Item > ) {
	const selectableItems = useMemo( () => {
		return data.filter( ( item ) => {
			return actions.some(
				( action ) =>
					action.supportsBulk &&
					( ! action.isEligible || action.isEligible( item ) )
			);
		} );
	}, [ data, actions ] );
	const selectedItems = data.filter(
		( item ) =>
			selection.includes( getItemId( item ) ) &&
			selectableItems.includes( item )
	);
	const hasSelection = selection.length > 0;
	const areAllSelected = selectedItems.length === selectableItems.length;

	if ( disableSelectAll ) {
		return (
			<Checkbox
				ref={ checkboxRef }
				checked={ hasSelection }
				disabled={ ! hasSelection }
				onCheckedChange={ () => {
					onClear?.();
					onChangeSelection( [] );
				} }
				aria-label={ __( 'Deselect all' ) }
			/>
		);
	}

	return (
		<Checkbox
			ref={ checkboxRef }
			checked={ areAllSelected }
			indeterminate={ ! areAllSelected && !! selectedItems.length }
			onCheckedChange={ () => {
				if ( areAllSelected ) {
					onClear?.();
					onChangeSelection( [] );
				} else {
					onSelect?.();
					onChangeSelection(
						selectableItems.map( ( item ) => getItemId( item ) )
					);
				}
			} }
			aria-label={
				areAllSelected ? __( 'Deselect all' ) : __( 'Select all' )
			}
		/>
	);
}

interface ActionButtonProps< Item > {
	action: Action< Item >;
	selectedItems: Item[];
	actionInProgress: string | null;
	onAction: ( action: Action< Item >, items: Item[] ) => void;
	isMenuItem?: boolean;
}

interface ToolbarContentProps< Item > {
	selection: string[];
	onChangeSelection: SetSelection;
	data: Item[];
	actions: Action< Item >[];
	getItemId: ( item: Item ) => string;
	isInfiniteScroll: boolean;
	selectionCheckboxRef?: React.Ref< HTMLSpanElement >;
	onActionInProgressChange?: ( inProgress: boolean ) => void;
	onClearSelection?: () => void;
}

function ActionTrigger< Item >( {
	action,
	onClick,
	isBusy,
	items,
}: ActionTriggerProps< Item > ) {
	const label = getActionLabel( action, items );

	return (
		<Button
			variant="outline"
			tone="neutral"
			size="compact"
			disabled={ !! action.disabled || isBusy }
			loading={ isBusy }
			onClick={ onClick }
			aria-haspopup={ 'RenderModal' in action ? 'dialog' : undefined }
		>
			{ label }
		</Button>
	);
}

const EMPTY_ARRAY: [] = [];

function ActionButton< Item >( {
	action,
	selectedItems,
	actionInProgress,
	onAction,
	isMenuItem,
}: ActionButtonProps< Item > ) {
	const selectedEligibleItems = useMemo(
		() =>
			selectedItems.filter(
				( item ) => ! action.isEligible || action.isEligible( item )
			),
		[ action, selectedItems ]
	);
	const onClick = () => {
		onAction( action, selectedEligibleItems );
	};
	const isBusy = actionInProgress === action.id;
	if ( isMenuItem ) {
		return (
			<Menu.Item
				onClick={ onClick }
				disabled={ !! action.disabled || isBusy }
				aria-haspopup={ 'RenderModal' in action ? 'dialog' : undefined }
			>
				<Menu.ItemLabel>
					{ getActionLabel( action, selectedEligibleItems, 'menu' ) }
				</Menu.ItemLabel>
			</Menu.Item>
		);
	}
	return (
		<ActionTrigger
			action={ action }
			onClick={ onClick }
			items={ selectedEligibleItems }
			isBusy={ isBusy }
		/>
	);
}

function renderBulkActionsContent< Item >(
	data: Item[],
	actions: Action< Item >[],
	getItemId: ( item: Item ) => string,
	isInfiniteScroll: boolean,
	selection: string[],
	actionsToShow: Action< Item >[],
	selectedItems: Item[],
	actionInProgress: string | null,
	onAction: ( action: Action< Item >, items: Item[] ) => void,
	onChangeSelection: SetSelection,
	totalItems: number,
	isMobile: boolean,
	isSelectingAll: boolean,
	onSelectAll?: () => void,
	selectionCheckboxRef?: React.Ref< HTMLSpanElement >,
	onClearSelection?: () => void
) {
	const clearSelection = selectedItems.length > 0 && (
		<IconButton
			className="dataviews-bulk-actions__clear"
			variant="minimal"
			tone="neutral"
			size="compact"
			icon={ closeSmall }
			label={ __( 'Cancel' ) }
			disabled={ !! actionInProgress }
			focusableWhenDisabled={ false }
			onClick={ () => {
				onClearSelection?.();
				onChangeSelection( EMPTY_ARRAY );
			} }
		/>
	);
	const renderActions = ( isMenuItem = false ) =>
		actionsToShow.map( ( action ) => (
			<ActionButton
				key={ action.id }
				action={ action }
				selectedItems={ selectedItems }
				actionInProgress={ actionInProgress }
				onAction={ onAction }
				isMenuItem={ isMenuItem }
			/>
		) );
	return (
		<Stack
			direction="row"
			className="dataviews-bulk-actions"
			gap="md"
			align="center"
			justify="start"
		>
			<Field.Root
				render={ <Stack direction="row" gap="sm" align="center" /> }
			>
				<BulkSelectionCheckbox
					checkboxRef={ selectionCheckboxRef }
					selection={ selection }
					onChangeSelection={ onChangeSelection }
					data={ data }
					actions={ actions }
					getItemId={ getItemId }
					disableSelectAll={ isInfiniteScroll }
					onClear={ onClearSelection }
				/>
				{ ! selection.length && ! isInfiniteScroll && (
					<Field.Label variant="plain">
						{ __( 'Select all' ) }
					</Field.Label>
				) }
			</Field.Root>
			{ !! selection.length && (
				<Menu.Root>
					<Menu.Trigger
						disabled={ !! actionInProgress }
						render={
							<Button
								className="dataviews-bulk-actions-footer__item-count"
								variant="minimal"
								tone="neutral"
								size="compact"
								loading={ isSelectingAll }
							>
								{ getFooterMessage(
									selection.length,
									data.length,
									totalItems,
									isInfiniteScroll
								) }
								<Button.Icon icon={ chevronDown } />
							</Button>
						}
					/>
					<Menu.Popup
						positioner={ <Menu.Positioner align="start" /> }
					>
						<Menu.Group>
							{ ! isInfiniteScroll && (
								<Menu.Item
									onClick={ () =>
										onChangeSelection(
											data
												.filter( ( item ) =>
													hasAPossibleBulkAction(
														actions,
														item
													)
												)
												.map( getItemId )
										)
									}
								>
									<Menu.ItemLabel>
										{ __( 'Select all on this page' ) }
									</Menu.ItemLabel>
								</Menu.Item>
							) }
							{ onSelectAll && (
								<Menu.Item onClick={ onSelectAll }>
									<Menu.ItemLabel>
										{ sprintf(
											/* translators: %s: formatted number of items, on all pages. */
											_n(
												'Select all %s item',
												'Select all %s items',
												totalItems
											),
											totalItems.toLocaleString()
										) }
									</Menu.ItemLabel>
								</Menu.Item>
							) }
							<Menu.Item
								onClick={ () => {
									onClearSelection?.();
									onChangeSelection( EMPTY_ARRAY );
								} }
							>
								<Menu.ItemLabel>
									{ __( 'Select none' ) }
								</Menu.ItemLabel>
							</Menu.Item>
						</Menu.Group>
					</Menu.Popup>
				</Menu.Root>
			) }
			<Stack
				direction="row"
				className="dataviews-bulk-actions__actions"
				gap="md"
				justify="start"
			>
				{ isMobile
					? actionsToShow.length > 0 && (
							<Menu.Root>
								<Menu.Trigger
									disabled={ !! actionInProgress }
									render={
										<Button
											variant="outline"
											tone="neutral"
											size="compact"
											loading={ !! actionInProgress }
										>
											{ __( 'Actions' ) }
											<Button.Icon icon={ chevronDown } />
										</Button>
									}
								/>
								<Menu.Popup>
									<Menu.Group>
										{ renderActions( true ) }
									</Menu.Group>
								</Menu.Popup>
							</Menu.Root>
						)
					: renderActions() }
			</Stack>
			{ clearSelection }
		</Stack>
	);
}

function BulkActionsContent< Item >( {
	selection,
	actions,
	onChangeSelection,
	data,
	getItemId,
	isInfiniteScroll,
	selectionCheckboxRef,
	onActionInProgressChange,
	onClearSelection,
}: ToolbarContentProps< Item > ) {
	const { paginationInfo, allItems, selectAllItems } =
		useContext( DataViewsContext );
	const [ isSelectingAll, setIsSelectingAll ] = useState( false );
	const onSelectAll = async () => {
		setIsSelectingAll( true );
		try {
			await selectAllItems?.();
		} catch ( error ) {
			// The selection stays as it is.
			// eslint-disable-next-line no-console
			console.error( error );
		} finally {
			setIsSelectingAll( false );
		}
	};
	const [ pendingContent, setPendingContent ] =
		useState< React.JSX.Element >();
	const registry = useRegistry();
	const [ activeModal, setActiveModal ] = useState< {
		action: ActionModalType< Item >;
		items: Item[];
	} | null >( null );
	const onAction = async ( action: Action< Item >, items: Item[] ) => {
		if ( 'RenderModal' in action ) {
			setActiveModal( { action, items } );
			return;
		}
		setPendingContent( renderContent( action.id ) );
		onActionInProgressChange?.( true );
		try {
			await action.callback( items, { registry } );
		} finally {
			setPendingContent( undefined );
			onActionInProgressChange?.( false );
		}
	};
	const isMobile = useViewportMatch( 'medium', '<' );

	const bulkActions = useMemo(
		() => actions.filter( ( action ) => action.supportsBulk ),
		[ actions ]
	);
	const selectedItems = useMemo( () => {
		const ids = new Set( selection );
		return ( ( allItems ?? data ) as Item[] ).filter(
			( item ) =>
				ids.has( getItemId( item ) ) &&
				hasAPossibleBulkAction( bulkActions, item )
		);
	}, [ selection, data, allItems, getItemId, bulkActions ] );

	const actionsToShow = useMemo(
		() =>
			actions.filter( ( action ) => {
				return (
					action.supportsBulk &&
					selectedItems.some(
						( item ) =>
							! action.isEligible || action.isEligible( item )
					)
				);
			} ),
		[ actions, selectedItems ]
	);
	const renderContent = ( actionInProgress: string | null ) =>
		renderBulkActionsContent(
			data,
			actions,
			getItemId,
			isInfiniteScroll,
			selection,
			actionsToShow,
			selectedItems,
			actionInProgress,
			onAction,
			onChangeSelection,
			paginationInfo.totalItems,
			isMobile,
			isSelectingAll,
			selectAllItems &&
				! isInfiniteScroll &&
				paginationInfo.totalPages > 1
				? onSelectAll
				: undefined,
			selectionCheckboxRef,
			onClearSelection
		);
	return (
		<>
			{ pendingContent ?? renderContent( null ) }
			{ activeModal && (
				<ActionModal
					action={ activeModal.action }
					items={ activeModal.items }
					closeModal={ () => setActiveModal( null ) }
				/>
			) }
		</>
	);
}

interface BulkActionToolbarProps {
	selectionCheckboxRef?: React.Ref< HTMLSpanElement >;
	onActionInProgressChange?: ( inProgress: boolean ) => void;
	onClearSelection?: () => void;
}

export function BulkActionToolbar( {
	selectionCheckboxRef,
	onActionInProgressChange,
	onClearSelection,
}: BulkActionToolbarProps = {} ) {
	const {
		data,
		selection,
		actions = EMPTY_ARRAY,
		onChangeSelection,
		getItemId,
		view,
	} = useContext( DataViewsContext );
	return (
		<BulkActionsContent
			selectionCheckboxRef={ selectionCheckboxRef }
			onActionInProgressChange={ onActionInProgressChange }
			onClearSelection={ onClearSelection }
			selection={ selection }
			onChangeSelection={ onChangeSelection }
			data={ data }
			actions={ actions }
			getItemId={ getItemId }
			isInfiniteScroll={ !! view.infiniteScrollEnabled }
		/>
	);
}
