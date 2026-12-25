import { __ } from '@wordpress/i18n';
import { useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { cursor, pencil } from '@wordpress/icons';
import { store as editorStore } from '../../store';
import type { EditingMode, EditingView } from '../../store/types';
import { unlock } from '../../lock-unlock';

const CANVAS_VIEWS: ( EditingView & { name: EditingMode } )[] = [
	{
		name: 'write',
		label: __( 'Write' ),
		description: __( 'Focus on content.' ),
		icon: pencil,
	},
	{
		name: 'design',
		label: __( 'Design' ),
		description: __( 'Edit layout and styles.' ),
		icon: cursor,
	},
];

/**
 * Returns the ways to edit the current post: the registered views, and the
 * modes of the canvas. The modes only differ if the page has sections, so there
 * is one of them otherwise.
 */
export default function useEditingViews() {
	const { registeredViews, mode, editorMode, hasModes } = useSelect(
		( select ) => {
			const {
				getCanvasView,
				getEditingViews,
				getEditingMode,
				canSwitchEditingMode,
			} =
				unlock( select( editorStore ) );
			return {
				registeredViews: getEditingViews() as EditingView[],
				mode: getEditingMode() as EditingMode,
				editorMode:
					getCanvasView() ?? select( editorStore ).getEditorMode(),
				hasModes:
					canSwitchEditingMode() &&
					unlock( select( blockEditorStore ) ).hasEditableSections(),
			};
		},
		[]
	);

	return useMemo( () => {
		const views = [
			...registeredViews,
			...CANVAS_VIEWS.filter( ( { name } ) => hasModes || name === mode ),
		];
		const registeredView = registeredViews.find(
			( { name } ) => name === editorMode
		);
		return {
			views,
			current:
				registeredView ??
				CANVAS_VIEWS.find( ( { name } ) => name === mode )!,
			isCanvas: ! registeredView || !! registeredView.isCanvas,
			canSwitch: views.length > 1,
			isCodeEditor: editorMode === 'text',
		};
	}, [ registeredViews, mode, editorMode, hasModes ] );
}
