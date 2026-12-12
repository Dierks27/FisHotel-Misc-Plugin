# Kind: I already know the winner (picked on the forum)

For a contest whose winner was decided away from the site (a drawing or a
vote on the forum, done in public). The shop types the winner's name in;
the site records it once and shows it on the contest page.

Folder id `byhand`, class `Kinds\Byhand\Kind`. It shows `names`. It takes
no pasted list, makes no seed and no commit, and has no scripts.

## What the owner fills in (the contest's settings)

| Field | Type | |
|---|---|---|
| `how` | text | How the winner was picked, one line, at most 200 characters. Help: "For example: random drawing among everyone who posted, done on the forum". |
| `link` | url | Optional link to the forum post. Only a web address starting with `http://` or `https://` is kept; anything else is refused in words and the stored link stays. |

Once the winner is recorded these two boxes are locked under Contest
details, so the Record form asks them too (see below): the record keeps
the copy taken when the winner was recorded.

## Buttons (`actions()`)

| When | Button | Fields | Question asked first |
|---|---|---|---|
| Not open yet | none | | |
| Open | Record the winner | `winner`, `how`, `link` | "The contest has not closed yet. Record "{winner}" as the winner? A recorded result is kept for good." |
| Closed | Record the winner (main button) | `winner`, `how`, `link` | "Record "{winner}" as the winner? A recorded result is kept for good." |
| Winner recorded | Pick another winner | `winner`, `reason` | "Set the winner aside and record "{winner}" instead? Both stay on the record for good." |

The Record form's `how` and `link` are this kind's two fields, filled with
what is saved (`default`), so pressing Record first never loses them.
What is posted there goes on the record (cleaned as `clean()` does; a link
that is not a web address refuses the press: "The forum link must be a
web address starting with http:// or https://, or left empty. Nothing was
recorded."); a press that posts neither (a page opened before they were
there) records the saved ones. The contest's saved settings are not
changed by Record.

`act()` checks everything again, whatever was posted: only from the
owner's screen (`Ctx::$source` 'screen'), Record only while open or
closed and with no result yet, Pick another only once there is one.

## The record

- `record`: the name is cleaned (plain text, spaces collapsed) and never
  cut: a name over 60 characters (`NAME_MAX`) is refused ("The name is
  longer than 60 characters. …"), and so is an empty one ("Type the
  winner's name."). The old wheel keeps its own 24-character rule.
  `Record::make( cid, 'byhand', [ { name, note: '' } ],
  proof, { people: 0, entries: 0 }, now UTC, who )`.
- proof: `{ method: 'by-hand', how, link }` — all three are public
  (`PUBLIC_PROOF_KEYS`). Who pressed is kept in the record's `by` and is
  never public.
- `pick_another`: needs a reason ("Say why another winner is picked.",
  200 characters) and a name ("Type the name of the next winner."); the
  name already standing is refused. `Record::set_aside( record, reason,
  now, who, name )` adds the typed name to the order and a new line; the
  earlier line stays with its reason (`ranked_grows()` is true).
- A second Record is refused by the kind and, if two presses race, by
  core's one-time insert.

Label on the record: "Decided by the shop (picked on the forum)".

## Public page

- facts: before closing, how to enter, "Opens MM-DD-YY." (not open yet)
  and "Closes … CST."; after closing, "Closed … CST." and, until the
  winner is recorded, "Winner announced Wednesday, January 8."
- `record_html()`: the default winner and lines (names escaped once,
  reasons shown), then "How the winner was picked: …" and a link "See
  where it was decided on the forum" (`rel="nofollow noopener"`), each
  only when there is one.
- forum text for the result: title — prize, "Winner: …", "Set aside: …
  (reason)" for each winner set aside, "How the winner was picked: …", the
  contest page's address. The opening text is the default one with "The
  winner is announced …" before the address. In every forum text a name's square brackets are written as their full-width look-alikes (［ ］), so a name never carries forum code.

## Tests

`tests/byhand-test.php` (plain PHP; run from the plugin root):

    php includes/sections/events/kinds/byhand/tests/byhand-test.php

It runs the kind through `Contest_Store::run_act()` on the invented 2031
event: the manifest, `clean()`, the buttons in every phase, Record once
(a second refused by the kind and by core), empty names refused, Pick
another (reason and name needed, the earlier line kept), the public view
(proof only method / how / link, nobody who pressed), facts, the record
HTML and the forum text. The module runner (`tests/modules-test.php`)
runs it with every other folder's tests. `tests/names-test.php`: a name
is never cut (60 characters kept whole, 61 refused at Record and at Pick
another), and no forum code from a name. `tests/smalls-test.php`: the result
post names a winner set aside and why; the opening post says when the winner
is announced. `tests/settle-fixes-test.php` (in the section's tests) presses
Record on the real owner's screen with the how line and the link in its
own form.
