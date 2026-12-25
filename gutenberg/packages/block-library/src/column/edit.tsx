import clsx from 'clsx';
import type { BlockEditProps } from '@wordpress/blocks';
import {
	InnerBlocks,
	BlockControls,
	BlockVerticalAlignmentToolbar,
	InspectorControls,
	useBlockProps,
	useSettings,
	useInnerBlocksProps,
	useStyleOverride,
	getStyleForState,
	setStyleForState,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import {
	__experimentalUseCustomUnits as useCustomUnits,
	__experimentalUnitControl as UnitControl,
	__experimentalToolsPanel as ToolsPanel,
	__experimentalToolsPanelItem as ToolsPanelItem,
} from '@wordpress/components';
import { useSelect, useDispatch } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { sprintf, __ } from '@wordpress/i18n';
import { useToolsPanelDropdownMenuProps } from '../utils/hooks';
import { getColumnWidthCSS } from '../utils/stack-at';
import type { ColumnAttributes, ColumnInspectorControlsProps } from './types';

function ColumnInspectorControls( {
	width,
	onChange,
}: ColumnInspectorControlsProps ) {
	const [ availableUnits ] = useSettings( 'spacing.units' );
	const units = useCustomUnits( {
		availableUnits: ( availableUnits as string[] | undefined ) || [
			'%',
			'px',
			'em',
			'rem',
			'vw',
		],
	} );
	const dropdownMenuProps = useToolsPanelDropdownMenuProps();
	return (
		<ToolsPanel
			label={ __( 'Settings' ) }
			resetAll={ () => {
				onChange( undefined );
			} }
			dropdownMenuProps={ dropdownMenuProps }
		>
			<ToolsPanelItem
				hasValue={ () => width !== undefined && width !== '%' }
				label={ __( 'Width' ) }
				onDeselect={ () => onChange( undefined ) }
				isShownByDefault
			>
				<UnitControl
					label={ __( 'Width' ) }
					__unstableInputWidth="calc(50% - 8px)"
					value={ width || '' }
					onChange={ ( nextWidth ) => {
						nextWidth =
							0 > parseFloat( nextWidth! ) ? '0' : nextWidth;
						onChange( nextWidth || undefined );
					} }
					units={ units }
				/>
			</ToolsPanelItem>
		</ToolsPanel>
	);
}

/**
 * Renders the `core/column` block in the editor.
 *
 * @param props Component props.
 *
 * @return React element.
 */
function ColumnEdit( props: BlockEditProps< ColumnAttributes > ) {
	const {
		attributes: {
			verticalAlignment,
			width,
			templateLock,
			allowedBlocks,
			style,
		},
		setAttributes,
		clientId,
	} = props;
	const classes = clsx( 'block-core-columns', {
		[ `is-vertically-aligned-${ verticalAlignment }` ]: verticalAlignment,
	} );
	const [ viewportSettings ] = useSettings( 'viewport' );
	useStyleOverride( {
		css:
			getColumnWidthCSS( clientId, style, viewportSettings ) || undefined,
	} );
	const { columnsIds, hasChildBlocks, rootClientId, size } = useSelect(
		( select ) => {
			const {
				getBlockOrder,
				getBlockRootClientId,
				getSelectedBlockStyleState,
			} = select( blockEditorStore );
			const { viewport } = getSelectedBlockStyleState( clientId );

			const rootId = getBlockRootClientId( clientId );

			return {
				hasChildBlocks: getBlockOrder( clientId ).length > 0,
				rootClientId: rootId,
				columnsIds: getBlockOrder( rootId ),
				size: viewport === 'default' ? undefined : viewport,
			};
		},
		[ clientId ]
	);

	const { updateBlockAttributes } = useDispatch( blockEditorStore );

	const updateAlignment = ( value: string | undefined ) => {
		// Update own alignment.
		setAttributes( { verticalAlignment: value } );
		// Reset parent Columns block.
		updateBlockAttributes( rootClientId!, {
			verticalAlignment: null,
		} );
	};

	// At a size, a width is where all blocks in a flexible layout have it.
	const sizeStyle = getStyleForState( style, { viewport: size } );
	const sizeLayout = sizeStyle?.layout as { flexSize?: string } | undefined;
	const setWidth = ( value?: string ) =>
		size
			? setAttributes( {
					style: setStyleForState(
						style,
						{ viewport: size },
						{
							...sizeStyle,
							layout: {
								...sizeLayout,
								selfStretch: value ? 'fixed' : undefined,
								flexSize: value,
							},
						}
					) as ColumnAttributes[ 'style' ],
				} )
			: setAttributes( { width: value } );

	const widthWithUnit = Number.isFinite( width ) ? width + '%' : width;
	// State, not a ref, so that the element is there on the next render.
	const [ dropZoneElement, setDropZoneElement ] =
		useState< HTMLElement | null >( null );
	const blockProps = useBlockProps( {
		ref: setDropZoneElement,
		className: classes,
		style: widthWithUnit ? { flexBasis: widthWithUnit } : undefined,
	} );

	const columnsCount = columnsIds.length;
	const currentColumnPosition = columnsIds.indexOf( clientId ) + 1;

	const label = sprintf(
		/* translators: 1: Block label (i.e. "Block: Column"), 2: Position of the selected block, 3: Total number of sibling blocks of the same type */
		__( '%1$s (%2$d of %3$d)' ),
		blockProps[ 'aria-label' ] as string,
		currentColumnPosition,
		columnsCount
	);

	const innerBlocksProps = useInnerBlocksProps(
		{ ...blockProps, 'aria-label': label },
		{
			// Allows dropping before or after the column, not only inside it.
			dropZoneElement,
			templateLock,
			allowedBlocks,
			renderAppender: hasChildBlocks
				? false
				: InnerBlocks.ButtonBlockAppender,
		}
	);

	return (
		<>
			<BlockControls>
				<BlockVerticalAlignmentToolbar
					onChange={ updateAlignment }
					value={
						verticalAlignment as
							'top' | 'center' | 'bottom' | 'stretch' | undefined
					}
					controls={ [ 'top', 'center', 'bottom', 'stretch' ] }
				/>
			</BlockControls>
			<InspectorControls group={ size ? 'style-state' : 'default' }>
				<ColumnInspectorControls
					key={ size }
					// Only a unit is an empty value that starts with percent.
					width={ size ? ( sizeLayout?.flexSize ?? '%' ) : width }
					onChange={ setWidth }
				/>
			</InspectorControls>
			<div { ...innerBlocksProps } />
		</>
	);
}

export default ColumnEdit;
