import { describe, expect, it, vi } from 'vitest';
import { userEvent } from 'vitest/browser';
import { render } from 'vitest-browser-react';
import { useState } from '@wordpress/element';
import type { ReactNode } from 'react';
import {
	createMenuEntriesStore,
	MenuEntriesProvider,
	MenuEntry,
	SearchableMenu,
	useMenuEntriesList,
} from '..';
import MenuItem from '../../menu-item';
import TextControl from '../../text-control';
import {
	Toolbar,
	ToolbarButton,
	ToolbarDropdownMenu,
	ToolbarItem,
} from '../../toolbar';
import '../../button/style.scss';

// A toolbar with a menu for its controls.
function TestToolbar( { children }: { children: ReactNode } ) {
	const [ store ] = useState( createMenuEntriesStore );
	const [ anchor, setAnchor ] = useState< HTMLElement | null >( null );
	const [ isOpen, setIsOpen ] = useState( false );
	const items = useMenuEntriesList( store );
	return (
		<Toolbar label="Tools">
			<MenuEntriesProvider store={ store }>
				{ children }
			</MenuEntriesProvider>
			<ToolbarButton
				ref={ setAnchor }
				label="Options"
				onClick={ () => {
					store.setIsOpen( ! isOpen );
					setIsOpen( ! isOpen );
				} }
			/>
			{ isOpen && (
				<SearchableMenu
					label="Options"
					searchLabel="Search options"
					anchor={ anchor }
					onClose={ () => {
						store.setIsOpen( false );
						setIsOpen( false );
					} }
					groups={ [ { id: 'all', items } ] }
				/>
			) }
		</Toolbar>
	);
}

describe( 'Toolbar controls in a menu', () => {
	it( 'clicks the real button, and gives the focus back', async () => {
		const user = userEvent.setup();
		const onClick = vi.fn();
		const screen = await render(
			<TestToolbar>
				<ToolbarButton label="Bold" onClick={ onClick } />
			</TestToolbar>
		);
		const options = screen.getByRole( 'button', { name: 'Options' } );
		await expect
			.element( screen.getByRole( 'button', { name: 'Bold' } ) )
			.not.toBeInTheDocument();
		await user.click( options );
		await user.click( screen.getByRole( 'option', { name: 'Bold' } ) );
		expect( onClick ).toHaveBeenCalledTimes( 1 );
		await expect
			.element( screen.getByRole( 'dialog', { name: 'Options' } ) )
			.not.toBeInTheDocument();
		await expect.element( options ).toHaveFocus();
	} );

	it( 'keeps only the first main actions in the toolbar', async () => {
		const user = userEvent.setup();
		const store = createMenuEntriesStore();
		store.setMaximumPrimary( 1 );
		function List() {
			return useMenuEntriesList( store ).map( ( { id, label } ) => (
				<li key={ id }>{ label }</li>
			) );
		}
		const screen = await render(
			<>
				<Toolbar label="Tools">
					<MenuEntriesProvider store={ store }>
						<MenuEntry isPrimary>
							<ToolbarButton label="Replace" />
							<ToolbarButton label="Edit" />
						</MenuEntry>
					</MenuEntriesProvider>
				</Toolbar>
				<List />
			</>
		);
		await expect
			.element( screen.getByRole( 'listitem' ) )
			.toHaveTextContent( 'Edit' );
		await user.click( screen.getByRole( 'button', { name: 'Replace' } ) );
		await expect
			.element( screen.getByRole( 'button', { name: 'Edit' } ) )
			.not.toBeInTheDocument();
	} );

	it( 'focuses the search, and chooses what it finds with Enter', async () => {
		const user = userEvent.setup();
		const onClick = vi.fn();
		const screen = await render(
			<TestToolbar>
				<ToolbarDropdownMenu
					label="Align"
					controls={ [
						{ title: 'Left', isActive: true },
						{ title: 'Center', onClick },
					] }
				/>
			</TestToolbar>
		);
		await user.click( screen.getByRole( 'button', { name: 'Options' } ) );
		await expect
			.element(
				screen.getByRole( 'combobox', { name: 'Search options' } )
			)
			.toHaveFocus();
		// The option that is chosen is next to the name.
		await expect
			.element( screen.getByRole( 'option', { name: 'Align Left' } ) )
			.toBeVisible();
		await user.keyboard( 'cent' );
		await expect
			.element( screen.getByRole( 'option', { name: 'Align: Center' } ) )
			.toBeVisible();
		await user.keyboard( '{Enter}' );
		expect( onClick ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'says when there is nothing in it', async () => {
		const screen = await render(
			<SearchableMenu
				label="Options"
				searchLabel="Search options"
				anchor={ null }
				onClose={ () => {} }
				groups={ [] }
			/>
		);
		await expect
			.element( screen.getByText( 'There is nothing to change here.' ) )
			.toBeVisible();
	} );

	it( 'opens and closes a submenu with the arrow keys', async () => {
		const user = userEvent.setup();
		const screen = await render(
			<TestToolbar>
				<ToolbarDropdownMenu
					label="Align"
					controls={ [ { title: 'Left' }, { title: 'Center' } ] }
				/>
			</TestToolbar>
		);
		await user.click( screen.getByRole( 'button', { name: 'Options' } ) );
		const search = screen.getByRole( 'combobox' );
		await expect.element( search ).toHaveFocus();
		await user.keyboard( '{ArrowDown}{ArrowRight}' );
		await expect
			.element( screen.getByRole( 'menuitem', { name: 'Left' } ) )
			.toHaveFocus();
		await user.keyboard( '{ArrowLeft}' );
		await expect.element( search ).toHaveFocus();
	} );

	it( 'keeps in the toolbar what is important, or unknown', async () => {
		const screen = await render(
			<TestToolbar>
				<MenuEntry isPrimary>
					<ToolbarButton label="Replace" icon="edit" />
				</MenuEntry>
				<ToolbarItem as="button">Custom</ToolbarItem>
			</TestToolbar>
		);
		// With its name, and not only with an icon.
		await expect
			.element( screen.getByRole( 'button', { name: 'Replace' } ) )
			.toHaveTextContent( 'Replace' );
		await expect
			.element( screen.getByRole( 'button', { name: 'Custom' } ) )
			.toBeVisible();
	} );

	it( 'renders the content of a dropdown only while the menu is open', async () => {
		const user = userEvent.setup();
		const children = vi.fn( () => <MenuItem>Europe</MenuItem> );
		const screen = await render(
			<TestToolbar>
				<ToolbarDropdownMenu label="Audience">
					{ children }
				</ToolbarDropdownMenu>
			</TestToolbar>
		);
		expect( children ).not.toHaveBeenCalled();
		await user.click( screen.getByRole( 'button', { name: 'Options' } ) );
		await user.fill( screen.getByRole( 'combobox' ), 'europe' );
		await expect
			.element(
				screen.getByRole( 'option', { name: 'Audience: Europe' } )
			)
			.toBeVisible();
	} );

	it( 'finds options that have an element as their title', async () => {
		const user = userEvent.setup();
		const onClick = vi.fn();
		const screen = await render(
			<TestToolbar>
				<ToolbarDropdownMenu
					label="Switch view"
					controls={ [
						{
							// The type is a string, but plugins do this.
							title: ( <span>Empty cart</span> ) as any,
							onClick,
						},
					] }
				/>
			</TestToolbar>
		);
		await user.click( screen.getByRole( 'button', { name: 'Options' } ) );
		await user.fill( screen.getByRole( 'combobox' ), 'empty' );
		await user.click(
			screen.getByRole( 'option', { name: 'Switch view: Empty cart' } )
		);
		expect( onClick ).toHaveBeenCalled();
	} );

	it( 'has the chosen option as the name of a menu without a label', async () => {
		const user = userEvent.setup();
		const screen = await render(
			<TestToolbar>
				<ToolbarDropdownMenu
					label=""
					controls={ [
						{ title: 'Heading 1' },
						{ title: 'Heading 2', isActive: true },
					] }
				/>
			</TestToolbar>
		);
		await user.click( screen.getByRole( 'button', { name: 'Options' } ) );
		await expect
			.element( screen.getByRole( 'option' ) )
			.toHaveTextContent( /^Heading 2$/ );
	} );

	it( 'shows a form in the submenu as it is', async () => {
		const user = userEvent.setup();
		const screen = await render(
			<TestToolbar>
				<ToolbarDropdownMenu label="Schedule">
					{ () => (
						<TextControl
							label="Show from"
							value=""
							onChange={ () => {} }
						/>
					) }
				</ToolbarDropdownMenu>
			</TestToolbar>
		);
		await user.click( screen.getByRole( 'button', { name: 'Options' } ) );
		await user.click( screen.getByRole( 'option', { name: 'Schedule' } ) );
		await expect
			.element( screen.getByRole( 'textbox', { name: 'Show from' } ) )
			.toBeVisible();
	} );
} );
