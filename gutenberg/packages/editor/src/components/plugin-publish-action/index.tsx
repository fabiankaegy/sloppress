import type { ComponentProps, ReactNode } from 'react';
import {
	Button as WCButton,
	createSlotFill,
	__experimentalUseSlotFills as useSlotFills,
} from '@wordpress/components';
import { useViewportMatch } from '@wordpress/compose';
import { useSelect } from '@wordpress/data';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components
	Menu,
} from '@wordpress/ui';
import { store as editorStore } from '../../store';
import MoreMenuItem from '../more-menu/more-menu-item';

interface PluginPublishActionProps extends Pick<
	ComponentProps< typeof WCButton >,
	'disabled' | 'icon' | 'isBusy' | 'isDestructive' | 'label' | 'variant'
> {
	children?: ReactNode;
	onClick?: () => void;
	replacesPublishButton?: boolean;
}

/**
 * How many buttons the header shows next to the publish button. The options
 * menu has the others, so that they never push the publish button away.
 */
const MAX_BUTTONS = 1;

const REPLACE_NAME = 'PluginPublishAction/replace';
const { Fill, Slot } = createSlotFill( 'PluginPublishAction' );
const { Fill: ReplaceFill, Slot: ReplaceSlot } = createSlotFill( REPLACE_NAME );
const { Fill: MenuFill, Slot: MenuSlot } = createSlotFill(
	'PluginPublishAction/menu'
);

/**
 * Returns whether a plugin replaces the publish button.
 *
 * @return Whether the publish button is replaced.
 */
export function useIsPublishButtonReplaced(): boolean {
	return !! useSlotFills( REPLACE_NAME )?.length;
}

/**
 * Renders a button next to the publish button, for example to submit a post for
 * review. Like the publish button, it is disabled while the post can't be saved.
 *
 * The header has room for one of these buttons. When plugins add more, those are
 * in the options menu. On phones, all that don't replace the publish button are.
 *
 * It only changes the interface. Check on the server who may publish a post.
 *
 * @param {Object}          props                         Component properties. Other properties are passed to the button.
 * @param {React.ReactNode} props.children                The label of the button.
 * @param {boolean}         [props.disabled]              Whether the button is disabled.
 * @param {Function}        [props.onClick]               The function to call when the user clicks the button.
 * @param {boolean}         [props.replacesPublishButton] Whether to hide the publish button while this button is rendered.
 * @param {string}          [props.variant='secondary']   The variant of the button.
 *
 * @example
 * ```jsx
 * import { __ } from '@wordpress/i18n';
 * import { useDispatch } from '@wordpress/data';
 * import { PluginPublishAction, store as editorStore } from '@wordpress/editor';
 *
 * const SubmitForReview = () => {
 * 	const { editPost, savePost } = useDispatch( editorStore );
 * 	return (
 * 		<PluginPublishAction
 * 			replacesPublishButton
 * 			variant="primary"
 * 			onClick={ () => {
 * 				editPost( { status: 'in-review' } );
 * 				savePost();
 * 			} }
 * 		>
 * 			{ __( 'Submit for review' ) }
 * 		</PluginPublishAction>
 * 	);
 * };
 * ```
 *
 * @return The rendered component.
 */
function PluginPublishAction( {
	children,
	disabled,
	replacesPublishButton,
	variant = 'secondary',
	...props
}: PluginPublishActionProps ) {
	const canSave = useSelect( ( select ) => {
		const { isEditedPostSaveable, isPostSavingLocked, isSavingPost } =
			select( editorStore );
		return (
			isEditedPostSaveable() && ! isPostSavingLocked() && ! isSavingPost()
		);
	}, [] );
	const isDisabled = disabled || ! canSave;
	const button = (
		<WCButton
			{ ...props }
			variant={ variant }
			size="compact"
			disabled={ isDisabled }
			accessibleWhenDisabled
		>
			{ children && (
				<span className="editor-header__plugin-action-label">
					{ children }
				</span>
			) }
		</WCButton>
	);

	if ( replacesPublishButton ) {
		return <ReplaceFill>{ button }</ReplaceFill>;
	}

	return (
		<>
			<Fill>{ button }</Fill>
			<MenuFill>
				<MoreMenuItem disabled={ isDisabled } onClick={ props.onClick }>
					{ children ?? props.label }
				</MoreMenuItem>
			</MenuFill>
		</>
	);
}

function useMaxButtons() {
	return useViewportMatch( 'mobile', '<' ) ? 0 : MAX_BUTTONS;
}

function PluginPublishActionSlot() {
	const maxButtons = useMaxButtons();
	return (
		<>
			<Slot>
				{ ( buttons ) => (
					<>{ ( buttons as ReactNode[] ).slice( 0, maxButtons ) }</>
				) }
			</Slot>
			<ReplaceSlot />
		</>
	);
}

function PluginPublishActionMenuSlot() {
	const maxButtons = useMaxButtons();
	return (
		<MenuSlot>
			{ ( fills ) => {
				const items = ( fills as ReactNode[] ).slice( maxButtons );
				return (
					items.length > 0 && (
						<>
							<Menu.Group>{ items }</Menu.Group>
							<Menu.Separator />
						</>
					)
				);
			} }
		</MenuSlot>
	);
}

PluginPublishAction.Slot = PluginPublishActionSlot;
PluginPublishAction.MenuSlot = PluginPublishActionMenuSlot;

export default PluginPublishAction;
