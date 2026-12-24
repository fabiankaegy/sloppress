import { ColorIndicator } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { useContext, useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { store as blockEditorStore } from '../../store';
import { InspectorColumnContext } from './context';
import { useIsMixed } from './selection';
import {
	formatStyleValue,
	getLocalStyle,
	getStylePath,
	getStyleValue,
	getSwatch,
} from './style-values';

/**
 * Says in a few words what is set in a closed section, and shows its colors.
 *
 * @param props
 * @param props.sectionId
 * @param props.labels    The settings that have a value.
 */
function SummaryOfValues( {
	sectionId,
	labels,
}: {
	sectionId: string;
	labels: string[];
} ) {
	const { clientId, clientIds, isStyleState } = useContext(
		InspectorColumnContext
	)!;
	const isMixed = useIsMixed( clientIds, sectionId );
	const { attributes, features } = useSelect(
		( select ) => {
			const { getBlockAttributes, getSettings } =
				select( blockEditorStore );
			return {
				attributes: getBlockAttributes( clientId ),
				features: ( getSettings() as any ).__experimentalFeatures,
			};
		},
		[ clientId ]
	);
	const values = useMemo( () => {
		const style = getLocalStyle( attributes ?? {} );
		return labels.map( ( label ) => {
			const path = isStyleState
				? undefined
				: getStylePath( sectionId, label );
			const value = path && getStyleValue( style, path );
			return {
				label,
				swatch: path?.includes( 'color' )
					? getSwatch( value, features )
					: undefined,
				// What has no short value is there with its name.
				text: formatStyleValue( value, features ) ?? label,
			};
		} );
	}, [ attributes, features, isStyleState, labels, sectionId ] );

	if ( isMixed ) {
		return (
			<span className="block-editor-inspector-section__summary">
				{ __( 'Mixed' ) }
			</span>
		);
	}
	if ( ! values.length ) {
		return null;
	}

	return (
		<span className="block-editor-inspector-section__summary">
			{ values
				.filter( ( { swatch } ) => ! swatch )
				.map( ( { text } ) => text )
				.join( ', ' ) }
			{ values.map(
				( { label, text, swatch } ) =>
					swatch && (
						<ColorIndicator
							key={ label }
							className="block-editor-inspector-section__swatch"
							colorValue={ swatch }
							role="img"
							aria-label={ `${ label }: ${ text }` }
						/>
					)
			) }
		</span>
	);
}

/**
 * Most sections have nothing to say, so they do not ask.
 *
 * @param props
 * @param props.sectionId
 * @param props.labels
 */
export default function Summary( props: {
	sectionId: string;
	labels: string[];
} ) {
	const { clientIds } = useContext( InspectorColumnContext )!;
	return props.labels.length || clientIds ? (
		<SummaryOfValues { ...props } />
	) : null;
}
