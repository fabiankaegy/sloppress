import { Button as WCButton } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import type { Action } from '@wordpress/dataviews';
import { useDispatch } from '@wordpress/data';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { privateApis as patternsPrivateApis } from '@wordpress/patterns';
import { Stack } from '@wordpress/ui';
import { PATTERN_TYPES } from '../../utils/constants';
import { unlock } from '../../lock-unlock';
import type { PatternItem } from './types';

const { CategorySelector, useAddPatternCategory } =
	unlock( patternsPrivateApis );

function AddToCategory( {
	items,
	closeModal,
}: {
	items: PatternItem[];
	closeModal?: () => void;
} ) {
	const [ names, setNames ] = useState< string[] >( [] );
	const [ isSaving, setIsSaving ] = useState( false );
	const { categoryMap, findOrCreateTerm } = useAddPatternCategory();
	const { saveEntityRecord, invalidateResolutionForStoreSelector } =
		useDispatch( coreStore );
	const { createSuccessNotice, createErrorNotice } =
		useDispatch( noticesStore );

	async function onSave() {
		setIsSaving( true );
		try {
			const added: number[] = await Promise.all(
				names.map( findOrCreateTerm )
			);
			await Promise.all(
				items.map( ( { id, wp_pattern_category: current = [] } ) =>
					saveEntityRecord(
						'postType',
						PATTERN_TYPES.user,
						{
							id,
							wp_pattern_category: [
								...new Set( [ ...current, ...added ] ),
							],
						},
						{ throwOnError: true }
					)
				)
			);
			// The navigation lists the categories that have patterns.
			invalidateResolutionForStoreSelector( 'getViewConfig' );
			createSuccessNotice( __( 'Pattern categories updated.' ), {
				type: 'snackbar',
			} );
			closeModal?.();
		} catch ( error ) {
			createErrorNotice(
				( error as { message?: string } ).message ||
					__( 'The categories could not be saved.' ),
				{ type: 'snackbar' }
			);
			setIsSaving( false );
		}
	}

	return (
		<form
			onSubmit={ ( event ) => {
				event.preventDefault();
				onSave();
			} }
		>
			<Stack direction="column" gap="lg">
				<div className="edit-site-page-patterns__categories">
					<CategorySelector
						categoryTerms={ names }
						onChange={ setNames }
						categoryMap={ categoryMap }
					/>
				</div>
				<Stack direction="row" gap="sm" justify="end">
					<WCButton
						__next40pxDefaultSize
						variant="tertiary"
						onClick={ closeModal }
					>
						{ __( 'Cancel' ) }
					</WCButton>
					<WCButton
						__next40pxDefaultSize
						variant="primary"
						type="submit"
						isBusy={ isSaving }
						disabled={ ! names.length || isSaving }
						accessibleWhenDisabled
					>
						{ __( 'Add' ) }
					</WCButton>
				</Stack>
			</Stack>
		</form>
	);
}

/**
 * Adds patterns to categories, also several at once. The categories that they
 * already have stay.
 */
export const addToCategoryAction: Action< PatternItem > = {
	id: 'add-to-category',
	label: __( 'Add to category' ),
	modalHeader: __( 'Add to category' ),
	modalFocusOnMount: 'firstContentElement',
	supportsBulk: true,
	// Patterns from a file have the categories of that file.
	isEligible: ( { type, id } ) => type === PATTERN_TYPES.user && !! id,
	RenderModal: AddToCategory,
};
