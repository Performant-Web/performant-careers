# Roadmap

**Now: v0.1, then v0.2.** v0.1 first (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle` and the lab (§12). Then the components of §9 in their listed order, each with the tests for the features it serves (§8): the logic before the screen that shows it. The admin screen, REST and WP-CLI follow the components they call. Copy diagnostics, the privacy tools, uninstall and the multisite suite come last. Anything in §6 Must never is tested in the same PR as the component it constrains.

**Next:** feedback from the first users, then the **later** rows of the parity table, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).

**v0.2** (SPEC §7 "v0.2 scope", F7 and F8; written from the **later** rows). v0.2 issues do not wait for a v0.1 release (Mike, 2026-12-25). Not in v0.2: categories as a taxonomy, which is v0.3 (SPEC §17).

**v0.3** (SPEC §8 F9, §17; the decision on issue #43, Mike, 2026-12-28): categories as a taxonomy `perfcareers_category`, with a category setting on the Job list block and the shortcode; and F10 (issue #81, DECISIONS row 136): an optional ping to Google's Indexing API when a job is published, changed or closed, off by default, with the owner's own key. It starts after v0.2 ships. The spec PR for it does not hold up the v0.1 release gate; the planner files the build issues once it merges.

**Build order for v0.2** (after the v0.1 milestones above, since F7 changes `ListBlock`):
1. F7: the employment-type attribute on `ListBlock` and its query (inside the one jobs query), with `ListFilterTest` and the e2e spec.
2. F8: `ListShortcode` on `ListBlock`'s renderer, with `ListShortcodeTest`.
3. The query-count and no-script tests for both (SPEC §10, §12).
