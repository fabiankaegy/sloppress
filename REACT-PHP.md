# React on the server in PHP: archived

This branch is the last version of SlopPress that renders React in PHP. Development stopped on 25 December 2026. The branch stays as it is, and nothing gets merged from it.

## What is in it

- **The renderer** (`src/wp-includes/react/`, `tools/slopfork/react/`): React 19 as HTML, server components and server functions in PHP 8.4, without Node.js on the server. A build step compiles the JavaScript of components to PHP.
- **Blocks and themes made of React components,** with one component for the editor and the site, and a demo theme.
- **The admin,** rendered on the server and continued by React in the browser.
- **Storybook** for these components.

`tools/slopfork/react/README.md` says how to use the renderer, and `FORK.md` how the parts work.

## Why it stopped

It works, but it is not something that we can maintain.

- The renderer has about 36,600 lines of PHP. 25,500 of them are JavaScript itself, such as numbers, dates and `fetch()`.
- Its output has to be the same as that of React, down to the IDs. Any update of React or of a component library can break that. 15 components of libraries needed a second version by hand.
- The first visit and settings were much faster than with React only in the browser. Lists with a warm cache, which is most of the use of an admin, were slower than in the browser and in the classic admin.

SlopPress continues with an admin that React draws in the browser, from data that PHP puts into the page.
