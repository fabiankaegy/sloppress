import type { ComponentProps } from 'react';
import clsx from 'clsx';
import { useViewportMatch } from '@wordpress/compose';
import { Button as WCButton } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { useSelect, useDispatch } from '@wordpress/data';
import { useEffect, useRef } from '@wordpress/element';
import { store as coreStore } from '@wordpress/core-data';
import { store as preferencesStore } from '@wordpress/preferences';
import { ActionItem, store as interfaceStore } from '@wordpress/interface';
import { store as blockEditorStore } from '@wordpress/block-editor';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components
	Menu,
} from '@wordpress/ui';
import type { Color } from '@wordpress/global-styles-engine';
import type { DeviceType } from '../../utils/types';
import { store as editorStore } from '../../store';
import MoreMenuItem from '../more-menu/more-menu-item';
import { toMenuItems } from '../more-menu/more-menu-submenu';
import { PostPreviewMenuItem } from '../post-preview-button';
import { sidebars } from '../sidebar/constants';
import { getDevice, getDevices } from '../../utils/device-type';
import { unlock } from '../../lock-unlock';

interface PreviewDropdownProps {
	forceIsAutosaveable?: boolean;
	disabled?: boolean;
}

function PreviewMenu( {
	forceIsAutosaveable,
	disabled,
}: PreviewDropdownProps ) {
	const menuActionsRef: NonNullable<
		ComponentProps< typeof Menu.Root >[ 'actionsRef' ]
	> = useRef( null );
	useEffect( () => {
		if ( disabled ) {
			menuActionsRef.current?.close();
		}
	}, [ disabled ] );

	const {
		deviceType,
		colorScheme,
		hasDarkColors,
		homeUrl,
		viewportSettings,
		isTemplate,
		isViewable,
		showIconLabels,
		isTemplateHidden,
		hasRenderingMode,
		templateId,
		isResponsiveEditing,
		isResponsiveEditingEnabled,
		hasBlockSelection,
		activeComplementaryArea,
	} = useSelect( ( select ) => {
		const {
			getCurrentPostType,
			getCurrentTemplateId,
			getRenderingMode,
			getDeviceType,
			getCanvasColorScheme,
			getEditorSettings,
		} = unlock( select( editorStore ) );
		const {
			isResponsiveEditing: _isResponsiveEditing,
			getBlockSelectionStart,
			getSettings,
		} = unlock( select( blockEditorStore ) );
		const { getEntityRecord, getPostType } = select( coreStore );
		const { get } = select( preferencesStore );
		const _currentPostType = getCurrentPostType();
		return {
			deviceType: getDeviceType() as DeviceType,
			colorScheme: getCanvasColorScheme(),
			hasDarkColors: Object.values(
				getSettings().__experimentalFeatures?.color?.palette ?? {}
			)
				.flat()
				.some( ( color ) => !! ( color as Color | undefined )?.dark ),
			homeUrl: (
				getEntityRecord( 'root', '__unstableBase' ) as
					{ home?: string } | undefined
			 )?.home,
			viewportSettings: getSettings().__experimentalFeatures?.viewport,
			isTemplate: _currentPostType === 'wp_template',
			isViewable: getPostType( _currentPostType! )?.viewable ?? false,
			showIconLabels: get( 'core', 'showIconLabels' ),
			isTemplateHidden: getRenderingMode() === 'post-only',
			hasRenderingMode: !! getEditorSettings().renderingMode,
			templateId: getCurrentTemplateId(),
			isResponsiveEditing: _isResponsiveEditing(),
			isResponsiveEditingEnabled:
				getEditorSettings().responsiveEditingEnabled,
			hasBlockSelection: !! getBlockSelectionStart(),
			activeComplementaryArea:
				select( interfaceStore ).getActiveComplementaryArea( 'core' ),
		};
	}, [] );
	const {
		setDeviceType,
		setCanvasColorScheme,
		setRenderingMode,
		setDefaultRenderingMode,
	} = unlock( useDispatch( editorStore ) );
	const { resetZoomLevel, setStyleStateViewport, setResponsiveEditing } =
		unlock( useDispatch( blockEditorStore ) );
	const { enableComplementaryArea } = useDispatch( interfaceStore );

	const handleDevicePreviewChange = ( newDeviceType: DeviceType ) => {
		setDeviceType( newDeviceType );
		resetZoomLevel();
	};

	const handleResponsiveEditingChange = (
		newIsResponsiveEditing: boolean
	) => {
		setResponsiveEditing( newIsResponsiveEditing );
		setStyleStateViewport(
			newIsResponsiveEditing
				? getDevice( deviceType, viewportSettings ).viewportState
				: 'default'
		);
		// Only auto-open the block inspector when enabling responsive styles
		// for a selected block and no complementary area is already open.
		if (
			newIsResponsiveEditing &&
			hasBlockSelection &&
			! activeComplementaryArea
		) {
			enableComplementaryArea( 'core', sidebars.block );
		}
	};

	const choices = getDevices( viewportSettings );

	return (
		<Menu.Root modal={ false } actionsRef={ menuActionsRef }>
			<Menu.Trigger
				disabled={ disabled }
				render={
					<WCButton
						className={ clsx( 'editor-preview-dropdown__toggle', {
							'is-responsive-editing':
								isResponsiveEditing && deviceType !== 'Desktop',
						} ) }
						size="compact"
						icon={ getDevice( deviceType, viewportSettings ).icon }
						label={ __( 'View' ) }
						showTooltip={ ! showIconLabels }
						accessibleWhenDisabled={ disabled }
					/>
				}
			/>
			<Menu.Popup
				className="editor-preview-dropdown__popup"
				positioner={ <Menu.Positioner align="end" /> }
			>
				<Menu.RadioGroup
					value={ deviceType }
					onValueChange={ ( value ) =>
						handleDevicePreviewChange( value )
					}
				>
					{ choices.map( ( choice ) => (
						<Menu.RadioItem
							key={ choice.type }
							value={ choice.type }
						>
							<Menu.ItemLabel>{ choice.label }</Menu.ItemLabel>
							<Menu.ItemDescription>
								{ choice.range }
							</Menu.ItemDescription>
						</Menu.RadioItem>
					) ) }
				</Menu.RadioGroup>
				{ hasDarkColors && (
					<>
						<Menu.Separator />
						<Menu.RadioGroup
							aria-label={ __( 'Color scheme' ) }
							value={ colorScheme ?? 'device' }
							onValueChange={ ( value ) =>
								setCanvasColorScheme(
									value === 'device' ? undefined : value
								)
							}
						>
							<Menu.RadioItem value="device">
								<Menu.ItemLabel>
									{ __( 'Colors of this device' ) }
								</Menu.ItemLabel>
							</Menu.RadioItem>
							<Menu.RadioItem value="light">
								<Menu.ItemLabel>
									{ __( 'Light' ) }
								</Menu.ItemLabel>
							</Menu.RadioItem>
							<Menu.RadioItem value="dark">
								<Menu.ItemLabel>
									{ __( 'Dark' ) }
								</Menu.ItemLabel>
							</Menu.RadioItem>
						</Menu.RadioGroup>
					</>
				) }
				{ isResponsiveEditingEnabled && (
					<>
						<Menu.Separator />
						<Menu.Group>
							<Menu.CheckboxItem
								checked={ isResponsiveEditing }
								onCheckedChange={
									handleResponsiveEditingChange
								}
							>
								<Menu.ItemLabel>
									{ __( 'Responsive styles' ) }
								</Menu.ItemLabel>
								<Menu.ItemDescription>
									{ deviceType === 'Desktop'
										? __(
												'On Desktop, style changes apply to all viewports.'
											)
										: __(
												'Style changes apply only to the selected viewport.'
											) }
								</Menu.ItemDescription>
							</Menu.CheckboxItem>
						</Menu.Group>
					</>
				) }
				{ isTemplate && (
					<>
						<Menu.Separator />
						<Menu.Group>
							<Menu.LinkItem
								href={ homeUrl }
								openInNewTab
								closeOnClick
							>
								<Menu.ItemLabel>
									{ __( 'View site' ) }
								</Menu.ItemLabel>
							</Menu.LinkItem>
						</Menu.Group>
					</>
				) }
				{ ! isTemplate && !! templateId && ! hasRenderingMode && (
					<>
						<Menu.Separator />
						<Menu.Group>
							<Menu.CheckboxItem
								checked={ ! isTemplateHidden }
								onCheckedChange={ ( checked ) => {
									const newRenderingMode = checked
										? 'template-locked'
										: 'post-only';
									setRenderingMode( newRenderingMode );
									setDefaultRenderingMode( newRenderingMode );
									resetZoomLevel();
								} }
							>
								<Menu.ItemLabel>
									{ __( 'Show template' ) }
								</Menu.ItemLabel>
							</Menu.CheckboxItem>
						</Menu.Group>
					</>
				) }
				{ isViewable && (
					<>
						<Menu.Separator />
						<Menu.Group>
							<PostPreviewMenuItem
								forceIsAutosaveable={ forceIsAutosaveable }
							/>
						</Menu.Group>
					</>
				) }
				<ActionItem.Slot
					name="core/plugin-preview-menu"
					fillProps={ { as: MoreMenuItem } }
				>
					{ ( items ) => (
						<>
							<Menu.Separator />
							<Menu.Group>{ toMenuItems( items ) }</Menu.Group>
						</>
					) }
				</ActionItem.Slot>
			</Menu.Popup>
		</Menu.Root>
	);
}

export default function PreviewDropdown( props: PreviewDropdownProps ) {
	const isMobile = useViewportMatch( 'medium', '<' );
	if ( isMobile ) {
		return null;
	}

	return <PreviewMenu { ...props } />;
}
