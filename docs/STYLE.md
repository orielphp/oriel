# Oriel documentation style guide

This guide keeps every page in `docs/` reading as one voice. It is distilled from Filament's live documentation (the field, forms overview, tables overview, and actions overview pages) and adapted to Oriel's rule that documentation describes only what exists today.

## Voice

Write in the second person and the present tense. Lead a capability with "You may" or "You can", and lead a condition with "If you want to". Name the outcome the reader wants first, then the mechanics that achieve it. Keep the tone friendly and practical, and note a default or a tradeoff in a short aside when it helps.

## Page structure

Open every page with one short paragraph that says what the thing is before any code appears. Then move straight to examples. Give one H3 per method or option, and title it as a task (a verb phrase such as "Setting an initial selection"), never as the bare method name. Each section is a feature sentence that names the method in backticks, followed by a minimal snippet. Order the sections by concern, from appearance to data to behavior to advanced topics, never alphabetically. A conceptual or overview page that has no method or option to name (the introduction, theming, extending) may use a short descriptive heading instead of a task heading.

## Snippets

Keep snippets to the few lines that show the method under discussion. Put the `use` statements at the top of every PHP block, with full namespace paths and never an inline fully qualified class name. Use fluent chaining with one method per line, indented four spaces under the `::make()` call. Components composed inside a `schema([...])` array may use a compact single line chain, since the one method per line rule is about the featured top level chain a section is teaching, not every nested child. Use realistic domain values such as `email`, `topic`, and `country`, and never `foo` or `bar`. In prose, reference every method and option in backticks with parentheses, for example `options()`.

## Accuracy (Oriel specific)

Every behavioral statement must trace to source, a fixture, an ADR, or a passing test. Every code example must be verified runnable, and the verification method recorded in the session report. Document only methods that exist: the PHP builders expose a far smaller surface than Filament, so do not imply an absent method such as `TextInput::email()` or `Notification::seconds()`. A closure is accepted only where [Closures](13-closures.md) documents it (ADR-0017); do not imply closure support on a prop that page does not list. Wire JSON appears only in the rendering and extending pages, and is copied from a fixture rather than hand typed; component and field pages show PHP. PHP facing names follow Filament wherever an equivalent exists (`make`, `label`, `danger`, `color`). End each page with a "Design rationale" line that links the relevant ADRs, plus cross links to related pages.

## Formatting

Never use a dash (an em dash or a hyphen) as sentence punctuation. Rephrase with a comma, a period, or parentheses instead. Never hard wrap prose: write each paragraph as one continuous line, so it reflows on any screen. Hard wraps stay only inside fenced code blocks, tables, and frontmatter, where a line break carries meaning.
