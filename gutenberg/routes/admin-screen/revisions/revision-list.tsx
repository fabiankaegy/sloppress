import { useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Badge } from '@wordpress/ui';
import { selectOne, selectSide, type Selection } from './selection';
import type { Author, Revision } from './types';

/**
 * All revisions, with the newest one first. They are radio buttons, so the arrow keys work.
 *
 * @param props
 * @param props.revisions The revisions.
 * @param props.authors   Their authors.
 * @param props.selection The revisions that show.
 * @param props.describe  Returns the text for a revision.
 * @param props.onChange  Shows others.
 */
export function RevisionList( {
	revisions,
	authors,
	selection,
	describe,
	onChange,
}: {
	revisions: Revision[];
	authors: Author[];
	selection: Selection;
	describe: ( index: number ) => string;
	onChange: ( selection: Selection ) => void;
} ) {
	const ref = useRef< HTMLUListElement >( null );
	const { from, to, isCompare } = selection;
	useEffect( () => {
		// Only this list scrolls, and not the page around it.
		const item = ref.current!.children[ revisions.length - 1 - to ];
		const scroller = ref.current!.closest( '.admin-app__panel-content' )!;
		const { top, bottom } = item.getBoundingClientRect();
		const box = scroller.getBoundingClientRect();
		if ( box.height && ( top < box.top || bottom > box.bottom ) ) {
			scroller.scrollTop +=
				top - box.top - ( box.height - ( bottom - top ) ) / 2;
		}
	}, [ to, revisions ] );

	const renderRadio = (
		side: 'from' | 'to',
		index: number,
		label: string
	) => (
		<input
			type="radio"
			name={ `admin-app-revision-${ side }` }
			aria-label={ `${ label } ${ describe( index ) }`.trim() }
			checked={ index === ( side === 'from' ? from : to ) }
			// Only what is older can come first.
			disabled={
				isCompare &&
				index === ( side === 'from' ? revisions.length - 1 : 0 )
			}
			onChange={ () =>
				onChange(
					isCompare
						? selectSide( selection, side, index, revisions.length )
						: selectOne( index )
				)
			}
		/>
	);

	return (
		<ul
			ref={ ref }
			className={ `admin-app__revision-list${
				isCompare ? ' is-compare' : ''
			}` }
		>
			{ revisions
				.map( ( revision, index ) => {
					const { id, author, date, timeAgo, isAutosave, isCurrent } =
						revision;
					const Row = isCompare ? 'div' : 'label';
					return (
						<li key={ id }>
							<Row
								className={
									index === to ||
									( isCompare && index === from )
										? 'is-selected'
										: undefined
								}
							>
								{ isCompare &&
									renderRadio(
										'from',
										index,
										__( 'Compare from:' )
									) }
								{ renderRadio(
									'to',
									index,
									isCompare ? __( 'Compare to:' ) : ''
								) }
								<span>
									<strong>{ date }</strong>
									<span>
										{ `${ authors[ author ].name } · ${ timeAgo }` }
									</span>
								</span>
								{ isAutosave && (
									<Badge intent="informational">
										{ __( 'Autosave' ) }
									</Badge>
								) }
								{ isCurrent && (
									<Badge>{ __( 'Current' ) }</Badge>
								) }
							</Row>
						</li>
					);
				} )
				.reverse() }
		</ul>
	);
}
