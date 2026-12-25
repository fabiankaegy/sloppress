export type StoreState = {
	complementaryAreas: Record< string, string >;
	smallViewportVisibility: Record< string, boolean >;
	activeModal: string | null;
};

export type SetDefaultComplementaryAreaAction = {
	type: 'SET_DEFAULT_COMPLEMENTARY_AREA';
	scope: string;
	area: string;
};

export type EnableComplementaryAreaAction = {
	type: 'ENABLE_COMPLEMENTARY_AREA';
	scope: string;
	area: string;
};

export type SetSmallViewportVisibilityAction = {
	type: 'SET_SMALL_VIEWPORT_VISIBILITY';
	scope: string;
	isVisible: boolean;
};

export type OpenModalAction = {
	type: 'OPEN_MODAL';
	name: string;
};

export type CloseModalAction = {
	type: 'CLOSE_MODAL';
};

export type Action =
	| SetDefaultComplementaryAreaAction
	| EnableComplementaryAreaAction
	| SetSmallViewportVisibilityAction
	| OpenModalAction
	| CloseModalAction;
