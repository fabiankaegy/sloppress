import type { LinkForm } from '../links/types';
import type { Revisions } from '../revisions/types';
import type { DeleteSite, MySites } from '../sites/types';
import type { FileEditor } from '../maintenance/file-editor-types';
import type { Widgets } from '../widgets/types';
import type { Installation, Updates } from '../maintenance/types';
import type { NetworkTool } from '../network/types';
import type { Screen } from '../types';

/** What a plugin prints. Its markup is in the `parts` of the screen, by the ID. */
export interface PluginSection {
	id: string;
	/** Empty when there is nothing to see, such as for a script. */
	title: string;
}

export interface ToolsOverview {
	type: 'tools';
	items: { title: string; description: string; url: string }[];
}

export interface Importer {
	id: string;
	/** The folder of its plugin, when that has to be installed. */
	slug: string | null;
	name: string;
	description: string;
	state: 'install' | 'activate' | 'run' | 'unavailable';
	url: string | null;
	detailsUrl: string | null;
}

export interface Importers {
	type: 'import';
	importers: Importer[];
	/** The screen of the main site, when that has to install the others. */
	mainSiteUrl: string | null;
	/** The plugin directory with other importers. */
	searchUrl: string | null;
}

export interface ExportFilter {
	name: string;
	id: string;
	label: string;
	/** Without any, there is nothing to choose, but the file still needs the value. */
	elements: { value: string; label: string }[];
}

export interface Export {
	type: 'export';
	contents: {
		value: string;
		label: string;
		description: string;
		filters: ExportFilter[];
	}[];
}

export interface PrivacyRequests {
	type: 'requests';
	/** Whether it is about erasing data, and not about exporting it. */
	isErase: boolean;
	/** What a new request needs, with its nonce. */
	fields: [ string, string ][];
	/** The label of the control for the confirmation email. */
	confirmation: string;
}

export type HealthStatus = 'critical' | 'recommended' | 'good';

/** The result of a test, as WordPress and plugins return it. */
export interface HealthResult {
	test: string;
	status: HealthStatus;
	label: string;
	/** HTML. */
	description: string;
	/** HTML. */
	actions?: string;
	badge?: { label: string; color: string };
}

/** A test that the browser runs. */
export interface HealthTest {
	id: string;
	label: string;
	/** The URL, or the name of the ajax action. */
	test: string;
	hasRest: boolean;
	headers: Record< string, string >;
	/** The status of the last time. */
	lastStatus: HealthStatus | null;
}

export interface Health {
	type: 'health';
	direct: HealthResult[];
	async: HealthTest[];
	/** When these tests ran the last time, such as "2 hours ago". */
	lastRun: string;
	nonces: { test: string; result: string };
}

export interface InfoGroup {
	/** The name in the URL. */
	id: string;
	label: string;
	count: number | null;
	/** HTML. */
	description: string;
	fields: {
		label: string;
		values: string[];
		/** The name of a size, which takes longer to know. */
		size: string;
	}[];
}

export interface SiteInfo {
	type: 'site-info';
	groups: InfoGroup[];
	copyText: string;
}

export interface Policy {
	name: string;
	/** Since when it is different. */
	badge: string;
	/** Why it is not needed anymore. */
	removed: string;
	html: string;
}

export interface PolicyGuide {
	type: 'policy-guide';
	introduction: string[];
	guide: string;
	policies: Policy[];
	editUrl: string | null;
}

/** What `wp_admin_app_read_tool()` returns. */
export type Tool = { sections: PluginSection[] } & (
	| ToolsOverview
	| Importers
	| Export
	| PrivacyRequests
	| Health
	| SiteInfo
	| PolicyGuide
	| Revisions
	| LinkForm
	| MySites
	| DeleteSite
	| Widgets
	| Installation
	| Updates
	| FileEditor
	| NetworkTool
);

export interface ToolProps< Data > {
	screen: Screen;
	tool: Data & { sections: PluginSection[] };
}
