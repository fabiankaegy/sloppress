/**
 * The rules for the styles of the admin app. They keep its screens one design: colors, spaces and
 * text come from the variables, so nobody has to compare a new screen with all others.
 *
 * An exception is a comment with the reason, such as
 * `stylelint-disable-next-line color-no-hex -- It is on top of a picture.`
 *
 * @see README.md in `routes/admin-screen/`
 */
const { rules } = require( './config.js' );

const DISALLOWED = 'declaration-property-value-disallowed-list';
const [ values, { message } ] = rules[ DISALLOWED ];

const COLOR =
	'Use a color of the design system, such as `var(--wpds-color-foreground-content-neutral)`.';
const TYPE =
	'Use one of the text styles, such as `font: var(--wp-admin-text-label)`, or a variable of the design system. The text styles are in `src/wp-admin/css/admin-classes.css`.';

/** What to say for a property. The first pattern that matches counts. */
const MESSAGES = [
	[
		/^(margin|padding|gap|row-gap|column-gap)/,
		'Use a space of the design system, such as `var(--wpds-dimension-gap-md)`. Up to 2px are fine.',
	],
	[ /^(font|line-height)/, TYPE ],
	[
		/radius$/,
		'Use a radius of the design system, such as `var(--wpds-border-radius-lg)`.',
	],
];

/** @type {import('stylelint').Config[ 'overrides' ][ 0 ]} */
module.exports = {
	files: [ 'routes/admin-{app,media,post-list,screen}/**/*.css' ],
	rules: {
		'color-named': [ 'never', { message: COLOR } ],
		'color-no-hex': [ true, { message: COLOR } ],
		'function-disallowed-list': [
			[ 'rgb', 'rgba', 'hsl', 'hsla' ],
			{ message: COLOR },
		],
		[ DISALLOWED ]: [
			{
				...values,
				// Not a number in a name, such as `gap-2xl`.
				'/^(margin|padding|gap|row-gap|column-gap)/': [
					/(?<![\w.-])-?([3-9]|\d{2,})(\.\d+)?px/,
				],
				font: [ /^(?!var\(--wp-admin-text-|inherit)/ ],
				'font-size': [ /\d(px|r?em)/ ],
				'font-weight': [ /^(\d|bold)/ ],
				'line-height': [ /(?<![\w.-])([3-9]|\d{2,})(\.\d+)?px/ ],
				'/radius$/': [ /(?<![\w.-])[1-9]\d*px/ ],
			},
			{
				message: ( property, value ) =>
					MESSAGES.find( ( [ pattern ] ) =>
						pattern.test( property )
					)?.[ 1 ] ?? message( property, value ),
			},
		],
	},
};
