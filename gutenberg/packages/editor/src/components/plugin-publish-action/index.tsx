import type { ComponentProps, ReactNode } from 'react';
import {
	Button as WCButton,
	createSlotFill,
	__experimentalUseSlotFills as useSlotFills,
} from '@wordpress/components';
import { useViewportMatch } from '@wordpress/compose';
import { useSelect } from '@wordpress/data';
import { Children } from '@wordpress/element';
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
 * On phones, only one of these buttons fits into the header, so an action that
 * does not replace the publish button moves into the options menu.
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
	const isPhone = useViewportMatch( 'mobile', '<' );
	const isDisabled = disabled || ! canSave;
	const ActionFill = replacesPublishButton ? ReplaceFill : Fill;

	if ( isPhone && ! replacesPublishButton ) {
		return (
			<MenuFill>
				<MoreMenuItem disabled={ isDisabled } onClick={ props.onClick }>
					{ children ?? props.label }
				</MoreMenuItem>
			</MenuFill>
		);
	}

	return (
		<ActionFill>
			<WCButton
				{ ...props }
				variant={ variant }
				size="compact"
				disabled={ isDisabled }
				accessibleWhenDisabled
			>
				{ children }
			</WCButton>
		</ActionFill>
	);
}

function PluginPublishActionSlot() {
	return (
		<>
			<Slot />
			<ReplaceSlot />
		</>
	);
}

function PluginPublishActionMenuSlot() {
	return (
		<MenuSlot>
			{ ( items ) =>
				Children.count( items ) > 0 && (
					<>
						<Menu.Group>{ items }</Menu.Group>
						<Menu.Separator />
					</>
				)
			}
		</MenuSlot>
	);
}

PluginPublishAction.Slot = PluginPublishActionSlot;
PluginPublishAction.MenuSlot = PluginPublishActionMenuSlot;

export default PluginPublishAction;
