import type { EditorState } from '../types';

export interface FieldsViewSetting {
	/** The post type that has the view. */
	postType: string;
	/** The cards to show, as the `form` of a view configuration. */
	form: Record< string, unknown >;
	/** Whether posts open in the view, until the user chooses. */
	isDefault: boolean;
}

/**
 * Returns the setting of the "Fields" view, if the current post has one.
 *
 * The editor can navigate to another post type, such as a template, and keeps
 * its settings then.
 *
 * @param state Global application state.
 */
export function getFieldsViewSetting(
	state: EditorState
): FieldsViewSetting | undefined {
	const setting = (
		state.editorSettings as { fieldsView?: FieldsViewSetting } | undefined
	 )?.fieldsView;
	return setting && setting.postType === state.postType ? setting : undefined;
}
