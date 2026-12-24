import { PanelBody } from '@wordpress/components';
import { useSelect, useDispatch } from '@wordpress/data';
import type { Taxonomy } from '@wordpress/core-data';
import type { ReactNode } from 'react';
import { store as editorStore } from '../../store';
import PostTaxonomiesForm from './index';
import PostTaxonomiesCheck from './check';

/**
 * Renders a panel for a specific taxonomy.
 *
 * @param props          The component props.
 * @param props.taxonomy The taxonomy object.
 * @param props.children The child components.
 *
 * @return The rendered taxonomy panel.
 */
function TaxonomyPanel( {
	taxonomy,
	children,
}: {
	taxonomy?: Taxonomy;
	children: ReactNode;
} ) {
	const slug = taxonomy?.slug;
	const panelName = slug ? `taxonomy-panel-${ slug }` : '';
	const { isEnabled, isOpened, isLocked } = useSelect(
		( select ) => {
			const {
				isEditorPanelEnabled,
				isEditorPanelOpened,
				isPostContentLocked,
			} = select( editorStore );
			return {
				isEnabled: slug ? isEditorPanelEnabled( panelName ) : false,
				isOpened: slug ? isEditorPanelOpened( panelName ) : false,
				isLocked: isPostContentLocked(),
			};
		},
		[ panelName, slug ]
	);
	const { toggleEditorPanelOpened } = useDispatch( editorStore );

	if ( ! isEnabled ) {
		return null;
	}

	const taxonomyMenuName = taxonomy?.labels?.menu_name;
	if ( ! taxonomyMenuName ) {
		return null;
	}

	return (
		<PanelBody
			title={ taxonomyMenuName }
			opened={ isOpened }
			onToggle={ () => toggleEditorPanelOpened( panelName ) }
		>
			{ isLocked ? (
				<fieldset
					disabled
					className="editor-post-taxonomies__locked-panel"
				>
					{ children }
				</fieldset>
			) : (
				children
			) }
		</PanelBody>
	);
}

/**
 * Component that renders the post taxonomies panel.
 *
 * @return The rendered component.
 */
export default function PostTaxonomies() {
	return (
		<PostTaxonomiesCheck>
			<PostTaxonomiesForm
				taxonomyWrapper={ ( content, taxonomy ) => {
					return (
						<TaxonomyPanel taxonomy={ taxonomy }>
							{ content }
						</TaxonomyPanel>
					);
				} }
			/>
		</PostTaxonomiesCheck>
	);
}
