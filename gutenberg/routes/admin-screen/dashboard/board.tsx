import { useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { CONTEXTS } from './layout';
import { useBoard } from './use-board';
import { useWidgetHeights } from './widget-heights';

/** The contexts on each side of a board with two columns. */
const SIDES = [
	[ 0, 2 ],
	[ 1, 3 ],
];

/**
 * The widgets, in as many columns as fit.
 *
 * @param props What `useBoard()` needs.
 */
export function Board(
	props: Omit<
		Parameters< typeof useBoard >[ 0 ],
		'ref' | 'names' | 'hideLabel' | 'dragLabel'
	>
) {
	const ref = useRef< HTMLDivElement >( null );
	const renderList = useBoard( {
		...props,
		ref,
		names: CONTEXTS,
		hideLabel: __( 'Hide from the dashboard' ),
		dragLabel: __( 'Drag widgets here' ),
	} );
	useWidgetHeights( ref );
	return (
		<div
			ref={ ref }
			// eslint-disable-next-line no-restricted-syntax -- Plugins have styles for it.
			id="dashboard-widgets"
			className="metabox-holder admin-app__board"
		>
			{ SIDES.map( ( contexts ) => (
				<div key={ contexts[ 0 ] } className="admin-app__board-side">
					{ contexts.map( renderList ) }
				</div>
			) ) }
		</div>
	);
}
