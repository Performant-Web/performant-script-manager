# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle` and the lab (§12). Then the components of §9 in their listed order, each with the tests for the features it serves (§8): the logic before the screen that shows it. The admin screen, REST and WP-CLI follow the components they call. Copy diagnostics, the privacy tools, uninstall and the multisite suite come last. Anything in §6 Must never is tested in the same PR as the component it constrains.

**Then: v0.2** (the **v0.2** rows of SPEC §4 and §7: device rules, regular-expression URL rules, bulk rules by handle pattern, export and import; flows F11 to F14). v0.2 issues do not wait for a v0.1 release (Mike, 2026-12-25); the planner files them once their components exist to build on.

**v0.2 build order:** each step has its tests from SPEC §12 and, where it touches a v0.1 class, leaves that class's v0.1 tests passing.
1. `Rules\Pattern` (F12 regular expressions, F13 handle patterns): the logic and its limits first, with `PatternRegexTest` and `PatternHandleTest`. Needs `Matcher` and `Applier`.
2. `Rules\Device` (F11), with `DeviceTest` and the upgrade test that a v0.1 rule still applies to all devices. Needs `Applier`.
3. The screen, REST and WP-CLI fields for F11 to F13 (device choice, regular-expression field, handle-pattern preview and "select all from this owner"). Needs steps 1 and 2.
4. `Transfer\Exporter`, then `Transfer\Importer` (F14), with `TransferTest`; then the screen buttons and `export` and `import` in WP-CLI. Needs `Store` and `Changes`.
5. The v0.2 budget lines in SPEC §10, the zero-outside-calls test and the readme and changelog entries, in the PR of the last v0.2 feature.

**Next:** feedback from the first users, then the remaining **later** rows of the parity table (whole-plugin switch-off and plugin-level rules; SPEC §7 "Not doing"), then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
