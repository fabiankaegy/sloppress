import type { Meta, StoryObj } from '@storybook/react-vite';
import { useState } from '@wordpress/element';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components -- admin-ui is a bundled package that depends on @wordpress/ui
	Button,
} from '@wordpress/ui';
import {
	ChangeBar,
	ChangedText,
	ChangeProgress,
	ChangeQuestion,
	ChangeRow,
	type ChangedPart,
} from '..';

const HOURS: ChangedPart[] = [
	{ type: 'same', text: 'We are open from Tuesday to ' },
	{ type: 'old', text: 'Saturday, 10 am to 6 pm' },
	{ type: 'new', text: 'Friday, 11 am to 5 pm' },
	{ type: 'same', text: '.' },
];

const meta: Meta< typeof ChangeRow > = {
	component: ChangeRow,
	subcomponents: { ChangedText, ChangeBar, ChangeQuestion, ChangeProgress },
	id: 'admin-ui-change',
	title: 'Design System/Admin UI/Change',
	tags: [ 'manifest' ],
	decorators: [
		( Story ) => (
			<div style={ { maxWidth: 420 } }>
				<Story />
			</div>
		),
	],
};

export default meta;

type Story = StoryObj< typeof meta >;

export const Suggested: Story = {
	args: {
		title: 'Contact',
		state: 'Suggested',
		from: 'Front desk',
		time: '20 minutes ago',
		onOpen: () => {},
		children: <ChangedText parts={ HOURS } isQuiet />,
	},
};

/** What was done has its way back in the row. */
export const Done: Story = {
	args: {
		...Suggested.args,
		state: undefined,
		actions: (
			<Button size="compact" variant="minimal" tone="neutral">
				Undo
			</Button>
		),
	},
};

/** On its own in a text, such as an answer of an assistant. */
export const InText: Story = {
	args: {
		...Suggested.args,
		what: 'Opening hours',
		from: undefined,
		time: undefined,
		isInText: true,
		actions: (
			<>
				<Button size="compact" variant="minimal" tone="neutral">
					Decline
				</Button>
				<Button size="compact">Publish</Button>
			</>
		),
	},
};

export const Working: Story = {
	args: {
		title: 'Shorter first paragraphs, 312 posts',
		from: 'Assistant',
		time: 'Since 2:02 pm',
		children: (
			<ChangeProgress
				label="Shorter first paragraphs"
				done={ 216 }
				total={ 312 }
				details="About 2 minutes left"
			/>
		),
	},
};

export const LongNames: Story = {
	args: {
		...Suggested.args,
		title: 'Courses for schools and for groups of more than twelve people, also in the evening and on Sundays',
		from: 'Harbour Studio Reservations & Waiting List for Maximiliane von Hohenberg-Lindqvist',
		isCurrent: true,
	},
};

/** The rows of a list, with one that is open. */
export const List: Story = {
	render: function Rows() {
		const [ current, setCurrent ] = useState( 1 );
		return (
			<>
				{ [ 'Contact', 'Home', 'Studio' ].map( ( title, index ) => (
					<ChangeRow
						key={ title }
						title={ title }
						state="Suggested"
						from="Front desk"
						time="20 minutes ago"
						isCurrent={ index === current }
						onOpen={ () => setCurrent( index ) }
					>
						<ChangedText parts={ HOURS } isQuiet />
					</ChangeRow>
				) ) }
			</>
		);
	},
};

export const Decision: Story = {
	render: () => (
		<ChangeBar
			title="Opening hours in January"
			details="Suggested · Front desk for Jonas Petersen · 20 minutes ago"
		>
			<Button size="compact" variant="minimal" tone="neutral">
				Decline
			</Button>
			<Button size="compact">Publish</Button>
		</ChangeBar>
	),
};

export const Question: Story = {
	render: () => (
		<ChangeQuestion
			question="The shop says €32. Which one is right?"
			answers={ [ '€28', '€32' ] }
			onAnswer={ () => {} }
			onLater={ () => {} }
		>
			<ChangedText
				isQuiet
				parts={ [
					{ type: 'same', text: 'The calendar costs ' },
					{ type: 'mark', text: '€28' },
					{ type: 'same', text: ' in the shop.' },
				] }
			/>
		</ChangeQuestion>
	),
};
