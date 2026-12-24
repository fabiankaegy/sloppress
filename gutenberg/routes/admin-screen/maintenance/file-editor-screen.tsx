'use client';

import { useRef, useState } from '@wordpress/element';
import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import { SelectControl } from '@wordpress/ui';
import type { ToolProps } from '../tools/types';
import { FilePanel } from './file-panel';
import { FileTree } from './file-tree';
import { HtmlText } from './html';
import type { FileEditor } from './file-editor-types';
import { WarningDialog } from './warning-dialog';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import './file-editor.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

/**
 * The editor for the files of plugins or themes.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.tool   The files, and the current one.
 */
export function FileEditorScreen( { screen, tool }: ToolProps< FileEditor > ) {
	const admin = useAdminScreen( screen );
	const { navigate, isNavigating, showMessage } = admin;
	const { itemType, item, picker, path, editor } = tool;
	const filesRef = useRef< HTMLDivElement >( null );

	// The file that the user opened. Without room for two panels, only that one shows, and
	// otherwise the files.
	const [ openPath, setOpenPath ] = useState(
		screen.args.file ? path : undefined
	);
	const [ chosen, setChosen ] = useState( item );
	const shownItem = isNavigating ? chosen : item;

	const getUrl = ( args: Record< string, string > ) =>
		`${ screen.file }?${ new URLSearchParams( args ) }`;

	return (
		<AdminScreen
			admin={ admin }
			width="navigation"
			panels={
				editor && (
					<FilePanel
						key={ `${ item } ${ path }` }
						path={ path }
						editor={ editor }
						isOpen={ openPath === path }
						onClose={ () => setOpenPath( undefined ) }
						onFocusFiles={ () =>
							filesRef.current
								?.querySelector< HTMLElement >(
									'[role="treeitem"][tabindex="0"]'
								)
								?.focus()
						}
						showMessage={ showMessage }
					/>
				)
			}
		>
			<div ref={ filesRef } className="admin-app__file-list">
				<SelectControl
					label={ picker.label }
					items={ picker.elements }
					value={ picker.elements.find(
						( { value } ) => value === shownItem
					) }
					onValueChange={ ( element ) => {
						if ( element?.value && element.value !== item ) {
							setChosen( element.value );
							setOpenPath( undefined );
							navigate(
								getUrl( { [ itemType ]: element.value } )
							);
						}
					} }
				/>
				<h2>{ tool.filesLabel }</h2>
				{ tool.note && <HtmlText html={ tool.note } /> }
				<FileTree
					key={ item }
					label={ tool.filesLabel }
					files={ tool.files }
					current={ path }
					getUrl={ ( file ) =>
						getUrl( { file, [ itemType ]: item } )
					}
					onOpen={ ( file ) => {
						setOpenPath( file );
						return file === path;
					} }
				/>
			</div>
			{ tool.warning && <WarningDialog warning={ tool.warning } /> }
		</AdminScreen>
	);
}
