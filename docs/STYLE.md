# Oriel documentation tone guide

This guide governs the documentation site: the `.mdx` pages under `docs/` that Mintlify renders through `docs/docs.json`. It takes its structure from Filament's documentation (one section per option, a snippet under every option, a screenshot under every visual option) and its restraint from Laravel's (short paragraphs, rare callouts, no apparatus). The legacy `.md` pages are reference material and follow none of this; they are never published.

## Page anatomy

Every page starts with frontmatter holding `title` (a short noun such as "Text input" or "Getting started", sentence case) and `description` (one sentence saying what the page covers, written for search results and for agents reading `llms.txt`). The body has no H1.

The body opens with one paragraph of one to three sentences: what the thing is and when you reach for it. A minimal, complete code block follows, then a screenshot of exactly what that code renders. No "Introduction" heading, no "in this guide you will learn", no feature tour. The guard rejects a page that opens with a heading, a component or a code block.

After the opening, one H2 per capability. A reference page ends with a "Method reference" list; a narrative page (getting started, a guide) ends with "Next steps" or simply stops.

## Headings

H2 for a capability or a group of related methods, H3 for a variant of it. H4 only for catalogue entries (one per validation rule, one per constraint). Phrase headings as tasks with a gerund: "Adding helper text", "Limiting the length", "Setting the input type". Use a bare noun only for a stable concept with no verb in it: "Authorization", "Lifecycle hooks". Sentence case always. Headings are anchors that other pages link to, so keep them stable.

## Prose

Address the reader as "you", in the present tense and the active voice. Use "you may" to introduce an option ("You may add helper text using `helperText()`") and "you can" for conditions and consequences. One idea per sentence; aim for fifteen to twenty words. State behaviour as fact, name the consequence ("The browser enforces this; your form request still decides what the server accepts"), and say what a thing is not when two things are easy to confuse. No humour, no marketing, no hedging.

Write only what a user needs to use the feature. Leave out how it came to be, what was rejected and why, comparisons with Filament (one line for Filament users on the overview aside), internal design, and test strategy. A limitation the reader will run into survives as one line plus the alternative: "Input masks are not supported. Normalise the value in your form request instead."

Never use a dash as punctuation; use a comma, a period or parentheses. Never hard wrap a paragraph.

## Code

Every PHP block is complete: it starts with the `use` imports it needs, alphabetised, and runs as written. `tests/DocsSnippetsTest.php` executes and serialises every builder block on the site, and `tests/DocsSiteTest.php` checks every imported class exists. Never write `<?php` in a fragment. Show a whole class only when the class is the subject (a page, a resource, a form request), and give that block its file path as a title: ` ```php app/Pages/ContactPage.php `.

Chain one method per line, four spaces under the `make()` line. Show the featured method plus the least context that makes the example realistic: a label when a label would be there, nothing more. Use realistic names (`email`, `country`, `budget`), never `foo`. Use `// ...` only for an omitted schema array. Use `// or` comments to show alternative values in one block rather than repeating it.

Tag every block: `php`, `bash`, `vue`, `ts`, `css`, `json`. Commands are one per block, without a `$` prompt.

## Screenshots

A screenshot shows what the code directly above it renders, and nothing else. Use one for each visual variant (a field's plain, helper text and error states) and none for behaviour with nothing to see (hooks, redirects, validation rules, configuration). Every image comes from the playground through `docs/bin/screenshots.mjs` (`npm run docs:screenshots`), which takes each shot twice, as `docs/images/<page path>/<section>.png` in light mode and `<section>-dark.png` in dark mode, isolates the component, fixes the window at 1280 by 900 at 2x, and produces the same bytes on every run. Nothing is hand edited. Every frame carries both images, and the reader's theme picks one.

```mdx
<Frame>
  <img className="block dark:hidden" src="/images/forms/text-input/helper-text.png" alt="Text input with helper text below the field" />
  <img className="hidden dark:block" src="/images/forms/text-input/helper-text-dark.png" alt="Text input with helper text below the field" />
</Frame>
```

Alt text is a noun phrase starting with the component: "Text input showing a validation error". Nothing on a page depends on the image alone; the prose and the code carry the meaning.

## Callouts

Zero to two per page, one to three sentences each, placed directly after the thing they qualify, never at the top of a section.

- `<Note>` for a pointer or a side fact the reader may skip.
- `<Warning>` for a constraint the reader will hit: a missing middleware, an option that only works with another.
- `<Danger>` only for security and data loss.
- `<Tip>` rarely, for a troubleshooting nudge.

Explanation belongs in the body, not in a callout.

## Options

Each option or group of related options (`prefix()` and `suffix()`, `minLength()` and `maxLength()`) gets one section: a lead sentence naming the method in backticks with parentheses, a snippet, then a screenshot if the option is visual. State defaults in prose ("By default, the field is a text input"). List allowed values inline in backticks.

A reference page ends with `## Method reference`: every public method of the component, one bullet each, as the signature in backticks followed by a few words.

```mdx
- `helperText(string|Closure $text)` Text shown below the field.
```

The signatures are taken from the class, so they never drift from it.

## Closures

Most options accept a closure as well as a value, and the method reference shows it in the signature (`string|Closure`). Do not repeat that under every section. Show a closure in a snippet only when it is the point of the example or the parameters it receives are not obvious, and link the closures page for what can be injected.

## Links

Link the first mention of another page's concept in a section, inline, with a root relative path and no extension: `[validation](/forms/validation)`. Link the Laravel or MDN documentation instead of restating it. No "Related pages" footer. Pages link only to pages that exist; `mint broken-links` fails otherwise. Never mention or link a decision record.
