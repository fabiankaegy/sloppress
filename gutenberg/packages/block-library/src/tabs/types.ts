export type TabsAttributes = {
	activeTabIndex: number;
	editorActiveTabIndex?: number;
};

export interface TabToolbarControlsProps {
	tabsClientId: string | null;
}

export interface TabActions {
	insertTab: ( atIndex?: number ) => void;
	removeTab: ( atIndex?: number ) => void;
	moveTab: ( direction: number ) => void;
}

export interface TabsStoreContext {
	tabsId: string;
	activeTabIndex: number;
	/**
	 * Only for tabs that are an accordion in some spaces: the form that shows. It is empty
	 * until the page has decided.
	 */
	form?: '' | 'tabs' | 'accordion';
	/** The open panels of the accordion, in the order in which they opened. */
	openTabs?: number[];
}

export interface TabsStoreState {
	tabsList: string[];
	tabIndex: number | null;
	isActiveTab: boolean;
	isHidden: string | null;
	isAccordion: boolean;
	isUndecided: boolean;
	isOpenItem: boolean;
	isSelected: boolean | null;
	isExpanded: boolean | null;
	tabRole: string | null;
	listRole: string | null;
	panelRole: string | null;
	tabIndexAttribute: number | null;
	[ key: string ]: string | string[] | number | boolean | null;
}

export interface TabsStore {
	state: TabsStoreState;
	actions: {
		handleTabKeyDown: ( event: KeyboardEvent ) => void;
		handleTabClick: ( event: MouseEvent ) => void;
		handleBeforeMatch: () => void;
		moveFocus: ( tabIndex: number ) => void;
		setActiveTab: ( tabIndex: number, scrollToTab?: boolean ) => void;
	};
	callbacks: {
		activateTabByHash: () => void;
		initForm: () => void;
		changeForm: (
			event: CustomEvent< TabsStoreContext[ 'form' ] >
		) => void;
	};
}
