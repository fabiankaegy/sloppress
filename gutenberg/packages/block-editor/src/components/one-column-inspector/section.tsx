import clsx from 'clsx';
import { Button as WCButton, Icon as WCIcon } from '@wordpress/components';
import type { PanelBody } from '@wordpress/components';
import { useRegistry } from '@wordpress/data';
import {
	cloneElement,
	useCallback,
	useContext,
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { chevronDown, chevronUp } from '@wordpress/icons';
import type { ComponentProps, ReactElement, ReactNode } from 'react';
import { store as blockEditorStore } from '../../store';
import { InspectorColumnContext } from './context';
import type { InspectorColumn } from './context';
import { PanelSectionContext } from './menu';
import { focusSetting, readControls } from './read-controls';
import SectionItem from './section-item';
import { useSharedStyles } from './selection';
import {
	formatStyleValue,
	getLocalStyle,
	getStylePath,
	getStyleValue,
} from './style-values';
import Summary from './summary';

// Sections of the block types that were selected before, which are open. So they
// do not have to render once to find out.
const hasDefaultControls = new Set< string >();

interface MenuItems {
	default: Record< string, boolean >;
	optional: Record< string, boolean >;
}

interface HeaderProps {
	label: string;
	menuItems: MenuItems;
	resetAll: () => void;
}

/**
 * What the header and the controls of a section need. They can be in another
 * part of the page, so it has to be in the context that slots pass on.
 */
export interface SectionContextValue {
	id: string;
	/** Whether its controls are styles, which can also come from the site. */
	hasStyles?: boolean;
	isOpen: boolean;
	isShowingAll: boolean;
	isAvailable?: ( label: string ) => boolean;
	Header: typeof SectionHeader;
	Item: typeof SectionItem;
	onToggle: () => void;
	onHeaderChange: ( header: HeaderProps ) => void;
}

const filterLabels = (
	items: Record< string, boolean >,
	isAvailable?: ( label: string ) => boolean
) =>
	isAvailable
		? Object.fromEntries(
				Object.entries( items ).filter( ( [ label ] ) =>
					isAvailable( label )
				)
			)
		: items;

const getLabels = ( { default: byDefault, optional }: MenuItems ) => ( {
	all: [ ...Object.keys( byDefault ), ...Object.keys( optional ) ],
	// Those with a value, and those that someone asked for.
	changed: Object.entries( { ...byDefault, ...optional } )
		.filter( ( [ , isChanged ] ) => isChanged )
		.map( ( [ label ] ) => label ),
	hidden: Object.keys( optional ).filter( ( label ) => ! optional[ label ] ),
	hasDefault: Object.keys( byDefault ).length > 0,
} );

function SectionHeader( header: HeaderProps ) {
	const { id, hasStyles, isOpen, isAvailable, onToggle, onHeaderChange } =
		useContext( PanelSectionContext ) as SectionContextValue;
	const menuItems = {
		default: filterLabels( header.menuItems.default, isAvailable ),
		optional: filterLabels( header.menuItems.optional, isAvailable ),
	};
	useLayoutEffect( () => onHeaderChange( header ) );
	return (
		<div className="block-editor-inspector-section__title">
			<h2>
				<WCButton
					__next40pxDefaultSize
					className="block-editor-inspector-section__toggle"
					aria-expanded={ isOpen }
					onClick={ onToggle }
				>
					<span>{ header.label }</span>
					{ ! isOpen && (
						<Summary
							sectionId={ id }
							hasStyles={ hasStyles }
							labels={ getLabels( menuItems ).changed }
						/>
					) }
					<WCIcon icon={ isOpen ? chevronUp : chevronDown } />
				</WCButton>
			</h2>
		</div>
	);
}

function useSection(
	column: InspectorColumn,
	id: string,
	isOpenByDefault: boolean
) {
	const ref = useRef< HTMLDivElement >( null );
	const { setIsOpen, openSections } = column;
	return {
		ref,
		isOpen: openSections[ id ] ?? isOpenByDefault,
		setIsOpen: useCallback(
			( isOpen: boolean ) => setIsOpen( id, isOpen ),
			[ setIsOpen, id ]
		),
	};
}

function OpenToolsPanelSection( {
	id,
	hasStyles,
	column,
	children,
}: {
	id: string;
	hasStyles?: boolean;
	column: InspectorColumn;
	children: ReactNode;
} ) {
	const registry = useRegistry();
	const key = `${ column.blockName }/${ id }`;
	const [ header, setHeader ] = useState< HeaderProps >();
	const [ showsAll, setShowsAll ] = useState( false );
	const isAvailable = useSharedStyles( column.clientIds, id );
	const menuItems = useMemo(
		() =>
			header && {
				default: filterLabels( header.menuItems.default, isAvailable ),
				optional: filterLabels(
					header.menuItems.optional,
					isAvailable
				),
			},
		[ header, isAvailable ]
	);
	const labels = menuItems && getLabels( menuItems );
	// The content of a pattern comes first, so only its design starts closed.
	const isDesignOfSection = column.isSection && ! column.isContent;
	// What has a value is open. It stays like that while the block is selected,
	// so that a reset closes nothing.
	const [ startsOpen, setStartsOpen ] = useState< boolean >();
	if ( startsOpen === undefined && labels?.all.length ) {
		setStartsOpen(
			! isDesignOfSection &&
				( hasStyles
					? id === column.firstStyle || labels.changed.length > 0
					: labels.hasDefault )
		);
	}
	const { ref, isOpen, setIsOpen } = useSection(
		column,
		id,
		startsOpen ??
			( hasStyles
				? id === column.firstStyle
				: hasDefaultControls.has( key ) && ! isDesignOfSection )
	);
	// A section that would be empty shows everything it has.
	const isShowingAll =
		showsAll ||
		( !! labels && ! labels.hasDefault && ! labels.changed.length );

	const onHeaderChange = useCallback( ( next: HeaderProps ) => {
		setHeader( ( previous ) =>
			previous?.label === next.label &&
			previous.menuItems === next.menuItems &&
			previous.resetAll === next.resetAll
				? previous
				: next
		);
	}, [] );

	const hasDefault = labels?.hasDefault;
	useEffect( () => {
		if ( hasDefault ) {
			hasDefaultControls.add( key );
		}
	}, [ hasDefault, key ] );

	const { registerSection, clientId, isStyleState, openFold } = column;
	useEffect( () => {
		if ( ! header || ! menuItems ) {
			return;
		}
		const { all, changed } = getLabels( menuItems );
		return registerSection( {
			id,
			label: header.label,
			element: ref.current!,
			getItems: () => {
				const { getBlockAttributes, getSettings } =
					registry.select( blockEditorStore );
				const style = getLocalStyle(
					getBlockAttributes( clientId ) ?? {}
				);
				return all.map( ( label ) => {
					const path = isStyleState
						? undefined
						: getStylePath( id, label );
					return {
						id: `${ id }/${ label }`,
						label,
						value:
							path && changed.includes( label )
								? formatStyleValue(
										getStyleValue( style, path ),
										( getSettings() as any )
											.__experimentalFeatures
									)
								: undefined,
						onSelect: () => {
							openFold();
							setIsOpen( true );
							if ( ! changed.includes( label ) ) {
								setShowsAll( true );
							}
							focusSetting( () =>
								ref.current
									?.querySelector(
										`[data-setting="${ CSS.escape( label ) }"]`
									)
									?.closest< HTMLElement >(
										'[data-wp-component="ToolsPanelItem"]'
									)
							);
						},
					};
				} );
			},
		} );
	}, [
		header,
		menuItems,
		id,
		registerSection,
		registry,
		clientId,
		isStyleState,
		openFold,
		setIsOpen,
		ref,
	] );

	const section = useMemo< SectionContextValue >(
		() => ( {
			id,
			hasStyles,
			isOpen,
			isShowingAll,
			isAvailable,
			Header: SectionHeader,
			Item: SectionItem,
			onToggle: () => setIsOpen( ! isOpen ),
			onHeaderChange,
		} ),
		[
			id,
			hasStyles,
			isOpen,
			isShowingAll,
			isAvailable,
			setIsOpen,
			onHeaderChange,
		]
	);

	const canShowMore = !! labels?.hidden.length && ! isShowingAll;
	// Content is not a setting to go back from: a reset would delete it.
	const canReset = !! labels?.changed.length && ! column.isContent;
	return (
		<div
			ref={ ref }
			className={ clsx( 'block-editor-inspector-section', {
				'is-closed': ! isOpen,
				'is-empty': !! labels && ! labels.all.length,
			} ) }
			data-section={ id }
		>
			<PanelSectionContext.Provider value={ section }>
				{ children }
			</PanelSectionContext.Provider>
			{ isOpen && ( canShowMore || canReset ) && (
				<div className="block-editor-inspector-section__footer">
					{ canShowMore && (
						<WCButton
							size="compact"
							variant="tertiary"
							onClick={ () => setShowsAll( true ) }
						>
							{ sprintf(
								/* translators: %d: Number of settings. */
								_n(
									'%d more setting',
									'%d more settings',
									labels!.hidden.length
								),
								labels!.hidden.length
							) }
						</WCButton>
					) }
					{ canReset && (
						<WCButton
							size="compact"
							variant="tertiary"
							className="block-editor-inspector-section__reset"
							onClick={ () => header!.resetAll() }
						>
							{ sprintf(
								/* translators: %s: Name of a group of settings, such as Typography. */
								__( 'Reset %s' ),
								header!.label
							) }
						</WCButton>
					) }
				</div>
			) }
		</div>
	);
}

/**
 * Turns a `ToolsPanel` inside of it into a section of the column. Without the
 * column, it does nothing.
 *
 * @param props
 * @param props.id        The name of the panel.
 * @param props.hasStyles Whether its controls are styles.
 * @param props.children
 */
export function ToolsPanelSection( {
	id,
	hasStyles,
	children,
}: {
	id: string;
	hasStyles?: boolean;
	children: ReactNode;
} ) {
	const column = useContext( InspectorColumnContext );
	const isInSection = !! useContext( PanelSectionContext );
	return column && ! isInSection ? (
		<OpenToolsPanelSection
			// Every block decides again what is open.
			key={ column.clientId }
			id={ id }
			hasStyles={ hasStyles }
			column={ column }
		>
			{ children }
		</OpenToolsPanelSection>
	) : (
		children
	);
}

type PanelBodyElement = ReactElement< ComponentProps< typeof PanelBody > >;

function OpenPanelBodySection( {
	id,
	column,
	panel,
	children,
}: {
	id: string;
	column: InspectorColumn;
	panel: PanelBodyElement;
	children: ( panel: PanelBodyElement ) => ReactNode;
} ) {
	const {
		initialOpen = true,
		opened,
		onToggle,
		scrollAfterOpen,
	} = panel.props;
	const { ref, isOpen, setIsOpen } = useSection( column, id, initialOpen );
	const { registerSection, isSearching, openFold } = column;
	const { title } = panel.props;
	const label = typeof title === 'string' ? title : id;

	useEffect(
		() =>
			registerSection( {
				id,
				label,
				element: ref.current!,
				getItems: () =>
					readControls( ref.current! ).map( ( control, index ) => ( {
						id: `${ id }/${ index }/${ control.label }`,
						label: control.label,
						onSelect: () => {
							openFold();
							setIsOpen( true );
							// Opening the panel creates its controls again.
							focusSetting(
								() =>
									ref.current &&
									readControls( ref.current ).find(
										( other ) =>
											other.label === control.label
									)?.element
							);
						},
					} ) ),
			} ),
		[ id, label, openFold, ref, registerSection, setIsOpen ]
	);

	// A plugin that decides itself whether its panel is open keeps doing that.
	const isControlled = opened !== undefined;
	return (
		<div
			ref={ ref }
			className={ clsx( 'block-editor-inspector-section', {
				'is-closed': ! isOpen && ! isControlled,
			} ) }
			data-section={ id }
		>
			{ isControlled
				? children( panel )
				: children(
						cloneElement( panel, {
							opened: isOpen || isSearching,
							scrollAfterOpen: isSearching
								? false
								: scrollAfterOpen,
							onToggle: ( next: boolean ) => {
								setIsOpen( next );
								onToggle?.( next );
							},
						} )
					) }
		</div>
	);
}

/**
 * Turns a `PanelBody` into a section of the column. Without the column, it is
 * what it was.
 *
 * @param props
 * @param props.name     The name of the panel, if it has one.
 * @param props.panel
 * @param props.children Renders the panel, with what the section changed in it.
 */
export function PanelBodySection( {
	name,
	panel,
	children = ( section ) => section,
}: {
	name?: string;
	panel: PanelBodyElement;
	children?: ( panel: PanelBodyElement ) => ReactNode;
} ) {
	const column = useContext( InspectorColumnContext );
	const { title } = panel.props;
	const id = name || ( typeof title === 'string' ? title : '' );
	return column && id ? (
		<OpenPanelBodySection id={ id } column={ column } panel={ panel }>
			{ children }
		</OpenPanelBodySection>
	) : (
		children( panel )
	);
}
