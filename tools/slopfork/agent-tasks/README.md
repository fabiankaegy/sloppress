# Tasks for agents

Requests that owners of a site make, such as "We are open longer on Saturdays from now on. Please change that everywhere on the website." A real agent gets each of them, with the abilities of the site as its only tools. A script then compares the site before and after. Some are conversations, where the person changes their mind.

Run this after a change to an ability, also when only a description or an error message changed. Agents behave differently then, and no other test sees that.

```bash
npm run build:dev                              # Once.
tools/slopfork/agent-tasks/run.sh              # All requests.
tools/slopfork/agent-tasks/run.sh menu,hours   # Some of them.
```

It needs PHP 8.4, `sqlite3` for PHP, and [Claude Code](https://claude.com/claude-code), logged in. With eight at the same time (`JOBS=8`), all requests take about four minutes. They cost about five dollars. It is not part of CI.

| Variable | |
| --- | --- |
| `PORT` | A free port, 9800 by default |
| `MODEL` | The model of the agent |
| `JOBS` | How many requests at the same time, 4 by default |
| `TOOLS` | `all` for each ability as a tool. `essential`, the default, for the ones that most requests need, and a way to find and run the others |
| `WITH_PLUGIN` | `1` adds the example plugin `tools/slopfork/document-drafts/`, which has an ability to import a document. Without it, an agent only has what WordPress has |
| `RUNS` | How often to make each request, 1 by default. An agent can be lucky, so compare at least two runs |

## Reading the result

```
done menu         9 calls   120k read    970 written $0.04
NOT  broken       8 calls   100k read   1713 written $0.05 | broken before: …; now: Glaze recipes
```

- **NOT** says which part of the request is missing.
- **ALSO CHANGED** is worse than that: the agent changed something that nobody asked for. Look at what it did instead of the right thing.
- **NEW PROBLEMS** are blocks that the editor can not open, or that do not fit the site. There should never be any.
- A request that is **done** can still be done in a strange way, above all the last ones, which the site can not do on its own. Read what the agent said.
- Everything that an agent did and said is in `artifacts/agent-tasks/`. Claude Code also keeps the conversations with several messages, as it does with your own.

The requests that start with `document-` make a page from a document of another service, from `tools/slopfork/documents-demo/`. For these, **lost** and **invented** are the difference between the document and the page. A person has to look at the page too: these checks do not see whether it is a good one.

## A new request

Add it to `tasks.mjs`, with a check of what is different after it. Write it as a person would, without the words of WordPress. What it needs on the site goes into `content.php`, or into `preparations` when other requests should not see it.

Everything on the site is made up. Do not use the content of a real one.

## Safety

An agent must not have any other tool. `run.mjs` turns all of them off, looks at the list that the agent really has, and stops when there is one that is not from this site. The first version only turned them off, and an agent still tried to use the browser of the developer.
