import { addFilter } from '@wordpress/hooks';
import {
	privateApis as blockEditorPrivateApis,
	useBlockEditContext,
} from '@wordpress/block-editor';
import { createHigherOrderComponent } from '@wordpress/compose';
import { useSelect } from '@wordpress/data';
import { useContext, useMemo } from '@wordpress/element';
import { store as editorStore } from '../store';
import { unlock } from '../lock-unlock';
import usePostContentBlockIds from '../components/provider/use-post-content-block-ids';
import type { BlockEditComponent, HookBlockEditProps } from './types';

const {
	BlockEditContextProvider,
	PrivateBlockContext,
	blockBindingsKey,
	isInListViewBlockSupportTreeKey,
	mayDisplayPatternEditingControlsKey,
	useEditableBoundAttributes,
} = unlock( blockEditorPrivateApis );

// No source has this name, so the blocks treat the attribute as read-only.
const LOCKED_BINDING = { source: 'core/template' };

/**
 * When a post is edited with its template visible, a block connected to a field
 * can be edited, but only the field: the other attributes belong to the template.
 *
 * @param BlockEdit Original component.
 *
 * @return Wrapped component.
 */
const withTemplateFields = createHigherOrderComponent(
	( BlockEdit: BlockEditComponent ) => ( props: HookBlockEditProps ) => {
		const { hasEditableOutline } = useContext( PrivateBlockContext ) as {
			hasEditableOutline?: boolean;
		};
		const metadata = props.attributes.metadata as
			{ bindings?: object } | undefined;

		// The outline is there when a block can be edited and its parent cannot.
		return hasEditableOutline && metadata?.bindings ? (
			<TemplateField BlockEdit={ BlockEdit } { ...props } />
		) : (
			<BlockEdit { ...props } />
		);
	},
	'withTemplateFields'
);

function TemplateField( {
	BlockEdit,
	...props
}: HookBlockEditProps & { BlockEdit: BlockEditComponent } ) {
	const { attributes, clientId, setAttributes } = props;
	const isTemplateLocked = useSelect(
		( select ) =>
			select( editorStore ).getRenderingMode() === 'template-locked',
		[]
	);
	const isInTemplate =
		usePostContentBlockIds().includes( clientId ) && isTemplateLocked;
	const editableAttributes: string[] = useEditableBoundAttributes( clientId );
	const { bindableAttributes } = useContext( PrivateBlockContext ) as {
		bindableAttributes?: string[];
	};
	const blockEditContext = useBlockEditContext();

	const lockedProps = useMemo( () => {
		const metadata = attributes.metadata as { bindings: object };
		const bindings = {
			// The link of an image cannot be connected, but it has a control.
			href: LOCKED_BINDING,
			...Object.fromEntries(
				( bindableAttributes ?? [] ).map( ( name ) => [
					name,
					LOCKED_BINDING,
				] )
			),
			...metadata.bindings,
		};
		return {
			bindings,
			attributes: { ...attributes, metadata: { ...metadata, bindings } },
			setAttributes: ( newAttributes: Record< string, unknown > ) => {
				const fields = Object.entries( newAttributes ).filter(
					( [ name ] ) => editableAttributes.includes( name )
				);
				if ( fields.length ) {
					setAttributes( Object.fromEntries( fields ) );
				}
			},
		};
	}, [ attributes, bindableAttributes, editableAttributes, setAttributes ] );
	const context = useMemo(
		() => ( {
			...blockEditContext,
			[ blockBindingsKey ]: lockedProps.bindings,
			// As in a synced pattern, only show the controls for content.
			[ mayDisplayPatternEditingControlsKey ]:
				blockEditContext.isSelected,
			// The parent is locked, so it has no list to show the controls in.
			[ isInListViewBlockSupportTreeKey ]: false,
		} ),
		[ blockEditContext, lockedProps.bindings ]
	);

	if ( ! isInTemplate ) {
		return <BlockEdit { ...props } />;
	}

	return (
		<BlockEditContextProvider value={ context }>
			<BlockEdit
				{ ...props }
				attributes={ lockedProps.attributes }
				setAttributes={ lockedProps.setAttributes }
			/>
		</BlockEditContextProvider>
	);
}

addFilter(
	'editor.BlockEdit',
	'core/editor/with-template-fields',
	withTemplateFields
);
