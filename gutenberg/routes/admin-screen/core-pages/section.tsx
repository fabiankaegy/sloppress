import type { ReactNode } from 'react';

/**
 * A section of a form: what it is about, and next to it the fields. PHP makes the same
 * one for the forms of WordPress.
 *
 * @param props
 * @param props.title       The title.
 * @param props.description What the fields are for.
 * @param props.children    The fields.
 */
export function Section( {
	title,
	description,
	children,
}: {
	title: string;
	description?: ReactNode;
	children: ReactNode;
} ) {
	return (
		<section className="admin-app__section">
			<div className="admin-app__section-about">
				<h2>{ title }</h2>
				{ description && <p>{ description }</p> }
			</div>
			<div className="admin-app__section-fields">{ children }</div>
		</section>
	);
}
