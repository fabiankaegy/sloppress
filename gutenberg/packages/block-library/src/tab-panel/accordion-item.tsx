import clsx from 'clsx';
import {
	RichText,
	getBackgroundClassesAndStyles,
	__experimentalGetBorderClassesAndStyles as getBorderClassesAndStyles,
	__experimentalGetColorClassesAndStyles as getColorClassesAndStyles,
	__experimentalGetShadowClassesAndStyles as getShadowClassesAndStyles,
	__experimentalGetSpacingClassesAndStyles as getSpacingClassesAndStyles,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import type { Block } from '@wordpress/blocks';
import { useSelect } from '@wordpress/data';
import type { ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import useTabActions from '../tabs/use-tab-actions';

// Classes of the editor stay on the element of the block. The others are the look of the panel.
const isClassOfPanel = ( name: string ) =>
	/^(has-(?!child-selected|editable-outline|block-overlay|active-entity|warning)|is-layout-|is-content-justification-|is-nowrap|is-vertical|is-style-|wp-container-|wp-elements-|wp-block-tab-panel)/.test(
		name
	);

const getHeadingLevels = ( blocks: Block[] ): number[] =>
	blocks.flatMap( ( { name, attributes, innerBlocks } ) => [
		...( name === 'core/heading' ? [ attributes.level as number ] : [] ),
		...getHeadingLevels( innerBlocks ),
	] );

/**
 * A panel with its button in front of it, where the tabs are an accordion.
 *
 * The HTML is the one of `block_core_tab_panel_render()`.
 *
 * @param props              Component props.
 * @param props.blockProps   Props for the element of the block.
 * @param props.panelProps   Props for the panel, with the blocks in it.
 * @param props.tabsClientId The client ID of the Tabs block.
 * @param props.blockIndex   Position of the panel.
 * @param props.isOpen       Whether the panel shows.
 * @param props.label        Text of the button.
 * @param props.onChange     Gets another text.
 * @param props.children     Controls of the block.
 */
export default function AccordionItem( {
	blockProps,
	panelProps,
	tabsClientId,
	blockIndex,
	isOpen,
	label,
	onChange,
	children,
}: {
	blockProps: Record< string, any >;
	panelProps: Record< string, any >;
	tabsClientId: string | null;
	blockIndex: number;
	isOpen: boolean;
	label: string;
	onChange: ( label: string ) => void;
	children: ReactNode;
} ) {
	const { insertTab, removeTab } = useTabActions( tabsClientId );
	const { listAttributes, level } = useSelect(
		( select ) => {
			const blocks = select( blockEditorStore ).getBlocks( tabsClientId );
			const levels = getHeadingLevels( blocks );
			return {
				listAttributes: blocks.find(
					( { name } ) => name === 'core/tab-list'
				)?.attributes,
				level: levels.length
					? Math.min( 6, Math.max( 2, Math.min( ...levels ) - 1 ) )
					: 3,
			};
		},
		[ tabsClientId ]
	);
	const looks = listAttributes
		? [
				getBackgroundClassesAndStyles( listAttributes ),
				getColorClassesAndStyles( listAttributes ),
				getBorderClassesAndStyles( listAttributes ),
				getSpacingClassesAndStyles( listAttributes ),
				getShadowClassesAndStyles( listAttributes ),
			]
		: [];
	const Heading = `h${ level }` as 'h3';
	const { className, style, ...elementProps } = blockProps;
	const classes = ( className as string ).split( ' ' );

	return (
		<div
			{ ...elementProps }
			className={ clsx(
				classes.filter( ( name ) => ! isClassOfPanel( name ) ),
				'wp-block-tabs__item wp-block-accordion-item is-layout-flow wp-block-accordion-item-is-layout-flow',
				{ 'is-open': isOpen }
			) }
		>
			{ children }
			<Heading className="wp-block-accordion-heading has-icon has-icon-right">
				<button
					type="button"
					aria-expanded={ isOpen }
					tabIndex={ -1 }
					className={ clsx(
						looks.map(
							( look ) =>
								( look as { className?: string } ).className
						),
						'wp-block-accordion-heading__toggle'
					) }
					style={ Object.assign(
						{},
						...looks.map( ( look ) => look.style )
					) }
				>
					<RichText
						identifier="label"
						tagName="span"
						className="wp-block-accordion-heading__toggle-title"
						withoutInteractiveFormatting
						placeholder={ __( 'Accordion title' ) }
						value={ label }
						onChange={ onChange }
						__unstableOnSplitAtEnd={ () =>
							insertTab( blockIndex + 1 )
						}
						onRemove={ () => removeTab( blockIndex ) }
					/>
					<span
						className="wp-block-accordion-heading__toggle-icon"
						aria-hidden="true"
					>
						+
					</span>
				</button>
			</Heading>
			<section
				{ ...panelProps }
				className={ clsx(
					classes.filter( isClassOfPanel ),
					'wp-block-accordion-panel',
					panelProps.className
				) }
				style={ { ...style, ...panelProps.style } }
				hidden={ ! isOpen }
			/>
		</div>
	);
}
