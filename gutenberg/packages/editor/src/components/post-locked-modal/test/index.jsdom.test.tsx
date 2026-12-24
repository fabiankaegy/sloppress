import { beforeEach, describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import { dispatch } from '@wordpress/data';
import PostLockedModal from '../';
import { store as editorStore } from '../../../store';

describe( 'PostLockedModal', () => {
	const setUp = ( isTakeover: boolean, postType: string ) => {
		dispatch( editorStore ).updateEditorSettings( {
			postLockUtils: {},
			fieldsView: { postType: 'project', form: {}, isDefault: false },
		} );
		dispatch( editorStore ).setEditedPost( postType, 1 );
		dispatch( editorStore ).updatePostLock( {
			isLocked: true,
			isTakeover,
			user: { name: 'Ana' },
		} );
		render( <PostLockedModal /> );
	};

	beforeEach( () => {
		dispatch( editorStore ).updatePostLock( { isLocked: false } );
	} );

	it( 'should not say that changes to fields are saved', () => {
		setUp( true, 'project' );
		expect(
			screen.getByText( /but not those to the fields/ )
		).toBeVisible();
		expect( screen.queryByText( /Don’t worry/ ) ).not.toBeInTheDocument();
	} );

	it( 'should tell who takes over about the fields', () => {
		setUp( false, 'project' );
		expect(
			screen.getByText( /but not those to the fields/ )
		).toBeVisible();
	} );

	it( 'should not mention fields for other posts', () => {
		setUp( true, 'post' );
		expect( screen.getByText( /Don’t worry/ ) ).toBeVisible();
		expect( screen.queryByText( /fields/ ) ).not.toBeInTheDocument();
	} );
} );
