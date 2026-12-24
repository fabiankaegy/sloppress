import type { Field } from '@wordpress/dataviews';
import { __, _x, sprintf } from '@wordpress/i18n';
import { plugins as pluginIcon } from '@wordpress/icons';
import { Icon, Switch } from '@wordpress/ui';
import { followLink, useRun } from '../actions';
import { DomContent, getText } from '../dom';
import type { ListTable, Row } from '../list-table';
import styles from '../style.module.css';
import type { AdminScreen, PluginData } from '../types';
import { runUpdates } from '../updates';

const run =
	( action: 'update' | 'delete' ) => ( items: Row[], screen: AdminScreen ) =>
		runUpdates(
			`${ action }-plugin`,
			items.map( ( { element: { dataset }, actions } ) => ( {
				data: { plugin: dataset.plugin, slug: dataset.slug },
				control: actions[ action ],
			} ) ),
			screen
		);

export const updatePlugins = run( 'update' );
export const deletePlugins = run( 'delete' );

const getData = ( { element }: Row, screen: AdminScreen ) =>
	( screen.data.items?.[ element.dataset.plugin ?? '' ] ?? {} ) as PluginData;

/**
 * Reads the texts and the links of the plugins, which are all in one cell.
 *
 * @param table The list table.
 */
export function preparePlugins( table: ListTable ) {
	table.columns = table.columns.filter( ( { id } ) => id !== 'description' );
	for ( const { cells, note, actions, element } of table.rows ) {
		// The version, the author, and links. The first two are columns here.
		const meta = cells.description?.querySelector(
			'.plugin-version-author-uri'
		);
		const author = meta?.textContent?.split( '|' )[ 1 ];
		for ( const link of meta?.querySelectorAll( 'a' ) ?? [] ) {
			const label = getText( link );
			if ( label && ! author?.includes( label ) ) {
				actions[ `meta-${ label }` ] = link;
			}
		}
		if ( meta ) {
			// Scripts look for the links in the table.
			element.append( meta );
		}

		const toggle = cells[ 'auto-updates' ]?.querySelector< HTMLElement >(
			'a.toggle-auto-update'
		);
		if ( toggle ) {
			actions[ `${ toggle.dataset.wpAction }-auto-update` ] = toggle;
		}
		const update = note?.querySelector< HTMLElement >( 'a.update-link' );
		if ( update ) {
			actions.update = update;
		}
	}
}

/** The switch that turns a plugin on or off, with the icon of the plugin. */
function PluginState( { item, screen }: { item: Row; screen: AdminScreen } ) {
	const { run: start, isBusy } = useRun();
	const { icon } = getData( item, screen );
	const isActive = item.element.classList.contains( 'active' );
	const link = Object.entries( item.actions ).find( ( [ name ] ) =>
		/^(network-)?(de)?activate$/.test( name )
	)?.[ 1 ];
	return (
		<span className={ styles[ 'plugin-state' ] }>
			<Switch
				// It moves right away, and back when the request fails.
				checked={ isActive !== isBusy }
				disabled={ isBusy || ! ( link instanceof HTMLAnchorElement ) }
				aria-label={ sprintf(
					/* translators: %s: The name of a plugin. */
					_x( '%s is active', 'plugin' ),
					getText( item.cells.name?.querySelector( 'strong' ) )
				) }
				onCheckedChange={ () =>
					start( () =>
						followLink( link as HTMLAnchorElement, screen )
					)
				}
			/>
			<span className={ styles[ 'plugin-icon' ] }>
				{ icon ? (
					<img src={ icon } alt="" loading="lazy" />
				) : (
					<Icon icon={ pluginIcon } />
				) }
			</span>
		</span>
	);
}

/** The description, and what WordPress and plugins say about the plugin. */
function PluginDescription( { item }: { item: Row } ) {
	const { cells, note } = item;
	const cell = cells.description;
	const description = cell?.querySelector( '.plugin-description' );
	const hasMore =
		cell && getText( cell ).length > getText( description ).length;
	return (
		<span className={ styles.lines }>
			<span className={ styles[ 'plugin-description' ] }>
				{ getText( description ) }
			</span>
			{ hasMore && (
				<DomContent
					element={ cell }
					className={ styles[ 'plugin-details' ] }
				/>
			) }
			{ note && <DomContent element={ note } /> }
		</span>
	);
}

function getAutoUpdate( { actions, cells }: Row ) {
	if ( actions[ 'disable-auto-update' ] ) {
		return _x( 'On', 'automatic updates' );
	}
	return actions[ 'enable-auto-update' ]
		? _x( 'Off', 'automatic updates' )
		: getText( cells[ 'auto-updates' ] );
}

export function getPluginFields(
	table: ListTable,
	screen: AdminScreen
): Field< Row >[] {
	const plain = { enableSorting: false, filterBy: false as const };
	return [
		{
			...plain,
			id: 'state',
			label: __( 'Active' ),
			enableHiding: false,
			render: ( { item } ) => (
				<PluginState item={ item } screen={ screen } />
			),
		},
		{
			...plain,
			id: 'description',
			label: __( 'Description' ),
			render: PluginDescription,
		},
		{
			...plain,
			id: 'version',
			label: __( 'Version' ),
			getValue: ( { item } ) => getData( item, screen ).version ?? '',
		},
		{
			...plain,
			id: 'author',
			label: __( 'Author' ),
			getValue: ( { item } ) => getData( item, screen ).author ?? '',
			render: ( { item } ) => {
				const { author, authorUrl } = getData( item, screen );
				return authorUrl ? (
					<a href={ authorUrl }>{ author }</a>
				) : (
					<>{ author }</>
				);
			},
		},
		...( table.columns.some( ( { id } ) => id === 'auto-updates' )
			? [
					{
						...plain,
						id: 'auto-updates',
						label: __( 'Automatic updates' ),
						getValue: ( { item }: { item: Row } ) =>
							getAutoUpdate( item ),
					},
				]
			: [] ),
	];
}
