# SPEC: Performant Script Manager

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-script-manager` (free on WordPress.org: yes, checked 2026-12-25 on the plugin API; recheck before submission) |
| Status | approved 2026-12-25 |
| Category | site-health-performance |
| Last updated | 2026-12-26 (v0.2 added) |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-script-manager.md` (figures of 2026-12-25) |
| Prefix | `perfsm_` (options, hooks); namespace `Performant\ScriptManager`; REST `performant-script-manager/v1`; constant `PERFORMANT_SCRIPT_MANAGER_OFF` |

## 1. One-liner

See every script and style a page loads, switch off what it doesn't need, test it first, and undo it in one click. Safe mode included.

(130 characters.)

## 2. The problem and who has it

A contact form, a slider or a shop widget loads its scripts and styles on every page, including pages that never use it. The owner sees extra requests and a slow Lighthouse report, but the tools that fix it can break the site, and the leading one saves some rules only in its paid version.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Site owner | Make pages lighter without touching code or breaking anything | The page is lighter, still works, and a mistake is one click to undo |
| Developer or agency | Dequeue a plugin's assets on chosen pages, keep a record, hand the site over safely | Clear rules, a change log, no surprises on cached or optimised sites |

## 3. Evidence: the pains we fix

Review titles read 2026-12-25 (first page of each filter). Details in the research file.

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | "Good but also breaks my site"; "Just totally crashed my website"; "Does not let me write new posts" | https://wordpress.org/support/plugin/wp-asset-clean-up/reviews/?filter=2 ; https://wordpress.org/support/plugin/plugin-organizer/reviews/?filter=1 | Test mode: a rule applies only to the admin until published (F4). One-click undo (F5). Safe mode (F6). Warn before a rule that breaks a dependency (F3) |
| P2 | "The most complicated, least documented plugin I've ever seen"; "Not intuitive and buggy" | https://wordpress.org/support/plugin/plugin-organizer/reviews/?filter=1 | One list on the page itself, grouped by owner, with plain words (F1, F2) |
| P3 | "do not use with LiteSpeed" | https://wordpress.org/support/plugin/wp-asset-clean-up/reviews/?filter=2 | Rules apply before cache and optimisation plugins run; known conflicts are listed in the readme and tested on the fixture (§11) |
| P4 | "nag, nag, nag"; the useful part is paid | https://wordpress.org/support/plugin/wp-asset-clean-up/reviews/?filter=2 | No nags (design rule 6); saving rules is free |
| P5 | "it does nothing"; "it increases my website from 2.2 to 2.6Mbyte" | https://wordpress.org/support/plugin/wp-asset-clean-up/reviews/?filter=1 ; https://wordpress.org/support/plugin/plugin-organizer/reviews/?filter=1 | The panel shows what each rule removed and its size where known; a rule that removes nothing says why (F7) |
| P6 | "A contact form may load on the homepage, a slider may load on a plain article" (the leader's own description of the job) | https://wordpress.org/plugins/wp-asset-clean-up/ | Switch off per page, URL pattern, post type, or everywhere except named pages (F2) |

## 4. Competitors and our angle

Public facts from each plugin's wordpress.org page, read 2026-12-25 through the plugin API and review lists.

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Asset CleanUp](https://wordpress.org/plugins/wp-asset-clean-up/) | 100,000+ | 2026-12-14 | 4.9/5 (1,565) | Scripts and styles per page; the page lists what it loaded | Its page says rules for the Plugins Manager "can be explored, but saved only in Pro"; hardcoded assets and device rules are Pro |
| [Plugin Organizer](https://wordpress.org/plugins/plugin-organizer/) | 10,000+ | 2026-11-25 | 4.7/5 (227) | Turns whole plugins off per page | Review titles: "most complicated, least documented", "crashed my website" |
| [Freesoul Deactivate Plugins](https://wordpress.org/plugins/freesoul-deactivate-plugins/) | 8,000+ | 2026-12-23 | 4.8/5 (105) | Turns plugins off per page | Automatic unused-plugin suggestions, a check after content updates and Ajax recording are Pro |
| [Plugin Load Filter](https://wordpress.org/plugins/plugin-load-filter/) | 7,000+ | 2026-04-20 | 4.8/5 (52) | Filters which plugins load | Plugin-level only |

**Our angle in one sentence:** the part people need most, saving a rule for a page, is free, and it is built to be undone: test mode, one-click undo, safe mode.

**Parity with the closest competitor's free version** (Asset CleanUp). Read from its wordpress.org page on 2026-12-25; the free plugin itself was not installed, so the developer re-reads it first (§15.1).

| Their free version | Ours (v0.1 / later / not doing) | Where |
| --- | --- | --- |
| Lists the scripts and styles a page loads | v0.1 | F1 |
| Unloads a script or style on a page | v0.1 | F2 |
| Unloads by page type or everywhere | v0.1 (page, URL pattern, post type, everywhere except named pages) | F2 |
| "Explore" the plugins list for a page | later: whole-plugin switch-off needs a file outside our folder (§7) | §7 |
| Saves plugin-level (whole plugin) rules: Pro | later | §7 |
| Hardcoded (not enqueued) assets: Pro | not doing in v0.1; the list says they cannot be managed (F1) | F1 |
| Device-specific rules: Pro | not doing in v0.1 | none |
| Test mode and undo | v0.1; we do these in free | F4, F5 |
| Device-specific rules (Pro in their plugin; the row above says not doing in v0.1) | **v0.2**, free | F11 |
| Pattern and bulk handling beyond one handle at a time | **v0.2**: regex URL rules and handle patterns such as `wc-*` | F12, F13 |
| Moving rules between sites | **v0.2**: export and import | F14 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | script manager |
| Tags (up to 5) | dequeue scripts, disable scripts, performance, asset manager, speed |
| Other phrases for the readme | disable plugin scripts on specific pages; woocommerce scripts only on shop pages; asset cleanup alternative |

How these were chosen: the seed searches in the research (volumes not measured) and the phrase the paid leaders use ("script manager"). The name says "scripts and styles" in the short description because it manages both.

## 6. Must never

1. **Never edit another plugin's files or options** (STANDARDS N9). It only dequeues, in memory, on a rule the owner saved.
2. **Never apply a rule the owner has not saved.** No automatic or suggested rules in v0.1.
3. **Never show a test-mode rule to a visitor.** A test rule applies only to a signed-in user with `manage_options` until it is published (F4).
4. **Never remove an asset another enabled asset needs without a warning** (F3). If the needed asset stays loaded because of that dependency, the panel says so, and the rule is marked "not applied".
5. **Never run any of our code, or load any of our assets, for a visitor except the rule check** (§10). The picker loads only for a user with `manage_options` who asks for it.
6. **Never fail silently** (STANDARDS N10). A rule that matched but removed nothing records why (already not loaded, still needed, unknown handle).
7. **Never lock the owner out.** Safe mode (constant or screen link) stops every rule on the next request, and the screen still opens (F6).
8. **Never deregister** an asset, only dequeue it, so another plugin that enqueues the same handle later still works.
9. **Never send anything off the site.** No telemetry, no outside call (§13).
10. **Never add an admin notice, banner or menu item for promotion** (STANDARDS N1, N2). The one admin-bar link is the tool's entry point (§9).

## 7. Scope

All free. Basic job done completely (STANDARDS §2).

| Capability | In v0.1 |
| --- | --- |
| List the scripts and styles a page loaded, grouped by owner (plugin, theme, WordPress, other host), with size where known | yes (F1) |
| Switch an item off for: this page; a URL pattern with `*`; a post type; everywhere except named pages | yes (F2) |
| Warn before a rule would break a dependency | yes (F3) |
| Test mode and publish | yes (F4) |
| One-click undo and a change log | yes (F5) |
| Safe mode: screen link and `PERFORMANT_SCRIPT_MANAGER_OFF` | yes (F6) |
| View the page with all rules off, to compare | yes (F7) |
| Screen: rules, log, safe mode | yes (F8) |
| WP-CLI: list, publish, undo, safe mode | yes (F9) |

**Not doing (v0.1), and why:**
- **Switching whole plugins off per page.** It needs a must-use file outside our folder and a white screen is the risk. Revisit once safe mode has run on real sites.
- **Scripts printed by hand, not enqueued.** They are outside the dependency system. The list says so instead of failing silently.
- **Automatic suggestions of what to remove.** Nothing is switched off that the owner did not choose (§6.2).
- **Device rules, regex, bulk rules over many handles, import and export.** Later.
- **Delaying or combining scripts.** A different job; other plugins do it.

**v0.2 scope** (from the "later" lines above and in §4; every row is **v0.2**, free, and needs no outside connection, no new dependency and no new personal data). v0.1 text above is unchanged.

| Capability | In v0.2 |
| --- | --- |
| Device rules: apply a rule only to phones and tablets, or only to other devices | yes, **v0.2** (F11) |
| Regular-expression URL rules | yes, **v0.2** (F12) |
| Bulk rules: one rule for every handle that matches a pattern such as `wc-*` | yes, **v0.2** (F13) |
| Export rules to a file and import them on another site, as test rules | yes, **v0.2** (F14) |

**Still later, and not in this spec:** switching whole plugins off per page, and saving plugin-level rules (§4). Both stay later; the reasons are in §7 "Not doing" above.

## 8. User flows and acceptance criteria

1. **F1. See what a page loads:** a user with `manage_options` opens the page and clicks "Scripts on this page" in the admin bar → a panel lists every enqueued script and style, grouped by owner, with handle, size where the file is local, whether it loaded in the head or the footer, what it needs and what needs it.
   - [ ] Given a page loading a plugin's script and style, when the admin opens the panel, then both appear under that plugin's name with their handles.
   - [ ] Given a script from another host, when the panel opens, then it is listed under that host's name with size "unknown".
   - [ ] Given a visitor or a user without `manage_options`, when they add the panel's query argument to a URL, then nothing is shown and no extra code runs.
   - [ ] Given a script printed directly in the page, when the panel opens, then a line says such scripts cannot be managed.
   - [ ] Given a script with an inline script or data attached to it, when listed, then the row says it carries inline code that goes with it.
2. **F2. Switch an item off:** in the panel, choose one or more items → choose where (this page, a URL pattern, a post type, everywhere except named pages) → Save → the rule is saved in test mode and the page reloads with it applied for the admin.
   - [ ] Given a style switched off for this page, when the admin reloads, then the style is absent from the output on that page and present on other pages.
   - [ ] Given a rule for `/blog/*`, when `/blog/a/b/` is visited, then it applies; when `/blogs/` is visited, then it does not.
   - [ ] Given a rule for post type `post`, when a page of type `page` is visited, then it does not apply.
   - [ ] Given "everywhere except" with `/shop/`, when `/shop/` is visited, then the asset loads; when `/about/` is visited, then it does not.
   - [ ] Given a URL with a query string or a trailing slash difference, when matched, then only the path counts (`/a` and `/a/` are the same).
   - [ ] Given the 150-rule cap is reached, when another is saved, then it is refused with a message saying why.
3. **F3. Warn about dependencies:** when saving a rule, the tool compares the item with the items that stay loaded → if one needs it, a warning names them.
   - [ ] Given script A needs script B, when the admin switches B off while A stays on, then a warning says "A needs B" and the rule is saved only after the admin chooses to switch A off too or confirms.
   - [ ] Given a confirmed rule where A stays, when the page loads, then B still loads (WordPress loads dependencies), and the panel and the log say "not applied: needed by A".
   - [ ] Given B is switched off together with every item that needs it, when the page loads, then none of them load and no warning appears.
4. **F4. Test mode and publish:** a new rule is "test": it applies only to the signed-in admin → the admin checks the page → "Publish" (one rule, or all) makes it apply to everyone.
   - [ ] Given a test rule, when a visitor loads the page, then the item is still loaded.
   - [ ] Given a test rule, when the admin loads the page, then the item is absent and the panel says "Test: only you see this".
   - [ ] Given Publish, when a visitor loads the page, then the item is absent.
   - [ ] Given a site with only test rules, when a visitor loads any page, then no rules are read from the database (§10).
5. **F5. Undo and the change log:** every save, publish, delete and undo adds a log line (who, when, what) → "Undo" on a rule or a log line restores the state before that change.
   - [ ] Given a published rule, when Undo is pressed on its creation, then the rule is gone and the page loads the item again on the next request.
   - [ ] Given a deleted rule, when Undo is pressed on the deletion, then it returns in its previous state.
   - [ ] Given 201 changes, when the 201st is logged, then the oldest is dropped; the log never exceeds 200 lines.
   - [ ] Given an Undo, when it is done, then it too is logged and can be undone.
6. **F6. Safe mode:** a "Safe mode" link on our screen, and the constant `PERFORMANT_SCRIPT_MANAGER_OFF` in `wp-config.php` → all rules (test and published) stop on the next request, nothing is deleted.
   - [ ] Given the constant is true, when any page loads, then no rule applies and no rules are read; the screen opens and says "Safe mode is on (set in wp-config.php)".
   - [ ] Given the screen link is used, when any page loads, then no rule applies; the same link switches it off again.
   - [ ] Given a broken front end and `wp-admin` still reachable, when the owner opens the screen and uses the link, then the front end works at once.
   - [ ] Given safe mode is on, when the admin opens the panel on a page, then it says so and does not apply anything.
7. **F7. Compare:** the panel has "View this page without rules" → the same URL loads with every rule off for this request only (admin only, nonce).
   - [ ] Given a page with two published rules, when the admin uses the link, then both items load for that request and a normal request still removes them.
   - [ ] Given a rule that matched but removed nothing, when the panel opens, then the rule shows why (§6.6).
8. **F8. The screen:** Tools → Script Manager shows safe mode, a status line (number of rules, test and published), the rules table (item, owner, where, state, last change, Undo, Delete, Publish), the change log, and a field to open any page's list by URL.
   - [ ] Given no rules, when the screen opens, then an empty state explains how to start from a page.
   - [ ] Given a rule whose plugin is no longer active, when listed, then it shows "owner not active" and stays inactive in effect.
   - [ ] Given the admin-bar setting is off, when a page loads, then the admin-bar link is absent and the screen offers "Open a page's list" for any URL.
9. **F9. WP-CLI:** `wp script-manager rules`, `publish <id>|--all`, `undo <log-id>`, `safe on|off`.
   - [ ] Given a test rule, when `publish` runs, then the state matches the screen.
   - [ ] Given `safe on`, when run, then the screen shows safe mode on.
10. **F10. Remove everything:** uninstall removes rules, log, index and settings unless "keep data" is ticked (§14).
    - [ ] Given uninstall, when it finishes, then a leftover scan finds no `perfsm_` option.

**v0.2 flows** (each marked **v0.2**; they continue the numbering).

11. **F11. Device rules (v0.2):** when saving a rule, a "Devices" choice: "All" (default, same as v0.1), "Phones and tablets only", "Other devices only" → the rule applies only when the request's device matches. The device is read from the request's `User-Agent` header with WordPress's `wp_is_mobile()`; it is not stored.
    - [ ] Given a rule set to "Phones and tablets only", when a request looks like a phone, then the item is absent; when it looks like a desktop browser, then the item loads.
    - [ ] Given a rule set to "Other devices only", when a phone requests the page, then the item loads.
    - [ ] Given a rule that matched the page but not the device, when the panel opens, then the rule shows "not applied: other device" (§6.6).
    - [ ] Given a rule with "All", when saved, then it behaves exactly as in v0.1.
    - [ ] Given a device rule is saved, when Save finishes, then the screen says that page caches that do not vary by device may serve one version to everyone, and that the cache needs to be set to vary by device.
    - [ ] Given a request with no `User-Agent` header, when a device rule is checked, then it counts as "other device".
    - [ ] Given a user without `manage_options`, when they call the save route with a device value, then it is refused (permission state).
    - Empty state: none (the choice defaults to "All"). Error state: an unknown device value is refused with a message naming the allowed values.
12. **F12. Regular-expression URL rules (v0.2):** in F2's "where" choice, "A URL matching a regular expression" → the owner types the expression without delimiters; Save checks it → the rule applies to paths the expression matches. Only the normalised path is tested (§8 F2, the query string and trailing slash do not count).
    - [ ] Given the expression `^/(en|fr)/shop/`, when `/fr/shop/a/` is visited, then the rule applies; when `/de/shop/` is visited, then it does not.
    - [ ] Given an expression that does not compile, when Save is pressed, then the rule is refused and the message shows the compile error in plain words.
    - [ ] Given an expression longer than 200 characters, when Save is pressed, then it is refused with a message saying why.
    - [ ] Given a saved expression that fails at match time (for example the backtrack limit), when a page loads, then the rule counts as not matching, the outcome records "pattern error" and the panel shows it (§6.6); the page does not fail.
    - [ ] Given a regular-expression rule exists, when a visitor loads any page, then the rules option is read once (the index carries the `*` marker) and no more than that (§10).
    - [ ] Given the expression is empty, or matches every path (`.*`), when Save is pressed, then it is refused: use "everywhere except named pages" instead.
    - [ ] Given the rule cap (150) is reached, when a regular-expression rule is saved, then it is refused as in F2.
    - Empty state: the field shows an example and a one-line explanation. Permission state: as F2.
13. **F13. Bulk rules by handle pattern (v0.2):** when choosing items, "All items whose handle starts with…" → the owner types a prefix or a pattern with `*` (for example `wc-*`) and the kind (script or style) → one rule that switches off every handle of that kind that matches, wherever it matches the page scope. The preview lists the handles on the page that match now.
    - [ ] Given the pattern `wc-*` for scripts and a page that loads `wc-cart` and `wc-checkout`, when a visitor loads the page with the rule published, then both are absent and the rule counts once toward the cap.
    - [ ] Given the same rule, when a style named `wc-blocks-style` is loaded, then it is untouched (the kind is part of the rule).
    - [ ] Given the pattern `*` alone, or a pattern with fewer than 3 characters that are not `*`, when Save is pressed, then it is refused: it would match too much.
    - [ ] Given a pattern that matches a handle another loaded asset needs, when Save is pressed, then the warning of F3 names it, and at request time the outcome for that handle is "not applied: needed by …".
    - [ ] Given a pattern that matches nothing on the page, when the page loads, then the rule records "no handle matched" (§6.6).
    - [ ] Given a handle in `perfsm_never_dequeue`, when a pattern matches it, then it is kept and the outcome says so.
    - [ ] Given the owner chooses "Select all from this owner" in the panel, when Save is pressed, then one rule per handle is created (not a pattern), and the cap is checked for the whole batch before any is saved.
    - Empty state: the preview says "No handle on this page matches yet". Error state: a pattern with characters other than letters, digits, `-`, `_`, `.` and `*` is refused.
14. **F14. Export and import (v0.2):** on the screen, "Export rules" downloads one JSON file; "Import rules" takes such a file → the rules arrive as **test** rules and are published only by the owner (§6.2). `wp script-manager export [<file>]` and `import <file>` do the same.
    - [ ] Given 3 published rules, when exported and then imported on an empty site, then 3 test rules exist with the same handles, kinds, scopes and devices, and none is applied to visitors.
    - [ ] Given an export, when opened, then it holds a version number and the rules only: no user IDs, no log, no settings, no site address.
    - [ ] Given a file that is not valid JSON, is over 100 KB, has an unknown version, or has a rule with an invalid field, when imported, then nothing is saved and the message names the first problem.
    - [ ] Given the import would take the site over 150 rules, when imported, then nothing is saved and the message says by how many it is over.
    - [ ] Given an imported rule equal to an existing one (same handle, kind, scope, device), when imported, then it is skipped and counted in the result ("3 added, 1 skipped").
    - [ ] Given an import, when it finishes, then one log line records it (who, when, how many) with a before-state, and Undo on that line removes the imported rules and nothing else.
    - [ ] Given a user without `manage_options`, when they call the export or import route, then it is refused.
    - [ ] Given a rule whose owner plugin is not active on this site, when imported, then it is kept and listed as "owner not active", as in F8.
    - [ ] Given safe mode is on, when rules are imported, then they are saved but none applies.
    - Empty state: with no rules, "Export rules" is disabled and says why. Error state: a failed import shows its message in the screen's error region and leaves the rules unchanged.

## 9. Design

**Components** (CORE: C1 Bootstrap, C2 Settings, C3 Admin UI kit, C4 REST base, C8 Copy diagnostics, C12 Lifecycle are used, not listed again; C6 is not used: the log below is the product's own and is small):

| # | Component | Responsibility | Depends on |
| --- | --- | --- | --- |
| 1 | `Rules\Index` | The small autoload index: scope keys and flags; decides whether a request needs the rules | Store |
| 2 | `Rules\Store` | Reads and writes the full rules option (not autoload); enforces the 150-rule cap | Settings |
| 3 | `Rules\Matcher` | Normalises the request path; matches path, pattern, post type, "except" | none |
| 4 | `Rules\Applier` | At `wp_enqueue_scripts` (late) and again before footer printing, dequeues matched handles; records the outcome per rule for this request | Matcher, Dependencies |
| 5 | `Rules\Dependencies` | Reads `WP_Dependencies` to find what needs what | none |
| 6 | `Rules\State` | Test, published; who sees a test rule; safe mode (constant or flag) | Index |
| 7 | `Inspect\Collector` | For an admin who asked, reads which handles were printed (late, after printing), their source, size, deps and inline code | Owner |
| 8 | `Inspect\Owner` | Maps a source URL to plugin, theme, WordPress or host name | none |
| 9 | `Inspect\Panel` | The front-end panel and the admin-bar link; loads its script and style only in inspect mode | Collector, REST |
| 10 | `Log\Changes` | The change log (200 lines) and each line's "before" state for Undo | Store |
| 11 | `Admin\Screen` (with `Admin\Tables` for the rules and log tables and `Admin\Wording` for plain-language text) | Tools → Script Manager: status, rules, log, safe mode, URL field | Store, Log |
| 12 | `Cli\Command` (with `Cli\Runner` for the logic it shares with `Rest\Routes`) | `wp script-manager` | Store, Log, State |
| 13 | `Rest\Routes` | Save, publish, delete, undo, safe mode, inspect-by-URL | Store, Log |
| 14 | `Admin\Diagnostics` | The Copy diagnostics text: versions, safe mode, settings, rule counts and one line per rule, the index size, active plugins; no names or email addresses; sent nowhere | Store, Log, Settings, Index, State |
| 15 | `Log\Privacy` | The personal-data exporter and eraser (user ID set to 0) for the log and the rules, and the privacy-policy suggestion (§13); hooked only to WordPress's privacy tools and `admin_init` | Store, Log |
| 16 | `Rules\Pattern` (**v0.2**) | Compiles and tests a regular-expression path rule (F12) and a handle pattern with `*` (F13); refuses empty, too-broad and invalid input; turns a match-time error into "no match" with a reason | none |
| 17 | `Rules\Device` (**v0.2**) | Tells "phones and tablets" from "other devices" for a request with `wp_is_mobile()` (F11); called only after a rule matched the page; stores nothing | none |
| 18 | `Transfer\Exporter` (**v0.2**) | Builds the export file (F14): version and rules only, no user IDs | Store |
| 19 | `Transfer\Importer` (**v0.2**) | Validates a file, checks the size and the cap for the whole file, skips duplicates, saves the rules as test rules, writes one log line (F14) | Store, Log, Pattern |

**How a request is handled.**
1. On `plugins_loaded`: if the constant is true, stop. Otherwise read the autoload option `perfsm_index`.
2. The index holds, for each rule, one short key: for an exact page the crc32 of the normalised path in hex; for a post type `t` and the crc32 of its name in hex (a hash, because 150 names of 20 characters would not fit under 2 KB); for a pattern or "everywhere except" rule the marker `*`. It also holds the flags `safe`, `test`, `live`.
3. If the index is empty or safe, stop: no more work.
4. For a visitor with no `live` rule, stop. For a request whose path key or post type matches, or when `*` is present, read the rules option once, match, and dequeue at `wp_enqueue_scripts` priority `PHP_INT_MAX` and again at `wp_print_footer_scripts` priority 1 for assets enqueued late.
5. A test rule applies only if `current_user_can( 'manage_options' )`, checked only when a test key matched.
6. The post type is known only after the main query. The index lists post-type keys so the post-type check runs at `wp_enqueue_scripts`.

**Admin-bar link (rulings for STANDARDS N1 and N2 and design rule 6).** The link "Scripts on this page" is the tool's entry point, not a notice: it is added only on the front end, only for a user with `manage_options`, has no badge or count, and never appears for visitors. A setting on our screen ("Show the admin-bar link", default on) removes it; the screen can still open any page by URL. N2 is met: no menu is added beyond one submenu under Tools.

**Panel.** In inspect mode only (query argument with a nonce, admin only) the page loads our panel script and style, and the Collector reads `$wp_scripts->done` and `$wp_styles->done` at shutdown of the footer. Visitors never get either.

**Data:**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| `perfsm_index`: scope keys and flags, under 2 KB | option, autoload on | empty | yes |
| `perfsm_rules`: handle, kind (script or style), scope, state, owner name, who and when | option, autoload off | empty | yes |
| `perfsm_log`: up to 200 lines with the before-state | option, autoload off | empty | yes |
| `perfsm_settings`: show admin-bar link, safe-mode flag, keep data | option, autoload off | link on, safe off, keep off | yes |

Rules cap: 150 per site, chosen so the index stays under 2 KB (STANDARDS §4.3); the developer measures and adjusts (§15.2). Multisite: all options are per site.

**Hooks and REST:** routes under `performant-script-manager/v1`, all `manage_options` with a REST nonce: `POST /rules`, `POST /rules/{id}/publish`, `POST /rules/publish` (every test rule), `DELETE /rules/{id}`, `POST /undo/{log-id}`, `POST /safe`, `GET /inspect?url=`. Filter `perfsm_never_dequeue` (array of handles never dequeued; the default list is `admin-bar` and our own `perfsm-panel`, script and style, so the admin can always reach the panel). Action `perfsm_rule_applied` with the rule and the outcome, for developers.

**Admin UI:** one submenu, Tools → Script Manager. Empty, loading and error states for the table and the log. WordPress components only; accessible per STANDARDS §8.5.

**Component → flows map:**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Rules/Index.php`, `Store.php` | F2, F4, F5, F6, F10 | administrator |
| `src/Rules/Matcher.php` | F2 | administrator, visitor (logged out) |
| `src/Rules/Applier.php`, `Dependencies.php` | F2, F3, F4, F7 | administrator, visitor |
| `src/Rules/State.php` | F4, F6 | administrator, visitor |
| `src/Inspect/*` | F1, F3, F7 | administrator, editor (no access) |
| `src/Log/Changes.php` | F5 | administrator |
| `src/Log/Privacy.php` | §13 | administrator |
| `src/Admin/Screen.php` | F6, F8 | administrator, editor (no access) |
| `src/Rest/Routes.php`, `InspectUrl.php` | F2, F4, F5, F6 | administrator, editor (denied) |
| `src/Cli/Command.php`, `Runner.php` | F9 | WP-CLI |
| `src/Rules/Pattern.php` (**v0.2**) | F12, F13 | administrator, visitor (logged out) |
| `src/Rules/Device.php` (**v0.2**) | F11 | administrator, visitor (logged out) |
| `src/Transfer/Exporter.php`, `Importer.php` (**v0.2**) | F14 | administrator, WP-CLI |

**v0.2 design.**
- **Where it plugs in.** `Rules\Matcher` calls `Rules\Pattern` for a regular-expression scope; `Rules\Applier` calls `Rules\Device` only after a rule has matched the page and `Rules\Pattern` to expand a handle pattern against the registered handles of its kind. `Admin\Screen`, `Rest\Routes` and `Cli\Command` gain the fields and actions of F11 to F14. Each v0.2 class stays under 300 lines; the v0.1 classes are not rewritten, only given these calls.
- **Index.** A regular-expression rule uses the `*` marker, so the index stays under 2 KB and a site with such a rule reads the rules option once, like any pattern rule. Device and handle-pattern rules need no new key: the device is checked after the page matched, and the handle pattern is resolved at request time.
- **Rule fields added (inside `perfsm_rules`, no new option):** `device` (`all`, `mobile`, `other`; missing means `all`, so v0.1 rules keep working), `scope` may be `regex`, and `handle` may hold a pattern with a `kind`. No upgrade step is needed for old rules; a migration test confirms it.
- **REST (v0.2), all `manage_options` with a REST nonce:** `GET /export`, `POST /import`. `POST /rules` accepts `device` and the new scopes.
- **WP-CLI (v0.2):** `wp script-manager export [<file>]`, `import <file>`. The v0.1 commands are unchanged.
- **Hook (v0.2):** the action `perfsm_rule_applied` carries the device and the matched handle for a pattern rule.
- **Not added:** no new option, setting, menu, notice or asset for visitors. The admin screen's new fields are WordPress components, accessible per STANDARDS §8.5.

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page, visitor, no rules or safe mode | +0 queries, 0 bytes of our code or assets | perf job, active vs inactive (QUALITY.md §5) |
| Front-end page, visitor, rules exist but the page does not match (exact-page and post-type rules only) | +0 queries (the index rides on the autoload read), 0 added bytes | perf job with 150 rules |
| Front-end page, visitor, the page matches, or a pattern or "except" rule exists | +1 query at most (the rules option), none with an object cache | perf job; PHPUnit query counter |
| Test-only rules, visitor | +0 queries | PHPUnit query counter |
| `perfsm_index` | under 2 KB at 150 rules | PHPUnit (STANDARDS §4.3) |
| Inspect mode (admin only) | our script and style load only in inspect mode; time recorded, not gated | nightly |
| Our admin screen | ≤ 8 queries on the 150-rule fixture; time recorded, judged nightly | PHPUnit query counter |
| Background work | none | none |
| **v0.2** Visitor, page matches a device rule | +0 queries beyond the rules read; the device check reads one request header | PHPUnit query counter |
| **v0.2** Visitor, a regular-expression rule exists | at most +1 query (the rules option, none with an object cache); each expression is tested at most once per request and only after the cheaper keys fail to rule it out | PHPUnit query counter; perf job with 150 rules, 20 of them expressions |
| **v0.2** Visitor, a handle-pattern rule matches | +0 queries; the pattern is tested against the registered handles of its kind (a few hundred at most) | PHPUnit query counter |
| **v0.2** `perfsm_index` with regular-expression rules | still under 2 KB at 150 rules | PHPUnit |
| **v0.2** Export and import | admin only, never on a page load; the file is capped at 100 KB | PHPUnit |

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside: caching, minify, combine and defer plugins (rules apply at the enqueue stage, before they run; conflicts found on the fixture go in the readme), page builders (Elementor, Oxygen), WooCommerce (its scripts are the common case), block themes.
- Rules apply to what WordPress enqueues; assets that a builder or optimiser prints themselves are outside scope and are listed as such.
- Page caches: a published rule changes cached pages only after the cache is purged; the screen says so after Publish.
- Multisite: per-site rules and screens; network activation allowed; the constant applies to the whole network.
- Block editor, shortcodes, widgets: not used. WooCommerce HPOS and checkout blocks: not touched.

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F4, §6.3 | PHPUnit, `TestModeTest` | a visitor still gets the item; the admin does not; Publish changes it for the visitor |
| P1, F3, §6.4 | PHPUnit, `DependenciesTest` | warning names the dependent; the needed asset stays; outcome is "needed by" |
| P1, F5 | PHPUnit, `UndoTest` | create, publish, delete and undo each restore the before-state; 200-line cap |
| P1, F6, §6.7 | PHPUnit, `SafeModeTest`; Playwright for the screen link | constant and flag stop all rules and all reads |
| P2, F1 | Playwright, `panel.spec` (main flow only before release, row 111) | grouped list, owners, sizes, hand-printed note |
| P3, §11 | integration on the fixture with two common optimisation plugins | the dequeued item is absent in the final HTML, or the conflict is in the readme |
| P4, §6.10 | Playwright | no notice outside our screens; one submenu |
| P5, F7 | PHPUnit, `OutcomeTest` | each matched rule records applied or the reason |
| P6, F2 | PHPUnit, `MatcherTest` | page, pattern, post type, except; trailing slash, query, case, empty path |
| §6.1, §6.8 | PHPUnit | options and files of other plugins unchanged; handle still registered after the rule |
| §6.5, §10 | PHPUnit query counter; `frontend-zero` | budgets in §10 |
| §6.9, §13 | outbound-request logger | zero outside calls |
| F9 | PHPUnit via WP-CLI | matches the screen |
| F10, §14 | upgrade and leftover scan | nothing left after uninstall |
| **v0.2** F11 | PHPUnit, `DeviceTest` | phone, tablet, desktop and missing `User-Agent` give the right result; "All" equals v0.1; the cache note shows |
| **v0.2** F12 | PHPUnit, `PatternRegexTest` | match and no match; invalid, empty, `.*` and over-length refused; a match-time error is "no match" with a recorded reason; the index stays under 2 KB |
| **v0.2** F13 | PHPUnit, `PatternHandleTest` | `wc-*` matches by kind only; `*` and short patterns refused; never-dequeue list and dependencies respected; counts once toward the cap |
| **v0.2** F14 | PHPUnit, `TransferTest`; Playwright, `transfer.spec` (main flow only before release, row 111) | round trip gives test rules; no user IDs in the file; bad file, oversize, over cap and duplicates handled; Undo removes only the imported rules |
| **v0.2** §6.2, §6.3 | PHPUnit | imported rules never reach a visitor until published |
| **v0.2** upgrade | PHPUnit, `UpgradeTest` | a v0.1 rule without `device` still applies to all devices |
| **v0.2** F11 to F14, §6.9 | outbound-request logger | zero outside calls |

Edge cases to test: a handle that is not registered; an asset enqueued after `wp_enqueue_scripts`; a style loaded by a script; inline code attached to a dequeued handle; a path with unicode or an encoded character; a pattern `*` alone; a rule for the homepage `/`; a rule saved while a plugin is deactivated; the same handle as script and as style; a page that redirects; a login or `wp-admin` request (never applied); an AJAX or REST request (never applied); the 150-rule cap; two admins saving at once; a user with an editor role; multisite with the constant.

**v0.2 edge cases:** a device rule on a cached page; a tablet; a regular expression with nested quantifiers; a unicode path against a regular expression; a handle pattern that matches a handle another plugin registers late; an export edited by hand; an import twice in a row; an import while safe mode is on.

## 13. Privacy, security and outside connections

- **External requests: none.** No feature calls an outside service. No telemetry. Readme "External services": none.
- **Personal data:** the change log stores the user ID of who made each change. Retention is 200 lines. It is covered by the WordPress personal-data exporter and eraser (user ID replaced by 0 on erase) and a privacy-policy suggestion.
- **Security:** `manage_options` on every route, screen and CLI action; a REST nonce on every write; the inspect mode needs `manage_options` and a nonce; every path, pattern and handle is sanitised and length-capped; output is escaped. The panel never prints an inline script's content, only its presence.
- **v0.2:** nothing new is sent off the site and no new personal data is stored. The device is read from the request header and never stored. The export file holds no user ID, log or address and is a download to the admin's own browser or a CLI file. An import is parsed as JSON only, size-capped, every field validated as in F2, and never executed. A regular expression is admin-entered, length-capped, tested only against the path, and a match-time error cannot break a page.

## 14. Install, upgrade, deactivate, uninstall

- **Install:** creates no table and no rules; nothing changes on any page.
- **Upgrade:** versioned, idempotent migrations, tested from every released version.
- **Deactivate:** all rules stop at once (the plugin does not load); data is kept; nothing is written to other plugins.
- **v0.2:** no new option, table or file, so install, deactivate and uninstall are unchanged; a rule without a `device` field means all devices.
- **Uninstall:** removes the four options and the `perfsm_` transients, unless "keep data" is ticked. Nothing exists outside the options to remove.

## 15. Open questions

1. Read the free Asset CleanUp plugin and confirm the parity table in §4 line by line. Developer, before the first feature issue.
2. Measure the size of `perfsm_index` at 150 rules of each kind; lower the cap or change the key format if it is over 2 KB. Developer.
3. Which handles are never dequeued, even on request (for example the ones WordPress itself needs to run the admin bar for the owner). Developer proposes in the first issue with the evidence; decided in that issue's Decisions block.
4. Confirm with the fixture that dequeuing at `wp_enqueue_scripts` priority `PHP_INT_MAX` plus the footer pass catches assets that WooCommerce, Elementor and the block editor enqueue late. Developer.
5. Which optimisation plugins go on the fixture for P3 (LiteSpeed Cache and one other that combines files). Developer.
6. **v0.2.** Check on the fixture what `wp_is_mobile()` returns for common phone, tablet and desktop `User-Agent` strings, and write the result in the readme so "phones and tablets" is described exactly. Developer, in the F11 issue.
7. **v0.2.** Which page-cache and optimisation plugins on the fixture vary their cache by device, so the F11 note can name what to set. Developer, in the F11 issue.
8. **v0.2.** Set the regular-expression limits (200 characters; the backtrack limit during a match) by testing a few slow expressions; lower them if a page slows. Developer, in the F12 issue.
9. **v0.2.** Fix the export file's format and version number (`1`) and keep it readable by later versions. Developer, in the F14 issue.

## 16. Sources

All read 2026-12-25. Details in factory `research/performant-script-manager.md`.
- https://wordpress.org/plugins/wp-asset-clean-up/ ; https://wordpress.org/plugins/plugin-organizer/ ; https://wordpress.org/plugins/freesoul-deactivate-plugins/ ; https://wordpress.org/plugins/plugin-load-filter/ : installs, dates, ratings from `api.wordpress.org/plugins/info/1.2/`.
- Review lists: `https://wordpress.org/support/plugin/wp-asset-clean-up/reviews/?filter=1` and `?filter=2`; `https://wordpress.org/support/plugin/plugin-organizer/reviews/?filter=1` and `?filter=2`.
- WordPress developer reference for `wp_dequeue_script`, `wp_dequeue_style` and `WP_Dependencies`: https://developer.wordpress.org/reference/functions/wp_dequeue_script/
