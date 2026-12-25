import { Button as WCButton } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { check } from '@wordpress/icons';
import { Icon } from '@wordpress/ui';
import type { ItemAction } from './types';

const BUSY_LABELS = {
	install: __( 'Installing…' ),
	update: __( 'Updating…' ),
	activate: __( 'Activating…' ),
};

const LABELS = {
	install: __( 'Install' ),
	update: __( 'Update' ),
};

/** Starts the action of a plugin or a theme. */
export type Run = ( slug: string, name: string, action: ItemAction ) => void;

/**
 * The one thing that the user can do with a plugin or a theme here.
 *
 * @param props
 * @param props.action The action.
 * @param props.isBusy Whether it runs.
 * @param props.onRun  Runs it.
 */
export function ItemButton( {
	action,
	isBusy,
	onRun,
}: {
	action: ItemAction | null;
	isBusy: boolean;
	onRun: ( action: ItemAction ) => void;
} ) {
	if ( ! action ) {
		return null;
	}
	if ( action.isActive ) {
		return (
			<span className="admin-app__plugin-status">
				<Icon icon={ check } size={ 20 } />
				{ action.label }
			</span>
		);
	}
	const { type } = action;
	// In a network, activating has another name.
	let label = action.label;
	if ( type && isBusy ) {
		label = BUSY_LABELS[ type ];
	} else if ( type && type !== 'activate' ) {
		label = LABELS[ type ];
	}
	return (
		<WCButton
			className="admin-app__card-action"
			variant={ type === 'activate' ? 'primary' : 'secondary' }
			size="compact"
			isBusy={ isBusy }
			disabled={ isBusy || ! type || ! action.url }
			accessibleWhenDisabled
			aria-label={ isBusy ? undefined : ( action.name ?? undefined ) }
			onClick={ () => onRun( action ) }
		>
			{ label }
		</WCButton>
	);
}
