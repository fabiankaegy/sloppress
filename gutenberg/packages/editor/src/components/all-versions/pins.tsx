import { Button as WCButton } from '@wordpress/components';
import { useLayoutEffect, useState } from '@wordpress/element';
import { caution } from '@wordpress/icons';
import type { VersionProblem } from './use-layout-problems';

/**
 * Marks the blocks of a version that look broken. A click selects the block there.
 *
 * @param props
 * @param props.target   The document of the version.
 * @param props.problems What is broken.
 * @param props.scale    The size of the version.
 * @param props.left     What is cut off at the start of the screen, in pixels.
 * @param props.height   The height of the content. The blocks move with it.
 * @param props.onSelect Called with the block.
 */
export default function Pins( {
	target,
	problems,
	scale,
	left,
	height,
	onSelect,
}: {
	target?: Document;
	problems: VersionProblem[];
	scale: number;
	left: number;
	height?: number;
	onSelect: ( clientId: string ) => void;
} ) {
	const [ places, setPlaces ] = useState<
		{ clientId: string; x: number; y: number; message: string }[]
	>( [] );
	useLayoutEffect( () => {
		const clientIds = new Set( problems.map( ( item ) => item.clientId ) );
		setPlaces(
			[ ...clientIds ].flatMap( ( clientId ) => {
				const rect = target
					?.querySelector( `[data-block="${ clientId }"]` )
					?.getBoundingClientRect();
				return rect
					? {
							clientId,
							x: Math.min(
								rect.right,
								target!.defaultView!.innerWidth
							),
							y: rect.top,
							message: problems
								.filter(
									( item ) => item.clientId === clientId
								)
								.map( ( { message } ) => message )
								.join( ' ' ),
						}
					: [];
			} )
		);
	}, [ target, problems, height ] );
	return places.map( ( { clientId, x, y, message } ) => (
		<WCButton
			key={ clientId }
			className="editor-all-versions__pin"
			size="small"
			icon={ caution }
			label={ message }
			style={ {
				left: ( x - left ) * scale,
				top: y * scale,
			} }
			onClick={ () => onSelect( clientId ) }
		/>
	) );
}
