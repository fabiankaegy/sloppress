/**
 * Blocks of a header that move into the menu, where the menu is behind a button. The format is
 * in `wp-includes/block-supports/menu-place.php`, which does the same on the server.
 *
 * The block stays where it is in the content, so List View has it once. Only the canvas shows it
 * in the menu, while that is open.
 */
import { createHigherOrderComponent } from '@wordpress/compose';
import { useSelect } from '@wordpress/data';
import { createPortal, useSyncExternalStore } from '@wordpress/element';
import { addFilter } from '@wordpress/hooks';
import { privateApis as globalStylesEnginePrivateApis } from '@wordpress/global-styles-engine';
import { __ } from '@wordpress/i18n';
import {
	__experimentalToolsPanel as ToolsPanel,
	__experimentalToolsPanelItem as ToolsPanelItem,
} from '@wordpress/components';
import { SwitchControl } from '@wordpress/ui';
import type { ComponentType } from 'react';
import { InspectorControls } from '../components';
import { useBlockEditingMode } from '../components/block-editing-mode';
import { useSettings } from '../components/use-settings';
import { store as blockEditorStore } from '../store';
import { cleanEmptyObject, useStyleOverride } from './utils';
import { unlock } from '../lock-unlock';

const { getQueryUpTo } = unlock( globalStylesEnginePrivateApis ) as {
	getQueryUpTo: ( settings: unknown, size: string ) => string | undefined;
};

type Metadata = { placeInMenu?: boolean } & Record< string, unknown >;

/** Attributes of a Navigation block that say when it is behind a button. */
interface MenuAttributes {
	overlayMenu?: string;
	menuButtonAt?: string;
	/** The template part that shows in place of the menu, if it has one. */
	overlay?: string;
}

// The elements in open menus, by the client ID of the Navigation block.
const places = new Map< string, Element >();
const listeners = new Set< () => void >();
const subscribe = ( listener: () => void ) => {
	listeners.add( listener );
	return () => {
		listeners.delete( listener );
	};
};

/**
 * Says where blocks show that move into a menu, while the menu is open on the canvas.
 *
 * @param clientId The Navigation block.
 * @param element  The element, or null when the menu closes.
 */
export function setMenuPlace( clientId: string, element: Element | null ) {
	if ( element ) {
		places.set( clientId, element );
	} else {
		places.delete( clientId );
	}
	listeners.forEach( ( listener ) => listener() );
}

/**
 * Returns the condition of the media query for where a menu is behind a button.
 *
 * Mirror of `_wp_get_menu_button_query()`.
 *
 * @param attributes              Attributes of the Navigation block.
 * @param attributes.overlayMenu  Whether it has a button: `mobile`, `always` or `never`.
 * @param attributes.menuButtonAt The size at which it gets one.
 * @param settings                The setting `viewport`.
 * @return The condition, or undefined if the menu never is.
 */
export function getMenuButtonQuery(
	{ overlayMenu = 'mobile', menuButtonAt }: MenuAttributes,
	settings: unknown
) {
	if ( overlayMenu === 'never' ) {
		return undefined;
	}
	if ( overlayMenu === 'always' ) {
		return 'all';
	}
	const query = menuButtonAt && getQueryUpTo( settings ?? {}, menuButtonAt );
	return query?.startsWith( '@media ' )
		? query.slice( 7 )
		: '(width < 600px)';
}

/**
 * Returns the menu that a block can move into: the first one with a button in the same
 * template part.
 *
 * @param clientId The block.
 * @return The client ID of the Navigation block, if there is one, and its attributes.
 */
function useMenuOf( clientId: string ) {
	const menuId = useSelect(
		( select ) => {
			const {
				getBlockAttributes,
				getBlockName,
				getBlockParents,
				getClientIdsOfDescendants,
				getGlobalBlockCount,
			} = select( blockEditorStore );
			// Most content has no menu, so this has to be quick.
			if ( ! getGlobalBlockCount( 'core/navigation' ) ) {
				return undefined;
			}
			const parents = getBlockParents( clientId, true );
			const part = parents.find(
				( id ) => getBlockName( id ) === 'core/template-part'
			);
			return getClientIdsOfDescendants( part ?? '' ).find(
				( id ) =>
					getBlockName( id ) === 'core/navigation' &&
					getBlockAttributes( id )?.overlayMenu !== 'never' &&
					id !== clientId &&
					! parents.includes( id ) &&
					! getBlockParents( id ).includes( clientId )
			);
		},
		[ clientId ]
	);
	const attributes = useSelect(
		( select ) =>
			menuId
				? ( select( blockEditorStore ).getBlockAttributes(
						menuId
					) as MenuAttributes )
				: undefined,
		[ menuId ]
	);
	return { menuId, attributes };
}

function PlacedBlock( {
	BlockListBlock,
	...props
}: {
	BlockListBlock: ComponentType< { clientId: string } >;
	clientId: string;
} ) {
	const { clientId } = props;
	const { menuId, attributes } = useMenuOf( clientId );
	const [ settings ] = useSettings( 'viewport' );
	const place = useSyncExternalStore( subscribe, () =>
		menuId ? places.get( menuId ) : undefined
	);
	const query = attributes && getMenuButtonQuery( attributes, settings );
	const block = `[data-block="${ clientId }"]`;
	useStyleOverride( {
		// The selected one stays, because List View can select it while the menu is closed.
		css:
			query && ! place
				? `@media ${ query }{${ block }:not(.is-selected,.has-child-selected){display:none!important}${ block }{opacity:.3}}`
				: undefined,
	} );
	const element = <BlockListBlock { ...props } />;
	return place ? createPortal( element, place ) : element;
}

addFilter(
	'editor.BlockListBlock',
	'core/editor/menu-place',
	createHigherOrderComponent(
		( BlockListBlock ) =>
			function WithMenuPlace( props: {
				clientId: string;
				attributes: { metadata?: Metadata };
			} ) {
				return props.attributes.metadata?.placeInMenu ? (
					<PlacedBlock
						{ ...props }
						BlockListBlock={ BlockListBlock }
					/>
				) : (
					<BlockListBlock { ...props } />
				);
			},
		'withMenuPlace'
	)
);

/**
 * The switch for a block that is next to a menu.
 *
 * @param props               Component props.
 * @param props.clientId      The block.
 * @param props.metadata      Its metadata.
 * @param props.setAttributes Changes the attributes of the block.
 */
function MenuPlaceEdit( {
	clientId,
	metadata,
	setAttributes,
}: {
	clientId: string;
	metadata?: Metadata;
	setAttributes: ( attributes: { metadata?: Metadata } ) => void;
} ) {
	const { menuId, attributes } = useMenuOf( clientId );
	const isDefaultMode = useBlockEditingMode() === 'default';
	if ( ! menuId || ! isDefaultMode ) {
		return null;
	}
	const change = ( placeInMenu: boolean ) =>
		setAttributes( {
			metadata: cleanEmptyObject( {
				...metadata,
				placeInMenu: placeInMenu || undefined,
			} ) as Metadata | undefined,
		} );
	return (
		<InspectorControls>
			<ToolsPanel
				name="menu"
				label={ __( 'Menu' ) }
				resetAll={ () => change( false ) }
			>
				<ToolsPanelItem
					label={ __( 'Move into the menu' ) }
					hasValue={ () => !! metadata?.placeInMenu }
					onDeselect={ () => change( false ) }
					isShownByDefault
				>
					<SwitchControl
						label={ __( 'Move into the menu' ) }
						description={
							attributes?.overlay
								? __(
										'Where the menu is behind a button. This menu has its own overlay, so you only see the block in it on the site, and not here.'
									)
								: __( 'Where the menu is behind a button.' )
						}
						checked={ !! metadata?.placeInMenu }
						onCheckedChange={ change }
					/>
				</ToolsPanelItem>
			</ToolsPanel>
		</InspectorControls>
	);
}

export default {
	edit: MenuPlaceEdit,
	attributeKeys: [ 'metadata' ],
	hasSupport: ( name: string ) => name !== 'core/navigation',
};
