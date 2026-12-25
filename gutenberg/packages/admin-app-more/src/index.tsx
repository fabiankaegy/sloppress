import { registerBundle } from '@wordpress/routes-admin-app';
import { FileScreen } from '../../../routes/admin-media/file-screen';
import { MediaLibrary } from '../../../routes/admin-media/media-library';
import { UploadScreen } from '../../../routes/admin-media/upload-screen';
import { AuthorizeScreen } from '../../../routes/admin-screen/core-pages/authorize-screen';
import { OptionsScreen } from '../../../routes/admin-screen/core-pages/options-screen';
import { DashboardScreen } from '../../../routes/admin-screen/dashboard/dashboard-screen';
import { PluginsScreen } from '../../../routes/admin-screen/directory/plugins-screen';
import { ThemeDirectoryScreen } from '../../../routes/admin-screen/directory/themes-screen';
import { pages } from '../../../routes/admin-screen/pages';
import { ThemesScreen } from '../../../routes/admin-screen/themes-screen';
import { ToolScreen } from '../../../routes/admin-screen/tools/tool-screen';
import type { Screen } from '../../../routes/admin-screen/types';

function MoreScreens( { screen, page }: { screen: Screen; page?: string } ) {
	if ( page ) {
		const Page = pages[ page ];
		return <Page key={ page } screen={ screen } />;
	}
	const { file } = screen;
	if ( screen.dashboard ) {
		return (
			<DashboardScreen
				key={ screen.dashboard.page }
				screen={ { ...screen, dashboard: screen.dashboard } }
			/>
		);
	}
	if ( screen.request ) {
		return (
			<AuthorizeScreen
				key={ file }
				screen={ screen }
				request={ screen.request }
			/>
		);
	}
	if ( screen.options ) {
		return (
			<OptionsScreen
				key={ `${ file } ${ screen.args.id }` }
				screen={ screen }
				options={ screen.options }
			/>
		);
	}
	if ( screen.directory?.itemType === 'theme' ) {
		return (
			<ThemeDirectoryScreen
				key={ file }
				screen={ screen }
				directory={ screen.directory }
			/>
		);
	}
	if ( screen.directory ) {
		return (
			<PluginsScreen
				key={ file }
				screen={ screen }
				directory={ screen.directory }
			/>
		);
	}
	if ( screen.themes ) {
		return (
			<ThemesScreen
				key={ file }
				screen={ screen }
				themes={ screen.themes }
			/>
		);
	}
	if ( screen.tool ) {
		return (
			<ToolScreen
				key={ `${ file } ${ screen.tool.type }` }
				screen={ screen }
				tool={ screen.tool }
			/>
		);
	}
	if ( screen.media ) {
		const { media } = screen;
		if ( media.kind === 'library' ) {
			return (
				<MediaLibrary key={ file } screen={ screen } media={ media } />
			);
		}
		if ( media.kind === 'upload' ) {
			return (
				<UploadScreen key={ file } screen={ screen } media={ media } />
			);
		}
		if ( media.kind === 'file' ) {
			return (
				<FileScreen
					key={ media.file.id }
					screen={ screen }
					media={ media }
				/>
			);
		}
	}
	return null;
}

registerBundle( 'more', MoreScreens );
