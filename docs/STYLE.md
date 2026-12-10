# Oriel documentation style guide

This guide governs the documentation site: the `.mdx` pages under `docs/` that Mintlify renders through `docs/docs.json`. The structure follows Filament's documentation (one section per option, a snippet under every option, a screenshot under every visual option). The voice follows Laravel's: second person, one plain sentence that introduces each snippet, short paragraphs, rare callouts. The legacy `.md` pages are never published and follow none of this.

Each page has one mode. A component page is reference: it describes and does not argue. A guide is a how-to or an explanation: it solves one task or explains one topic. Split a page that mixes modes and link the halves.

## Page anatomy

Frontmatter holds `title` (a short noun in sentence case, such as "Text input"), `description` and optionally `sidebarTitle` and `keywords`. The body has no H1.

The body opens with one paragraph of one to three sentences: what the thing is and when you reach for it. A minimal, complete code block follows, then a screenshot of exactly what that code renders. No "Introduction" heading, no "in this guide you will learn", no feature tour. The guard rejects a page that opens with a heading, a component or a code block.

After the opening comes one H2 per capability. A reference page ends with "Method reference". A guide ends with "Next steps" or simply stops.

## Headings

H2 for a capability or a group of related methods, H3 for a variant. H4 only for catalog entries (one per validation rule or constraint). Name the task in the reader's words, as a gerund: "Adding helper text", "Limiting the length". Use a bare noun for a stable concept with no verb in it: "Authorization", "Lifecycle hooks". Sentence case always. Other pages and tests link to heading anchors, so never rename a heading without fixing its links.

## Voice

Write to "you", in the present tense and the active voice. Prefer short sentences: 20 words or fewer, 25 at most. A paragraph has at most four sentences. One instruction or one idea per sentence. State behavior as fact. Give the consequence. Say what a thing is not when two things are easy to confuse.

Name a method with its parentheses in backticks and put it in a frame: "using the `helperText()` method". Name a class, key or value in backticks too. Call each thing by one name on every page. Use American spelling (color, behavior, customize, labeled, center, gray), as Laravel's docs and Oriel's method names do. Keep the spelling of an exact quote of text the code prints.

### Frames

Every option section opens with one of these. Use the first two most.

| Use | Frame | Example |
| --- | --- | --- |
| Introduce an option | You may ... using the `x()` method: | You may show text below the field using the `helperText()` method: |
| Add to it | You may also ... | You may also place an icon after the text using `suffixIcon()`. |
| State a default | By default, ... | By default, the field renders as a text input. |
| Condition | If you would like to ..., call `x()`: | If you would like the browser to enforce the length, call `maxLength()`: |
| Condition the code cannot see | Sometimes you may need to ... | Sometimes you may need to read another field's value. Declare `$get` in a closure. |
| Show the case | For example, ... | For example, to hide the field on edit, pass a closure to `hidden()`: |
| Alternative | Alternatively, ... | Alternatively, set the label with `label()`. |
| Limitation | `x()` does not ... Do y instead. | Input masks are not supported. Normalize the value in your form request instead. |

A sentence that introduces a code block ends in a colon and is followed directly by the block. Introduce the block with the action it shows, not with "the following code" or "as you can see". After the block, one sentence may say what happened.

### Avoid

- Filler and hedges: simply, just, easily, of course, typically, note that, keep in mind, in order to, it is important to.
- Future tense for behavior ("the field will show"). Write "the field shows".
- "We", "let's", "as you can see", "in this example". Say what the code does.
- "In addition" and "furthermore". Write "You may also" or start a new sentence.
- Idioms, semicolons, dashes as punctuation, and "not just X, but Y".
- Words such as powerful, seamless, robust, leverage, utilize, comprehensive.
- Comparisons with Filament, how a feature came to be, what was rejected, and test strategy. One line for Filament users on the overview is the only exception.

### Callouts

Zero to two per page, one to three sentences each, directly after the thing they qualify. `<Note>` is for a side fact the reader may skip. `<Warning>` is for a constraint the reader will hit, such as a missing middleware. `<Danger>` is only for security and data loss. `<Tip>` is rare. Explanation belongs in the body.

## Finding things

The `description` is what search results and `llms.txt` show an agent deciding whether to open the page. Write one sentence of about 160 characters that says what the page covers and when to reach for it. Put the words a reader would type first, such as "validation", "reorder rows" or "file upload". Do not start with "This page".

Add `keywords` (a YAML array) for synonyms the title and description do not hold, such as other names for the same thing: `keywords: ["dropdown", "combobox"]`. Add `sidebarTitle` when the title is too long or repeats its group, such as "Overview". Do not add other fields.

The opening paragraph says what the thing is and when you reach for it. Headings name the task. The first mention of another page's concept in a section links to that page. A reference page lists every public method in "Method reference", so a search for any method name finds the page.

Link inline, with a root relative path and no extension: `[validation](/forms/validation)`. Link text names the destination. Link Laravel or MDN instead of restating them. Link only pages that exist. No "Related pages" footer. Never mention or link a decision record.

## Accuracy

Check every statement about behavior, every default, every signature and every allowed value against the class in `src/` or the renderer in `../oriel-vue3` before you write it. Correct a wrong sentence or cut it. Do not pad a doubt with caveats.

## Options and reference

One section per option or group of related options (`prefix()` and `suffix()`). The lead sentence uses a frame, then comes a snippet, then a screenshot if the option is visual. List allowed values inline in backticks.

Most options accept a closure. The signature shows it (`string|Closure`), so do not repeat it under every section. Show a closure only when it is the point, and link [closures](/advanced/closures) for what can be injected.

A reference page ends with `## Method reference`: every public method, one bullet each, the signature in backticks followed by a few words. Take the signature from the class.

```mdx
- `helperText(string|Closure $text)` Text shown below the field.
```

## Code

Every PHP block is complete: the `use` imports it needs, alphabetised, and it runs as written. `tests/DocsSnippetsTest.php` executes every builder block and `tests/DocsSiteTest.php` checks that every imported class exists. Never write `<?php` in a fragment. Show a whole class only when the class is the subject, and give the block its path: ` ```php app/Pages/ContactPage.php `.

Chain one method per line, four spaces under `make()`. Show the featured method and the least context that keeps the example realistic. Use real names (`email`, `country`, `budget`), never `foo`. Use `// ...` only for an omitted schema array and `// or` to show alternative values in one block. Tag every block (`php`, `bash`, `vue`, `ts`, `css`, `json`). One command per block, no `$` prompt.

## Screenshots

A screenshot shows what the code directly above it renders. Use one per visual variant and none for behavior with nothing to see (hooks, redirects, rules, configuration). Every image comes from the playground through `npm run docs:screenshots`, as `docs/images/<page path>/<section>.png` and `<section>-dark.png`. Nothing is hand edited. Every frame carries both images.

```mdx
<Frame>
  <img className="block dark:hidden" src="/images/forms/text-input/helper-text.png" alt="Text input with helper text below the field" />
  <img className="hidden dark:block" src="/images/forms/text-input/helper-text-dark.png" alt="Text input with helper text below the field" />
</Frame>
```

Alt text is a noun phrase that starts with the component. The prose and the code carry the meaning without the image.

## Before and after

Filler and comparisons go. The frame stays.

- Before: "`mask()` shapes what the user types with Filament's pattern characters: `9` takes a digit, `a` a letter and `*` a letter or digit, and every other character is written by the mask itself."
- After: "You may shape what the user types using the `mask()` method. A `9` takes a digit, an `a` takes a letter and a `*` takes a letter or digit. The mask writes every other character itself."

- Before: "`requiresConfirmation()` opens a confirmation dialog before the action runs, which suits anything destructive."
- After: "You may ask the user to confirm before the action runs using the `requiresConfirmation()` method:" then the snippet. Add a sentence only for a fact the before text carried.

- Before: "`url()` turns the action into a link. Clicking it performs an ordinary GET navigation: a url on the application's own origin is visited without a full page load, and a url on another origin is followed by the browser as Filament v5's link is."
- After: "You may link to another page using the `url()` method. A url on this application's origin loads without a full page load. The browser follows a url on another origin, or one whose response is not an Oriel page."

