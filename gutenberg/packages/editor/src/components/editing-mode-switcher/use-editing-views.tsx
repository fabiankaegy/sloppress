import { __ } from '@wordpress/i18n';
import { useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import { Path, SVG } from '@wordpress/components';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { pencil } from '@wordpress/icons';
import { store as editorStore } from '../../store';
import type { EditingMode, EditingView } from '../../store/types';
import { unlock } from '../../lock-unlock';

const cursor = (
	<SVG xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
		<Path d="M9.4 20.5L5.2 3.8l14.6 9-2 .3c-.2 0-.4.1-.7.1-.9.2-1.6.3-2.2.5-.8.3-1.4.5-1.8.8-.4.3-.8.8-1.3 1.5-.4.5-.8 1.2-1.2 2l-.3.6-.9 1.9zM7.6 7.1l2.4 9.3c.2-.4.5-.8.8-1.1.6-.8 1.1-1.4 1.6-1.8.5-.4 1.3-.8 2.2-1.1l1.2-.3-8.2-5z" />
	</SVG>
);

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
			const { getEditingViews, getEditingMode, canSwitchEditingMode } =
				unlock( select( editorStore ) );
			return {
				registeredViews: getEditingViews() as EditingView[],
				mode: getEditingMode() as EditingMode,
				editorMode: select( editorStore ).getEditorMode(),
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
			isCanvas: ! registeredView,
			canSwitch: views.length > 1,
			isCodeEditor: editorMode === 'text',
		};
	}, [ registeredViews, mode, editorMode, hasModes ] );
}
