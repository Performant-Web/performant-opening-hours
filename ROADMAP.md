# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle` and the lab (§12). Then the components of §9 in their listed order, each with the tests for the features it serves (§8): the logic before the screen that shows it. The admin screen, REST and WP-CLI follow the components they call. Copy diagnostics, the privacy tools, uninstall and the multisite suite come last. Anything in §6 Must never is tested in the same PR as the component it constrains.

**Then: v0.2** (SPEC §7 "Scope in v0.2" and the "v0.2: parity rows" table in §4): conditional content (F7), highlight of the current day (F8), closing-soon, opening-soon and countdown text (F9), and "Open until" and "Opens" text (F10). v0.2 issues do not wait for a v0.1 release (Mike, 2026-12-25); they wait only for the components they depend on.

**v0.2 build order:** the components of SPEC §9b in their listed order, each with the tests for the features it serves (§8 F7 to F10, §12 "v0.2 tests"):

1. Component 17 `Render\Live` with its `HighlightTest`, `SoonTest` and `LabelsTest`: it reuses `Time\Intervals` (component 4) and adds no stored data.
2. The extended settings keys in `Model\Store`, then `Admin\Screen` and `Admin\Save` for the soon window and the six texts (F9, F10), with `TextsTest` and the security tests.
3. The extended `Render\Label` (F9, F10) and `Render\Table` (F8), with `Block` and `Shortcode` attributes.
4. Component 20 `Assets\LiveScript` with the e2e specs `soon.spec`, `highlight.spec` and the no-JavaScript test.
5. Components 16, 18 and 19, the conditional wrapper, block and shortcode (F7), with `conditional.spec`.
6. The v0.2 budget rows (§10), the upgrade test from v0.1 data and the extended `ScopeTest` and `outbound.spec`. Anything in §6 Must never is tested in the same PR as the component it constrains.

**Next:** feedback from the first users, then the items marked **later** in SPEC §4 and §7 (several locations, imports from other hours plugins, event calendars, WooCommerce order cut-offs; each needs a decision first), then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
