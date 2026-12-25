import { getBlockType, store as blocksStore } from '@wordpress/blocks';
import { useDispatch, useRegistry } from '@wordpress/data';
import {
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { store as blockEditorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import {
	applyStyleChange,
	describeColors,
	getStyleChange,
	isSharedWithSiblings,
	isStyleAttribute,
} from './style-change';
import type { Attributes } from './style-change';

/**
 * The matching blocks that can get a change.
 */
type Offer = {
	clientId: string;
	/** The attributes that each block gets, by client ID. */
	updates: Record< string, Attributes >;
	/** Whether someone does not want to see it. The command still has it. */
	isQuiet: boolean;
};

// A slider changes the block many times while it moves.
const SETTLE_DELAY = 200;

// Who did not use an offer this often wants to style these blocks one by one.
const MAX_IGNORED = 2;

/**
 * Watches the selected block, and finds the matching blocks after its look
 * changed. While someone types or selects, it only compares two references.
 *
 * @return The offer, and what can be done with it.
 */
export default function useMatchingStyles() {
	const registry = useRegistry();
	const { setAttributesPreview, updateBlockAttributes } = unlock(
		useDispatch( blockEditorStore )
	);
	const [ isPending, setIsPending ] = useState( false );
	const [ offer, setOffer ] = useState< Offer | null >( null );
	const offerRef = useRef< Offer | null >( null );
	const ignoredRef = useRef( new Map< string, number >() );
	const actionsRef = useRef( {
		find: () => {},
		clear: () => {},
	} );
	const isPreviewingRef = useRef( false );
	const stopPreview = useCallback( () => {
		if ( isPreviewingRef.current ) {
			isPreviewingRef.current = false;
			setAttributesPreview( null );
		}
	}, [ setAttributesPreview ] );

	useEffect( () => {
		const {
			getBlockAttributes,
			getBlockName,
			getBlockParents,
			getBlockRootClientId,
			getMatchingBlocks,
			getSelectedBlockClientId,
			__experimentalGetLastBlockAttributeChanges: getLastChanges,
		} = unlock( registry.select( blockEditorStore ) );

		let clientId: string | null = getSelectedBlockClientId();
		let attributes: Attributes | null =
			clientId && getBlockAttributes( clientId );
		let lastChanges = getLastChanges();
		// What the block had before the change that has not been offered yet.
		let before: Attributes | null = null;
		let timeout: ReturnType< typeof setTimeout > | undefined;

		const update = ( newOffer: Offer | null ) => {
			offerRef.current = newOffer;
			stopPreview();
			setOffer( newOffer );
		};

		const clear = () => {
			clearTimeout( timeout );
			timeout = undefined;
			before = null;
			setIsPending( false );
			if ( offerRef.current ) {
				update( null );
			}
		};

		const goOn = () => {
			const current = offerRef.current;
			if ( current && ! current.isQuiet ) {
				const ignored = ignoredRef.current;
				[ current.clientId, ...Object.keys( current.updates ) ].forEach(
					( id ) => ignored.set( id, ( ignored.get( id ) ?? 0 ) + 1 )
				);
			}
			clear();
		};

		const find = () => {
			if ( timeout === undefined ) {
				return;
			}
			clearTimeout( timeout );
			timeout = undefined;
			if ( ! clientId || ! attributes || ! before ) {
				return;
			}
			const source = attributes;
			const defaultStyle = registry
				.select( blocksStore )
				.getBlockStyles( getBlockName( clientId )! )
				?.find( ( { isDefault } ) => isDefault )?.name;
			const change = getStyleChange( before, source, defaultStyle );
			const isOnSameColor = ( a: string, b: string ) => {
				const parents = getBlockParents( a );
				const others = getBlockParents( b );
				const getColors = ( ids: string[], shared: string[] ) =>
					ids
						.filter( ( id ) => ! shared.includes( id ) )
						.map( ( id ) =>
							describeColors( getBlockAttributes( id ) )
						)
						.join();
				return (
					getColors( parents, others ) ===
					getColors( others, parents )
				);
			};
			const rootClientId = getBlockRootClientId( clientId );
			const matches: string[] = change.length
				? getMatchingBlocks( clientId, before )
				: [];
			const updates = Object.fromEntries(
				matches
					.filter(
						( id ) =>
							! isSharedWithSiblings( change ) ||
							getBlockRootClientId( id ) !== rootClientId
					)
					.map( ( id ) => [
						id,
						applyStyleChange( getBlockAttributes( id ), change, {
							defaultStyle,
							isOnSameColor: isOnSameColor( clientId!, id ),
						} ),
					] )
					.filter( ( [ , updated ] ) => updated )
			);
			update(
				Object.keys( updates ).length
					? {
							clientId,
							updates,
							isQuiet:
								( ignoredRef.current.get( clientId ) ?? 0 ) >=
								MAX_IGNORED,
						}
					: null
			);
		};

		const onChange = () => {
			const newClientId = getSelectedBlockClientId();
			const newAttributes = newClientId
				? getBlockAttributes( newClientId )
				: null;
			if ( newClientId !== clientId ) {
				goOn();
				clientId = newClientId;
				attributes = newAttributes;
				lastChanges = getLastChanges();
				return;
			}
			if ( newAttributes === attributes ) {
				return;
			}
			const previous = attributes;
			attributes = newAttributes;
			const changes = getLastChanges();
			const changed = changes !== lastChanges && changes?.[ clientId! ];
			lastChanges = changes;

			// Undo, or a change that came from somewhere else.
			if ( ! changed ) {
				clear();
				return;
			}
			const names = Object.keys( changed );
			if ( ! names.some( isStyleAttribute ) ) {
				const types = getBlockType( getBlockName( clientId! )! )
					?.attributes as
					Record< string, { role?: string } > | undefined;
				if ( names.some( ( name ) => types?.[ name ]?.role ) ) {
					goOn();
				}
				return;
			}
			before ??= previous;
			setIsPending( true );
			clearTimeout( timeout );
			timeout = setTimeout( find, SETTLE_DELAY );
		};

		actionsRef.current = { find, clear };
		const unsubscribe = registry.subscribe( onChange, blockEditorStore );
		return () => {
			unsubscribe();
			clearTimeout( timeout );
			stopPreview();
		};
	}, [ registry, stopPreview ] );

	const actions = useMemo( () => {
		return {
			/**
			 * Gives the change to the matching blocks, as one step for undo.
			 *
			 * @return The number of blocks that changed.
			 */
			apply() {
				actionsRef.current.find();
				const current = offerRef.current;
				if ( ! current ) {
					return 0;
				}
				const clientIds = Object.keys( current.updates );
				[ current.clientId, ...clientIds ].forEach( ( id ) =>
					ignoredRef.current.delete( id )
				);
				actionsRef.current.clear();
				updateBlockAttributes( clientIds, current.updates, {
					uniqueByBlock: true,
				} );
				return clientIds.length;
			},
			/**
			 * Shows the matching blocks with the change, or as they are.
			 *
			 * @param isShown Whether to show the change.
			 */
			preview( isShown: boolean ) {
				if ( isShown && offerRef.current ) {
					isPreviewingRef.current = true;
					setAttributesPreview( offerRef.current.updates );
				} else {
					stopPreview();
				}
			},
			/**
			 * Hides the offer, also the next ones for these blocks.
			 */
			dismiss() {
				const current = offerRef.current;
				if ( ! current ) {
					return;
				}
				[ current.clientId, ...Object.keys( current.updates ) ].forEach(
					( id ) => ignoredRef.current.set( id, MAX_IGNORED )
				);
				stopPreview();
				offerRef.current = { ...current, isQuiet: true };
				setOffer( offerRef.current );
			},
		};
	}, [ setAttributesPreview, stopPreview, updateBlockAttributes ] );

	return { offer, isPending, ...actions };
}
