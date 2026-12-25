import type { Screen } from '../types';

export interface TwoFactorData extends Screen {
	userId: number;
	userName: string;
	/** Whether someone looks at their own. Others can only turn it off. */
	isSelf: boolean;
	/** Whether this session had a second factor in the last minutes, or the password when there is none yet. */
	isConfirmed: boolean;
	/** Whether the current user has a second factor. */
	hasFactor: boolean;
	/** What to do when they have nothing to confirm it with, and where. */
	noCode: { text: string; url: string } | null;
	/** What they have to do, so that they are not locked out one day. */
	problem: '' | 'app' | 'codes';
	app: {
		created: string;
		/** How long ago, such as "2 hours". */
		used: string;
		/** Whether the keys of the site have changed, so that its codes do not work anymore. */
		isBroken: boolean;
	} | null;
	recovery: { left: number; total: number; created: string } | null;
}

/** An app that someone sets up. */
export interface NewApp {
	secret: string;
	/** The address that opens an authenticator app on this device. */
	uri: string;
	/** The QR code, as an SVG image. */
	image: string;
}
