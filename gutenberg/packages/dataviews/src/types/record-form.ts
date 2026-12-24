import type { ReactNode, RefObject } from 'react';
import type { DataFormProps } from './dataform';

/**
 * The options of `useRecordForm`.
 */
export type UseRecordFormOptions< Item > = Pick<
	DataFormProps< Item >,
	'data' | 'fields' | 'form' | 'onChange'
> & {
	/**
	 * What the server refused, as messages by field id. A message goes away when
	 * its field changes.
	 */
	errors?: Record< string, string >;
};

/**
 * The props of `RecordForm`. All but the last three come from `useRecordForm`.
 */
export type RecordFormProps< Item > = DataFormProps< Item > & {
	/**
	 * A ref for the form element.
	 */
	formRef: RefObject< HTMLFormElement | null >;

	/**
	 * The name of the form for screen readers.
	 */
	label?: string;

	/**
	 * Called for the Enter key in a field, and for Ctrl+S or ⌘S anywhere.
	 */
	onSubmit?: () => void;

	/**
	 * What to show next to the main column, below the fields that are there.
	 */
	aside?: ReactNode;
};
