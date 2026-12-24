import { Button as WCButton } from '@wordpress/components';
import { useCallback, useLayoutEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { search } from '@wordpress/icons';
import type { Section } from './context';
import { SearchableMenu } from './menu';
import type { MenuEntryGroup } from './menu';

/**
 * A search for every setting of the block, also for those that are not in view.
 *
 * @param props
 * @param props.sections
 * @param props.onToggle Called when the search opens, before it reads the
 *                       settings, and when it closes.
 */
export default function SettingsSearch( {
	sections,
	onToggle,
}: {
	sections: Map< string, Section >;
	onToggle: ( isOpen: boolean ) => void;
} ) {
	const [ button, setButton ] = useState< HTMLButtonElement | null >( null );
	const [ isOpen, setIsOpen ] = useState( false );
	const [ groups, setGroups ] = useState< MenuEntryGroup[] >();

	const toggle = useCallback(
		( next: boolean ) => {
			setIsOpen( next );
			setGroups( undefined );
			onToggle( next );
		},
		[ onToggle ]
	);
	const close = useCallback( () => toggle( false ), [ toggle ] );

	// The panels have rendered their controls by now.
	useLayoutEffect( () => {
		if ( ! isOpen ) {
			return;
		}
		const frame = window.requestAnimationFrame( () =>
			setGroups(
				Array.from( sections.values() )
					.sort( ( a, b ) =>
						// eslint-disable-next-line no-bitwise
						a.element.compareDocumentPosition( b.element ) &
						Node.DOCUMENT_POSITION_FOLLOWING
							? -1
							: 1
					)
					.map( ( { id, label, getItems } ) => ( {
						id,
						label,
						items: getItems(),
					} ) )
					.filter( ( { items } ) => items.length )
			)
		);
		return () => window.cancelAnimationFrame( frame );
	}, [ isOpen, sections ] );

	return (
		<>
			<WCButton
				ref={ setButton }
				size="small"
				icon={ search }
				label={ __( 'Find a setting' ) }
				aria-haspopup="dialog"
				aria-expanded={ isOpen }
				onClick={ () => toggle( ! isOpen ) }
			/>
			{ groups && (
				<SearchableMenu
					label={ __( 'Settings' ) }
					searchLabel={ __( 'Find a setting' ) }
					anchor={ button }
					onClose={ close }
					groups={ groups }
				/>
			) }
		</>
	);
}
