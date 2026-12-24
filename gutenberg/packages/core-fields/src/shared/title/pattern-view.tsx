import { __ } from '@wordpress/i18n';
import { Icon, symbol } from '@wordpress/icons';
import { Badge, Tooltip } from '@wordpress/ui';
import { BaseTitleView } from './view';
import styles from './style.module.css';
import type { ItemWithTitle } from './get-item-title';

type PatternWithTitle = ItemWithTitle & {
	type?: string;
	synced?: boolean;
	wp_pattern_sync_status?: string;
	hasUpdate?: boolean;
};

const isSynced = ( item: PatternWithTitle ) =>
	item.type === 'wp_block'
		? item.wp_pattern_sync_status !== 'unsynced'
		: !! item.synced;

/**
 * The title of a pattern, with an icon for the synced ones and a badge for the
 * ones that have an update, shared by the pattern and template part collections.
 */
export default function PatternTitleView( {
	item,
}: {
	item: PatternWithTitle;
} ) {
	const label = __( 'Synced pattern' );
	return (
		<BaseTitleView
			item={ item }
			className="fields-field__pattern-title"
			icon={
				isSynced( item ) && (
					<Tooltip.Root>
						<Tooltip.Trigger
							render={
								<span
									role="img"
									aria-label={ label }
									className={ styles[ 'synced-icon' ] }
								>
									<Icon icon={ symbol } size={ 20 } />
								</span>
							}
						/>
						<Tooltip.Popup>{ label }</Tooltip.Popup>
					</Tooltip.Root>
				)
			}
		>
			{ item.hasUpdate && (
				<Badge intent="informational">
					{ __( 'Update available' ) }
				</Badge>
			) }
		</BaseTitleView>
	);
}
