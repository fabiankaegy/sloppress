import { Menu as BaseMenu } from '@base-ui/react/menu';
import { Menubar } from '@base-ui/react/menubar';
import { Toolbar } from '@base-ui/react/toolbar';
import { Tooltip as BaseTooltip } from '@base-ui/react/tooltip';
import { Button, Tooltip } from '@wordpress/components';
import { IconButton, Menu, Tooltip as UiTooltip } from '@wordpress/ui';
import { useId } from 'react';

// The tooltip of `@wordpress/components` says that it is deprecated.
console.warn = () => {};

const icon = <svg viewBox="0 0 24 24" />;
/** Shows whether React gives the elements in and after a popup the same IDs. */
const Id = ( { children } ) => <i id={ useId() }>{ children }</i>;

const Items = () => (
	<Menu.Popup>
		<Menu.Item>Edit</Menu.Item>
	</Menu.Popup>
);

export const menu = () => (
	<>
		<Menu.Root>
			<Menu.Trigger className="open" onClick={ () => {} }>
				Actions <Id />
			</Menu.Trigger>
			<Items />
		</Menu.Root>
		<Id />
	</>
);

export const menuTriggers = () => (
	<>
		{ [ { disabled: true }, { id: 'own' }, { style: { color: 'red' } }, { className: ( { open } ) => `is-${ open }`, style: () => ( { margin: 1 } ) }, { 'aria-label': 'More', openOnHover: true, delay: 5, closeDelay: 5, payload: 1 } ].map( ( props, index ) => (
			<Menu.Root key={ index }>
				<Menu.Trigger { ...props }>
					<Id />
				</Menu.Trigger>
				<Items />
			</Menu.Root>
		) ) }
	</>
);

export const menuWithRender = () => (
	<>
		<Menu.Root>
			<Menu.Trigger render={ <IconButton icon={ icon } label="Actions" shortcut={ { displayShortcut: 'A', ariaKeyShortcut: 'A' } } /> } />
			<Items />
		</Menu.Root>
		<Menu.Root>
			<Menu.Trigger nativeButton={ false } render={ <span /> }>
				<Id />
			</Menu.Trigger>
			<Items />
		</Menu.Root>
		<Menu.Root>
			<Menu.Trigger render={ ( props, state ) => <button { ...props } data-state={ JSON.stringify( state ) } /> } />
		</Menu.Root>
		<Menu.Root>
			<Menu.Trigger disabled render={ <Button accessibleWhenDisabled label="Actions" icon={ icon } /> } />
		</Menu.Root>
		<Id />
	</>
);

export const menuWithRootProps = () => (
	<>
		<Menu.Root disabled>
			<Id />
			<Menu.Trigger>Disabled</Menu.Trigger>
			<Items />
			<Id />
		</Menu.Root>
		<Menu.Root modal={ false } onOpenChange={ () => {} }>
			<Menu.Trigger>First</Menu.Trigger>
			<Menu.Trigger>Second</Menu.Trigger>
			<Id />
		</Menu.Root>
		<Menu.Root open={ false }>
			<Menu.Trigger>Controlled</Menu.Trigger>
			<Items />
		</Menu.Root>
		<Id />
	</>
);

export const menuOfAnotherPackage = () => (
	<>
		<BaseMenu.Root>
			<BaseMenu.Trigger>Mounted</BaseMenu.Trigger>
			<BaseMenu.Portal keepMounted>
				<BaseMenu.Positioner>
					<BaseMenu.Popup>
						<Id />
					</BaseMenu.Popup>
				</BaseMenu.Positioner>
			</BaseMenu.Portal>
		</BaseMenu.Root>
		<Id />
	</>
);

export const openMenu = () => (
	<>
		<Menu.Root open>
			<Menu.Trigger>Open</Menu.Trigger>
			<Items />
		</Menu.Root>
		<Menu.Root defaultOpen>
			<Menu.Trigger>Open</Menu.Trigger>
			<Items />
		</Menu.Root>
		<BaseMenu.Root>{ () => <BaseMenu.Trigger>Function</BaseMenu.Trigger> }</BaseMenu.Root>
		<Id />
	</>
);

export const menuInMenu = () => (
	<>
		<BaseMenu.Root>
			<BaseMenu.Trigger>Outer</BaseMenu.Trigger>
			<BaseMenu.Root>
				<BaseMenu.Trigger>Inner</BaseMenu.Trigger>
			</BaseMenu.Root>
			<BaseTooltip.Root>
				<BaseTooltip.Trigger>Outer</BaseTooltip.Trigger>
				<BaseTooltip.Root>
					<BaseTooltip.Trigger>Inner</BaseTooltip.Trigger>
				</BaseTooltip.Root>
			</BaseTooltip.Root>
			<Id />
		</BaseMenu.Root>
		<Menubar>
			<Menu.Root>
				<Menu.Trigger>In a bar</Menu.Trigger>
				<Items />
			</Menu.Root>
		</Menubar>
		<Id />
	</>
);

export const menuInToolbar = () => (
	<Toolbar.Root>
		<Menu.Root>
			<Toolbar.Button render={ <Menu.Trigger /> }>In a toolbar</Toolbar.Button>
			<Items />
		</Menu.Root>
		<IconButton icon={ icon } label="Search" />
		<Id />
	</Toolbar.Root>
);

const handle = BaseMenu.createHandle();
const tooltipHandle = BaseTooltip.createHandle();

export const detached = () => (
	<>
		<BaseMenu.Trigger handle={ handle }>Detached</BaseMenu.Trigger>
		<BaseMenu.Root handle={ handle }>
			<Items />
		</BaseMenu.Root>
		<BaseTooltip.Trigger handle={ tooltipHandle }>Detached</BaseTooltip.Trigger>
		<BaseTooltip.Root handle={ tooltipHandle } />
		<Id />
	</>
);

export const triggerWithoutRoot = () => <BaseMenu.Trigger>Alone</BaseMenu.Trigger>;

export const tooltip = () => (
	<>
		<UiTooltip.Root>
			<UiTooltip.Trigger className="label">
				<Id />
			</UiTooltip.Trigger>
			<UiTooltip.Popup>Text</UiTooltip.Popup>
		</UiTooltip.Root>
		<IconButton icon={ icon } label="Search" />
		<IconButton icon={ icon } label="Search" disabled />
		<IconButton icon={ icon } label="Search" disabled focusableWhenDisabled={ false } />
		<UiTooltip.Provider delay={ 5 }>
			<UiTooltip.Root disabled>
				<UiTooltip.Trigger render={ <a href="/" /> } id="own" delay={ 1 } closeDelay={ 1 } closeOnClick={ false } payload={ 1 }>
					<Id />
				</UiTooltip.Trigger>
			</UiTooltip.Root>
		</UiTooltip.Provider>
		<Id />
	</>
);

export const openTooltip = () => (
	<>
		<UiTooltip.Root open>
			<UiTooltip.Trigger>Open</UiTooltip.Trigger>
			<UiTooltip.Popup>Text</UiTooltip.Popup>
		</UiTooltip.Root>
		<UiTooltip.Root defaultOpen>
			<UiTooltip.Trigger>Open</UiTooltip.Trigger>
		</UiTooltip.Root>
		<UiTooltip.Root trackCursorAxis="x">
			<UiTooltip.Trigger>Follows</UiTooltip.Trigger>
		</UiTooltip.Root>
		<BaseTooltip.Root>
			<BaseTooltip.Trigger>Mounted</BaseTooltip.Trigger>
			<BaseTooltip.Portal keepMounted>
				<Id />
			</BaseTooltip.Portal>
		</BaseTooltip.Root>
		<BaseTooltip.Root>{ () => <BaseTooltip.Trigger>Function</BaseTooltip.Trigger> }</BaseTooltip.Root>
		<Id />
	</>
);

export const tooltipOfComponents = () => (
	<>
		<Button icon={ icon } label="Save" />
		<Button icon={ icon } label="Save" shortcut="S" describedBy="Saves the post" />
		<Button icon={ icon } label="Save" disabled />
		<Button icon={ icon } label="Save" disabled accessibleWhenDisabled tooltipPosition="bottom" />
		<Button icon={ icon } label="Save" href="/" showTooltip={ false } />
		<Tooltip text="Text" className="unused" placement="left" delay={ 5 } hideOnClick={ false }>
			<a href="/" className="link" id="own" tabIndex={ -1 }>
				<Id />
			</a>
		</Tooltip>
		<Tooltip>
			<span>Without text</span>
		</Tooltip>
		<Tooltip text="Outer">
			<span>
				<Tooltip text="Inner" className="inner">
					<button disabled>
						<Id />
					</button>
				</Tooltip>
				<Button icon={ icon } label="Inside" />
			</span>
		</Tooltip>
		<Tooltip text="Fragment">
			<>
				<Id />
			</>
		</Tooltip>
		<Tooltip text="Two">
			<b />
			<b />
		</Tooltip>
		<Tooltip text="Nothing" />
		<Id />
	</>
);
