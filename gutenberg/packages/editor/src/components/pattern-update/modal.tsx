import { BlockPreview } from '@wordpress/block-editor';
import {
	__unstableSerializeAndClean,
	getBlockType,
	type Block,
} from '@wordpress/blocks';
import { Button as WCButton, Modal } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useRegistry } from '@wordpress/data';
import { useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { privateApis as patternsPrivateApis } from '@wordpress/patterns';
import { create } from '@wordpress/rich-text';
import { CheckboxControl, Stack, Text, VisuallyHidden } from '@wordpress/ui';
import { unlock } from '../../lock-unlock';
import { store as editorStore } from '../../store';
import { PATTERN_POST_TYPE } from '../../store/constants';
import type { PatternUpdate } from './use-pattern-update';

interface PatternChange {
	id: string;
	type: 'add' | 'remove' | 'content' | 'design' | 'instances';
	block: Block;
	isConflict: boolean;
	attributes?: Record< string, unknown >;
}

const { applyPatternChanges, getPatternChanges } = unlock(
	patternsPrivateApis
) as {
	applyPatternChanges: (
		blocks: Block[],
		changes: PatternChange[]
	) => Block[];
	getPatternChanges: (
		previous: Block[],
		next: Block[],
		current: Block[]
	) => PatternChange[];
};

const getBlockName = ( { name, attributes }: Block ) =>
	( attributes.metadata as { name?: string } | undefined )?.name ??
	getBlockType( name )?.title ??
	name;

/**
 * Finds the text that people read in a block.
 *
 * @param block      The block.
 * @param attributes The attributes to look at.
 *
 * @return The text, or `undefined` if there is none.
 */
function getText( block: Block, attributes: Record< string, unknown > ) {
	const definitions = getBlockType( block.name )?.attributes ?? {};
	const key = Object.keys( attributes ).find(
		( name ) => definitions[ name ]?.type === 'rich-text'
	);
	return key
		? create( { html: String( attributes[ key ] ?? '' ) } ).text
		: undefined;
}

function getLabel( { type, block }: PatternChange ) {
	const name = getBlockName( block );
	switch ( type ) {
		case 'add':
			/* translators: %s: Name of a block, for example "Heading". */
			return sprintf( __( 'Add “%s”' ), name );
		case 'remove':
			/* translators: %s: Name of a block, for example "Heading". */
			return sprintf( __( 'Remove “%s”' ), name );
		case 'content':
			/* translators: %s: Name of a block, for example "Heading". */
			return sprintf( __( 'Change the content of “%s”' ), name );
		case 'design':
			/* translators: %s: Name of a block, for example "Heading". */
			return sprintf( __( 'Change the design of “%s”' ), name );
		case 'instances':
			return sprintf(
				/* translators: %s: Name of a block, for example "Heading". */
				__( 'Change what instances can do with “%s”' ),
				name
			);
	}
}

/**
 * Shows the text of a block before and after a change.
 *
 * @param change The change.
 *
 * @return The text, or nothing if the change is not about text.
 */
function getTextChange( change: PatternChange ) {
	const { block, type, attributes = block.attributes } = change;
	if ( type === 'design' || type === 'instances' ) {
		return undefined;
	}
	const before =
		type !== 'add' ? getText( block, block.attributes ) : undefined;
	const after = type !== 'remove' ? getText( block, attributes ) : undefined;
	if ( ! before && ! after ) {
		return undefined;
	}
	return (
		<>
			{ !! before && (
				<>
					<VisuallyHidden render={ <span /> }>
						{ __( 'Before:' ) }
					</VisuallyHidden>{ ' ' }
					<del>{ before }</del>{ ' ' }
				</>
			) }
			{ !! after && (
				<>
					<VisuallyHidden render={ <span /> }>
						{ __( 'After:' ) }
					</VisuallyHidden>{ ' ' }
					<ins>{ after }</ins>
				</>
			) }
		</>
	);
}

/**
 * Lets people choose which changes of the original to take over.
 *
 * @param props         Component props.
 * @param props.update  The new version of the original.
 * @param props.onClose Called to close the modal.
 */
export default function PatternUpdateModal( {
	update,
	onClose,
}: {
	update: PatternUpdate;
	onClose: () => void;
} ) {
	const registry = useRegistry();
	const { editEntityRecord, saveEntityRecord } = useDispatch( coreStore );
	const { createSuccessNotice, createErrorNotice } =
		useDispatch( noticesStore );
	// The modal covers the editor, so the blocks stay the same while it is open.
	const [ { id, blocks, changes } ] = useState( () => {
		const { getCurrentPostId, getEditorBlocks } =
			registry.select( editorStore );
		const current = getEditorBlocks();
		return {
			id: getCurrentPostId()!,
			blocks: current,
			changes: getPatternChanges( update.previous, update.next, current ),
		};
	} );
	const [ selected, setSelected ] = useState( () =>
		changes.filter( ( { isConflict } ) => ! isConflict )
	);
	const [ isBusy, setIsBusy ] = useState( false );
	const result = useMemo(
		() => applyPatternChanges( blocks, selected ),
		[ blocks, selected ]
	);

	const apply = () => {
		editEntityRecord( 'postType', PATTERN_POST_TYPE, id, {
			blocks: result,
			content: ( { blocks: edited = [] }: { blocks?: Block[] } ) =>
				__unstableSerializeAndClean( edited ),
			update_version: update.version,
		} );
		createSuccessNotice(
			__( 'Update applied. Save the pattern to keep it.' ),
			{ type: 'snackbar' }
		);
		onClose();
	};

	const keep = async () => {
		setIsBusy( true );
		try {
			// Leaves other changes that are not saved yet alone.
			await saveEntityRecord(
				'postType',
				PATTERN_POST_TYPE,
				{ id, update_version: update.version },
				{ throwOnError: true }
			);
			createSuccessNotice(
				__( 'The pattern stays the way it is on this site.' ),
				{ type: 'snackbar' }
			);
			onClose();
		} catch ( error ) {
			createErrorNotice(
				( error as { message?: string } )?.message ??
					__( 'The pattern could not be saved. Try again.' ),
				{ type: 'snackbar' }
			);
			setIsBusy( false );
		}
	};

	return (
		<Modal
			title={ __( 'Update pattern' ) }
			onRequestClose={ onClose }
			size="fill"
			className="editor-pattern-update-modal"
		>
			<div className="editor-pattern-update-modal__layout">
				<Stack
					direction="column"
					gap="xl"
					className="editor-pattern-update-modal__changes"
				>
					<Text render={ <p /> } variant="body-md">
						{ changes.length
							? __(
									'The original changed since this site made its own changes. Choose what to take over.'
								)
							: __(
									'This site has everything from the new version already.'
								) }
					</Text>
					<Stack
						direction="column"
						gap="lg"
						role="group"
						aria-label={ __( 'Changes' ) }
					>
						{ changes.map( ( change ) => (
							<CheckboxControl
								key={ change.id }
								label={ getLabel( change ) }
								description={
									change.isConflict
										? __(
												'Replaces a change of this site.'
											)
										: undefined
								}
								details={ getTextChange( change ) }
								checked={ selected.includes( change ) }
								onCheckedChange={ ( isChecked ) =>
									setSelected(
										// In the order of the blocks.
										changes.filter( ( other ) =>
											other === change
												? isChecked
												: selected.includes( other )
										)
									)
								}
							/>
						) ) }
					</Stack>
				</Stack>
				<div
					className="editor-pattern-update-modal__preview"
					role="region"
					aria-label={ __( 'Preview' ) }
				>
					<BlockPreview blocks={ result } viewportWidth={ 1200 } />
				</div>
			</div>
			<Stack
				direction="row"
				justify="end"
				gap="sm"
				className="editor-pattern-update-modal__footer"
			>
				<WCButton
					__next40pxDefaultSize
					variant="tertiary"
					onClick={ keep }
					isBusy={ isBusy }
					disabled={ isBusy }
					accessibleWhenDisabled
				>
					{ changes.length
						? __( 'Keep it as it is' )
						: __( 'Got it' ) }
				</WCButton>
				{ changes.length > 0 && (
					<WCButton
						__next40pxDefaultSize
						variant="primary"
						onClick={ apply }
						disabled={ isBusy || ! selected.length }
						accessibleWhenDisabled
					>
						{ sprintf(
							/* translators: %d: Number of changes. */
							_n(
								'Apply %d change',
								'Apply %d changes',
								selected.length
							),
							selected.length
						) }
					</WCButton>
				) }
			</Stack>
		</Modal>
	);
}
