import {
	InspectorControls,
	getStyleForState,
	privateApis as blockEditorPrivateApis,
	setStyleForState,
	store as blockEditorStore,
	useBlockEditingMode,
	useSettings,
	useStyleOverride,
} from '@wordpress/block-editor';
import type { BlockStyle, BlockStyleState } from '@wordpress/block-editor';
import {
	FocalPointPicker,
	__experimentalToolsPanel as ToolsPanel,
	__experimentalToolsPanelItem as ToolsPanelItem,
} from '@wordpress/components';
import { createHigherOrderComponent } from '@wordpress/compose';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { privateApis as globalStylesEnginePrivateApis } from '@wordpress/global-styles-engine';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import { store as editorStore } from '../store';
import { unlock } from '../lock-unlock';
import type { BlockEditComponent, HookBlockEditProps } from './types';

/**
 * Other crops of an image for other sizes. `wp-includes/block-supports/image-states.php` does the
 * same on the server.
 */
interface StateImage {
	focalPoint?: { x: number; y: number };
}

const { useSpacePreview } = unlock( blockEditorPrivateApis );
const { getResponsiveMediaQueries } = unlock(
	globalStylesEnginePrivateApis
) as {
	getResponsiveMediaQueries: (
		settings: unknown
	) => Record< string, string >;
};

/** The element with the picture, for each block that can have others. */
const SELECTORS: Record< string, string > = {
	'core/image': 'img',
	'core/post-featured-image': 'img',
	'core/cover': '> img.wp-block-cover__image-background',
};

const getPosition = ( { x, y }: { x: number; y: number } ) =>
	`${ Math.round( x * 100 ) }% ${ Math.round( y * 100 ) }%`;

/**
 * Returns CSS that shows the crops on the canvas.
 *
 * @param style            The style attribute.
 * @param selector         Selector of the image.
 * @param viewportSettings Viewport settings.
 * @return CSS.
 */
export function getStateImageCSS(
	style: BlockStyle | undefined,
	selector: string,
	viewportSettings: unknown
) {
	return Object.entries( getResponsiveMediaQueries( viewportSettings ) )
		.map( ( [ size, query ] ) => {
			const { focalPoint } = ( style?.[ size ] ?? {} ) as StateImage;
			return focalPoint
				? `${ query }{${ selector } { object-position: ${ getPosition(
						focalPoint
					) } !important; }}`
				: '';
		} )
		.join( '' );
}

function StateImagePreview( { clientId, name, attributes }: Props ) {
	const [ viewportSettings ] = useSettings( 'viewport' );
	const css = useSpacePreview(
		clientId,
		getStateImageCSS(
			attributes.style as BlockStyle | undefined,
			`[data-block="${ clientId }"] ${ SELECTORS[ name ] }`,
			viewportSettings
		)
	);
	useStyleOverride( { css } );
	return null;
}

type Props = HookBlockEditProps & {
	attributes: Record< string, unknown >;
	setAttributes: ( attributes: Record< string, unknown > ) => void;
	context?: { postId?: number; postType?: string };
};

/**
 * Returns the picture that a block shows without other sizes.
 *
 * @param props            Props of the block.
 * @param props.name       Name of the block type.
 * @param props.attributes Attributes of the block.
 * @param props.context    The post around the block.
 * @return Its URL, if there is one.
 */
function useImageUrl( { name, attributes, context }: Props ) {
	return useSelect(
		( select ) => {
			const isFeatured =
				name === 'core/post-featured-image' ||
				!! attributes.useFeaturedImage;
			if ( ! isFeatured ) {
				return attributes.url as string | undefined;
			}
			const { getEditedEntityRecord, getEntityRecord } =
				select( coreStore );
			const { getCurrentPostId, getCurrentPostType } =
				select( editorStore );
			const post = getEditedEntityRecord(
				'postType',
				context?.postType ?? getCurrentPostType()!,
				context?.postId ?? getCurrentPostId()!
			) as { featured_media?: number } | false | undefined;
			const media =
				post && post.featured_media
					? ( getEntityRecord(
							'postType',
							'attachment',
							post.featured_media,
							{ context: 'view' }
						) as { source_url?: string } | undefined )
					: undefined;
			return media?.source_url;
		},
		[
			name,
			attributes.url,
			attributes.useFeaturedImage,
			context?.postId,
			context?.postType,
		]
	);
}

function StateImageControls( props: Props ) {
	const { clientId, attributes, setAttributes } = props;
	const blockEditingMode = useBlockEditingMode();
	const size = useSelect(
		( select ) => {
			const state = select( blockEditorStore ).getSelectedBlockStyleState(
				clientId
			) as BlockStyleState;
			return state.viewport !== 'default' ? state.viewport : undefined;
		},
		[ clientId ]
	);
	const url = useImageUrl( props );
	if ( ! size || ! url || blockEditingMode !== 'default' ) {
		return null;
	}

	const style = attributes.style as BlockStyle | undefined;
	const state = { viewport: size };
	const part = ( getStyleForState( style, state ) ?? {} ) as StateImage;
	const { focalPoint } = part;
	const set = ( next: StateImage ) =>
		setAttributes( {
			style: setStyleForState( style, state, { ...part, ...next } ),
		} );
	return (
		<InspectorControls group="style-state">
			<ToolsPanel
				label={ __( 'Picture' ) }
				resetAll={ () => set( { focalPoint: undefined } ) }
			>
				<ToolsPanelItem
					label={ __( 'Focal point' ) }
					isShownByDefault
					hasValue={ () => !! focalPoint }
					onDeselect={ () => set( { focalPoint: undefined } ) }
				>
					<FocalPointPicker
						label={ __( 'Focal point' ) }
						url={ url }
						value={
							focalPoint ??
							( attributes.focalPoint as StateImage[ 'focalPoint' ] ) ?? {
								x: 0.5,
								y: 0.5,
							}
						}
						onChange={ ( value ) => set( { focalPoint: value } ) }
						help={ __(
							'What stays in view when the aspect ratio cuts something off.'
						) }
					/>
				</ToolsPanelItem>
			</ToolsPanel>
		</InspectorControls>
	);
}

const hasSizes = ( style: unknown ) =>
	!! style && Object.keys( style ).some( ( key ) => key[ 0 ] === '@' );

const withImageInStates = createHigherOrderComponent(
	( BlockEdit: BlockEditComponent ) => ( props: HookBlockEditProps ) => {
		if ( ! SELECTORS[ props.name ] ) {
			return <BlockEdit key="edit" { ...props } />;
		}
		const allProps = props as Props;
		return (
			<>
				<BlockEdit key="edit" { ...props } />
				{ hasSizes( allProps.attributes.style ) && (
					<StateImagePreview { ...allProps } />
				) }
				{ props.isSelected && <StateImageControls { ...allProps } /> }
			</>
		);
	},
	'withImageInStates'
);

addFilter(
	'editor.BlockEdit',
	'core/editor/with-image-in-states',
	withImageInStates
);
