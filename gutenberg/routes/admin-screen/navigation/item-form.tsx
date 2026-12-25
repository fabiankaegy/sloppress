import { Button as WCButton } from '@wordpress/components';
import { DataForm, type Field, type Form } from '@wordpress/dataviews';
import { useLayoutEffect, useMemo, useRef } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Link } from '@wordpress/ui';
import type { ReactNode } from 'react';
import { PluginFields } from './plugin-fields';
import type { MenuItem, MenuLocation, MenuPlace, MenuState } from './types';

/** What someone can change about a link. These are the attributes of the block. */
export interface ItemValues {
	label: string;
	url: string;
	opensInNewTab: boolean;
	title: string;
	className: string;
	rel: string;
	description: string;
}

const getValues = ( { attrs, info }: MenuItem ): ItemValues => ( {
	label: info.label,
	url: String( attrs.url ?? '' ),
	opensInNewTab: !! attrs.opensInNewTab,
	title: String( attrs.title ?? '' ),
	className: String( attrs.className ?? '' ),
	rel: String( attrs.rel ?? '' ),
	description: String( attrs.description ?? '' ),
} );

/**
 * What a link leads to, when that is a part of the site and not an address.
 *
 * @param props
 * @param props.item The item.
 */
function Target( { item: { info } }: { item: MenuItem } ) {
	return (
		<div className="admin-app__menu-target">
			<span>{ info.kindLabel }</span>{ ' ' }
			{ info.viewUrl ? (
				<Link href={ info.viewUrl } openInNewTab>
					{ info.path ?? info.viewUrl }
				</Link>
			) : (
				info.path
			) }
		</div>
	);
}

/**
 * Says where visitors see the menu, in a few words.
 *
 * @param locations The template parts and templates.
 */
export function getReach( locations: MenuLocation[] ) {
	if ( ! locations.length ) {
		return __( 'Not shown on the site' );
	}
	const names = locations.map( ( { label, isEverywhere } ) =>
		isEverywhere
			? sprintf(
					/* translators: %s: Name of a template part, such as "Header". */
					__( '%s, on all pages' ),
					label
				)
			: label
	);
	return names.length > 2
		? sprintf(
				/* translators: %d: Number of template parts. */
				_n( 'Shown in %d place', 'Shown in %d places', names.length ),
				names.length
			)
		: sprintf(
				/* translators: %s: Names of template parts. */
				__( 'Shown in %s' ),
				names.join( ', ' )
			);
}

/**
 * The settings of an item of the menu.
 *
 * @param props
 * @param props.item                 The item.
 * @param props.isClassic            Whether it is an item of a classic menu.
 * @param props.hasNameFocus         Whether someone names it now, because it has only an address.
 * @param props.onChange             Called with what changed.
 * @param props.loadPluginFields     Gets the HTML of the fields of plugins.
 * @param props.onChangePluginFields Called with the values of these fields.
 * @param props.classicUrl           The classic screen.
 * @param props.onDone               Called when someone presses Enter in the name.
 */
export function ItemForm( {
	item,
	isClassic,
	hasNameFocus,
	onChange,
	loadPluginFields,
	onChangePluginFields,
	classicUrl,
	onDone,
}: {
	item: MenuItem;
	isClassic: boolean;
	hasNameFocus: boolean;
	onChange: ( changes: Partial< ItemValues > ) => void;
	loadPluginFields: ( id: number ) => Promise< string >;
	onChangePluginFields: ( values: string ) => void;
	classicUrl?: string;
	onDone: () => void;
} ) {
	const { info } = item;
	const id = Number( item.attrs.itemId ?? 0 );
	const isEntity = !! info.identity;
	const original = info.original ?? '';
	const isRenamed = !! original && original !== info.label;

	const fields = useMemo(
		(): Field< ItemValues >[] => [
			{
				id: 'label',
				type: 'text',
				label: __( 'Name' ),
				description: isRenamed ? (
					<>
						{ sprintf(
							/* translators: %s: The title of a page. */
							__( 'The title is “%s”.' ),
							original
						) }{ ' ' }
						<WCButton
							variant="link"
							onClick={ () => onChange( { label: original } ) }
						>
							{ __( 'Use the title' ) }
						</WCButton>
					</>
				) : (
					// The line is always there, so that nothing moves with the first letter.
					original && __( 'It changes together with the title.' )
				),
			},
			{
				id: 'url',
				type: 'text',
				label: __( 'Address' ),
				placeholder: __( 'https://' ),
				description:
					info.kind === 'folder'
						? __(
								'A folder needs no address. It opens its submenu.'
							)
						: undefined,
			},
			{
				id: 'opensInNewTab',
				type: 'boolean',
				label: __( 'Open in a new tab' ),
				Edit: 'toggle',
			},
			{
				id: 'description',
				type: 'text',
				label: __( 'Description' ),
				Edit: 'textarea',
				description: __(
					'Shows below the name, if the theme supports it.'
				),
			},
			{
				id: 'title',
				type: 'text',
				label: __( 'Title attribute' ),
				description: __( 'Shows when someone points at the link.' ),
			},
			{ id: 'className', type: 'text', label: __( 'CSS classes' ) },
			{
				id: 'rel',
				type: 'text',
				label: __( 'Link relationship' ),
				description: __( 'For example nofollow or sponsored.' ),
			},
		],
		[ isRenamed, original, info.kind, onChange ]
	);
	const form = useMemo(
		(): Form => ( {
			layout: { type: 'regular' },
			fields: [
				'label',
				...( isEntity ? [] : [ 'url' ] ),
				'opensInNewTab',
				{
					id: 'more',
					label: __( 'More' ),
					layout: { type: 'card', isOpened: false },
					children: [ 'description', 'title', 'className', 'rel' ],
				},
			],
		} ),
		[ isEntity ]
	);

	const ref = useRef< HTMLDivElement >( null );
	useLayoutEffect( () => {
		if ( hasNameFocus ) {
			ref.current?.querySelector( 'input' )?.select();
		}
	}, [ hasNameFocus ] );

	return (
		// eslint-disable-next-line jsx-a11y/no-static-element-interactions -- Only catches Enter in the name.
		<div
			ref={ ref }
			className="admin-app__menu-fields"
			onKeyDown={ ( event ) => {
				if (
					event.key === 'Enter' &&
					! event.nativeEvent.isComposing &&
					event.target === ref.current?.querySelector( 'input' )
				) {
					event.preventDefault();
					onDone();
				}
			} }
		>
			{ isEntity && <Target item={ item } /> }
			{ info.status && (
				<p className="admin-app__menu-hidden">
					{ isClassic && ! info.isGone
						? sprintf(
								/* translators: %s: Status of a page, such as "Draft". */
								__(
									'%s. Visitors see this item, but not the page.'
								),
								info.status
							)
						: sprintf(
								/* translators: %s: Status of a page, such as "Draft". */
								__( '%s. Visitors do not see this item.' ),
								info.status
							) }
				</p>
			) }
			<DataForm
				data={ getValues( item ) }
				fields={ fields }
				form={ form }
				onChange={ onChange }
			/>
			{ isClassic && id > 0 && (
				<PluginFields
					id={ id }
					values={ item.fields }
					load={ loadPluginFields }
					classicUrl={ classicUrl }
					onChange={ onChangePluginFields }
				/>
			) }
		</div>
	);
}

/**
 * The settings of a block that is not a link, such as a search field.
 *
 * @param props
 * @param props.item     The item.
 * @param props.onChange Called with an attribute and its value.
 * @param props.children What else someone can do with it.
 */
export function BlockForm( {
	item: { attrs, info, name },
	onChange,
	children,
}: {
	item: MenuItem;
	onChange: ( name: string, value: unknown ) => void;
	children: ReactNode;
} ) {
	const fields = info.fields ?? [];
	return (
		<div className="admin-app__menu-fields">
			{ name === 'core/page-list' && (
				<p>
					{ __(
						'Shows all published pages. New pages appear here on their own.'
					) }
				</p>
			) }
			{ fields.length > 0 && (
				<DataForm< Record< string, unknown > >
					data={ Object.fromEntries(
						fields.map( ( field ) => [
							field.id,
							attrs[ field.id ] ?? field.default ?? '',
						] )
					) }
					fields={ fields.map( ( { id, type, label } ) => ( {
						id,
						type,
						label,
						...( type === 'boolean' && { Edit: 'toggle' } ),
					} ) ) }
					form={ {
						layout: { type: 'regular' },
						fields: fields.map( ( { id } ) => id ),
					} }
					onChange={ ( changes ) => {
						for ( const id in changes ) {
							onChange( id, changes[ id ] );
						}
					} }
				/>
			) }
			<div>{ children }</div>
		</div>
	);
}

/**
 * The settings of the menu itself.
 *
 * @param props
 * @param props.menu       The menu.
 * @param props.shownIn    Where it shows.
 * @param props.places     The places that can show any menu.
 * @param props.ownKey     The key of the menu.
 * @param props.menus      The names of all menus, by their key.
 * @param props.isClassic  Whether it is a classic menu.
 * @param props.convertUrl Opens a copy with blocks, when the theme needs one.
 * @param props.onChange   Called with what changed.
 */
export function MenuForm( {
	menu,
	shownIn,
	places,
	ownKey,
	menus,
	isClassic,
	convertUrl,
	onChange,
}: {
	menu: MenuState;
	shownIn: MenuLocation[];
	places: MenuPlace[];
	ownKey: string;
	menus: Map< string, string >;
	isClassic: boolean;
	convertUrl?: string;
	onChange: ( changes: Partial< MenuState >, key?: string ) => void;
} ) {
	type Values = Record< string, unknown >;
	// The only menu of the blocks that name none can not go away, because they always show one.
	const choices = places.filter(
		( place ) => isClassic || place.menu !== ownKey
	);
	const fields: Field< Values >[] = [
		{
			id: 'name',
			type: 'text',
			label: __( 'Name' ),
			description: __( 'Visitors do not see it.' ),
		},
		{
			id: 'hasNewPages',
			type: 'boolean',
			label: __( 'Add new pages automatically' ),
			description: __(
				'A page that is not below another one gets into the menu when someone publishes it.'
			),
			Edit: 'toggle',
		},
		...choices.map( ( { name, label, menu: key } ): Field< Values > => {
			const other = key && key !== ownKey ? menus.get( key ) : undefined;
			return {
				id: `place:${ name }`,
				type: 'boolean',
				label,
				description: other
					? sprintf(
							/* translators: %s: Name of a menu. */
							__( 'Shows “%s” now.' ),
							other
						)
					: undefined,
				Edit: 'toggle',
			};
		} ),
	];
	return (
		<div className="admin-app__menu-fields">
			<DataForm< Values >
				data={ {
					name: menu.name,
					hasNewPages: menu.hasNewPages,
					...Object.fromEntries(
						choices.map( ( { name } ) => [
							`place:${ name }`,
							menu.locations.includes( name ),
						] )
					),
				} }
				fields={ fields }
				form={ {
					layout: { type: 'regular' },
					fields: [
						'name',
						'hasNewPages',
						...( choices.length
							? [
									{
										id: 'places',
										label: __( 'Show it in' ),
										children: choices.map(
											( { name } ) => `place:${ name }`
										),
									},
								]
							: [] ),
					],
				} }
				onChange={ ( changes ) => {
					for ( const id in changes ) {
						const value = changes[ id ];
						if ( id === 'name' ) {
							onChange( { name: String( value ?? '' ) }, 'name' );
						} else if ( id === 'hasNewPages' ) {
							onChange( { hasNewPages: !! value } );
						} else {
							const place = id.slice( 'place:'.length );
							const others = menu.locations.filter(
								( name ) => name !== place
							);
							onChange( {
								locations: value
									? [ ...others, place ]
									: others,
							} );
						}
					}
				} }
			/>
			{ convertUrl && (
				<>
					<p>
						{ __(
							'The theme shows menus of blocks. This is a classic menu, so visitors only see it where a plugin shows it.'
						) }
					</p>
					<div>
						<WCButton
							variant="secondary"
							size="compact"
							href={ convertUrl }
						>
							{ __( 'Convert to blocks' ) }
						</WCButton>
					</div>
				</>
			) }
			{ ! isClassic && shownIn.length > 0 && (
				<>
					<h3>{ __( 'Shown in' ) }</h3>
					<ul>
						{ shownIn.map(
							( { label, url, isEverywhere, templates } ) => (
								<li key={ url || label }>
									{ url ? (
										<Link href={ url }>{ label }</Link>
									) : (
										label
									) }
									{ templates.length > 0 && (
										<span>
											{ isEverywhere
												? __( 'On all pages' )
												: templates.join( ', ' ) }
										</span>
									) }
								</li>
							)
						) }
					</ul>
				</>
			) }
			{ ! isClassic && ! shownIn.length && ! choices.length && (
				<p>
					{ __(
						'Visitors do not see this menu. Choose it in a Navigation block to show it.'
					) }{ ' ' }
					<Link href="themes.php?page=templates&tab=parts">
						{ __( 'Template parts' ) }
					</Link>
				</p>
			) }
		</div>
	);
}
