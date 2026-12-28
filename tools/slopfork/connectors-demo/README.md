# Six connectors, an importer, and the services for them

Examples of connectors for a service, and of a plugin that uses them. The services do not exist: `services.php` and `services-tasks.php` answer their requests, and nothing leaves the site.

| File | What it shows |
| --- | --- |
| `acme-pages.php` | A plain key. Pages are in pages, and made of blocks that come in several requests |
| `harbor-files.php` | The key is a file, which signs a request for a token. Files are in folders, with one address for the files and one for the texts |
| `cedar-notes.php` | A login, for the site and for each person. The app is `cedar-app` with the secret `cedar-app-secret`, and its tokens end after two minutes |
| `dune-docs.php` | One click, and an MCP server whose tools the connector names. `/?demo-services=changed` makes one of them a tool that writes |
| `elm-boards.php` | Tasks, with a plain key. A task is a card, and its column is the status |
| `fern-issues.php` | Tasks, with a login and a language for queries. The app is the one of Cedar. The login asks for the right to write |
| `import-documents.php` | An importer for Tools → Import, for every service with documents. It gets hundreds, waits when the service wants that, goes on after a stop, and the next time only gets what changed |

Copy the folder to `wp-content/plugins/`, and activate all plugins. Then open Settings → Connections:

- The key for Acme is `acme_secret_demo`.
- The key for Elm is `elm_token_demo`. `/?demo-tasks=1` shows the tasks of both services, where a task can get another status.
- The key file for Harbor is at `/?demo-services=harbor-key`.
- `/?demo-services=down`, `busy`, `ended` and `normal` change how the services answer.

About half of each connector translates the format of the service to the HTML of `core/document-get`. The rest is what every connector needs: who it is, a test, and a callback for each ability. The "Archive" of Acme has 230 documents, for the importer.
