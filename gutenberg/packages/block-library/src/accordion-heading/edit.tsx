import type { CSSProperties } from 'react';
import type { BlockEditProps } from '@wordpress/blocks';
import clsx from 'clsx';
import { __ } from '@wordpress/i18n';
import { useEffect } from '@wordpress/element';
import {
	useBlockProps,
	__experimentalGetSpacingClassesAndStyles as useSpacingProps,
	RichText,
	getTypographyClassesAndStyles as useTypographyProps,
	useSettings,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import { useDispatch, useSelect } from '@wordpress/data';
import type {
	AccordionHeadingAttributes,
	AccordionHeadingBlockContext,
} from './types';

export default function Edit( {
	attributes,
	setAttributes,
	context,
	clientId,
}: BlockEditProps< AccordionHeadingAttributes > & {
	context: AccordionHeadingBlockContext;
} ) {
	const { title, level } = attributes;
	const {
		'core/accordion-icon-position': iconPosition,
		'core/accordion-show-icon': showIcon,
		'core/accordion-heading-level': headingLevel,
	} = context;
	// The item is open while it is selected. The states of the item look at this.
	const isOpen = useSelect(
		( select ) => {
			const {
				getBlockAttributes,
				getBlockRootClientId,
				hasSelectedInnerBlock,
				isBlockSelected,
			} = select( blockEditorStore );
			const itemId = getBlockRootClientId( clientId )!;
			return (
				!! getBlockAttributes( itemId )?.openByDefault ||
				isBlockSelected( itemId ) ||
				hasSelectedInnerBlock( itemId, true )
			);
		},
		[ clientId ]
	);
	const TagName = ( 'h' + ( level || 3 ) ) as
		'h1' | 'h2' | 'h3' | 'h4' | 'h5' | 'h6';
	const { __unstableMarkNextChangeAsNotPersistent } =
		useDispatch( blockEditorStore );

	// Set icon attributes.
	useEffect( () => {
		if ( iconPosition !== undefined && showIcon !== undefined ) {
			__unstableMarkNextChangeAsNotPersistent();
			setAttributes( {
				iconPosition,
				showIcon,
			} );
		}
	}, [
		iconPosition,
		showIcon,
		setAttributes,
		__unstableMarkNextChangeAsNotPersistent,
	] );

	// Persist the parent accordion heading level so save markup matches the editor.
	useEffect( () => {
		if ( headingLevel !== undefined && headingLevel !== level ) {
			__unstableMarkNextChangeAsNotPersistent();
			setAttributes( { level: headingLevel } );
		}
	}, [
		headingLevel,
		level,
		setAttributes,
		__unstableMarkNextChangeAsNotPersistent,
	] );

	const [ fluidTypographySettings, layout ] = useSettings(
		'typography.fluid',
		'layout'
	) as [ boolean | undefined, { wideSize?: string } | undefined ];
	const typographyProps = useTypographyProps( attributes, {
		typography: {
			fluid: fluidTypographySettings,
		},
		layout: {
			wideSize: layout?.wideSize,
		},
	} );

	const blockProps = useBlockProps( {
		className: clsx( {
			'has-icon': showIcon,
			'has-icon-left': showIcon && iconPosition === 'left',
			'has-icon-right': showIcon && iconPosition === 'right',
		} ),
	} );
	const spacingProps = useSpacingProps( attributes );

	return (
		<TagName { ...blockProps }>
			<button
				className="wp-block-accordion-heading__toggle"
				aria-expanded={ isOpen }
				style={ spacingProps.style }
				tabIndex={ -1 }
			>
				{ showIcon && iconPosition === 'left' && (
					<span
						className="wp-block-accordion-heading__toggle-icon"
						aria-hidden="true"
					>
						+
					</span>
				) }
				<RichText
					identifier="title"
					withoutInteractiveFormatting
					disableLineBreaks
					tagName="span"
					value={ title }
					onChange={ ( newTitle ) =>
						setAttributes( { title: newTitle } )
					}
					placeholder={ __( 'Accordion title' ) }
					className="wp-block-accordion-heading__toggle-title"
					style={
						{
							letterSpacing: typographyProps.style.letterSpacing,
							textDecoration:
								typographyProps.style.textDecoration,
						} as CSSProperties
					}
				/>
				{ showIcon && iconPosition === 'right' && (
					<span
						className="wp-block-accordion-heading__toggle-icon"
						aria-hidden="true"
					>
						+
					</span>
				) }
			</button>
		</TagName>
	);
}
