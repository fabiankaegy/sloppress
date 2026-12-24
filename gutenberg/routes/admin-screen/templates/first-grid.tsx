import type { Action, Field, ViewGrid } from '@wordpress/dataviews';
import { useSyncExternalStore } from '@wordpress/element';
import { Badge, Stack } from '@wordpress/ui';
import type { ComponentProps, CSSProperties, ReactElement } from 'react';

const noChanges = () => () => {};

/**
 * Whether React runs in the browser. It is false on the server and for the first render with its
 * HTML, but not when a screen opens later.
 */
export const useIsInBrowser = () =>
	useSyncExternalStore(
		noChanges,
		() => true,
		() => false
	);

/**
 * The value of a field.
 *
 * @param props
 * @param props.item  The item.
 * @param props.field The field.
 */
function Value< Item >( {
	item,
	field,
}: {
	item: Item;
	field: Field< Item >;
} ) {
	if ( field.render ) {
		return <field.render item={ item } field={ field as never } />;
	}
	const value = ( item as Record< string, string | undefined > )[ field.id ];
	const option =
		Array.isArray( field.elements ) &&
		field.elements.find( ( element ) => element.value === value );
	return option ? option.label : value;
}

/**
 * The cards of a grid in the first HTML. `DataViews` has none there, because it measures its width
 * first. These have the same size and the same links, but no previews, which would load twice.
 *
 * @param props
 * @param props.items          The items.
 * @param props.fields         The fields.
 * @param props.actions        The actions. There is room for the checkbox for all items above the
 *                             cards when one of them is for more than one item.
 * @param props.view           The view.
 * @param props.getItemId      Returns the ID of an item.
 * @param props.renderItemLink Renders a link to an item.
 */
export function FirstGrid< Item >( {
	items,
	fields,
	actions,
	view,
	getItemId,
	renderItemLink,
}: {
	items: Item[];
	fields: Field< Item >[];
	actions: Action< Item >[];
	view: ViewGrid;
	getItemId: ( item: Item ) => string;
	renderItemLink: (
		props: { item: Item } & ComponentProps< 'a' >
	) => ReactElement;
} ) {
	const { layout, showDescription = true } = view;
	const find = ( id?: string ) => fields.find( ( field ) => field.id === id );
	const title = find( view.titleField );
	const description = showDescription && find( view.descriptionField );
	const visible = ( view.fields ?? [] ).flatMap( ( id ) => find( id ) ?? [] );
	const isBadge = ( { id }: Field< Item > ) =>
		!! layout?.badgeFields?.includes( id );
	const badges = visible.filter( isBadge );
	const rows = visible.filter( ( field ) => ! isBadge( field ) );
	const isMasonry = layout?.aspectRatio === 'auto';
	const hasBulkActions = actions.some(
		( { supportsBulk, isEligible } ) =>
			supportsBulk && ( ! isEligible || items.some( isEligible ) )
	);
	const grid = (
		<div
			className={ `dataviews-view-grid has-${
				layout?.density ?? 'balanced'
			}-density${ isMasonry ? ' is-masonry' : '' }` }
			style={
				{
					'--wp-dataviews-media-aspect-ratio':
						layout?.aspectRatio ?? '1/1',
					gridTemplateColumns: `repeat( auto-fill, minmax( min( 100%, ${
						layout?.previewSize ?? 230
					}px ), 1fr ) )`,
				} as CSSProperties
			}
		>
			{ items.map( ( item ) => (
				<Stack
					key={ getItemId( item ) }
					direction="column"
					className="dataviews-view-grid__card"
				>
					<div className="dataviews-view-grid__media">
						{ isMasonry && (
							<span
								className="admin-app__template-preview"
								style={ {
									aspectRatio: '16 / 9',
									height: 'auto',
								} }
							/>
						) }
					</div>
					<Stack direction="column" gap="xs">
						<div className="dataviews-view-grid__title-actions">
							{ renderItemLink( {
								item,
								className:
									'dataviews-view-grid__title-field dataviews-title-field dataviews-title-field--clickable',
								children: title && (
									<Value item={ item } field={ title } />
								),
							} ) }
						</div>
						{ description && (
							<Value item={ item } field={ description } />
						) }
						{ badges.length > 0 && (
							<Stack
								direction="row"
								gap="sm"
								className="dataviews-view-grid__badge-fields"
							>
								{ badges.map( ( field ) => (
									// @ts-expect-error `Badge` is text-only, but a field renders whatever its `render` returns.
									<Badge
										key={ field.id }
										className="dataviews-view-grid__field-value"
									>
										<Value item={ item } field={ field } />
									</Badge>
								) ) }
							</Stack>
						) }
						<Stack
							direction="column"
							gap="xs"
							className="dataviews-view-grid__fields"
						>
							{ rows.map( ( field ) => (
								<Stack
									key={ field.id }
									direction="row"
									gap="xs"
									className="dataviews-view-grid__field"
								>
									<div className="dataviews-view-grid__field-name">
										{ field.label }
									</div>
									<div className="dataviews-view-grid__field-value">
										<Value item={ item } field={ field } />
									</div>
								</Stack>
							) ) }
						</Stack>
					</Stack>
				</Stack>
			) ) }
		</div>
	);
	return (
		<div className="admin-app__first-grid">
			{ hasBulkActions && (
				<div className="dataviews-view-grid__bulk-actions-header">
					<div className="dataviews-bulk-actions" />
				</div>
			) }
			{ grid }
		</div>
	);
}
