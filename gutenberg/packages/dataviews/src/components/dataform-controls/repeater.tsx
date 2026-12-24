import { speak } from '@wordpress/a11y';
import { Button as WCButton } from '@wordpress/components';
import { useEvent } from '@wordpress/compose';
import {
	memo,
	useEffect,
	useId,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { chevronDown, chevronUp, closeSmall, plus } from '@wordpress/icons';
import { Collapsible, Icon } from '@wordpress/ui';
import DataForm from '../../dataform';
import normalizeFields from '../../field-types';
import { getNestedForm } from '../../field-types/utils/nested-fields';
import type {
	DataFormControlProps,
	Field,
	FieldValidity,
	Form,
	NormalizedField,
} from '../../types';
import ValidationBadge from '../dataform-layouts/validation-badge';
import { ValidatedFieldset } from '../validated-form-controls';
import getCustomValidity from './utils/get-custom-validity';

type RepeaterItem = Record< string, any >;

function isEmpty( value: any ) {
	return (
		[ undefined, null, '' ].includes( value ) ||
		( Array.isArray( value ) && value.length === 0 )
	);
}

// Keeps the ids of the rows that stay, and gives new rows ids that are not in use.
function resizeIds( ids: number[], length: number ): number[] {
	const nextId = Math.max( -1, ...ids ) + 1;
	return Array.from(
		{ length },
		( _, index ) => ids[ index ] ?? nextId + index - ids.length
	);
}

type RowProps = {
	item: RepeaterItem;
	index: number;
	count: number;
	fields: Field< any >[];
	form: Form;
	titleField: NormalizedField< any >;
	validity?: FieldValidity;
	isNew: boolean;
	isDisabled: boolean;
	onChange: ( index: number, item: RepeaterItem ) => void;
	onMove: ( index: number, newIndex: number ) => void;
	onRemove: ( index: number ) => void;
};

function UnmemoizedRow( {
	item,
	index,
	count,
	fields,
	form,
	titleField,
	validity,
	isNew,
	isDisabled,
	onChange,
	onMove,
	onRemove,
}: RowProps ) {
	// There is nothing to fold in a list of single fields.
	const isInline = fields.length === 1;
	const [ isOpen, setIsOpen ] = useState( isNew );
	const [ isTouched, setIsTouched ] = useState( false );
	const contentRef = useRef< HTMLDivElement >( null );
	const titleId = useId();
	// The buttons have the same names in each row.
	const describedBy = isInline ? undefined : titleId;

	useEffect( () => {
		if ( isNew ) {
			contentRef.current
				?.querySelector< HTMLElement >(
					'input, select, textarea, button, [contenteditable]'
				)
				?.focus();
		}
	}, [ isNew ] );

	const content = (
		<DataForm
			data={ item }
			fields={ fields }
			form={ form }
			validity={ validity?.children }
			onChange={ ( edits ) => onChange( index, { ...item, ...edits } ) }
		/>
	);
	/* translators: %d: The position of an item in a list. */
	const fallbackTitle = sprintf( __( 'Item %d' ), index + 1 );

	const actions = ! isDisabled && (
		<div className="dataviews-controls__repeater-actions">
			<WCButton
				icon={ chevronUp }
				label={ __( 'Move up' ) }
				size="small"
				aria-describedby={ describedBy }
				accessibleWhenDisabled
				disabled={ index === 0 }
				onClick={ () => onMove( index, index - 1 ) }
			/>
			<WCButton
				icon={ chevronDown }
				label={ __( 'Move down' ) }
				size="small"
				aria-describedby={ describedBy }
				accessibleWhenDisabled
				disabled={ index === count - 1 }
				onClick={ () => onMove( index, index + 1 ) }
			/>
			<WCButton
				icon={ closeSmall }
				label={ __( 'Remove' ) }
				size="small"
				aria-describedby={ describedBy }
				onClick={ () => onRemove( index ) }
			/>
		</div>
	);

	if ( isInline ) {
		return (
			<li
				className="dataviews-controls__repeater-item is-inline"
				aria-label={ fallbackTitle }
			>
				<div
					ref={ contentRef }
					className="dataviews-controls__repeater-content"
				>
					{ content }
				</div>
				{ actions }
			</li>
		);
	}

	return (
		<Collapsible.Root
			open={ isOpen }
			onOpenChange={ ( open ) => {
				setIsOpen( open );
				setIsTouched( isTouched || ! open );
			} }
			render={ <li /> }
			className="dataviews-controls__repeater-item"
		>
			<div className="dataviews-controls__repeater-header">
				<Collapsible.Trigger className="dataviews-controls__repeater-toggle">
					<Icon icon={ chevronDown } />
					<span
						id={ titleId }
						className="dataviews-controls__repeater-title"
					>
						{ isEmpty( titleField.getValue( { item } ) ) ? (
							fallbackTitle
						) : (
							<titleField.render
								item={ item }
								field={ titleField }
							/>
						) }
					</span>
					{ isTouched && ! isOpen && (
						<ValidationBadge validity={ validity } />
					) }
				</Collapsible.Trigger>
				{ actions }
			</div>
			<Collapsible.Panel
				ref={ contentRef }
				hiddenUntilFound
				className="dataviews-controls__repeater-panel"
				// A field with a problem has to be visible to get the focus.
				onInvalidCapture={ () => setIsOpen( true ) }
			>
				<div className="dataviews-controls__repeater-content">
					{ content }
				</div>
			</Collapsible.Panel>
		</Collapsible.Root>
	);
}

const Row = memo( UnmemoizedRow );

/**
 * Edits a list of objects, with the same fields for each.
 *
 * @param props
 * @param props.data
 * @param props.field
 * @param props.onChange
 * @param props.hideLabelFromVision
 * @param props.markWhenOptional
 * @param props.validity
 * @param props.config
 */
export default function Repeater< Item >( {
	data,
	field,
	onChange,
	hideLabelFromVision,
	markWhenOptional,
	validity,
	config,
}: DataFormControlProps< Item > ) {
	const fields = config!.fields!;
	const form = useMemo(
		(): Form => ( {
			// The label of a single field is the one of the list.
			...( fields.length === 1 && {
				layout: { type: 'regular', labelPosition: 'none' },
			} ),
			...getNestedForm( config! ),
		} ),
		[ config, fields ]
	);
	const [ titleField ] = useMemo(
		() => normalizeFields( fields.slice( 0, 1 ) ),
		[ fields ]
	);
	const value = field.getValue( { item: data } );
	const items: RepeaterItem[] = Array.isArray( value ) ? value : [];
	const isDisabled = field.isDisabled( { item: data, field } );
	const { maxLength } = field.isValid;
	const isFull = !! maxLength && items.length >= maxLength.constraint;

	// The items have no id of their own, so the rows get one that moves along.
	const [ ids, setIds ] = useState( () =>
		items.map( ( _, index ) => index )
	);
	const [ newId, setNewId ] = useState< number >();
	if ( ids.length !== items.length ) {
		// The value changed from outside, for example with undo.
		setIds( resizeIds( ids, items.length ) );
	}

	const listRef = useRef< HTMLUListElement >( null );
	const addRef = useRef< HTMLButtonElement >( null );

	const setItems = ( newItems: RepeaterItem[], newIds = ids ) => {
		setIds( newIds );
		onChange( field.setValue( { item: data, value: newItems } ) );
	};
	const onChangeItem = useEvent( ( index: number, item: RepeaterItem ) =>
		setItems( items.with( index, item ) )
	);
	const onMove = useEvent( ( index: number, newIndex: number ) => {
		const move = < T, >( list: T[] ) =>
			list.toSpliced( index, 1 ).toSpliced( newIndex, 0, list[ index ] );
		setItems( move( items ), move( ids ) );
		speak(
			sprintf(
				/* translators: 1: The new position of an item. 2: The number of items. */
				__( 'Moved to position %1$d of %2$d.' ),
				newIndex + 1,
				items.length
			)
		);
	} );
	const onRemove = useEvent( ( index: number ) => {
		setItems( items.toSpliced( index, 1 ), ids.toSpliced( index, 1 ) );
		speak( __( 'Item removed.' ) );
		// The button that had the focus is gone.
		const nextRow = listRef.current?.children[ index + 1 ];
		(
			nextRow?.querySelector< HTMLElement >( 'button, input' ) ??
			addRef.current
		)?.focus();
	} );
	const onAdd = () => {
		const newIds = resizeIds( ids, items.length + 1 );
		setNewId( newIds.at( -1 ) );
		setItems( [ ...items, {} ], newIds );
	};

	return (
		<ValidatedFieldset
			label={ field.label }
			hideLabelFromVision={ hideLabelFromVision }
			description={ field.description }
			disabled={ isDisabled }
			required={ !! field.isValid.required }
			markWhenOptional={ markWhenOptional }
			customValidity={ getCustomValidity( field.isValid, validity ) }
			hasValue={ items.length > 0 }
		>
			{ items.length > 0 && (
				<ul ref={ listRef } className="dataviews-controls__repeater">
					{ items.map( ( item, index ) => {
						const id = ids[ index ];
						return (
							<Row
								key={ id }
								item={ item }
								index={ index }
								count={ items.length }
								fields={ fields }
								form={ form }
								titleField={ titleField }
								validity={ validity?.children?.[ index ] }
								isNew={ id === newId }
								isDisabled={ isDisabled }
								onChange={ onChangeItem }
								onMove={ onMove }
								onRemove={ onRemove }
							/>
						);
					} ) }
				</ul>
			) }
			<WCButton
				ref={ addRef }
				className="dataviews-controls__repeater-add"
				icon={ plus }
				variant="secondary"
				size="compact"
				accessibleWhenDisabled
				disabled={ isDisabled || isFull }
				onClick={ onAdd }
			>
				{ config?.addLabel || __( 'Add item' ) }
			</WCButton>
		</ValidatedFieldset>
	);
}
