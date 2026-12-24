import { Button as WCButton } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { InputControl, Stack } from '@wordpress/ui';
import type { WidgetProps } from '../types';
import { Figures } from './figures';

function Search( { action, label }: { action: string; label: string } ) {
	return (
		<form action={ action } method="get" className="admin-app__inline-form">
			<InputControl label={ label } name="s" type="search" />
			<WCButton __next40pxDefaultSize variant="secondary" type="submit">
				{ __( 'Search' ) }
			</WCButton>
		</form>
	);
}

/**
 * What is in the network.
 *
 * @param props
 * @param props.data The numbers, and what the user can create.
 */
export function Network( {
	data,
}: WidgetProps< {
	sites: number;
	users: number;
	canCreateSites: boolean;
	canCreateUsers: boolean;
} > ) {
	const { sites, users, canCreateSites, canCreateUsers } = data;
	return (
		<Stack direction="column" gap="lg">
			<Figures
				items={ [
					{
						label: sites === 1 ? __( 'Site' ) : __( 'Sites' ),
						count: sites,
						href: 'sites.php',
					},
					{
						label: users === 1 ? __( 'User' ) : __( 'Users' ),
						count: users,
						href: 'users.php',
					},
				] }
			/>
			<Search action="users.php" label={ __( 'Search Users' ) } />
			<Search action="sites.php" label={ __( 'Search Sites' ) } />
			<Stack direction="row" gap="sm" wrap="wrap">
				{ canCreateSites && (
					<WCButton
						variant="secondary"
						size="compact"
						href="site-new.php"
					>
						{ __( 'Create a New Site' ) }
					</WCButton>
				) }
				{ canCreateUsers && (
					<WCButton
						variant="secondary"
						size="compact"
						href="user-new.php"
					>
						{ __( 'Create a New User' ) }
					</WCButton>
				) }
			</Stack>
		</Stack>
	);
}
