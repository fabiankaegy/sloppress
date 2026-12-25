/**
 * What plugins use of the Site Editor, in the editor of templates and template
 * parts: its store and its components. The Site Editor was a screen of its own,
 * and plugins look for the store to know that someone edits one of these.
 */

import {
	store as editorStore,
	privateApis as editorPrivateApis,
	PluginMoreMenuItem,
	PluginSidebar,
	PluginSidebarMoreMenuItem,
} from '@wordpress/editor';
import { store as coreStore } from '@wordpress/core-data';
import {
	createReduxStore,
	createRegistrySelector,
	register,
	select as defaultSelect,
	type DataRegistry,
} from '@wordpress/data';
import { store as preferencesStore } from '@wordpress/preferences';
import deprecated from '@wordpress/deprecated';
import { createElement, type ComponentType } from '@wordpress/element';
import PluginTemplateSettingPanel from './components/plugin-template-setting-panel';
import { unlock } from './lock-unlock';
import { isSiteEditorPostType } from './utils/is-site-editor-post-type';
import type { InterfaceStore } from './store/types';

type Read = ( select: DataRegistry[ 'select' ], ...args: any[] ) => unknown;
type Run = ( registry: DataRegistry, ...args: any[] ) => unknown;

const STORE_NAME = 'core/edit-site';

const { interfaceStore } = unlock< { interfaceStore: InterfaceStore } >(
	editorPrivateApis
);

const openEntity: Run = ( registry, postType, postId ) =>
	(
		registry.select( editorStore ).getEditorSettings() as {
			onNavigateToEntityRecord?: ( post: object ) => void;
		}
	 ).onNavigateToEntityRecord?.( { postType, postId } );

const nothing = () => undefined;

const selectors: Record< string, Read > = {
	getSettings: ( select ) => select( editorStore ).getEditorSettings(),
	getEditedPostType: ( select ) => select( editorStore ).getCurrentPostType(),
	getEditedPostId: ( select ) => select( editorStore ).getCurrentPostId(),
	getEditedPostContext: nothing,
	getPage: nothing,
	isPage: () => false,
	hasPageContentFocus: () => false,
	isInserterOpened: ( select ) => select( editorStore ).isInserterOpened(),
	isListViewOpened: ( select ) => select( editorStore ).isListViewOpened(),
	isSaveViewOpened: () => false,
	isNavigationOpened: () => false,
	getEditorMode: ( select ) => select( editorStore ).getEditorMode(),
	isFeatureActive: ( select, name ) =>
		!! select( preferencesStore ).get( STORE_NAME, name ),
	getCanUserCreateMedia: ( select ) =>
		select( coreStore ).canUser( 'create', {
			kind: 'postType',
			name: 'attachment',
		} ),
	getReusableBlocks: ( select ) =>
		select( coreStore ).getEntityRecords( 'postType', 'wp_block', {
			per_page: -1,
		} ),
	__experimentalGetPreviewDeviceType: ( select ) =>
		select( editorStore ).getDeviceType(),
};

const actions: Record< string, Run > = {
	setEditedEntity: openEntity,
	setTemplate: ( registry, id ) => openEntity( registry, 'wp_template', id ),
	setTemplatePart: ( registry, id ) =>
		openEntity( registry, 'wp_template_part', id ),
	setNavigationMenu: ( registry, id ) =>
		openEntity( registry, 'wp_navigation', id ),
	setPage: nothing,
	setEditedPostContext: nothing,
	setHasPageContentFocus: nothing,
	setIsSaveViewOpened: nothing,
	setIsNavigationPanelOpened: nothing,
	updateSettings: ( registry, settings ) =>
		registry.dispatch( editorStore ).updateEditorSettings( settings ),
	revertTemplate: ( registry, template, options ) =>
		unlock( registry.dispatch( editorStore ) ).revertTemplate(
			template,
			options
		),
	removeTemplate: ( registry, template ) =>
		unlock( registry.dispatch( editorStore ) ).removeTemplates( [
			template,
		] ),
	openGeneralSidebar: ( registry, name ) =>
		registry
			.dispatch( interfaceStore )
			.enableComplementaryArea( 'core', name ),
	closeGeneralSidebar: ( registry ) =>
		registry.dispatch( interfaceStore ).disableComplementaryArea( 'core' ),
	switchEditorMode: ( registry, mode ) =>
		registry.dispatch( editorStore ).switchEditorMode( mode ),
	toggleDistractionFree: ( registry ) =>
		registry.dispatch( editorStore ).toggleDistractionFree(),
	setIsInserterOpened: ( registry, value ) =>
		registry.dispatch( editorStore ).setIsInserterOpened( value ),
	setIsListViewOpened: ( registry, isOpen ) =>
		registry.dispatch( editorStore ).setIsListViewOpened( isOpen ),
	__experimentalSetPreviewDeviceType: ( registry, deviceType ) =>
		registry.dispatch( editorStore ).setDeviceType( deviceType ),
	toggleFeature: ( registry, name ) =>
		registry.dispatch( preferencesStore ).toggle( STORE_NAME, name ),
};

function mapValues< Value, Result >(
	object: Record< string, Value >,
	map: ( value: Value, name: string ) => Result
): Record< string, Result > {
	return Object.fromEntries(
		Object.entries( object ).map( ( [ name, value ] ) => [
			name,
			map( value, name ),
		] )
	);
}

const deprecateStore = ( name: string ) =>
	deprecated( `${ name } of the store \`${ STORE_NAME }\``, {
		since: '7.3',
		alternative: 'the store `core/editor`',
	} );

const deprecateComponent = < Props extends object >(
	Component: ComponentType< Props >,
	name: string
) =>
	function DeprecatedComponent( props: Props ) {
		deprecated( `wp.editSite.${ name }`, {
			since: '6.6',
			alternative: `wp.editor.${ name }`,
		} );
		return createElement( Component, props );
	};

/**
 * Adds the store `core/edit-site` and the components in `wp.editSite`, unless
 * the Site Editor itself is on the page.
 */
export function registerSiteEditorCompat() {
	if ( ! isSiteEditorPostType || defaultSelect( STORE_NAME ) ) {
		return;
	}

	register(
		createReduxStore( STORE_NAME, {
			reducer: ( state = {} ) => state,
			selectors: mapValues( selectors, ( read, name ) =>
				createRegistrySelector(
					( select: DataRegistry[ 'select' ] ) =>
						( _state: unknown, ...args: unknown[] ) => {
							deprecateStore( name );
							return read( select, ...args );
						}
				)
			),
			actions: mapValues(
				actions,
				( run, name ) =>
					( ...args: unknown[] ) =>
					( { registry }: { registry: DataRegistry } ) => {
						deprecateStore( name );
						return run( registry, ...args );
					}
			),
		} )
	);

	const { wp } = window as unknown as { wp?: Record< string, unknown > };
	if ( wp ) {
		wp.editSite = {
			PluginMoreMenuItem: deprecateComponent(
				PluginMoreMenuItem,
				'PluginMoreMenuItem'
			),
			PluginSidebar: deprecateComponent( PluginSidebar, 'PluginSidebar' ),
			PluginSidebarMoreMenuItem: deprecateComponent(
				PluginSidebarMoreMenuItem,
				'PluginSidebarMoreMenuItem'
			),
			PluginTemplateSettingPanel,
		};
	}
}
