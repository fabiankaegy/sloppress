import { LinkScreen } from '../links/link-screen';
import { RevisionsScreen } from '../revisions/revisions-screen';
import { DeleteSiteScreen } from '../sites/delete-site-screen';
import { MySitesScreen } from '../sites/my-sites-screen';
import { FileEditorScreen } from '../maintenance/file-editor-screen';
import { InstallationScreen } from '../maintenance/installation-screen';
import { UpdatesScreen } from '../maintenance/updates-screen';
import { SetupScreen } from '../network/setup-screen';
import { UpgradeScreen } from '../network/upgrade-screen';
import { UserDeletionScreen } from '../network/user-deletion-screen';
import type { Screen } from '../types';
import { WidgetsScreen } from '../widgets/widgets-screen';
import { ExportScreen } from './export-screen';
import { HealthScreen } from './health-screen';
import { ImportScreen } from './import-screen';
import { PolicyGuideScreen } from './policy-guide-screen';
import { RequestsScreen } from './requests-screen';
import { SiteInfoScreen } from './site-info-screen';
import { ToolsScreen } from './tools-screen';
import type { Tool } from './types';

/**
 * A screen of the Tools menu, or another one that has data of its own.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   What only this screen has.
 */
export function ToolScreen( { screen, tool }: { screen: Screen; tool: Tool } ) {
	switch ( tool.type ) {
		case 'tools':
			return <ToolsScreen screen={ screen } tool={ tool } />;
		case 'import':
			return <ImportScreen screen={ screen } tool={ tool } />;
		case 'export':
			return <ExportScreen screen={ screen } tool={ tool } />;
		case 'requests':
			return <RequestsScreen screen={ screen } tool={ tool } />;
		case 'health':
			return <HealthScreen screen={ screen } tool={ tool } />;
		case 'site-info':
			return <SiteInfoScreen screen={ screen } tool={ tool } />;
		case 'policy-guide':
			return <PolicyGuideScreen screen={ screen } tool={ tool } />;
		case 'revisions':
			// Those of another post are the same screen for the router.
			return (
				<RevisionsScreen
					key={ tool.postId }
					screen={ screen }
					tool={ tool }
				/>
			);
		case 'link':
			return (
				<LinkScreen key={ tool.id } screen={ screen } tool={ tool } />
			);
		case 'my-sites':
			return <MySitesScreen screen={ screen } tool={ tool } />;
		case 'delete-site':
			return <DeleteSiteScreen screen={ screen } tool={ tool } />;
		case 'updates':
			return <UpdatesScreen screen={ screen } tool={ tool } />;
		case 'widgets':
			return <WidgetsScreen screen={ screen } tool={ tool } />;
		case 'installation':
			return <InstallationScreen screen={ screen } tool={ tool } />;
		case 'file-editor':
			return <FileEditorScreen screen={ screen } tool={ tool } />;
		case 'network-setup':
			return <SetupScreen screen={ screen } tool={ tool } />;
		case 'network-upgrade':
			return <UpgradeScreen screen={ screen } tool={ tool } />;
		case 'user-deletion':
			return <UserDeletionScreen screen={ screen } tool={ tool } />;
	}
}
