import type { ReactNode } from 'react';

/** A piece of a sentence. `mark` is what a question is about, or what somebody looked for. */
export interface ChangedPart {
	type: 'same' | 'old' | 'new' | 'mark';
	text: string;
}

export interface ChangedTextProps {
	/** The sentence, in the order in which people read it. */
	parts: ChangedPart[];
	/** Whether what did not change steps back, so that the change stands out in a list. */
	isQuiet?: boolean;
}

export interface ChangeRowProps {
	/** What it is about, such as the title of a page. */
	title: string;
	/** Where the row leads to. */
	href?: string;
	/** Opens it next to the list. */
	onOpen?: () => void;
	/** Whether it is the one that is open. */
	isCurrent?: boolean;
	/** A word for the state, such as "Suggested". */
	state?: string;
	/** What kind of change it is, such as "New price". Only shows in a text. */
	what?: string;
	/** Who did it. The name of an app comes from outside, and can be long. */
	from?: string;
	/** When, in words. */
	time?: string;
	/** What changes: a `ChangedText`, a `ChangeProgress`, or a sentence. In a list, it has three lines at most. */
	children?: ReactNode;
	/** What to know before somebody decides. It is never cut. */
	note?: string;
	/** Only what one click can finish, such as "Undo". */
	actions?: ReactNode;
	/** Whether it stands on its own in a text, and not in a list. Then it has a frame, and its state is at the end. */
	isInText?: boolean;
}

export interface ChangeBarProps {
	/** What it is, or the question. */
	title: string;
	/** The state, who and when. */
	details?: ReactNode;
	/** The buttons. The one that agrees is the last one. */
	children?: ReactNode;
}

export interface ChangeQuestionProps {
	question: string;
	/** What it is about, such as the sentence. */
	children?: ReactNode;
	answers: string[];
	onAnswer: ( answer: string ) => void;
	/** Leaves the question for later. */
	onLater?: () => void;
	/** The text of the button for that. Another one is for an answer in own words, such as "Something else…". */
	laterLabel?: string;
	disabled?: boolean;
}

export interface ChangeProgressProps {
	/** What is being done. */
	label: string;
	done: number;
	/** `null` when nobody knows yet. */
	total: number | null;
	/** Such as how long it still takes. */
	details?: string;
}
