import { createContext } from '@wordpress/element';
import type { AdminPanel, AdminScreenState } from '@wordpress/routes-admin-app';
import type { ComponentProps } from 'react';
import type { PostFormData, SavedPost, Values } from '../admin-post-form/types';
import type { ServerFunctions } from './types';

/** What the form of a post gets from the list that it is in. */
export interface PostPaneOptions
	extends
		Pick< AdminScreenState, 'change' | 'showMessage' >,
		Pick<
			ComponentProps< typeof AdminPanel >,
			'isOpen' | 'canClose' | 'onClose' | 'panelProps'
		> {
	savePost: ServerFunctions[ 'savePost' ];
	onEdit: () => void;
	onSaving: (
		data: PostFormData,
		changes: Values,
		request: ReturnType< ServerFunctions[ 'savePost' ] >
	) => void;
	onSaved: ( saved: SavedPost, isFirstSave: boolean ) => void;
	/** Tells whether there are changes that nobody has saved. */
	onUnsaved: ( hasChanges: boolean ) => void;
	onDelete: ( id: number, title: string ) => void;
}

export const PostPaneContext = createContext< PostPaneOptions | null >( null );
