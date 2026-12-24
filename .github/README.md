# SlopPress

**This is a slopfork of WordPress: a personal experiment, not a product.** Do not run it on a site you care about. It is not affiliated with or endorsed by the WordPress project.

I'm [Fabian](https://github.com/fabiankaegy). I contribute to WordPress core and Gutenberg, and I want to find out what it would look like to move fast and break things here, with powerful agents doing much of the work.

## What this is not

- It is not a claim that I am better or smarter than the core team.
- It is not a claim that their processes are bad. Millions of sites depend on WordPress, and nobody depends on this, so I get to break things that they can't.
- It is not a replacement for WordPress, or an attempt to split the community. Upstream is still where the real work happens, and where I keep contributing.

## How it works

- **One codebase.** Core and Gutenberg live and build together here, because most features need changes to the REST API and the editor at the same time. Gutenberg's source is in [`gutenberg/`](../gutenberg).
- **Agents keep it in sync.** Every day, Claude merges in upstream's `trunk` branches, resolves the conflicts, and ports the PHP that Gutenberg needs before core has it.
- **Features just get merged.** I build with coding agents, and merge without the review and compatibility promises that upstream has to make.

[FORK.md](../FORK.md) lists every difference from upstream, and explains how the sync works.

## Run it

You need Node.js and Docker.

```bash
nvm use
npm ci
npm run build:dev    # Installs and builds gutenberg/, then core.
npm run env:start
npm run env:install
```

## Credit

Nearly everything here was made by the thousands of people who contribute to [wordpress-develop](https://github.com/WordPress/wordpress-develop) and [Gutenberg](https://github.com/WordPress/gutenberg). This repository holds snapshots of their work without the commit history, so look there to see who wrote what. If you want to report a bug in WordPress or contribute to it, please go there too.

Thank you to Anthropic for sponsoring my Claude Ultra account through the [Claude for Open Source](https://claude.com/contact-sales/claude-for-oss) program. Agents do much of the work here, and I couldn't explore this without it.

Licensed under the GPLv2 or later, like both of them.
