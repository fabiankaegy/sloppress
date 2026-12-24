import type { ReactNode } from 'react';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { Button as WCButton } from '@wordpress/components';
import { useRegistry, useSelect } from '@wordpress/data';
import { Component } from '@wordpress/element';
import { Stack } from '@wordpress/ui';
import type { FoundProblem } from './types';

/** Leaves out the control of a check that fails. The message and the buttons stay. */
class ControlBoundary extends Component<
	{ children: ReactNode },
	{ hasError: boolean }
> {
	state = { hasError: false };

	static getDerivedStateFromError() {
		return { hasError: true };
	}

	render() {
		return this.state.hasError ? null : this.props.children;
	}
}

/**
 * The ways to fix a problem.
 *
 * @param props
 * @param props.problem  The problem.
 * @param props.onChange Called before something changes.
 */
export default function ProblemControls( {
	problem: { actions, check, clientId },
	onChange,
}: {
	problem: FoundProblem;
	onChange?: () => void;
} ) {
	const registry = useRegistry();
	const block = useSelect(
		( select ) => select( blockEditorStore ).getBlock( clientId ),
		[ clientId ]
	);
	const Edit = check.edit;
	if ( ! block ) {
		return null;
	}
	const setAttributes = ( attributes?: Record< string, any > | void ) => {
		if ( attributes ) {
			registry
				.dispatch( blockEditorStore )
				.updateBlockAttributes( clientId, attributes );
		}
	};
	return (
		<>
			{ Edit && (
				<ControlBoundary>
					<Edit
						attributes={ block.attributes }
						clientId={ clientId }
						setAttributes={ ( attributes ) => {
							onChange?.();
							setAttributes( attributes );
						} }
					/>
				</ControlBoundary>
			) }
			{ !! actions?.length && (
				<Stack gap="sm" wrap="wrap">
					{ actions.map( ( { callback, href, label } ) =>
						href ? (
							<WCButton
								key={ label }
								href={ href }
								target="_blank"
								variant="secondary"
								size="compact"
							>
								{ label }
							</WCButton>
						) : (
							<WCButton
								key={ label }
								variant="secondary"
								size="compact"
								onClick={ () => {
									onChange?.();
									setAttributes(
										callback?.( block, registry as any )
									);
								} }
							>
								{ label }
							</WCButton>
						)
					) }
				</Stack>
			) }
		</>
	);
}
