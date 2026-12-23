import {
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';

/**
 * Switches between the fields and the canvas of a post that has both, if the
 * editor has no menu for that.
 */
export default function FieldsViewToggle() {
	const { hasFieldsView, mode } = useSelect(
		( select ) => ( {
			hasFieldsView: !! unlock( select( editorStore ) ).getFieldsView(),
			mode: select( editorStore ).getEditorMode(),
		} ),
		[]
	);
	const { switchEditorMode, registerEditingView } = unlock(
		useDispatch( editorStore )
	);

	return (
		hasFieldsView &&
		! registerEditingView && (
			<div className="editor-fields-view-toggle">
				<ToggleGroupControl
					className="editor-fields-view-toggle__control"
					label={ __( 'Editor' ) }
					hideLabelFromVision
					isBlock
					value={ mode }
					onChange={ ( value ) =>
						switchEditorMode( value as string )
					}
				>
					<ToggleGroupControlOption
						value="fields"
						label={ __( 'Fields' ) }
					/>
					<ToggleGroupControlOption
						value="visual"
						label={ __( 'Visual' ) }
					/>
				</ToggleGroupControl>
			</div>
		)
	);
}
