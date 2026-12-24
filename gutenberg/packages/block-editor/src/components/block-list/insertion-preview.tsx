import clsx from 'clsx';
import type { Block } from '@wordpress/blocks';
import { useSelect } from '@wordpress/data';
import { useBlockPreview } from '../block-preview';
import { store as blockEditorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import { useLayout } from './layout';

/**
 * Shows blocks among those that are there already, as they will look once they
 * are inserted.
 */
export function InsertionPreview() {
	const blocks: Block[] = useSelect(
		( select ) =>
			unlock( select( blockEditorStore ) ).getInsertionPreview(),
		[]
	);
	const layout = useLayout();
	return (
		<div
			{ ...useBlockPreview( {
				blocks,
				layout,
				props: {
					'aria-hidden': true,
					className: clsx(
						'block-editor-block-list__insertion-preview alignfull',
						layout?.type === 'constrained' &&
							'is-layout-constrained has-global-padding'
					),
				},
			} ) }
		/>
	);
}
