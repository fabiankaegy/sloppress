import { Fragment } from '@wordpress/element';
import { InlinePart } from './parts';
import { readReferences } from './markdown';

/**
 * The words of the person, as they wrote them. Only pages that they have ticked show with their titles.
 *
 * @param props
 * @param props.text     The words.
 * @param props.isChoice Whether the pages in it are ticked in the list above. Then the words are enough.
 */
export const Said = ( {
	text,
	isChoice = false,
}: {
	text: string;
	isChoice?: boolean;
} ) =>
	readReferences( text ).map( ( piece, index ) =>
		typeof piece === 'string' ? (
			<Fragment key={ index }>{ piece }</Fragment>
		) : (
			! isChoice &&
			piece.ids.map( ( id ) => (
				<span
					key={ `${ index }-${ id }` }
					className="assistant__chosen"
				>
					<InlinePart reference={ { ...piece, ids: [ id ] } } />
				</span>
			) )
		)
	);
