# The wire protocol

The wire protocol is the contract between a server that builds a schema and a renderer that draws it. It is small on purpose: an envelope, a node shape, and a short list of names the framework keeps for itself. This page states how the protocol is versioned, keeps its changelog, and lists every reserved name so that an application, a renderer or a third party package can avoid them.

## The protocol is versioned and evolving

The protocol is a plain integer in every envelope, and it is versioned, not frozen. The maintainer's ground (2026-10-03): "I don't actually want anything to be frozen yet. If we discover better things or better way to do things, we should absolutely adapt at any stage." A breaking change is allowed at any stage on two conditions: the integer bumps, and the changelog below gains an entry with a migration note that says what an older server or an older renderer must do. A renderer rejects a version it does not support, so a bump is a deliberate event and never an accident of a release.

An additive change does not bump the integer: a new component, a new optional prop, a new node type, a new request member, or a new reserved name. It still gets a changelog entry. A change that removes or renames a key, changes what a prop means, or changes a default is breaking.

Before this page existed, four changes inside version 1 were breaking and shipped without a bump: the unified modal chrome (ADR-0018 D8), Section replacing Card (ADR-0028 L4), the repeater reorder default (ADR-0112 D1), and filters applying deferred by default (ADR-0030). The changelog starts after them.

Additive does not mean invisible to an old renderer. A renderer ignores what it does not recognize, and for a few names the silence is a behavior: an old renderer that does not read `withheld` draws a deferred node as an empty one, and one that does not read `_hiddenActions` shows a row action the server meant to hide. The server and the renderer are therefore released in lockstep, and a server never needs to guess which renderer reads a name.

## Reserved names

This is the registry of the names Oriel keeps, not a freeze: a rename or a removal edits the registry and the changelog together. An application must not use one for something else in the place where it travels: a form field named `_key`, an extra page prop named `regions`, or a component package whose node carries a prop that means something else under one of the names below would collide with the framework. The list holds 40 names.

| Name | Where it travels | Meaning |
| --- | --- | --- |
| `protocol` | envelope | The integer protocol version. |
| `schema` | envelope | The root node of the tree. |
| `type` | node | The component type, required. |
| `props` | node | All component specific data. |
| `children` | node | The default slot, an array of nodes. |
| `slots` | node | Named regions, each an array of nodes. |
| `key` | node, action chain entry | A reconciliation hint on a node, and an action's key in a nested chain. |
| `_key` | table row | The row's record key. |
| `_url` | table row | The row's link target. |
| `_selectable` | table row | Travels only as false, which draws no checkbox. |
| `_class` | table row | Author classes for the row. |
| `_hiddenActions` | table row | The row actions the server hides for this record. |
| `_label` | table row | The row's record label, when `recordLabelUsing()` is set. |
| `envelope` | page prop | The built envelope. |
| `title` | page prop | The page title. |
| `regions` | page prop | Declared regions, addressed as `regions.<name>`. |
| `actionScope` | page prop | A modal's re-evaluation answer. |
| `formScope` | page prop | A page form's re-evaluation answer. |
| `withheld` | node prop | The trigger a deferred node's follow up waits for. |
| `formless` | action prop | A withheld modal that holds a record and no fields. |
| `arguments` | action prop, action chain entry | The sealed arguments of an action. |
| `_oriel_reactive` | request | Marks a request as a re-evaluation. |
| `_oriel_parents` | request | A nested action's chain of open parent actions, nearest first. |
| `_oriel_item` | request | The field, position and rows of the item an item action was opened from. |
| `_oriel_option_token` | request | The client's correlation token for a created or updated option. |
| `_oriel_arguments` | request | An action's own seal. |
| `action` | re-evaluation payload | The action a re-evaluation answers. |
| `region` | re-evaluation payload | The region a modal's action sits in. |
| `record` | re-evaluation payload | The row a row action's modal was opened from. |
| `outerRecord` | re-evaluation payload | The outer row, for a table inside another table's row modal. |
| `parents` | re-evaluation payload | A nested modal's chain, nearest first. |
| `opening` | re-evaluation payload | The fields that still hold what the renderer seeded. |
| `mounting` | re-evaluation payload | Marks a nested action's mount pass. |
| `form` | re-evaluation payload | The page form a re-evaluation answers. |
| `state` | re-evaluation payload, chain entry | The posted form state. |
| `updated` | re-evaluation payload | The field that just changed. |
| `X-Oriel-Loaded` | request header | The deferred nodes the renderer has loaded. |
| `_oriel/reactive` | URL path segment | The page's re-evaluation endpoint. |
| `__key` | repeater item state | The item's record key. |
| `data` | builder item state | A block's own fields, beside its `type`. |

The seal that `_oriel_arguments` and `arguments` carry is two URL safe base64 segments joined by one dot, the arguments as JSON and then a MAC bound to the action's route. It is tamper evident and not secret, and a renderer passes it back unread.

Names that only look reserved are not on the list. The flash keys `oriel::notifications`, `oriel::effects`, `oriel::created-options` and `oriel::updated-options` live in the session and never cross the wire. `_token` and `_method` belong to Laravel. `$bigint` and `preserveBigIntegers` belong to Inertia: with its `preserve_big_integers` option on, inertia-laravel writes the marker and the page key and Inertia's client reads them, and no Oriel code writes either; the renderer reads `preserveBigIntegers` from the initial page and nothing else (see the changelog below). An application with the option on must still not put an object with a `$bigint` key into a page prop, since the client revives any such object as a `BigInt`.

## Changelog

Newest first. Each entry names the protocol integer after the change and what an older server or renderer must do.

### The fused-group node (protocol 1, additive)

A new node type, `fused-group`, draws its member fields as one bordered control under one label and one error message. It adds no reserved name and no node key: its props are `label`, `hiddenLabel`, `columns`, `required` (set when a member is required), `inlineLabel` and the raw `extraFieldWrapperAttributes`, its children are ordinary field nodes, and the ten extra content positions ride as slots.

Version note. The integer stays 1, because the envelope and the node shape are unchanged and no existing node changes.

Migration. A server sends a `fused-group` node only to a renderer that registers it. A renderer older than this change has no component for the type and fails the node loudly rather than drawing the members unfused.

### Big integers under Inertia's `preserve_big_integers` (protocol 1, additive)

The renderer supports Inertia's `inertia.preserve_big_integers` option. With it on, inertia-laravel writes every integer outside JavaScript's safe range, larger in magnitude than 2^53 - 1, as `{"$bigint": "<digits>"}` in the page's props and flash, and adds `"preserveBigIntegers": true` to the page. Inertia's client revives each marker as a native `BigInt` before the renderer reads the envelope, so a record key such as 9007199254740993 reaches a node prop, a cell value, an option value or a form's state as a `BigInt` rather than as a Number rounded to 9007199254740992.

The renderer keeps such a value whole at every key boundary. It compares, keys and draws it as itself. It sends it back in a non-visit body as a JSON number with every digit (or as a digit string where the control already holds the value as a string, such as a select cell), so PHP decodes the int it sent (through `JSON.rawJSON`, falling back to a digit string in a browser without it). It reads an integer past 2^53 in a non-visit answer, which is a plain JSON response that Inertia does not encode (the options route, a cell edit's answer, a modal prefill), as the exact `BigInt` only when the page declares `preserveBigIntegers`. With the option off it parses as Inertia does and the integer rounds, because a `BigInt` in state would throw in Inertia's own serializer. And it keeps one through a form's seed and comparisons, option pairs, created options and a relationship repeater's record keys. An Inertia visit writes a `BigInt` as a digit string, which is Inertia's own serializer, and the server reads both spellings as the same key. Row keys (`_key`) and server built URLs are strings already and never carry a marker.

Version note. The integer stays 1, because nothing Oriel emits changes: the envelope and the node shape are the same with the option on or off, the option is off by default, and the marker is Inertia's encoding of the page, which Inertia's client decodes before Oriel reads a prop. On the renderer's side the change is additive: it accepts a `BigInt` where it accepted a number.

Migration. A server turns the option on only with this renderer or a later one, and only with an Inertia client that revives the marker (the renderer is built against `@inertiajs/core` 3.8.0). A renderer older than this change, under such a client, receives a `BigInt` it was not written for: a form holding one fails to mount, because its first paint seed is serialized with `JSON.stringify`, which throws on a `BigInt`; a relationship repeater drops the record key of an item keyed past 2^53, so a save treats that item as a new record; a created option keyed past 2^53 is ignored; an options list fetched from the options route rounds every key past 2^53 to a neighbour, so picking one sends another record's key; and a non-visit write whose body holds one throws before it is sent and is reported as offline. Under an Inertia client that does not revive the marker, any renderer sees the `{"$bigint": ...}` object itself where a number belongs. With the option off nothing on the wire changes and an integer past 2^53 still rounds in the browser, as it always has, so a key that large needs the option on or a string column. One reading changes with the option off too: a non-visit answer's integer past 2^53 is now read exactly rather than rounded, while the same key in a page prop stays rounded.

## What the schema declares

`protocol/oriel-protocol.schema.json` declares seven of these names: the two envelope keys and the five node keys. It does not declare the other thirty three, because they travel inside `props`, beside the envelope as page props, or in a request, none of which the schema describes. They are protocol all the same. This page is where they are listed, and `tests/ProtocolReservedNamesTest.php` fails when a reserved name is added in the source without a row appearing here.

Design rationale: [ADR-0002 Wire protocol](adr/0002-wire-protocol-v1.md) and its amendment, [ADR-0125 The 1.0 readiness read](adr/0125-the-1-0-readiness-read.md). Related pages: [Introduction](01-introduction.md), [Rendering schemas](03-rendering-schemas.md), [Extending Oriel](09-extending.md).

## Requests to another origin

A request to a url off the page origin (an options url, an upload url, a state update url) is sent without cookies and without the XSRF token, and it skips Inertia's client and any handler a host registered on it, so a host token added there does not reach another origin. This is by design: the renderer will not carry a credential to a host the page did not authenticate against. A host's `http.onRequest` and `setClient` do not reach these calls either, so an application that needs an authenticated call to another origin proxies it through its own origin, where the session cookie and the XSRF token apply as they do for any same-origin call.

The strip covers the non-visit calls only: an Inertia visit or a Precognition validation to a form `action` on another origin still goes through Inertia's client.
