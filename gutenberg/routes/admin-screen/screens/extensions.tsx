import type { Field } from '@wordpress/dataviews';
import { __, _x, sprintf } from '@wordpress/i18n';
import { brush, plugins as pluginIcon } from '@wordpress/icons';
import { Icon, Switch } from '@wordpress/ui';
import { followLink, useRun } from '../actions';
import { DomContent, getText } from '../dom';
import type { ListTable, Row } from '../list-table';
import styles from '../style.module.css';
import type { AdminScreen, ExtensionData } from '../types';
import { runUpdates } from '../updates';

/** The rows of plugins have their file, and the ones of themes only a slug. */
const isPlugin = ( { element }: Row ) => element.dataset.plugin !== undefined;

const run =
	( action: 'update' | 'delete' ) => ( items: Row[], screen: AdminScreen ) =>
		runUpdates(
			`${ action }-${ isPlugin( items[ 0 ] ) ? 'plugin' : 'theme' }`,
			items.map( ( { element: { dataset }, actions } ) => ( {
				data: { plugin: dataset.plugin, slug: dataset.slug },
				control: actions[ action ],
			} ) ),
			screen
		);

export const updateExtensions = run( 'update' );
export const deleteExtensions = run( 'delete' );

function getData( { element }: Row, screen: AdminScreen ) {
	const id = element.dataset.plugin ?? element.dataset.slug ?? '';
	return ( screen.data.items?.[ id ] ?? {} ) as ExtensionData;
}

/**
 * Reads the texts and the links of plugins or themes, which are all in one cell.
 *
 * @param table The list table.
 */
export function prepareExtensions( table: ListTable ) {
	table.columns = table.columns.filter( ( { id } ) => id !== 'description' );
	for ( const { cells, note, actions, element } of table.rows ) {
		// The version, the author, and links. The first two are columns here.
		const meta = cells.description?.querySelector(
			'.plugin-version-author-uri, .theme-version-author-uri'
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

function getSwitchLabel( item: Row ) {
	const name = getText( item.cells.name?.querySelector( 'strong' ) );
	return isPlugin( item )
		? /* translators: %s: The name of a plugin. */
			sprintf( _x( '%s is active', 'plugin' ), name )
		: /* translators: %s: The name of a theme. */
			sprintf( __( '%s is enabled' ), name );
}

/** The switch that turns a plugin or theme on or off, with its image. */
function ExtensionState( {
	item,
	screen,
}: {
	item: Row;
	screen: AdminScreen;
} ) {
	const { run: start, isBusy } = useRun();
	const { icon } = getData( item, screen );
	const isActive = item.element.classList.contains( 'active' );
	const link = Object.entries( item.actions ).find( ( [ name ] ) =>
		/^((network-)?(de)?activate|enable|disable)$/.test( name )
	)?.[ 1 ];
	return (
		<span className={ styles[ 'plugin-state' ] }>
			<Switch
				// It moves right away, and back when the request fails.
				checked={ isActive !== isBusy }
				disabled={ isBusy || ! ( link instanceof HTMLAnchorElement ) }
				aria-label={ getSwitchLabel( item ) }
				onCheckedChange={ () =>
					start( () =>
						followLink( link as HTMLAnchorElement, screen )
					)
				}
			/>
			<span
				className={
					styles[
						isPlugin( item ) ? 'plugin-icon' : 'theme-thumbnail'
					]
				}
			>
				{ icon ? (
					<img src={ icon } alt="" loading="lazy" />
				) : (
					<Icon icon={ isPlugin( item ) ? pluginIcon : brush } />
				) }
			</span>
		</span>
	);
}

/** The description, and what WordPress and plugins say about the plugin or theme. */
function ExtensionDescription( { item }: { item: Row } ) {
	const { cells, note } = item;
	const cell = cells.description;
	const description = cell?.querySelector(
		'.plugin-description, .theme-description'
	);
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

export function getExtensionFields(
	table: ListTable,
	screen: AdminScreen
): Field< Row >[] {
	const plain = { enableSorting: false, filterBy: false as const };
	return [
		{
			...plain,
			id: 'state',
			label: table.rows.some( isPlugin )
				? __( 'Active' )
				: __( 'Enabled' ),
			enableHiding: false,
			render: ( { item } ) => (
				<ExtensionState item={ item } screen={ screen } />
			),
		},
		{
			...plain,
			id: 'description',
			label: __( 'Description' ),
			render: ExtensionDescription,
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
