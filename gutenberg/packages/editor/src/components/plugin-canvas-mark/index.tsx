import clsx from 'clsx';
import type { ComponentProps, ReactElement, ReactNode, RefObject } from 'react';
import {
	createSlotFill,
	Popover as WCPopover,
	__experimentalUseSlotFills as useSlotFills,
} from '@wordpress/components';
import { privateApis } from '@wordpress/block-editor';
import { useInstanceId } from '@wordpress/compose';
import { useSelect } from '@wordpress/data';
import {
	createContext,
	createPortal,
	useContext,
	useLayoutEffect,
	useMemo,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { Badge } from '@wordpress/ui';
import { unlock } from '../../lock-unlock';
import { createHighlighter, type Highlighter } from './highlighter';
import { useMarkNavigation } from './use-mark-navigation';
import {
	findText,
	useTextHighlight,
	type MarkRange,
} from './use-text-highlight';
import styles from './style.module.scss';

const { BlockCanvasCover } = unlock( privateApis );

type Intent = NonNullable< ComponentProps< typeof Badge >[ 'intent' ] >;

interface PluginCanvasMarkProps {
	children?: ReactNode;
	clientId?: string;
	icon?: ReactNode;
	intent?: Intent;
	isActive?: boolean;
	label: string;
	onClick?: () => void;
	range?: MarkRange;
	text?: string;
}

interface PinProps extends Omit< PluginCanvasMarkProps, 'children' | 'text' > {
	hasPopover: boolean;
	setElement: ( element: HTMLButtonElement | null ) => void;
}

const NAME = 'PluginCanvasMark';
const { Fill, Slot } = createSlotFill( NAME );

// The title is a block when the canvas shows the template.
const TITLE_SELECTOR = '.wp-block-post-title:not(.wp-block-post-template *)';

const HighlighterContext = createContext< Highlighter | undefined >(
	undefined
);

/**
 * Marks a block, or some of its text, in the canvas. A pin next to the block
 * tells what the mark is about. The content does not change.
 *
 * Marks stay on their block when it moves, and on their text when it is edited.
 *
 * @param {Object}          props                              Component properties.
 * @param {React.ReactNode} [props.children]                   What a popover shows when the user opens the mark.
 * @param {string}          [props.clientId]                   The client ID of the block. Without it, the mark is on the title.
 * @param {React.ReactNode} [props.icon]                       An icon or an image for the pin, instead of a dot.
 * @param {string}          [props.intent='none']              The meaning of the mark, which decides its color: `high`, `medium`, `low`, `stable`, `informational`, `draft` or `none`.
 * @param {boolean}         [props.isActive]                   Whether to emphasize the mark and outline its block.
 * @param {string}          props.label                        What the mark is about.
 * @param {() => void}      [props.onClick]                    The function to call when the user clicks the pin.
 * @param {string}          [props.text]                       The text to mark. The mark is on the first place in the block that has it, and only there while the block has it.
 * @param {Object}          [props.range]                      The position of the text to mark, for example when the block has the same text twice.
 * @param {string}          [props.range.attributeKey=content] The attribute that contains the text.
 * @param {number}          props.range.start                  The position of the first character, without formatting.
 * @param {number}          props.range.end                    The position after the last character.
 *
 * @example
 * ```jsx
 * import { __ } from '@wordpress/i18n';
 * import { PluginCanvasMark } from '@wordpress/editor';
 *
 * const WeakWord = ( { clientId } ) => (
 * 	<PluginCanvasMark
 * 		clientId={ clientId }
 * 		text="very"
 * 		intent="medium"
 * 		label={ __( 'Weak word' ) }
 * 	>
 * 		<p>{ __( 'Try a stronger word.' ) }</p>
 * 	</PluginCanvasMark>
 * );
 * ```
 *
 * @return The rendered component.
 */
function PluginCanvasMark( {
	children,
	isActive,
	onClick,
	text,
	...props
}: PluginCanvasMarkProps ) {
	const id = useInstanceId( PluginCanvasMark, 'editor-canvas-mark' );
	const [ element, setElement ] = useState< HTMLButtonElement | null >(
		null
	);
	const [ isOpen, setIsOpen ] = useState( false );
	const hasPopover = !! children;
	const { clientId } = props;
	const foundRange = useSelect(
		( select ) => ( text ? findText( select, text, clientId ) : undefined ),
		[ clientId, text ]
	);

	if ( text && ! foundRange ) {
		return null;
	}

	return (
		<>
			<Fill>
				<Pin
					{ ...props }
					range={ foundRange ?? props.range }
					// The layer sorts the pins into one group for each block.
					key={ id }
					hasPopover={ hasPopover }
					isActive={ isActive || isOpen }
					onClick={ () => {
						setIsOpen( hasPopover && ! isOpen );
						onClick?.();
					} }
					setElement={ setElement }
				/>
			</Fill>
			{ isOpen && element && (
				<WCPopover
					anchor={ element }
					className="editor-canvas-mark__popover"
					focusOnMount
					offset={ 8 }
					onClose={ () => setIsOpen( false ) }
					onFocusOutside={ () => {
						// The pin closes the popover itself.
						if ( ! element.matches( ':active' ) ) {
							setIsOpen( false );
						}
					} }
					// Next to the block, so that it stays visible.
					placement="right-start"
					role="dialog"
					aria-label={ props.label }
				>
					{ children }
				</WCPopover>
			) }
		</>
	);
}

function Pin( {
	clientId,
	hasPopover,
	icon,
	intent = 'none',
	isActive,
	label,
	onClick,
	range,
	setElement,
}: PinProps ) {
	useTextHighlight( {
		clientId,
		highlighter: useContext( HighlighterContext ),
		name: `wp-mark-${ intent }${ isActive ? '-active' : '' }`,
		range,
		titleSelector: TITLE_SELECTOR,
	} );
	return (
		<button
			ref={ setElement }
			type="button"
			aria-expanded={ hasPopover ? isActive : undefined }
			aria-haspopup={ hasPopover ? 'dialog' : undefined }
			className={ clsx(
				styles.pin,
				styles[ `is-${ intent }` ],
				isActive && styles[ 'is-active' ]
			) }
			onClick={ onClick }
		>
			<span className={ styles.icon } aria-hidden="true">
				{ icon ?? <span className={ styles.dot } /> }
			</span>
			<span className={ styles.label }>{ label }</span>
		</button>
	);
}

/**
 * Renders the pins of each block next to it. CSS keeps them there, so nothing
 * is measured while someone writes, scrolls, zooms, or moves blocks.
 *
 * @param fills The fills of the slot, each with one pin.
 * @return The groups.
 */
function renderGroups( fills: ReactNode ) {
	const groups = new Map< string, ReactElement< PinProps >[] >();
	for ( const pin of ( fills as ReactElement< PinProps >[][] ).flat() ) {
		const clientId = pin.props.clientId ?? '';
		groups.set( clientId, [ ...( groups.get( clientId ) ?? [] ), pin ] );
	}
	return [ ...groups ].map( ( [ clientId, pins ] ) => {
		const positionAnchor = `--wp-mark-${ clientId || 'title' }`;
		const selector = clientId
			? `[data-block="${ clientId }"]`
			: TITLE_SELECTOR;
		const active = pins.find( ( { props } ) => props.isActive );
		return (
			<div key={ clientId } data-marks={ selector }>
				<style>{ `${ selector }{anchor-name:${ positionAnchor }}` }</style>
				{ active && (
					<div
						className={ clsx(
							styles.outline,
							styles[ `is-${ active.props.intent ?? 'none' }` ]
						) }
						style={ { positionAnchor } }
					/>
				) }
				<div className={ styles.pins } style={ { positionAnchor } }>
					{ pins }
				</div>
			</div>
		);
	} );
}

function Layer( {
	containerRef,
}: {
	containerRef: RefObject< HTMLElement | null >;
} ) {
	const [ container, setContainer ] = useState< HTMLElement | null >( null );
	useLayoutEffect(
		() => setContainer( containerRef.current ),
		[ containerRef ]
	);
	const highlighter = useMemo(
		() => container && createHighlighter( container ),
		[ container ]
	);
	const navigationRef = useMarkNavigation();

	// An element can only be placed next to a block when both are positioned
	// in the same element, so the layer is next to the blocks. That element can
	// be editable, and the pins must not be part of the text.
	return (
		container &&
		createPortal(
			<div
				ref={ navigationRef }
				role="group"
				aria-label={ __( 'Marks' ) }
				contentEditable={ false }
			>
				<HighlighterContext.Provider value={ highlighter! }>
					<Slot>{ renderGroups }</Slot>
				</HighlighterContext.Provider>
			</div>,
			container
		)
	);
}

function PluginCanvasMarkSlot() {
	if ( ! useSlotFills( NAME )?.length ) {
		return null;
	}
	return (
		<BlockCanvasCover.Fill>
			{ ( props: ComponentProps< typeof Layer > ) => (
				<Layer { ...props } />
			) }
		</BlockCanvasCover.Fill>
	);
}

PluginCanvasMark.Slot = PluginCanvasMarkSlot;

export default PluginCanvasMark;
