#!/usr/bin/env bash
#
# Prints Gutenberg's end-to-end tests that a pull request runs: pull-request-specs.sh <base>
#
# All of them take more than an hour, so they only run on `trunk`. These are the ones that found something there
# before, because a change far away can break them, and those that changed since <base>.

set -euo pipefail
cd "$( dirname "$0" )/../../.."

{
	cat <<-'SPECS'
		specs/editor/various/autosave.spec.js
		specs/editor/various/manage-reusable-blocks.spec.js
		specs/editor/various/preview.spec.js
		specs/interactivity/directive-html.spec.ts
		specs/interactivity/router-html-server.spec.ts
		specs/preload/navigation-no-ref.spec.ts
		specs/preload/post-editor.spec.js
		specs/preload/site-editor.spec.js
		specs/site-editor/font-library.spec.js
		specs/site-editor/navigation-overlay-template-part.spec.js
		specs/site-editor/page-list.spec.js
	SPECS
	git diff --name-only --diff-filter=d "$1" HEAD -- 'gutenberg/test/e2e/specs/*.spec.*' | sed 's#^gutenberg/test/e2e/##'
} | sort -u
