import { Button as WCButton } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { chevronLeft, chevronRight } from '@wordpress/icons';
import { selectOne, selectSide, type Selection } from './selection';

/**
 * The slider with all revisions, from old to new. It has two handles while the user picks both.
 *
 * @param props
 * @param props.count     The number of revisions.
 * @param props.selection The revisions that show.
 * @param props.describe  Returns the text for a revision.
 * @param props.onChange  Shows others.
 */
export function RevisionSlider( {
	count,
	selection,
	describe,
	onChange,
}: {
	count: number;
	selection: Selection;
	describe: ( index: number ) => string;
	onChange: ( selection: Selection ) => void;
} ) {
	const { from, to, isCompare } = selection;
	const last = Math.max( count - 1, 1 );
	const change = ( side: 'from' | 'to', index: number ) =>
		onChange(
			isCompare
				? selectSide( selection, side, index, count )
				: selectOne( index )
		);
	const renderHandle = ( side: 'from' | 'to', value: number ) => (
		<input
			key={ side }
			type="range"
			className={ `is-${ side }` }
			min={ 0 }
			max={ count - 1 }
			value={ value }
			aria-label={
				// eslint-disable-next-line no-nested-ternary -- It has three names.
				! isCompare
					? __( 'Revision' )
					: side === 'from'
						? __( 'Older revision' )
						: __( 'Newer revision' )
			}
			aria-valuetext={ describe( value ) }
			onChange={ ( { target } ) =>
				change( side, Number( target.value ) )
			}
		/>
	);
	return (
		<div className="admin-app__revision-slider">
			<WCButton
				icon={ chevronLeft }
				size="compact"
				label={ __( 'Previous revision' ) }
				disabled={ to <= ( isCompare ? 1 : 0 ) }
				accessibleWhenDisabled
				onClick={ () => change( 'to', to - 1 ) }
			/>
			<div
				className={ `admin-app__revision-track${
					isCompare ? ' is-compare' : ''
				}` }
				style={
					{
						'--from': isCompare ? from / last : 0,
						'--to': to / last,
					} as React.CSSProperties
				}
			>
				{ isCompare && renderHandle( 'from', from ) }
				{ renderHandle( 'to', to ) }
			</div>
			<WCButton
				icon={ chevronRight }
				size="compact"
				label={ __( 'Next revision' ) }
				disabled={ to >= count - 1 }
				accessibleWhenDisabled
				onClick={ () => change( 'to', to + 1 ) }
			/>
			<span className="admin-app__revision-place" aria-hidden="true">
				{ isCompare
					? sprintf(
							/* translators: 1, 2: The numbers of two revisions. 3: The number of all revisions. */
							__( '%1$d and %2$d of %3$d' ),
							from + 1,
							to + 1,
							count
						)
					: sprintf(
							/* translators: 1: The number of a revision. 2: The number of all revisions. */
							__( '%1$d of %2$d' ),
							to + 1,
							count
						) }
			</span>
		</div>
	);
}
