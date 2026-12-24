import clsx from 'clsx';
import type { ComponentProps } from 'react';
import { Button as WCButton } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { __, _n, sprintf } from '@wordpress/i18n';
import { plus } from '@wordpress/icons';
import Inserter from '../inserter';
import getAddLabel from './get-add-label';
import { useBlockEditContext } from '../block-edit/context';
import { store as blockEditorStore } from '../../store';
import { getSlotDefinition, getSlotLimits } from '../../store/pattern-slots';
import { unlock } from '../../lock-unlock';
import type { InserterToggleRenderProps } from '../inserter/types';

/**
 * Adds blocks to the slot that is rendered.
 */
export default function PatternSlotAppender() {
	const { clientId } = useBlockEditContext();
	return (
		<PatternSlotInserter
			clientId={ clientId! }
			className="block-editor-pattern-slot-appender"
			size="compact"
		/>
	);
}

interface PatternSlotInserterProps {
	clientId: string;
	className: string;
	size?: ComponentProps< typeof WCButton >[ 'size' ];
	onAdd?: ( clientId: string ) => void;
}

/**
 * Adds blocks to a slot of a synced pattern. The button says what it adds, because the
 * people who fill a pattern are often not the ones who made it. Once the slot is full, it
 * says that instead.
 *
 * @param props
 * @param props.clientId  Client ID of the slot.
 * @param props.className Class name of the button.
 * @param props.size      Size of the button.
 * @param props.onAdd     Called with the client ID of the new block, instead of selecting it.
 */
export function PatternSlotInserter( {
	clientId,
	className,
	size,
	onAdd,
}: PatternSlotInserterProps ) {
	const { name, max, isFull } = useSelect(
		( select ) => {
			const { getBlockAttributes, canChangeSlotCount } = unlock(
				select( blockEditorStore )
			);
			const definition = getSlotDefinition(
				getBlockAttributes( clientId )?.metadata
			);
			return {
				name: definition?.name ?? '',
				max: definition && getSlotLimits( definition.slot ).max,
				isFull: ! canChangeSlotCount( clientId, 1 ),
			};
		},
		[ clientId ]
	);

	if ( isFull ) {
		return (
			<span className={ clsx( className, 'is-full' ) }>
				{ sprintf(
					/* translators: %d: Number of items. */
					_n( 'Maximum of %d item', 'Maximum of %d items', max! ),
					max!
				) }
			</span>
		);
	}

	return (
		<Inserter
			position="bottom center"
			rootClientId={ clientId }
			__experimentalIsQuick
			isAppender
			selectBlockOnInsert={ onAdd ? false : undefined }
			onSelectOrClose={ ( block ) => block && onAdd?.( block.clientId ) }
			renderToggle={ ( {
				onToggle,
				disabled,
				isOpen,
				blockTitle,
				hasSingleBlockType,
				appenderLabel,
			}: InserterToggleRenderProps ) => {
				let label;
				if ( appenderLabel ) {
					label = getAddLabel( appenderLabel );
				} else if ( hasSingleBlockType ) {
					label = getAddLabel(
						sprintf(
							/* translators: %s: Name of a block, for example "Button". */
							__( 'Add %s' ),
							blockTitle
						),
						true
					);
				} else {
					label = sprintf(
						/* translators: %s: Name of an area in a pattern, for example "Members". */
						__( 'Add to %s' ),
						name
					);
				}
				return (
					<WCButton
						size={ size }
						className={ className }
						icon={ plus }
						onClick={ onToggle }
						aria-haspopup={
							hasSingleBlockType ? undefined : 'true'
						}
						aria-expanded={
							hasSingleBlockType ? undefined : isOpen
						}
						accessibleWhenDisabled
						disabled={ disabled }
					>
						{ label }
					</WCButton>
				);
			} }
		/>
	);
}
