import { Button as WCButton } from '@wordpress/components';
import { useId, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { plus } from '@wordpress/icons';
import { CheckboxControl, InputControl } from '@wordpress/ui';
import { ValueField } from '../meta-boxes/hidden-fields';
import { addCategory } from './add-category';
import type { Category } from './types';

/**
 * The categories of a link.
 *
 * @param props
 * @param props.categories All categories. Those of the link are checked.
 * @param props.checked    The IDs of the ones that the user has checked.
 * @param props.nonce      The nonce to add one. Empty when the user can not do that.
 * @param props.onChange   Changes what is checked.
 */
export function LinkCategories( {
	categories,
	checked,
	nonce,
	onChange,
}: {
	categories: Category[];
	checked: number[];
	nonce: string;
	onChange: ( checked: number[] ) => void;
} ) {
	const [ added, setAdded ] = useState< Category[] >( [] );
	// Null while there is no field for it.
	const [ name, setName ] = useState< string | null >( null );
	const [ problem, setProblem ] = useState( '' );
	const [ isBusy, setIsBusy ] = useState( false );
	const problemId = useId();
	const inputRef = useRef< HTMLInputElement >( null );
	const all = [
		...added.filter( ( { id } ) =>
			categories.every( ( category ) => category.id !== id )
		),
		...categories,
	];

	const add = async () => {
		if ( ! name?.trim() || isBusy ) {
			inputRef.current?.focus();
			return;
		}
		setIsBusy( true );
		setProblem( '' );
		try {
			const created = await addCategory( name, nonce );
			setAdded( ( old ) => [ ...created, ...old ] );
			onChange( [ ...checked, ...created.map( ( { id } ) => id ) ] );
			setName( '' );
			inputRef.current?.focus();
		} catch ( error ) {
			setProblem( ( error as Error ).message );
		}
		setIsBusy( false );
	};

	return (
		<>
			{ all.length > 0 && (
				<div
					className="admin-app__categories"
					role="group"
					aria-label={ __( 'Categories' ) }
				>
					{ all.map( ( { id, name: label, isChecked } ) => {
						const isOn = checked.includes( id );
						return (
							<div key={ id }>
								<CheckboxControl
									label={ label }
									checked={ isOn }
									onCheckedChange={ ( isNowOn ) =>
										onChange(
											isNowOn
												? [ ...checked, id ]
												: checked.filter(
														( other ) =>
															other !== id
													)
										)
									}
								/>
								<ValueField
									name="link_category[]"
									value={ isOn ? String( id ) : '' }
									saved={
										isChecked &&
										categories.some(
											( category ) => category.id === id
										)
											? String( id )
											: ''
									}
								/>
							</div>
						);
					} ) }
				</div>
			) }
			{ nonce && name === null && (
				<div>
					<WCButton
						className="admin-app__add-category"
						variant="tertiary"
						size="compact"
						icon={ plus }
						onClick={ () => {
							setName( '' );
							window.requestAnimationFrame( () =>
								inputRef.current?.focus()
							);
						} }
					>
						{ __( 'Add category' ) }
					</WCButton>
				</div>
			) }
			{ name !== null && (
				<div>
					<div className="admin-app__inline-field">
						<InputControl
							ref={ inputRef }
							label={ __( 'New category' ) }
							value={ name }
							aria-describedby={ problemId }
							onChange={ ( { target } ) =>
								setName( target.value )
							}
							onKeyDown={ ( event ) => {
								if (
									event.key === 'Enter' &&
									! event.nativeEvent.isComposing
								) {
									// It would save the link.
									event.preventDefault();
									void add();
								}
							} }
						/>
						<WCButton
							__next40pxDefaultSize
							variant="secondary"
							isBusy={ isBusy }
							disabled={ ! name.trim() }
							accessibleWhenDisabled
							onClick={ () => void add() }
						>
							{ __( 'Add' ) }
						</WCButton>
					</div>
					<p
						id={ problemId }
						className="admin-app__field-problem"
						role="alert"
					>
						{ problem }
					</p>
				</div>
			) }
		</>
	);
}
