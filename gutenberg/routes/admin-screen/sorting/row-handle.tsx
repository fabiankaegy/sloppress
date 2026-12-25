import { useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { dragHandle } from '@wordpress/icons';
import { Icon } from '@wordpress/ui';
import type { Row } from '../types';
import { dragRow } from './drag-row';
import type { RowOrder } from './use-row-order';

/**
 * The handle that moves a row, with the pointer or the arrow keys.
 *
 * @param props
 * @param props.item  The row.
 * @param props.order What `useRowOrder()` returned.
 */
export function RowHandle( { item, order }: { item: Row; order: RowOrder } ) {
	const ref = useRef< HTMLButtonElement >( null );
	return (
		<button
			ref={ ref }
			type="button"
			className="admin-app__row-handle"
			aria-label={ sprintf(
				/* translators: %s: Name of an item. */
				__( 'Move “%s” with the arrow keys' ),
				item.title
			) }
			// The row would be selected.
			onClick={ ( event ) => event.stopPropagation() }
			onPointerDown={ ( event ) => {
				if ( event.button === 0 ) {
					dragRow(
						event.nativeEvent,
						item.id,
						order.getSiblings( item.id ),
						( place ) => order.move( item.id, place )
					);
				}
			} }
			onKeyDown={ ( event ) => {
				const direction = { ArrowUp: -1, ArrowDown: 1 }[ event.key ];
				if ( ! direction ) {
					return;
				}
				event.preventDefault();
				event.stopPropagation();
				const siblings = order.getSiblings( item.id );
				const place =
					siblings.findIndex( ( { id } ) => id === item.id ) +
					direction;
				if ( place >= 0 && place < siblings.length ) {
					order.move( item.id, place );
					// The browser forgets the focus of an element that moves.
					ref.current?.focus();
				}
			} }
		>
			<Icon icon={ dragHandle } />
		</button>
	);
}
