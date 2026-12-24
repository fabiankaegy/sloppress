import { store as blockEditorStore } from '@wordpress/block-editor';
import type { Block } from '@wordpress/blocks';
import { useDispatch, useRegistry, useSelect } from '@wordpress/data';
import { __unstableStripHTML as stripHTML, focus } from '@wordpress/dom';
import { useRef } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { Notice } from '@wordpress/ui';
import { parseSlots, serializeSlots } from './instance';
import type { LostContent } from './lost-content';
import type { BlockAttributes, ReusableBlockEditProps } from './types';

const MAX_LENGTH = 100;

function getDescription( { type, name, blocks, overrides }: LostContent ) {
	if ( type === 'slots' ) {
		return sprintf(
			/* translators: 1: Name of an area in a pattern, for example "Members". 2: Number of blocks. */
			_n(
				'The pattern no longer has the area “%1$s”. %2$d block you added there is kept, but doesn’t show.',
				'The pattern no longer has the area “%1$s”. %2$d blocks you added there are kept, but don’t show.',
				blocks.length
			),
			name,
			blocks.length
		);
	}
	const value = [ 'content', 'text', 'alt', 'url' ]
		.map( ( key ) => overrides[ key ] )
		.find( Boolean );
	const text = value ? stripHTML( String( value ) ).trim() : '';
	return text
		? sprintf(
				/* translators: 1: Name of a block in a pattern, for example "Title". 2: What someone entered there. */
				__(
					'The pattern no longer has “%1$s”. What you entered there is kept, but doesn’t show: “%2$s”'
				),
				name,
				text.length > MAX_LENGTH
					? text.slice( 0, MAX_LENGTH ).trimEnd() + '…'
					: text
			)
		: sprintf(
				/* translators: %s: Name of a block in a pattern, for example "Title". */
				__(
					'The pattern no longer has “%s”. What you entered there is kept, but doesn’t show.'
				),
				name
			);
}

interface LostContentNoticeProps {
	clientId: string;
	lostContent: LostContent;
	attributes: BlockAttributes;
	setAttributes: ReusableBlockEditProps[ 'setAttributes' ];
}

/**
 * Says that content of an instance does not show, because the pattern renamed or removed
 * the place that it was in, and helps to move it.
 */
export default function LostContentNotice( {
	clientId,
	lostContent,
	attributes: { content, slots },
	setAttributes,
}: LostContentNoticeProps ) {
	const { type, name, blocks, target } = lostContent;
	const ref = useRef< HTMLDivElement >( null );
	const registry = useRegistry();
	const { insertBlocks } = useDispatch( blockEditorStore );
	const { createSuccessNotice } = useDispatch( noticesStore );
	const { rootClientId, index, canInsertBelow } = useSelect(
		( select ) => {
			const { canInsertBlockType, getBlockIndex, getBlockRootClientId } =
				select( blockEditorStore );
			const _rootClientId = getBlockRootClientId( clientId ) ?? undefined;
			return {
				rootClientId: _rootClientId,
				index: getBlockIndex( clientId ),
				canInsertBelow:
					blocks.length > 0 &&
					blocks.every( ( block ) =>
						canInsertBlockType( block.name, _rootClientId )
					),
			};
		},
		[ clientId, blocks ]
	);

	/** Saves the content under another name, or without one, removes it. */
	const rename = ( nextName?: string ) => {
		const values: Record< string, unknown > =
			type === 'slots' ? parseSlots( slots ) : { ...content };
		const { [ name ]: value, ...next } = values;
		if ( nextName ) {
			next[ nextName ] = value;
		}
		const serialized =
			type === 'slots'
				? serializeSlots( next as Record< string, Block[] > )
				: next;
		setAttributes( {
			[ type ]: Object.keys( next ).length ? serialized : undefined,
		} );
	};

	const finish = ( message: string ) => {
		// The notice goes away, and the focus must not go with it. What is before it lists the
		// blocks of the instance, and goes away for a moment too.
		const [ last ] = focus.tabbable.find( ref.current! ).slice( -1 );
		focus.tabbable.findNext( last )?.focus();
		createSuccessNotice( message, { type: 'snackbar' } );
	};

	return (
		<Notice.Root ref={ ref } intent="warning">
			<Notice.Description>
				{ getDescription( lostContent ) }
			</Notice.Description>
			<Notice.Actions>
				{ target && (
					<Notice.ActionButton
						onClick={ () => {
							rename( target );
							finish(
								sprintf(
									/* translators: %s: Name of an area or a block in a pattern. */
									__( 'Moved to “%s”.' ),
									target
								)
							);
						} }
					>
						{ sprintf(
							/* translators: %s: Name of an area or a block in a pattern. */
							__( 'Move to “%s”' ),
							target
						) }
					</Notice.ActionButton>
				) }
				{ ! target && canInsertBelow && (
					<Notice.ActionButton
						onClick={ () => {
							registry.batch( () => {
								rename();
								insertBlocks( blocks, index + 1, rootClientId );
							} );
							createSuccessNotice(
								__( 'Moved below the pattern.' ),
								{ type: 'snackbar' }
							);
						} }
					>
						{ __( 'Move below the pattern' ) }
					</Notice.ActionButton>
				) }
				<Notice.ActionButton
					variant="outline"
					onClick={ () => {
						rename();
						finish(
							sprintf(
								/* translators: %s: Name of an area or a block in a pattern. */
								__( 'Deleted what was in “%s”.' ),
								name
							)
						);
					} }
				>
					{ __( 'Delete' ) }
				</Notice.ActionButton>
			</Notice.Actions>
		</Notice.Root>
	);
}
