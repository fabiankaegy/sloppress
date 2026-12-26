# Document Drafts

An example of an import plugin. It makes drafts from the documents of a connected service, or from a Word or Markdown file, and only uses public functions of WordPress. So it shows two things: how small such a plugin can be, and what WordPress is still missing for one.

## What it does

- **For people:** Posts → From a document. The documents are on the left, and the draft as it will look on this site is on the right, with what someone should know: open comments, suggested changes, and what could not be read. "Create draft" opens the editor, or creates several.
- **For agents:** the ability `document-drafts/import`. An agent starts with it, and then moves the texts into the patterns of the site with `core/content-blocks-update`. After each change, it hears which parts of the document are gone, and which numbers and quotes are not in the document.
- **When the document changes:** the editor marks each change at its place in the page, with "Use the document" and "Keep ours". A dialog has all of them. It compares the last import, the document now, and the post now. What somebody has changed in WordPress stays by default, with both versions one above the other. What someone takes over is one change in the editor, which is not saved and can be undone. For agents, there is `document-drafts/changes`. A file has "Upload a newer version".
- **Nothing gets lost without a word:** each word of the document is compared with the draft that was saved.
- **Fields:** a category, tags, a date, an author and a description of the document become fields of the post, but only when the site has them already. The filter `document_drafts_property_names` changes the names that it knows.
- It only creates drafts, and never changes a post or a document by itself.

## The parts

| File | |
| --- | --- |
| `class-document-drafts-converter.php` | The HTML of `core/document-get` becomes blocks |
| `class-document-drafts-text.php` | Compares the words. It knows nothing about the converter, so it also finds its mistakes |
| `class-document-drafts-file.php`, `class-document-drafts-markdown.php` | Read a file into the same format |
| `documents.php`, `fields.php` | The import, its pictures and fields |
| `changes.php`, `editor.js`, `editor.css` | What has changed in the document |
| `abilities.php` | For agents |
| `screen.php`, `screen.js`, `screen.css` | The screen of the admin app, without a build |

## To try it

Copy this folder and `tools/slopfork/documents-demo/` into `wp-content/plugins/`, activate both, and connect "Studio Docs" in Settings → Connectors with any key. The other example plugins for connectors work too.

`WITH_PLUGIN=1 tools/slopfork/agent-tasks/run.sh document-case,document-terms` gives requests to a real agent.

## Not in it

- A change in a text that is in a component of the site now: the editor shows it, and someone has to change it there. An agent can do that.
- A list of finished to-dos loses what is done, and columns are below each other.
- Word: text boxes, charts and tables of contents. It says so for the first two.
- Markdown: a picture is only an address, so it is left out.
- Comments do not become notes in the editor.
