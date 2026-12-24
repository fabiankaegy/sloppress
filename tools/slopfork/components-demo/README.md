# Components demo

A child theme of Twenty Twenty-Five with twelve synced patterns, to try out and test what options and slots can do. These have no CSS and no JavaScript, and its PHP only registers categories. `components/` has two React components without a block, a notice and a price. They only show that Storybook has stories for these, too. No pattern uses them. It is not part of a build.

| Component | What it shows |
| --- | --- |
| Hero | A choice that changes the block around the text, and up to two buttons, or none |
| Logo row | Three to eight images or icons |
| Card grid, with Card and Number | A slot for everything in a category, one background for all of the cards, and columns |
| Team, with Person | One shape for all photos |
| Pricing, with Plan | Two to four plans, each with a list and its own background |
| Testimonial | A photo that can be hidden |
| Questions | A core accordion that takes any number of questions |
| Call to action | A section style, which the button follows |

Backgrounds are the section styles of Twenty Twenty-Five. That way, text and buttons fit each of them. They are defined once, in [theme.json](theme.json). Six patterns refer to them, so a new color there is in all of them.

The image of a card and the photo of a person are empty in their patterns. A new one then starts with the button to upload a file, and the site shows no image until there is one.

## Try it

Copy the folder to `wp-content/themes/components-demo` and activate the theme. With the Playground command in [FORK.md](../../../FORK.md), copy it before you start the server:

```bash
cp -R tools/slopfork/components-demo "$TMPDIR/sloppress/wp-content/themes/"
```

Then add a page, and choose the "Studio" pattern.
