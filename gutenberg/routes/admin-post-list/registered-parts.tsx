import { Modal } from '@wordpress/components';
import type { Post } from '@wordpress/core-data';
import { useRegistry } from '@wordpress/data';
import type { Action, ActionModal, Field } from '@wordpress/dataviews';
import { Component, useState } from '@wordpress/element';
import type { ComponentType, ReactNode } from 'react';
import type { Row, ScreenData } from './screen-data';

type Registered< T > = T & { origin?: { registeredBy: string } };

const isFromCore = ( { origin }: Registered< object > ) =>
	! origin || origin.registeredBy === 'core';

class CellBoundary extends Component<
	{ children: ReactNode },
	{ hasError: boolean }
> {
	state = { hasError: false };

	static getDerivedStateFromError() {
		return { hasError: true };
	}

	render() {
		return this.state.hasError ? null : this.props.children;
	}
}

const isolatedFields = new WeakMap< Field< Post >, Field< Post > >();

/**
 * Leaves the cell empty when the code of a plugin fails to render it. Without
 * this, the whole list goes away.
 *
 * @param field The registered field.
 * @return The field, which is always the same for the same registered field.
 */
export function isolateField( field: Field< Post > ): Field< Post > {
	if ( isFromCore( field ) || ! field.render ) {
		return field;
	}
	let isolated = isolatedFields.get( field );
	if ( ! isolated ) {
		const Render = field.render as ComponentType< any >;
		isolated = {
			...field,
			render: ( props ) => (
				<CellBoundary>
					<Render { ...props } />
				</CellBoundary>
			),
		};
		isolatedFields.set( field, isolated );
	}
	return isolated;
}

function isEligible( action: Action< Post >, item: Post ) {
	try {
		return action.isEligible?.( item ) ?? true;
	} catch ( error ) {
		// eslint-disable-next-line no-console
		console.error( error );
		return false;
	}
}

/**
 * Returns the registered actions as the list shows them: without the ones that a
 * plugin removes with the hooks of the classic list.
 *
 * @param actions The registered actions.
 * @param screen  The data of the screen.
 * @param rows    What plugins change in the posts.
 * @return The actions.
 */
export function getListActions(
	actions: Action< Post >[],
	screen: ScreenData,
	rows: Record< string, Row >
): Action< Post >[] {
	return actions.map( ( action ) => ( {
		...action,
		// The menu has the actions of core, to leave the space to the columns.
		isPrimary:
			action.isPrimary &&
			( action.id === 'quick-edit' || ! isFromCore( action ) ),
		supportsBulk:
			action.supportsBulk &&
			! screen.removed.bulkActions.includes( action.id ),
		isEligible: ( item: Post ) =>
			! rows[ item.id ]?.removedActions.includes( action.id ) &&
			isEligible( action, item ),
	} ) );
}

/**
 * Prepares the actions of the page header, which are about the list and not about
 * the posts in it.
 *
 * @param actions The registered actions.
 * @return The actions for the header and the ones for its menu, and the open modal.
 */
export function useHeaderActions( actions: Action< Post >[] ) {
	const registry = useRegistry();
	const [ modalAction, setModalAction ] =
		useState< ActionModal< Post > | null >( null );
	const closeModal = () => setModalAction( null );

	const items = actions
		.filter( ( { context } ) => context === 'page-header' )
		.map( ( action ) => ( {
			id: action.id,
			isPrimary: !! action.isPrimary,
			label:
				typeof action.label === 'string'
					? action.label
					: action.label( [] ),
			disabled: action.disabled,
			onClick: () =>
				'RenderModal' in action
					? setModalAction( action )
					: action.callback( [], { registry } ),
		} ) );

	const header = modalAction?.modalHeader ?? modalAction?.label;
	return {
		items,
		modal: modalAction && (
			<Modal
				title={ typeof header === 'function' ? header( [] ) : header }
				__experimentalHideHeader={ !! modalAction.hideModalHeader }
				focusOnMount={ modalAction.modalFocusOnMount ?? true }
				size={ modalAction.modalSize ?? 'medium' }
				onRequestClose={ closeModal }
			>
				<modalAction.RenderModal
					items={ [] }
					closeModal={ closeModal }
				/>
			</Modal>
		),
	};
}
