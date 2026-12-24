import {
	Button as WCButton,
	FormTokenField,
	Modal,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import { InputControl, Notice, Stack, SwitchControl } from '@wordpress/ui';
import type { NewPattern, PatternCategory } from './types';

/**
 * A field for categories. People can also type the name of a new one.
 *
 * @param props
 * @param props.categories The categories to pick from.
 * @param props.value      The labels.
 * @param props.onChange   Called with other labels.
 */
const CategoryField = ( {
	categories,
	value,
	onChange,
}: {
	categories: PatternCategory[];
	value: string[];
	onChange: ( value: string[] ) => void;
} ) => (
	<FormTokenField
		label={ __( 'Categories' ) }
		value={ value }
		// Two categories can have the same label. The first one counts.
		suggestions={ Array.from(
			new Set( categories.map( ( { label } ) => label ) )
		) }
		onChange={ ( tokens ) => onChange( tokens as string[] ) }
		tokenizeOnBlur
	/>
);

const FormButtons = ( {
	label,
	isBusy = false,
	disabled = false,
	onClose,
}: {
	label: string;
	isBusy?: boolean;
	disabled?: boolean;
	onClose?: () => void;
} ) => (
	<Stack direction="row" gap="sm" justify="flex-end">
		<WCButton __next40pxDefaultSize variant="tertiary" onClick={ onClose }>
			{ __( 'Cancel' ) }
		</WCButton>
		<WCButton
			__next40pxDefaultSize
			variant="primary"
			type="submit"
			isBusy={ isBusy }
			disabled={ isBusy || disabled }
			accessibleWhenDisabled
		>
			{ label }
		</WCButton>
	</Stack>
);

/**
 * The dialog that adds a pattern, or copies one.
 *
 * @param props
 * @param props.title      The title of the dialog.
 * @param props.initial    What the fields have at first.
 * @param props.categories The categories.
 * @param props.onCreate   Creates the pattern. Returns what went wrong.
 * @param props.onClose    Closes the dialog.
 */
export function PatternModal( {
	title,
	initial,
	categories,
	onCreate,
	onClose,
}: {
	title: string;
	initial: NewPattern;
	categories: PatternCategory[];
	onCreate: ( pattern: NewPattern ) => Promise< string | undefined >;
	onClose: () => void;
} ) {
	const [ pattern, setPattern ] = useState( initial );
	const [ isBusy, setIsBusy ] = useState( false );
	const [ error, setError ] = useState< string >();
	const change = ( changes: Partial< NewPattern > ) =>
		setPattern( ( current ) => ( { ...current, ...changes } ) );
	return (
		<Modal
			title={ title }
			size="small"
			focusOnMount="firstContentElement"
			onRequestClose={ onClose }
		>
			<form
				onSubmit={ async ( event ) => {
					event.preventDefault();
					setIsBusy( true );
					setError( await onCreate( pattern ) );
					setIsBusy( false );
				} }
			>
				<Stack direction="column" gap="lg">
					{ error && (
						<Notice.Root intent="error">
							<Notice.Description>{ error }</Notice.Description>
						</Notice.Root>
					) }
					<InputControl
						label={ __( 'Name' ) }
						value={ pattern.title }
						onValueChange={ ( value ) =>
							change( { title: value } )
						}
						required
					/>
					<CategoryField
						categories={ categories }
						value={ pattern.categories ?? [] }
						onChange={ ( value ) =>
							change( { categories: value } )
						}
					/>
					<SwitchControl
						label={ _x( 'Synced', 'pattern (singular)' ) }
						description={ __(
							'Changes to this pattern show up everywhere it is used.'
						) }
						checked={ pattern.isSynced !== false }
						onCheckedChange={ ( isSynced ) =>
							change( { isSynced } )
						}
					/>
					<FormButtons
						label={
							initial.copy
								? _x( 'Duplicate', 'action label' )
								: __( 'Add' )
						}
						isBusy={ isBusy }
						onClose={ onClose }
					/>
				</Stack>
			</form>
		</Modal>
	);
}

/**
 * The form that adds patterns to categories. The ones that they have stay.
 *
 * @param props
 * @param props.categories The categories.
 * @param props.onSubmit   Called with the labels.
 * @param props.onClose    Closes the dialog.
 */
export function CategoryForm( {
	categories,
	onSubmit,
	onClose,
}: {
	categories: PatternCategory[];
	onSubmit: ( labels: string[] ) => void;
	onClose?: () => void;
} ) {
	const [ value, setValue ] = useState< string[] >( [] );
	return (
		<form
			onSubmit={ ( event ) => {
				event.preventDefault();
				onClose?.();
				onSubmit( value );
			} }
		>
			<Stack direction="column" gap="lg">
				<CategoryField
					categories={ categories }
					value={ value }
					onChange={ setValue }
				/>
				<FormButtons
					label={ __( 'Add' ) }
					disabled={ ! value.length }
					onClose={ onClose }
				/>
			</Stack>
		</form>
	);
}
