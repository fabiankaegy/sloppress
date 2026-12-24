import clsx from 'clsx';
import {
	Button as WCButton,
	Popover as WCPopover,
} from '@wordpress/components';
import { useContext, useMemo, useState } from '@wordpress/element';
import { __, isRTL, sprintf } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import { InspectorColumnContext } from './context';
import { ExtendPanelContext, PanelSectionContext } from './menu';
import type { SectionContextValue } from './section';
import MixedValue from './mixed-value';
import { useCopyStyle, useMixedValues } from './selection';
import { getStylePath } from './style-values';
import { useStyleOrigins } from './use-style-origins';

const keepPanel = ( panel: ReactNode ) => panel;

interface OriginProps {
	label: string;
	clientId: string;
	path?: string[];
	onReset?: () => void;
}

function Origins( { label, clientId, path, onReset }: OriginProps ) {
	const origins = useStyleOrigins( clientId, path );
	const next = origins.find( ( { id } ) => id !== 'block' );
	const isSetHere = !! onReset;
	return (
		<div className="block-editor-inspector-origins">
			<h3>{ label }</h3>
			{ origins.length > 0 ? (
				<ul>
					{ origins.map( ( origin, index ) => (
						<li
							key={ origin.id }
							className={ clsx( { 'is-current': index === 0 } ) }
						>
							<span>{ origin.label }</span>
							<span>{ origin.value ?? __( 'Custom' ) }</span>
						</li>
					) ) }
				</ul>
			) : (
				<p>
					{ isSetHere
						? __( 'Set on this block.' )
						: __( 'Not set. The browser decides.' ) }
				</p>
			) }
			{ isSetHere && (
				<WCButton
					__next40pxDefaultSize
					variant="secondary"
					onClick={ onReset }
				>
					{ next?.value
						? sprintf(
								/* translators: %s: The value that applies after the reset, such as "Large". */
								__( 'Reset to %s' ),
								next.value
							)
						: __( 'Reset' ) }
				</WCButton>
			) }
		</div>
	);
}

interface MarkProps {
	label: string;
	clientId: string;
	path?: string[];
	isSetHere: boolean;
	onReset?: () => void;
}

/**
 * Says where the value of a control comes from: a dot when it is set on this
 * block, and a ring, which only shows up with the pointer or the focus, when it
 * comes from somewhere else. Everything else renders when someone asks, because
 * there is one for each control.
 *
 * @param props
 * @param props.label
 * @param props.clientId
 * @param props.path
 * @param props.isSetHere
 * @param props.onReset
 */
function OriginMark( {
	label,
	clientId,
	path,
	isSetHere,
	onReset,
}: MarkProps ) {
	const [ anchor, setAnchor ] = useState< HTMLButtonElement | null >( null );
	const [ isOpen, setIsOpen ] = useState( false );
	const [ hasHint, setHasHint ] = useState( false );
	const close = () => {
		setIsOpen( false );
		anchor?.focus();
	};
	const text = isSetHere
		? /* translators: %s: Name of a setting, such as "Font size". */
			sprintf( __( '%s is set on this block' ), label )
		: /* translators: %s: Name of a setting, such as "Font size". */
			sprintf( __( 'Where %s comes from' ), label );
	return (
		<>
			<button
				ref={ setAnchor }
				type="button"
				data-setting={ label }
				className={ clsx( 'block-editor-inspector-origin', {
					'is-set': isSetHere,
				} ) }
				aria-expanded={ isOpen }
				aria-label={ text }
				onMouseEnter={ () => setHasHint( true ) }
				onMouseLeave={ () => setHasHint( false ) }
				onFocus={ ( { currentTarget } ) =>
					setHasHint( currentTarget.matches( ':focus-visible' ) )
				}
				onBlur={ () => setHasHint( false ) }
				// The search names all settings, so that only changes are one
				// more stop on the way.
				tabIndex={ isSetHere ? 0 : -1 }
				onClick={ () => setIsOpen( ! isOpen ) }
			/>
			{ hasHint && ! isOpen && (
				<WCPopover
					anchor={ anchor }
					placement={ isRTL() ? 'right' : 'left' }
					offset={ 4 }
					animate={ false }
					focusOnMount={ false }
					className="block-editor-inspector-origin-hint"
				>
					{ text }
				</WCPopover>
			) }
			{ isOpen && (
				<WCPopover
					anchor={ anchor }
					placement={ isRTL() ? 'right-start' : 'left-start' }
					offset={ 4 }
					onClose={ close }
				>
					<Origins
						label={ label }
						clientId={ clientId }
						path={ path }
						onReset={
							onReset &&
							( () => {
								onReset();
								close();
							} )
						}
					/>
				</WCPopover>
			) }
		</>
	);
}

/**
 * A control for several blocks. It only shows up when all of them have the same
 * value.
 *
 * @param props
 * @param props.label
 * @param props.path
 * @param props.children
 */
function SharedControl( {
	label,
	path,
	children,
}: {
	label: string;
	path?: string[];
	children?: ReactNode;
} ) {
	const { clientId, clientIds } = useContext( InspectorColumnContext )!;
	const mixedValues = useMixedValues( clientIds, path );
	const copyStyle = useCopyStyle( clientIds, path );
	const [ isShown, setIsShown ] = useState( false );
	return mixedValues && ! isShown ? (
		<MixedValue
			label={ label }
			values={ mixedValues }
			onChoose={ copyStyle }
			onOpen={ () => {
				// The control shows the value of the first block, so it has to
				// be the one of all.
				copyStyle( clientId );
				setIsShown( true );
			} }
		/>
	) : (
		children
	);
}

/**
 * Is around each control of a section.
 *
 * @param props
 * @param props.label
 * @param props.hasValue
 * @param props.onDeselect
 * @param props.children
 */
export default function SectionItem( {
	label,
	hasValue,
	onDeselect,
	children,
}: {
	label: string;
	hasValue: () => boolean;
	onDeselect?: () => void;
	children?: ReactNode;
} ) {
	const { id, hasStyles } = useContext(
		PanelSectionContext
	) as SectionContextValue;
	const { clientId, clientIds, isStyleState } = useContext(
		InspectorColumnContext
	)!;
	// The origins of a state are not known, only that it has a value.
	const path = useMemo(
		() => ( isStyleState ? undefined : getStylePath( id, label ) ),
		[ id, isStyleState, label ]
	);
	const isSetHere = hasValue();

	return (
		<PanelSectionContext.Provider value={ undefined }>
			<ExtendPanelContext.Provider value={ keepPanel }>
				{ clientIds ? (
					<SharedControl label={ label } path={ path }>
						{ children }
					</SharedControl>
				) : (
					children
				) }
				{ hasStyles && ! clientIds && ( isSetHere || path ) ? (
					<OriginMark
						label={ label }
						clientId={ clientId }
						path={ path }
						isSetHere={ isSetHere }
						onReset={ isSetHere ? onDeselect : undefined }
					/>
				) : (
					<span hidden data-setting={ label } />
				) }
			</ExtendPanelContext.Provider>
		</PanelSectionContext.Provider>
	);
}
