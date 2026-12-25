import type { ReactNode } from 'react';
import clsx from 'clsx';
import { hasBlockSupport, store as blocksStore } from '@wordpress/blocks';
import {
	Popover as WCPopover,
	__experimentalToolsPanelContext as ToolsPanelContext,
} from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useMemo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { store as blockEditorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import {
	BlockStyleStateProvider,
	isDefaultBlockStyleState,
} from '../../hooks/block-style-state';
import { BackgroundImagePanel } from '../../hooks/background';
import { BorderPanel } from '../../hooks/border';
import { DimensionsPanel } from '../../hooks/dimensions';
import { BlockStateBadges } from '../../hooks/states';
import { TypographyPanel } from '../../hooks/typography';
import { useBlockSettings } from '../../hooks/utils';
import BlockIcon from '../block-icon';
import { useBlockElement } from '../block-list/use-block-props/use-block-refs';
import BlockStyles from '../block-styles';
import useBlockDisplayInformation from '../use-block-display-information';
import { useResolvedStyle } from '../global-styles/inherited-value-context';
import { InlineColorsContext } from '../global-styles/inline-colors';

// Shows every control that is left, also those that are behind a menu in the
// inspector. The menu is not here.
const ALL_SHOWN = new Proxy( {}, { get: () => true } );
const noop = () => undefined;

function Controls( { children }: { children?: ReactNode } ) {
	return children;
}

/**
 * Keeps the few settings that people change most for a type of block. The theme
 * and the block decide whether they are there at all.
 *
 * @param name             Name of the block.
 * @param settings         Settings for the block.
 * @param hasOwnBackground Whether the block has a background without its text.
 * @return The settings for the panels.
 */
function getQuickSettings(
	name: string,
	settings: ReturnType< typeof useBlockSettings >,
	hasOwnBackground: boolean
) {
	const isContainer = hasBlockSupport( name, 'layout' );
	const isText = hasBlockSupport( name, 'typography' );
	return {
		...settings,
		color: {
			...settings.color,
			text: ! isContainer && settings.color?.text,
			background:
				( isContainer || hasOwnBackground ) &&
				settings.color?.background,
			link: false,
		},
		background: undefined,
		typography: isContainer
			? {}
			: {
					fontSizes: settings.typography?.fontSizes,
					defaultFontSizes: settings.typography?.defaultFontSizes,
				},
		spacing: {
			...settings.spacing,
			padding: isContainer && settings.spacing?.padding,
			margin: false,
			blockGap: isContainer && settings.spacing?.blockGap,
		},
		dimensions: undefined,
		layout: undefined,
		parentLayout: undefined,
		border:
			isContainer || isText || settings.color?.text
				? undefined
				: {
						radius: settings.border?.radius,
						radiusSizes: settings.border?.radiusSizes,
					},
		shadow: undefined,
	};
}

function QuickStylesPanel( { clientId }: { clientId: string } ) {
	const { name, className, style, selectedState, styleCount, isResponsive } =
		useSelect(
			( select ) => {
				const {
					getBlockName,
					getBlockAttributes,
					getSelectedBlockStyleState,
					isResponsiveEditing,
				} = unlock( select( blockEditorStore ) );
				const blockName = getBlockName( clientId );
				const attributes = getBlockAttributes( clientId );
				return {
					name: blockName as string,
					className: attributes?.className,
					style: attributes,
					selectedState: getSelectedBlockStyleState( clientId ),
					styleCount:
						select( blocksStore ).getBlockStyles( blockName )
							?.length ?? 0,
					isResponsive: isResponsiveEditing(),
				};
			},
			[ clientId ]
		);
	const { updateBlockAttributes } = useDispatch( blockEditorStore );
	const setAttributes = useCallback(
		( attributes: Record< string, unknown > ) =>
			updateBlockAttributes( clientId, attributes ),
		[ updateBlockAttributes, clientId ]
	);
	const { value: inherited } = useResolvedStyle(
		name,
		className,
		selectedState
	);
	const hasOwnBackground = !! (
		inherited?.color?.background ||
		style?.backgroundColor ||
		style?.style?.color?.background
	);
	const settings = getQuickSettings(
		name,
		useBlockSettings( name ),
		hasOwnBackground
	);
	// The styles of a button or an image are what people change first. For text
	// and for a container, the size, the colors and the space are.
	const isDefaultState = isDefaultBlockStyleState( selectedState );
	const hasStyles =
		styleCount > 0 &&
		isDefaultState &&
		! hasBlockSupport( name, 'layout' ) &&
		( hasOwnBackground || ! hasBlockSupport( name, 'typography' ) );
	const information = useBlockDisplayInformation( clientId );
	const toolsPanel = useMemo(
		() => ( {
			panelId: clientId,
			menuItems: { default: ALL_SHOWN, optional: ALL_SHOWN },
			hasMenuItems: false,
			isResetting: false,
			shouldRenderPlaceholderItems: false,
			registerPanelItem: noop,
			deregisterPanelItem: noop,
			flagItemCustomization: noop,
			registerResetAllFilter: noop,
			deregisterResetAllFilter: noop,
			areAllOptionalControlsHidden: false,
		} ),
		[ clientId ]
	);
	const props = {
		clientId,
		name,
		setAttributes,
		settings,
		asWrapper: Controls,
	};

	return (
		<BlockStyleStateProvider value={ selectedState }>
			<div
				className={ clsx( 'block-editor-quick-styles__header', {
					'has-state': ! isDefaultState,
				} ) }
			>
				<BlockIcon icon={ information?.icon } />
				<h2>{ information?.name || information?.title }</h2>
				<BlockStateBadges
					name={ name }
					value={ selectedState }
					isResponsiveEditing={ isResponsive }
				/>
			</div>
			{ hasStyles && <BlockStyles clientId={ clientId } isCompact /> }
			<div className="block-editor-quick-styles__controls">
				<ToolsPanelContext.Provider value={ toolsPanel }>
					<InlineColorsContext.Provider
						value={
							hasBlockSupport( name, 'typography' )
								? __( 'Text' )
								: __( 'Color' )
						}
					>
						<TypographyPanel { ...props } />
						<BackgroundImagePanel { ...props } />
						<DimensionsPanel { ...props } />
						<BorderPanel { ...props } />
					</InlineColorsContext.Provider>
				</ToolsPanelContext.Provider>
				<p className="block-editor-quick-styles__empty">
					{ __( 'The theme sets the styles of this block.' ) }
				</p>
			</div>
		</BlockStyleStateProvider>
	);
}

function QuickStylesPopover( {
	clientId,
	point,
}: {
	clientId: string;
	point?: { x: number; y: number };
} ) {
	const { closeQuickStyles } = unlock( useDispatch( blockEditorStore ) );
	const title = useBlockDisplayInformation( clientId )?.title;
	const isContainer = useSelect(
		( select ) =>
			hasBlockSupport(
				select( blockEditorStore ).getBlockName( clientId )!,
				'layout'
			),
		[ clientId ]
	);
	const block = useBlockElement( clientId );

	// The panel moves with the block when someone scrolls.
	const anchor = useMemo( () => {
		if ( ! block ) {
			return undefined;
		}
		const getRect = () => {
			const frame =
				block.ownerDocument.defaultView?.frameElement?.getBoundingClientRect();
			const { x, y, width, height } = block.getBoundingClientRect();
			return {
				x: x + ( frame?.x ?? 0 ),
				y: y + ( frame?.y ?? 0 ),
				width,
				height,
			};
		};
		const start = getRect();
		return {
			ownerDocument: document,
			getBoundingClientRect() {
				const rect = getRect();
				return point
					? new window.DOMRect(
							rect.x + point.x - start.x,
							rect.y + point.y - start.y,
							0,
							0
						)
					: new window.DOMRect(
							rect.x,
							rect.y,
							rect.width,
							rect.height
						);
			},
		};
	}, [ block, point ] );

	const onClose = () => {
		closeQuickStyles();
		// The focus goes back to where it was. If that was nowhere, because
		// someone only pointed at the block, it goes to the block.
		const { document: page } = window;
		const lastFocus = page.activeElement;
		window.requestAnimationFrame( () => {
			if (
				lastFocus !== page.activeElement &&
				page.activeElement === page.body
			) {
				( block as HTMLElement ).focus();
			}
		} );
	};

	return anchor ? (
		<WCPopover
			anchor={ anchor }
			className="block-editor-quick-styles"
			// Next to a container, so that it does not cover what is in it.
			placement={
				point || ! isContainer ? 'bottom-start' : 'right-start'
			}
			offset={ point ? 16 : 8 }
			shift
			// Not on the first color, whose tooltip would take the Escape key.
			focusOnMount
			onClose={ onClose }
			role="dialog"
			aria-label={ sprintf(
				/* translators: %s: Type of the block, such as "Heading". */
				__( 'Styles of %s' ),
				title ?? ''
			) }
		>
			<QuickStylesPanel clientId={ clientId } />
		</WCPopover>
	) : null;
}

/**
 * The most used styles of the selected block, next to the pointer or the block.
 * It needs the style supports, so only they may import it. The order in which
 * these load is the order of the attributes in saved blocks.
 *
 * @param props
 * @param props.clientId Client ID of the block.
 */
export default function QuickStyles( { clientId }: { clientId: string } ) {
	const { quickStyles, isSelected } = useSelect(
		( select ) => {
			const { getQuickStyles, isBlockSelected } = unlock(
				select( blockEditorStore )
			);
			const current = getQuickStyles();
			const isCurrent = current?.clientId === clientId;
			return {
				quickStyles: isCurrent ? current : null,
				isSelected: isCurrent && isBlockSelected( clientId ),
			};
		},
		[ clientId ]
	);
	const isOpen = !! quickStyles && isSelected;

	return isOpen ? (
		<QuickStylesPopover clientId={ clientId } point={ quickStyles.point } />
	) : null;
}
