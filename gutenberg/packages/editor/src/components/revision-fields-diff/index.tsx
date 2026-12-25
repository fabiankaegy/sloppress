/*
 * `diffWordsWithSpace` preserves the v4-style per-word output. v6+
 * stopped treating whitespace as a token in `diffWords`, which coalesces
 * adjacent word changes into a single removed/added pair.
 */
import { diffWordsWithSpace } from 'diff';
import { useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import usePostFields from '../post-fields';
import RevisionDiffPanel from '../revision-diff-panel';
import type { DiffPart } from '../revision-diff-panel';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';

/**
 * Safely stringifies a value for display and comparison.
 *
 * @param value The value to stringify.
 * @return The stringified value.
 */
function stringifyValue( value: unknown ): string {
	if ( value === null || value === undefined ) {
		return '';
	}
	if ( typeof value === 'object' ) {
		return JSON.stringify( value, null, 2 );
	}
	return String( value );
}

/**
 * Determines whether a meta value should be treated as empty.
 *
 * @param str The stringified value.
 * @return Whether the value is effectively empty.
 */
function isEmptyMeta( str: string ): boolean {
	return ! str || str === '[]' || str === '{}';
}

/**
 * Panel that shows meta field diffs between the current revision and
 * the previous revision in the document sidebar during revision mode.
 */
export default function RevisionFieldsDiffPanel() {
	const { revision, previousRevision, postType } = useSelect( ( select ) => {
		const { getShownVersion, getComparedVersion, getCurrentPostType } =
			unlock( select( editorStore ) );

		return {
			revision: getShownVersion(),
			previousRevision: getComparedVersion(),
			postType: getCurrentPostType() as string,
		};
	}, [] );
	const fields = usePostFields( { postType } );

	const { fieldEntries, metaEntries } = useMemo( () => {
		if ( ! revision ) {
			return { fieldEntries: null, metaEntries: null };
		}

		const revisionMeta = revision.meta ?? {};
		const previousMeta = previousRevision?.meta ?? {};
		const allMetaKeys = new Set( [
			...Object.keys( revisionMeta ),
			...Object.keys( previousMeta ),
		] );

		const labelled: Record< string, DiffPart[] > = {};
		const other: Record< string, DiffPart[] > = {};

		for ( const key of allMetaKeys ) {
			// A revision that is older than a field has no value for it.
			if (
				! ( key in revisionMeta ) ||
				( previousRevision?.meta && ! ( key in previousMeta ) )
			) {
				continue;
			}

			const revStr = stringifyValue( revisionMeta[ key ] );
			const prevStr = stringifyValue( previousMeta[ key ] );

			if ( isEmptyMeta( revStr ) && isEmptyMeta( prevStr ) ) {
				continue;
			}

			const parts = diffWordsWithSpace( prevStr, revStr );
			const label = fields.find(
				( { id } ) => id === `meta.${ key }`
			)?.label;
			if ( label ) {
				labelled[ label in labelled ? key : label ] = parts;
			} else {
				other[ key ] = parts;
			}
		}

		return {
			fieldEntries: Object.keys( labelled ).length ? labelled : null,
			metaEntries: Object.keys( other ).length ? other : null,
		};
	}, [ revision, previousRevision, fields ] );

	return (
		<>
			<RevisionDiffPanel
				title={ __( 'Fields' ) }
				entries={ fieldEntries }
				className="editor-revision-meta-diff__content is-fields"
			/>
			<RevisionDiffPanel
				title={ __( 'Meta' ) }
				entries={ metaEntries }
				initialOpen={ false }
				className="editor-revision-meta-diff__content"
			/>
		</>
	);
}
