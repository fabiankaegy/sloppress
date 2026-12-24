import type { ComponentProps } from 'react';
import { createSlotFill } from '@wordpress/components';
import { Children } from '@wordpress/element';
import { Badge } from '@wordpress/ui';

type PluginDocumentBadgeProps = Pick<
	ComponentProps< typeof Badge >,
	'children' | 'intent'
>;

const { Fill: BarFill, Slot: BarSlot } = createSlotFill(
	'PluginDocumentBadge/bar'
);
const { Fill: CardFill, Slot: CardSlot } = createSlotFill(
	'PluginDocumentBadge/card'
);

/**
 * Renders a badge next to the title of the post, for example to show that its
 * translation is outdated. Use a post status for the steps before publishing.
 *
 * The settings sidebar shows every badge. The bar at the top of the editor
 * shows those that fit.
 *
 * @param {Object} props                 Component properties.
 * @param {string} props.children        The text of the badge.
 * @param {string} [props.intent='none'] The meaning of the badge, which decides its color: `high`, `medium`, `low`, `stable`, `informational`, `draft` or `none`.
 *
 * @example
 * ```jsx
 * import { __ } from '@wordpress/i18n';
 * import { PluginDocumentBadge } from '@wordpress/editor';
 *
 * const OutdatedTranslation = () => (
 * 	<PluginDocumentBadge intent="medium">
 * 		{ __( 'Translation outdated' ) }
 * 	</PluginDocumentBadge>
 * );
 * ```
 *
 * @return The rendered component.
 */
function PluginDocumentBadge( { children, intent }: PluginDocumentBadgeProps ) {
	const badge = <Badge intent={ intent }>{ children }</Badge>;
	return (
		<>
			<BarFill>{ badge }</BarFill>
			<CardFill>{ badge }</CardFill>
		</>
	);
}

function PluginDocumentBadgeBarSlot() {
	return (
		<BarSlot>
			{ ( badges ) =>
				Children.count( badges ) > 0 && (
					<span className="editor-document-bar__badges">
						{ badges }
					</span>
				)
			}
		</BarSlot>
	);
}

PluginDocumentBadge.BarSlot = PluginDocumentBadgeBarSlot;
PluginDocumentBadge.CardSlot = CardSlot;

export default PluginDocumentBadge;
