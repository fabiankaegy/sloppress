import type { Screen } from '../types';

export interface TwoFactorData extends Screen {
	userId: number;
	userName: string;
	/** Whether someone looks at their own. Others can only turn it off. */
	isSelf: boolean;
	/** Whether this session had a second factor in the last minutes, or the password when there is none yet. */
	isConfirmed: boolean;
	/** Whether the password shows who the current user is. Without that, there is a code by email. */
	canUsePassword: boolean;
	/** Whether the current user has a second factor. */
	hasFactor: boolean;
	/** Whether the current user has a passkey that works here. */
	hasPasskey: boolean;
	isOn: boolean;
	/** Whether the site requires it for the role of the user, and until when they have to set it up. */
	isRequired: boolean;
	deadline: string;
	/** Since when it is on, or an empty string when nobody knows. */
	since: string;
	/** Whether someone else can remove everything, for a person who has lost their device. */
	canReset: boolean;
	/** Whether browsers have passkeys at this address. */
	canAdd: boolean;
	/** What passkeys are for, such as "example.com". */
	domain: string;
	passkeys: Passkey[];
	/** What to do when they have nothing to confirm it with, and where. */
	noCode: { text: string; url: string } | null;
	/** What they have to do, so that they are not locked out one day. */
	problem: '' | 'required' | 'app' | 'address' | 'codes';
	app: {
		created: string;
		/** How long ago, such as "2 hours". */
		used: string;
		/** Whether the keys of the site have changed, so that its codes do not work anymore. */
		isBroken: boolean;
	} | null;
	recovery: { left: number; total: number; created: string } | null;
}

export interface Passkey {
	key: string;
	name: string;
	created: string;
	/** How long ago, such as "2 hours". */
	used: string;
	/** Whether it is on all devices of the same account. */
	isSynced: boolean;
	domain: string;
	/** Whether it is for the current address. */
	works: boolean;
}

/** `wp.passkeys` of `src/js/_enqueues/lib/passkeys.js`. The question and the answer are for the server. */
export interface PasskeysOfBrowser {
	isSupported: () => boolean;
	ask: ( purpose: 'create' | 'confirm' ) => Promise< object >;
	create: ( question: object ) => Promise< object >;
	get: ( question: object ) => Promise< object >;
	getMessage: ( error: unknown ) => string;
}

/** An app that someone sets up. */
export interface NewApp {
	secret: string;
	/** The address that opens an authenticator app on this device. */
	uri: string;
	/** The QR code, as an SVG image. */
	image: string;
}
