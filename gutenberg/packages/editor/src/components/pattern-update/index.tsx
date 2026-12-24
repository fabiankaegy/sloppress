import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { store as interfaceStore } from '@wordpress/interface';
import { store as noticesStore } from '@wordpress/notices';
import PatternUpdateModal from './modal';
import usePatternUpdate from './use-pattern-update';

export const modalName = 'editor/pattern-update';
const NOTICE_ID = 'pattern-update';

/**
 * Says that the original of the pattern that is open has a new version, and lets people
 * choose what to take over.
 *
 * @return The modal, once someone opens it.
 */
export default function PatternUpdate() {
	const update = usePatternUpdate();
	const isActive = useSelect(
		( select ) => select( interfaceStore ).isModalActive( modalName ),
		[]
	);
	const { openModal, closeModal } = useDispatch( interfaceStore );
	const { createInfoNotice, removeNotice } = useDispatch( noticesStore );
	const { invalidateResolution } = useDispatch( coreStore );
	const hasUpdate = !! update;

	useEffect( () => {
		if ( ! hasUpdate ) {
			return;
		}
		// The list of patterns says which ones have an update.
		return () => {
			invalidateResolution( 'getBlockPatterns', [] );
		};
	}, [ hasUpdate, invalidateResolution ] );

	useEffect( () => {
		if ( ! hasUpdate ) {
			return;
		}
		createInfoNotice(
			__(
				'The original of this pattern has a new version. Your changes are still in place.'
			),
			{
				id: NOTICE_ID,
				actions: [
					{
						label: __( 'Review update' ),
						onClick: () => openModal( modalName ),
					},
				],
			}
		);
		return () => {
			removeNotice( NOTICE_ID );
		};
	}, [ hasUpdate, createInfoNotice, removeNotice, openModal ] );

	return isActive && update ? (
		<PatternUpdateModal update={ update } onClose={ closeModal } />
	) : null;
}
