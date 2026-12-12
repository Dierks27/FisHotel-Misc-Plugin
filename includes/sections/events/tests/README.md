# Events tests

Plain PHP, no WordPress: `tests/wp-stubs.php` gives hooks, options,
transients, the REST classes and a `$wpdb` over an in-memory SQLite
database (PDO), so the section's own SQL runs. Run from the plugin root:

    for t in includes/sections/events/tests/*-test.php; do php "$t" || break; done

| Test | Covers |
|---|---|
| `takeover-test.php` | Old plugin absent: the same five routes (spin needs `manage_options`), `/play/` + `/giveaways/` rules, query vars, shortcode; rules flushed once by the marker; the existing table and options read in place, none rewritten; a missing table created once with the old definition; the old plugin recognised by its file in any folder; one page under FisHotel Tools, none under Tools |
| `standdown-test.php` | Old plugin loaded: no route, rule, query var, template_redirect, shortcode or admin-post; marker cleared; the one notice on its screen and on the Plugins screen only |
| `scores-test.php` | Older slug `fishmas` joined into frenzy's standings/board; unclaimed slugs listed; token once (also two posts at once), minimum time, maximum score, name, other event's token; closed (403); 120 / 60 an hour (429) per visitor; Remove across both slugs |
| `wheel-test.php` | "Name, 3"; the old result → history line 1; a spin appends, refused while a winner stands; Pick another winner needs a reason, keeps the winner, draws only the rest with every entry one chance, takes a 3-entry winner out whole, refuses when nobody is left; the lines; the public view; through REST; Start a new drawing archives and empties |
| `giveaways-test.php` | Adding a drawing (slug rules), `fhe_events` still filters; a closed game's record and winners; the three groups and their order; pages escape every name, never print an IP hash, IP, e-mail or who spun; unknown record = null (404); shortcode = list |
| `pages-test.php` | frenzy.html byte for byte (sha256); wheel.html history written as text; placeholders filled and escaped; nonce only for the owner; files only from `games/` |

Also touched by this section: `tests/layout-test.php` (menu order, group,
card), `includes/sections/menu/tests/*` (33 entries, "Where is it?" row and
fixture), `includes/sections/health/tests/checks-test.php` (the waiting row).

By hand on a test site (done for this build, see the build notes): the old
plugin first, scores and a spin; Tools with the old plugin still on (notice,
nothing doubled); Deactivate (same scores, same winner, `/play/frenzy/`,
`/play/finale/`, `/play/fishmas/`); Pick another winner + spin; `/giveaways/`.
