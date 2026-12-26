# Four connectors, an importer, and the services for them

Examples of connectors that read from a service, and of a plugin that uses them. The two services do not exist: `services.php` answers their requests, and nothing leaves the site.

| File | What it shows |
| --- | --- |
| `acme-pages.php` | A plain key. Pages are in pages, and made of blocks that come in several requests |
| `harbor-files.php` | The key is a file, which signs a request for a token. Files are in folders, with one address for the files and one for the texts |
| `cedar-notes.php` | A login, for the site and for each person. The app is `cedar-app` with the secret `cedar-app-secret`, and its tokens end after two minutes |
| `dune-docs.php` | One click, and an MCP server whose tools the connector names. `/?demo-services=changed` makes one of them a tool that writes |
| `import-documents.php` | An importer for Tools → Import, for every service with documents. It gets hundreds, waits when the service wants that, goes on after a stop, and the next time only gets what changed |

Copy the folder to `wp-content/plugins/`, and activate all six plugins. Then open Settings → Connectors:

- The key for Acme is `acme_secret_demo`.
- The key file for Harbor is at `/?demo-services=harbor-key`.
- `/?demo-services=down`, `busy`, `ended` and `normal` change how the services answer.

About half of each connector translates the format of the service to the HTML of `core/document-get`. The rest is what every connector needs: who it is, a test, and a callback for each ability. The "Archive" of Acme has 230 documents, for the importer.
