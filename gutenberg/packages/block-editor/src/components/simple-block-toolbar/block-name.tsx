import { ToolbarButton } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { lock } from '@wordpress/icons';
import BlockIcon from '../block-icon';
import { BlockLockModal, useBlockLock } from '../block-lock';
import BlockSwitcher from '../block-switcher';
import useBlockDisplayTitle from '../block-title/use-block-display-title';
import BlockStylesDropdown from '../block-toolbar/block-styles-dropdown';
import {
	getBlockIcon,
	getBlockIconVariant,
} from '../block-toolbar/block-toolbar-icon';
import PatternOverridesDropdown from '../block-toolbar/pattern-overrides-dropdown';
import { store as blockEditorStore } from '../../store';
import type { ClientIdsProps } from './types';
import { getOwnName } from './utils';

// Names that people give to blocks can be long.
const MAXIMUM_LENGTH = 20;

const shorten = ( name: string ) =>
	name.length > MAXIMUM_LENGTH
		? `${ name.slice( 0, MAXIMUM_LENGTH - 1 ).trim() }…`
		: name;

/**
 * The icon and the name of the block. It opens everything that turns the block
 * into something else: other blocks, variations, and styles.
 *
 * @param props
 * @param props.clientIds The selected blocks.
 */
export default function BlockName( { clientIds }: ClientIdsProps ) {
	const [ isLockModalOpen, setIsLockModalOpen ] = useState( false );
	const { icon, variant, ownName } = useSelect(
		( select ) => ( {
			icon: getBlockIcon( { select, clientIds } ),
			variant: getBlockIconVariant( { select, clientIds } ),
			ownName: getOwnName(
				select( blockEditorStore ).getBlockAttributes( clientIds[ 0 ] )
			),
		} ),
		[ clientIds ]
	);
	const { canLock, isLocked } = useBlockLock( clientIds[ 0 ] );
	const isSingleBlock = clientIds.length === 1;
	const blockTitle = useBlockDisplayTitle( { clientId: clientIds[ 0 ] } );
	const title = ownName || blockTitle || '';

	const text = isSingleBlock
		? shorten( title )
		: sprintf(
				/* translators: %d: number of blocks. */
				_n( '%d block', '%d blocks', clientIds.length ),
				clientIds.length
			);
	const isBlockLocked = isSingleBlock && isLocked;
	let label = isSingleBlock ? title : __( 'Multiple blocks selected' );
	if ( isBlockLocked ) {
		label = sprintf(
			/* translators: %s: name of the block. */
			__( '%s (locked)' ),
			title
		);
	}
	const blockIcon = (
		<BlockIcon
			className="block-editor-block-toolbar__block-icon"
			icon={ isBlockLocked ? lock : icon }
		/>
	);

	if ( variant === 'switcher' ) {
		return (
			<BlockSwitcher
				clientIds={ clientIds }
				label={ label }
				text={ text }
				startsWithVariations
			>
				{ blockIcon }
			</BlockSwitcher>
		);
	}

	if ( variant === 'styles-only' ) {
		return (
			<BlockStylesDropdown
				clientIds={ clientIds }
				label={ label }
				text={ text }
			>
				{ blockIcon }
			</BlockStylesDropdown>
		);
	}

	if ( variant === 'pattern-overrides' ) {
		return (
			<PatternOverridesDropdown
				icon={ blockIcon }
				clientIds={ clientIds }
				blockTitle={ title }
				label={ label }
			/>
		);
	}

	const canUnlock = isBlockLocked && canLock;
	return (
		<>
			<ToolbarButton
				disabled={ ! canUnlock }
				className="block-editor-block-toolbar__block-icon-button"
				icon={ blockIcon }
				label={
					canUnlock
						? sprintf(
								/* translators: %s: name of the block. */
								__( '%s: Unlock' ),
								title
							)
						: label
				}
				text={ text }
				aria-haspopup={ canUnlock ? 'dialog' : undefined }
				onClick={ () => setIsLockModalOpen( true ) }
			/>
			{ isLockModalOpen && (
				<BlockLockModal
					clientId={ clientIds[ 0 ] }
					onClose={ () => setIsLockModalOpen( false ) }
				/>
			) }
		</>
	);
}
