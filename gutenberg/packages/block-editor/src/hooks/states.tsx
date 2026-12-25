import { useSelect } from '@wordpress/data';
import { useMemo, useState } from '@wordpress/element';
import { privateApis as globalStylesEnginePrivateApis } from '@wordpress/global-styles-engine';
import { __, _x } from '@wordpress/i18n';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components -- The same menu as in the state control.
	Menu,
} from '@wordpress/ui';
import StateControl from '../components/global-styles/state-control';
import StateControlBadges from '../components/global-styles/state-control-badges';
import { useSettings } from '../components/use-settings';
import useAvailableContentStates, {
	useTermStates,
} from '../components/block-states/use-available-content-states';
import { getBlockCustomStates } from './custom-states';
import { store as blockEditorStore } from '../store';
import { getContentState, getContentStates } from '../utils/content-states';
import { getBoundFields } from '../utils/bound-fields';
import { unlock } from '../lock-unlock';
import type { StyleStateOption } from '../components/global-styles/types';
import type { BlockStatesControlProps, BlockStateBadgesProps } from './types';

const { getViewportSizes } = unlock( globalStylesEnginePrivateApis ) as {
	getViewportSizes: (
		settings: unknown
	) => { name: string; label: string }[];
};

export const PSEUDO_STATE_LABELS: Record< string, string > = {
	':hover': _x( 'Hover', 'Name for the CSS pseudo-class selector' ),
	':focus': _x( 'Focus', 'Name for the CSS pseudo-class selector' ),
	':focus-visible': _x(
		'Focus-visible',
		'Name for the CSS pseudo-class selector'
	),
	':active': _x( 'Active', 'Name for the CSS pseudo-class selector' ),
};

// Viewport states are selected globally via the editor's device preview.
const getDeviceStateOptions = (
	viewportSettings: unknown
): StyleStateOption[] =>
	getViewportSizes( viewportSettings )
		.filter( ( { name } ) => name !== 'desktop' )
		.map( ( { name, label } ) => ( { value: `@${ name }`, label } ) )
		.reverse();

// Keep in sync with WP_Theme_JSON_Gutenberg::VALID_BLOCK_PSEUDO_SELECTORS
// and packages/global-styles-engine/src/core/render.tsx.
export const VALID_BLOCK_PSEUDO_STATES: Record< string, string[] > = {
	'core/button': [ ':hover', ':focus', ':focus-visible', ':active' ],
	'core/navigation-link': [ ':hover', ':focus', ':focus-visible', ':active' ],
};

function getPseudoStateOptions( name: string ): StyleStateOption[] {
	const validStates = VALID_BLOCK_PSEUDO_STATES[ name ] ?? [];

	return validStates
		.filter( ( state ) => PSEUDO_STATE_LABELS[ state ] )
		.map( ( state ) => ( {
			value: state,
			label: PSEUDO_STATE_LABELS[ state ],
		} ) );
}

const getCustomStateOptions = (
	states: { name: string; label: string }[]
): StyleStateOption[] =>
	states.map( ( state ) => ( {
		value: state.name,
		label: state.label,
	} ) );

const DEFAULT_STATE_VALUE = 'default';
const EMPTY_STATE_OPTIONS: StyleStateOption[] = [];

/**
 * Renders a pseudo-state selector in the block card header.
 *
 * Viewport states are selected globally via the editor's device preview
 * (Responsive editing), so only pseudo-states are exposed here.
 *
 * @param props          Component props.
 * @param props.name     Block name.
 * @param props.clientId The block.
 * @param props.value    Currently selected style-state value.
 * @param props.onChange Callback when style-state selection changes.
 * @param props.children Optional menu content rendered after the
 *                       state groups.
 * @return State control component, or null if not applicable.
 */
export function BlockStatesControl( {
	name,
	clientId,
	value,
	onChange,
	children,
}: BlockStatesControlProps ) {
	const contentStates = useAvailableContentStates( clientId );
	const { taxonomies, TermsDialog } = useTermStates( clientId );
	const [ isChoosingTerms, setIsChoosingTerms ] = useState( false );
	const { hasList, hasFields } = useSelect(
		( select ) => {
			const { getBlockName, getClientIdsOfDescendants } =
				select( blockEditorStore );
			return {
				hasList: getClientIdsOfDescendants( clientId ).some(
					( id: string ) =>
						getBlockName( id ) === 'core/post-template'
				),
				hasFields: getBoundFields( select, clientId ).length > 0,
			};
		},
		[ clientId ]
	);
	const customStateOptions = useMemo(
		() =>
			getCustomStateOptions( [
				// Only what can happen: without a list, for example, there are always results.
				...getBlockCustomStates( name ).filter(
					( state ) =>
						( hasList || state.name !== '-no-results' ) &&
						( hasFields || state.name !== '-empty' )
				),
				...contentStates,
			] ),
		[ name, contentStates, hasList, hasFields ]
	);
	const pseudoStateOptions = useMemo(
		() => getPseudoStateOptions( name ),
		[ name ]
	);

	if ( ! customStateOptions.length && ! pseudoStateOptions.length ) {
		return null;
	}

	return (
		<>
			<StateControl
				customStates={ customStateOptions }
				customStateValue={ value?.custom ?? DEFAULT_STATE_VALUE }
				onChangeCustomState={ ( custom ) => onChange( { custom } ) }
				pseudoStates={ pseudoStateOptions }
				pseudoStateValue={ value?.pseudo ?? DEFAULT_STATE_VALUE }
				onChangePseudoState={ ( pseudo ) => onChange( { pseudo } ) }
				showText={ false }
			>
				{ taxonomies.length > 0 && (
					<Menu.Item onClick={ () => setIsChoosingTerms( true ) }>
						<Menu.ItemLabel>
							{ taxonomies.length === 1
								? `${ taxonomies[ 0 ].label }…`
								: __( 'Category or tag…' ) }
						</Menu.ItemLabel>
					</Menu.Item>
				) }
				{ pseudoStateOptions.length > 0 && children }
			</StateControl>
			{ isChoosingTerms && TermsDialog && (
				<TermsDialog
					taxonomies={ taxonomies }
					onSelect={ ( custom: string ) => {
						onChange( { custom } );
						setIsChoosingTerms( false );
					} }
					onClose={ () => setIsChoosingTerms( false ) }
				/>
			) }
		</>
	);
}

/**
 * Renders badges for the active style states of a block.
 *
 * @param props                     Component props.
 * @param props.name                Block name.
 * @param props.value               Currently selected style-state value.
 * @param props.isResponsiveEditing Whether Responsive editing is enabled.
 * @return Badges component, or null if there is nothing to show.
 */
export function BlockStateBadges( {
	name,
	value,
	isResponsiveEditing,
}: BlockStateBadgesProps ) {
	const termState = getContentState( value?.custom );
	const customStateOptions = useMemo(
		() =>
			getCustomStateOptions( [
				...getBlockCustomStates( name ),
				...getContentStates(),
				...( termState?.anyOf ? [ termState ] : [] ),
			] ),
		[ name, termState ]
	);
	const pseudoStateOptions = useMemo(
		() => getPseudoStateOptions( name ),
		[ name ]
	);
	const [ viewportSettings ] = useSettings( 'viewport' );
	const deviceStateOptions = useMemo(
		() => getDeviceStateOptions( viewportSettings ),
		[ viewportSettings ]
	);

	if (
		! customStateOptions.length &&
		! pseudoStateOptions.length &&
		! isResponsiveEditing
	) {
		return null;
	}

	return (
		<StateControlBadges
			viewportStates={
				isResponsiveEditing ? deviceStateOptions : EMPTY_STATE_OPTIONS
			}
			customStates={ customStateOptions }
			customStateValue={ value?.custom ?? DEFAULT_STATE_VALUE }
			pseudoStates={ pseudoStateOptions }
			viewportValue={ value?.viewport ?? DEFAULT_STATE_VALUE }
			pseudoStateValue={ value?.pseudo ?? DEFAULT_STATE_VALUE }
		/>
	);
}
