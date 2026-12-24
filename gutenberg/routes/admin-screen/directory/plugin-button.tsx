import { Button as WCButton } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { check } from '@wordpress/icons';
import { Icon } from '@wordpress/ui';
import type { PluginAction } from './types';

const BUSY_LABELS = {
	install: __( 'Installing…' ),
	update: __( 'Updating…' ),
	activate: __( 'Activating…' ),
};

const LABELS = {
	install: __( 'Install' ),
	update: __( 'Update' ),
	activate: __( 'Activate' ),
};

/** Starts the action of a plugin. */
export type Run = ( slug: string, name: string, action: PluginAction ) => void;

/**
 * The one thing that the user can do with a plugin here.
 *
 * @param props
 * @param props.action The action.
 * @param props.isBusy Whether it runs.
 * @param props.onRun  Runs it.
 */
export function PluginButton( {
	action,
	isBusy,
	onRun,
}: {
	action: PluginAction | null;
	isBusy: boolean;
	onRun: ( action: PluginAction ) => void;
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
			{ type ? ( isBusy ? BUSY_LABELS : LABELS )[ type ] : action.label }
		</WCButton>
	);
}
