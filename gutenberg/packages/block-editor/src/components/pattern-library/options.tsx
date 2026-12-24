import type { ComponentType } from 'react';
import { useSelect } from '@wordpress/data';
import { store as blockEditorStore } from '../../store';
import { patternOptionsKey } from '../../store/private-keys';
import { unlock } from '../../lock-unlock';
import { INSERTER_PATTERN_TYPES } from '../inserter/block-patterns-tab/utils';
import { getPatternRef, isComponent } from './groups';
import type { PatternOptionsControlProps, PatternOptionsProps } from './types';

/**
 * Controls for the options of a component. The block library knows what the
 * options are, and depends on this package, so the controls are a setting.
 *
 * @param props
 * @param props.pattern  The pattern.
 * @param props.onChange Called with the name of the pattern and all of its values.
 * @param props.children Shows more, from the blocks of the pattern.
 */
export function PatternOptions( {
	pattern,
	onChange,
	children,
	...props
}: PatternOptionsProps ) {
	const Control = useSelect(
		( select ) =>
			unlock( select( blockEditorStore ) ).getSettings()[
				patternOptionsKey
			] as ComponentType< PatternOptionsControlProps > | undefined,
		[]
	);
	if ( ! Control || ! isComponent( pattern ) ) {
		return children?.( pattern.blocks ) ?? null;
	}
	return (
		// The setting is a component that is defined elsewhere.
		// eslint-disable-next-line react-hooks/static-components
		<Control
			{ ...props }
			patternRef={ getPatternRef( pattern ) }
			blocks={
				pattern.type === INSERTER_PATTERN_TYPES.user
					? pattern.blocks
					: undefined
			}
			onChange={ ( values ) => onChange( pattern.name, values ) }
		>
			{ children }
		</Control>
	);
}
