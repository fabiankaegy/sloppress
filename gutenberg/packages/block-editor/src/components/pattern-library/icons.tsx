import { Path, SVG } from '@wordpress/components';

const HEART =
	'M12 18.2 6.343 12.543a4 4 0 0 1 5.657-5.657 4 4 0 0 1 5.657 5.657Z';

// The buttons fill their icons, so the paths have the fill themselves.
export const heart = (
	<SVG xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
		<Path d={ HEART } fill="none" stroke="currentColor" strokeWidth="1.5" />
	</SVG>
);

export const heartFilled = (
	<SVG xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
		<Path
			d={ HEART }
			fill="currentColor"
			stroke="currentColor"
			strokeWidth="1.5"
		/>
	</SVG>
);
