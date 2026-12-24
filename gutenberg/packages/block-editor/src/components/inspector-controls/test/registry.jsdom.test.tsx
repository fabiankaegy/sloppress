import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { act, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import {
	createBlock,
	getBlockType,
	registerBlockType,
	unregisterBlockType,
	store as blocksStore,
} from '@wordpress/blocks';
import {
	PanelBody,
	SlotFillProvider,
	__experimentalToolsPanel as ToolsPanel,
	__experimentalToolsPanelItem as ToolsPanelItem,
} from '@wordpress/components';
import { createRegistry, RegistryProvider } from '@wordpress/data';
import InspectorControls from '../';
import AdvancedControls from '../../inspector-controls-tabs/advanced-controls-panel';
import {
	registerInspectorControl,
	unregisterInspectorControl,
} from '../registry';
import type { InspectorControlSettings } from '../types';
import {
	BlockEditContextProvider,
	mayDisplayControlsKey,
} from '../../block-edit/context';
import {
	BlockStyleStateProvider,
	DEFAULT_BLOCK_STYLE_STATE,
} from '../../../hooks/block-style-state';
import { store as blockEditorStore } from '../../../store';

globalThis.wpVitest.mockMatchMedia();

const NAME = 'test/block';
const CONTROL = 'my-plugin/size';

let registry: ReturnType< typeof createRegistry >;
let blocks: ReturnType< typeof createBlock >[];

const settings: InspectorControlSettings = {
	blockTypes: [ NAME ],
	panel: 'filters',
	label: 'Size',
	isShownByDefault: true,
	hasValue: ( { query } ) => query.size !== undefined,
	reset: ( { query } ) => ( { query: { ...query, size: undefined } } ),
	edit: ( { attributes: { query }, setAttributes } ) => (
		<button
			onClick={ () => setAttributes( { query: { ...query, size: 5 } } ) }
		>
			Size: { query.size ?? 'none' }
		</button>
	),
};

const getQuery = ( index = 0 ) =>
	registry
		.select( blockEditorStore )
		.getBlockAttributes( blocks[ index ].clientId )!.query as Record<
		string,
		unknown
	>;

beforeEach( async () => {
	registerBlockType( NAME, {
		apiVersion: 3,
		title: 'Test block',
		category: 'text',
		attributes: { query: { type: 'object', default: {} } },
		save: () => null,
	} );
	registry = createRegistry();
	registry.register( blocksStore );
	registry.dispatch( blocksStore ).addBlockTypes( getBlockType( NAME )! );
	registry.register( blockEditorStore );
	blocks = [
		createBlock( NAME, { query: { author: 1 } } ),
		createBlock( NAME, { query: { author: 2 } } ),
	];
	await registry.dispatch( blockEditorStore ).resetBlocks( blocks );
	await registry
		.dispatch( blockEditorStore )
		.selectBlock( blocks[ 0 ].clientId );
} );

afterEach( () => {
	unregisterInspectorControl( CONTROL );
	unregisterInspectorControl( 'my-plugin/first' );
	unregisterBlockType( NAME );
} );

function renderPanel( {
	name = 'filters',
	label = 'Filters',
	hasOwnControl = true,
	styleState = DEFAULT_BLOCK_STYLE_STATE,
	slot = <InspectorControls.Slot />,
	group,
	panel,
}: {
	name?: string | null;
	label?: string;
	hasOwnControl?: boolean;
	styleState?: typeof DEFAULT_BLOCK_STYLE_STATE;
	slot?: ReactNode;
	group?: string;
	panel?: ReactNode;
} = {} ) {
	const { clientId } = blocks[ 0 ];
	return render(
		<RegistryProvider value={ registry }>
			<SlotFillProvider>
				<BlockStyleStateProvider value={ styleState }>
					{ slot }
					<BlockEditContextProvider
						value={ {
							name: NAME,
							clientId,
							[ mayDisplayControlsKey ]: true,
						} }
					>
						<InspectorControls group={ group }>
							{ panel ?? (
								<ToolsPanel
									name={ name ?? undefined }
									label={ label }
									resetAll={ () =>
										registry
											.dispatch( blockEditorStore )
											.updateBlockAttributes( clientId, {
												query: {
													...getQuery(),
													author: undefined,
												},
											} )
									}
								>
									{ hasOwnControl && (
										<ToolsPanelItem
											label="Author"
											hasValue={ () => true }
											isShownByDefault
										>
											<button>Author</button>
										</ToolsPanelItem>
									) }
								</ToolsPanel>
							) }
						</InspectorControls>
					</BlockEditContextProvider>
				</BlockStyleStateProvider>
			</SlotFillProvider>
		</RegistryProvider>
	);
}

const getControls = () =>
	screen
		.queryAllByRole( 'button' )
		.map( ( { textContent } ) => textContent )
		.filter( Boolean );

describe( 'registerInspectorControl', () => {
	it( 'adds controls around those of the block, by order', () => {
		registerInspectorControl( CONTROL, { ...settings, order: undefined } );
		registerInspectorControl( 'my-plugin/first', {
			...settings,
			label: 'First',
			order: -1,
			edit: () => <button>First</button>,
		} );
		renderPanel();

		expect( getControls() ).toEqual( [ 'First', 'Author', 'Size: none' ] );
	} );

	it( 'updates a panel that is already open', () => {
		renderPanel();
		expect( getControls() ).toEqual( [ 'Author' ] );

		act( () => registerInspectorControl( CONTROL, settings ) );
		expect( getControls() ).toEqual( [ 'Author', 'Size: none' ] );

		act( () => unregisterInspectorControl( CONTROL ) );
		expect( getControls() ).toEqual( [ 'Author' ] );
	} );

	it.each( [
		[ 'another block', { blockTypes: [ 'test/other' ] } ],
		[ 'another panel', { panel: 'settings' } ],
		[ 'other attributes', { isVisible: () => false } ],
	] )( 'does not add a control for %s', ( _, override ) => {
		registerInspectorControl( CONTROL, { ...settings, ...override } );
		renderPanel();

		expect( getControls() ).toEqual( [ 'Author' ] );
	} );

	it.each( [
		[ 'the Settings panel, which needs no name', 'Settings', 'Size: none' ],
		[ 'no other panel without a name', 'Other', undefined ],
	] )( 'extends %s', ( _, label, added ) => {
		registerInspectorControl( CONTROL, { ...settings, panel: 'settings' } );
		renderPanel( { name: null, label } );

		expect( getControls() ).toEqual(
			[ 'Author', added ].filter( Boolean )
		);
	} );

	it( 'does not add controls while editing a style state', () => {
		registerInspectorControl( CONTROL, settings );
		renderPanel( {
			styleState: { ...DEFAULT_BLOCK_STYLE_STATE, viewport: '@mobile' },
		} );

		expect( getControls() ).toEqual( [ 'Author' ] );
	} );

	it( 'shows a panel without controls of its own only when it has a registered one', () => {
		renderPanel( { hasOwnControl: false } );
		expect( screen.queryByRole( 'heading' ) ).not.toBeInTheDocument();

		act( () => registerInspectorControl( CONTROL, settings ) );
		expect(
			screen.getByRole( 'heading', { name: 'Filters' } )
		).toBeVisible();
		expect( getControls() ).toEqual( [ 'Size: none' ] );
	} );

	it( 'resets a control on its own, or together with the panel', async () => {
		const user = userEvent.setup();
		registerInspectorControl( CONTROL, settings );
		renderPanel();

		await user.click( screen.getByRole( 'button', { name: /Size/ } ) );
		expect( getQuery() ).toEqual( { author: 1, size: 5 } );

		await user.click(
			screen.getByRole( 'button', { name: 'Filters options' } )
		);
		await user.click(
			screen.getByRole( 'menuitem', { name: 'Size, reset to default' } )
		);
		expect( getQuery() ).toEqual( { author: 1 } );

		await user.click( screen.getByRole( 'button', { name: /Size/ } ) );
		await user.click(
			screen.getByRole( 'button', { name: 'Filters options' } )
		);
		await user.click(
			screen.getByRole( 'menuitem', { name: 'Reset all' } )
		);
		expect( getQuery() ).toEqual( {} );
	} );

	it( 'adds its attributes to the blocks, and resets them', async () => {
		const user = userEvent.setup();
		registerInspectorControl( CONTROL, {
			blockTypes: [ NAME ],
			panel: 'filters',
			label: 'Badge',
			attributes: { hasBadge: { type: 'boolean', default: false } },
			edit: ( { attributes, setAttributes } ) => (
				<button onClick={ () => setAttributes( { hasBadge: true } ) }>
					Badge: { `${ attributes.hasBadge }` }
				</button>
			),
		} );
		const { save, ...blockType } = getBlockType( NAME )!;
		unregisterBlockType( NAME );
		registerBlockType( NAME, { ...blockType, save } );
		blocks = [ createBlock( NAME ) ];
		await registry.dispatch( blockEditorStore ).resetBlocks( blocks );
		const getAttributes = () =>
			registry
				.select( blockEditorStore )
				.getBlockAttributes( blocks[ 0 ].clientId );
		expect( getAttributes() ).toEqual( { hasBadge: false, query: {} } );
		renderPanel();

		// Without a value, it is only in the menu.
		const options = screen.getByRole( 'button', {
			name: 'Filters options',
		} );
		expect( getControls() ).toEqual( [ 'Author' ] );
		await user.click( options );
		await user.click(
			screen.getByRole( 'menuitemcheckbox', { name: 'Badge, show' } )
		);
		await user.click(
			screen.getByRole( 'button', { name: 'Badge: false' } )
		);
		expect( getAttributes() ).toEqual( { hasBadge: true, query: {} } );

		await user.click( options );
		await user.click(
			screen.getByRole( 'menuitem', { name: 'Reset all' } )
		);
		expect( getAttributes()!.hasBadge ).toBe( false );
	} );

	it( 'changes only its own value in every block of a multi-selection', async () => {
		const user = userEvent.setup();
		registerInspectorControl( CONTROL, settings );
		await registry
			.dispatch( blockEditorStore )
			.multiSelect( blocks[ 0 ].clientId, blocks[ 1 ].clientId );
		renderPanel();

		await user.click( screen.getByRole( 'button', { name: /Size/ } ) );
		expect( getQuery( 0 ) ).toEqual( { author: 1, size: 5 } );
		expect( getQuery( 1 ) ).toEqual( { author: 2, size: 5 } );
	} );

	it( 'adds controls to the panels of block supports', () => {
		registerInspectorControl( CONTROL, { ...settings, panel: 'color' } );
		renderPanel( {
			slot: <InspectorControls.Slot group="color" label="Color" />,
			group: 'color',
			panel: 'Text',
		} );

		expect( getControls() ).toEqual( [ 'Size: none' ] );
	} );

	it( 'adds controls to a PanelBody with a name, which always shows them', async () => {
		const user = userEvent.setup();
		registerInspectorControl( CONTROL, {
			...settings,
			isShownByDefault: false,
		} );
		registerInspectorControl( 'my-plugin/first', {
			...settings,
			order: -1,
			edit: () => <button>First</button>,
		} );
		renderPanel( {
			panel: (
				<>
					<PanelBody name="filters">
						<button>Author</button>
					</PanelBody>
					<PanelBody title="Filters" />
				</>
			),
		} );

		expect( getControls() ).toEqual( [
			'First',
			'Author',
			'Size: none',
			'Filters',
		] );
		await user.click( screen.getByRole( 'button', { name: /Size/ } ) );
		expect( getQuery() ).toEqual( { author: 1, size: 5 } );
	} );

	it( 'adds controls to the Advanced panel', () => {
		registerInspectorControl( CONTROL, { ...settings, panel: 'advanced' } );
		renderPanel( {
			slot: <AdvancedControls initialOpen />,
			group: 'advanced',
			panel: <button>Anchor</button>,
		} );

		expect( getControls() ).toEqual( [
			'Advanced',
			'Anchor',
			'Size: none',
		] );
	} );

	it( 'keeps the panel when a control throws', () => {
		registerInspectorControl( CONTROL, {
			...settings,
			edit: () => {
				throw new Error( 'Broken control' );
			},
		} );
		renderPanel();

		expect( getControls() ).toEqual( [ 'Author' ] );
		expect( console ).toHaveErrored();
	} );
} );
