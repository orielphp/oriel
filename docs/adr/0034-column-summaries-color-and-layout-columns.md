
## Amendment, 2026-07-26 — the duplicate column key refusal widens to every table

The refusal above shipped scoped to columns-layout mode, on the reasoning that a header row makes the collision visible where a layout tree hides it. That reasoning justified finding the bug in layout mode. It does not justify leaving a headed table exposed to it.

The hazard is identical in both modes: a row is a map keyed by column key, so the second declaration of a key silently replaces the first and the loser's formatting vanishes. What differs is only whether an author who happens to look at the header row might notice two identical headers. "Visible if you happen to look" is not a guarantee, and the guard's own message ("the second declaration would silently replace the first") describes the headed table exactly as well as the layout tree.

Two rendering modes disagreeing about what is legal is its own trap besides. An author who moves a working headed table into layout containers should not discover a new construction error that was always latent, and an author who moves the other way should not lose a guard.

So the check moves out of `guardLayoutColumns()` into its own `guardUniqueColumnKeys()`, called unconditionally from `columns()`, and its message drops "in this layout tree" for "in this table". A pre-1.0 behaviour change with no consumers: the workspace was checked first, and no table in the playground declares a key twice, so nothing migrates. The layout-mode assertion is unchanged and still passes, since it matches on the stable half of the message.

