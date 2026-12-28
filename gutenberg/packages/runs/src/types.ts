export type RunState =
	'queued' | 'running' | 'waiting' | 'completed' | 'failed' | 'canceled';

export interface RunEvent< Data = any > {
	/** Numbers grow. Some can be missing. */
	seq: number;
	/** A timestamp in seconds. */
	time: number;
	/** Path of the work inside of the run that it belongs to. Empty for the run itself. */
	part: string;
	type: string;
	data: Data;
}

export interface RunQuestion {
	message: string;
	/** JSON schema of the answer. */
	schema?: Record< string, any >;
	/** The work goes on meanwhile. */
	is_early?: boolean;
	/** What the model says that is not done. Say that it is from the model. */
	missing?: string;
}

/** The post and the block that were open. */
export interface RunContext {
	object?: { type: string; id: number | string };
	block?: string;
}

export interface Run< Result = any > {
	id: string;
	type: string;
	label: string;
	state: RunState;
	/** Since when it has this state, in GMT. */
	since: string;
	/** What people read in a list. */
	title: string;
	/** Where the request started. */
	context: RunContext;
	/** How many things on the site it has changed. */
	changes: number;
	/** How many seconds it may work until a person decides if it goes on. */
	time_limit: number;
	/** Why that is less than what was asked for. Only in the answer to the request that starts it. */
	time_limit_note?: string;
	/** Not in lists. */
	input?: any;
	progress: {
		time: number;
		done?: number;
		total?: number;
		message?: string;
		object?: { type: string; id: number };
	} | null;
	/** Not in lists. */
	result?: Result | null;
	error: string | null;
	questions: Record< string, RunQuestion >;
	/** How many runs come before this one, while it is queued. */
	ahead: number;
}

/** How the events arrive: as they happen, or because the browser asks again and again. */
export type Delivery = 'stream' | 'padded' | 'poll';

export interface WatchOptions {
	/** Gets each event once, in order. */
	onEvent?: ( event: RunEvent ) => void;
	/** Gets the run when its state or its questions change. */
	onChange?: ( run: Run ) => void;
	/** Gets the reason while the site can not be reached, and null when it can again. */
	onConnection?: ( error: Error | null ) => void;
	/** Number of the last event that is known already. */
	after?: number;
	/** Stops watching. The run goes on. */
	signal?: AbortSignal;
}

/** Sends a request to a path of the REST API. Rejects when the status is not a success. */
export type Request = (
	path: string,
	options?: { method?: string; data?: unknown; signal?: AbortSignal }
) => Promise< Response >;
