import {
	BlockContextProvider,
	__experimentalUseBlockPreview as useBlockPreview,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import type { KeyboardEvent } from 'react';
import { memo, useMemo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { ItemProps } from './types';

const CLASS_NAME = 'wp-block-repeat__item';

// The layout of the block arranges the items, and not the blocks in them.
const INNER_BLOCKS_LAYOUT = { type: 'default' };

function EditableItem() {
	const innerBlocksProps = useInnerBlocksProps(
		{ className: CLASS_NAME },
		{
			__unstableDisableLayoutClassNames: true,
			layout: INNER_BLOCKS_LAYOUT,
		}
	);
	return <li { ...innerBlocksProps } />;
}

function ItemPreview( {
	activateItem,
	blocks,
	canActivate,
	index,
	isActive,
}: Pick<
	ItemProps,
	'activateItem' | 'blocks' | 'canActivate' | 'index' | 'isActive'
> ) {
	const blockPreviewProps = useBlockPreview( {
		blocks,
		props: { className: CLASS_NAME },
	} );
	const buttonProps = canActivate && {
		tabIndex: 0,
		role: 'button',
		'aria-label': sprintf(
			/* translators: %d: The position of an item in a list. */
			__( 'Edit item %d' ),
			index + 1
		),
		onClick: () => activateItem( index, false ),
		onKeyDown: ( event: KeyboardEvent ) => {
			if ( event.key === 'Enter' || event.key === ' ' ) {
				event.preventDefault();
				activateItem( index, true );
			}
		},
	};

	return (
		<li
			{ ...blockPreviewProps }
			{ ...buttonProps }
			// The preview stays, so that nothing moves when another item is edited.
			style={ { display: isActive ? 'none' : undefined } }
		/>
	);
}

/**
 * An item of the list. Only those that change render again.
 */
export const Item = memo( function ListItem( {
	activateItem,
	blocks,
	canActivate,
	fields,
	index,
	isActive,
	isEditable,
	setItem,
	value,
}: ItemProps ) {
	const context = useMemo(
		() => ( {
			'repeat/item': {
				value,
				fields,
				isEditable: isEditable && value !== undefined,
				setValue: ( next: unknown ) => setItem( index, next ),
			},
		} ),
		[ value, fields, isEditable, setItem, index ]
	);
	return (
		<BlockContextProvider value={ context }>
			{ isActive && <EditableItem /> }
			<ItemPreview
				blocks={ blocks }
				canActivate={ canActivate }
				index={ index }
				isActive={ isActive }
				activateItem={ activateItem }
			/>
		</BlockContextProvider>
	);
} );
