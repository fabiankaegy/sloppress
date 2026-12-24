import type { FormHTMLAttributes, ReactNode, RefObject } from 'react';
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
 * The props of `RecordForm`. `useRecordForm` returns those that are not optional.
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

	/**
	 * What to show above both columns.
	 */
	header?: ReactNode;

	/**
	 * What to show below the cards of the main column.
	 */
	children?: ReactNode;

	/**
	 * Attributes of the form element, for scripts that look for it. With an
	 * `action`, the form does not handle its `submit` event, so that scripts can
	 * stop it. `onSubmit` is only for the save shortcut then.
	 */
	attributes?: Pick<
		FormHTMLAttributes< HTMLFormElement >,
		'id' | 'name' | 'method' | 'action' | 'encType' | 'inert'
	>;
};
