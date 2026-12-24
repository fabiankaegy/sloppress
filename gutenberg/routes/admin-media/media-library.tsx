import { useCallback, useMemo, useRef, useState } from '@wordpress/element';
import { ListScreen } from '../admin-screen/list-screen';
import type { Row } from '../admin-screen/list-table';
import { parseScreen } from '../admin-screen/parse-screen';
import type { AdminScreen } from '../admin-screen/types';
import { DetailsPanel } from './details-panel';
import { mediaConfig } from './media-config';
import type { MediaData } from './types';
import { useUploads } from './uploads';

/**
 * The media library: the list table as a grid or a table, and the details of the file
 * that is open next to it.
 *
 * @param props
 * @param props.screen The screen.
 */
export function MediaLibrary( { screen }: { screen: AdminScreen } ) {
	const { table } = useMemo(
		() => parseScreen( screen, mediaConfig ),
		[ screen ]
	);
	const [ openId, setOpenId ] = useState(
		// The classic grid has links to a file with it.
		() =>
			new URLSearchParams( screen.name.split( '?' )[ 1 ] ).get(
				'item'
			) ?? undefined
	);
	const hasChangedRef = useRef( false );
	const { actions, dropZone } = useUploads( screen, ( ids ) => {
		if ( ids.length === 1 ) {
			setOpenId( ids[ 0 ] );
		}
	} );
	const close = useCallback( () => {
		setOpenId( undefined );
		if ( hasChangedRef.current ) {
			hasChangedRef.current = false;
			void screen.submit( window.location.href );
		}
	}, [ screen ] );

	const openRow = useCallback( ( { id }: Row ) => setOpenId( id ), [] );
	const row = table?.rows.find( ( { id } ) => id === openId );
	return (
		table && (
			<>
				<ListScreen
					screen={ screen }
					table={ table }
					config={ mediaConfig }
					actions={ actions }
					openId={ openId }
					onOpenRow={ openRow }
				/>
				{ dropZone }
				{ openId && (
					<DetailsPanel
						key={ openId }
						id={ openId }
						file={ screen.data.items?.[ openId ] as MediaData }
						editUrl={ row?.href }
						screen={ screen }
						onClose={ close }
						onSave={ () => {
							hasChangedRef.current = true;
						} }
					/>
				) }
			</>
		)
	);
}
