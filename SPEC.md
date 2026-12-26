# SPEC: Performant Careers

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-careers` (free on WordPress.org: yes, checked 2026-12-25; recheck before submission) |
| Status | approved 2026-12-25 |
| Category | business-sites |
| Last updated | 2026-12-25 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-careers.md` (figures of 2026-12-25) |
| Prefix | `perfcareers_` (options, hooks, meta); post type `perfcareers_job`; namespace `Performant\Careers` |

## 1. One-liner

A careers page with your openings, an apply link, and job data Google accepts. Closed jobs drop their markup. No applicant data stored.

(131 characters.)

## 2. The problem and who has it

A small company wants a page of open jobs with an apply link. The leading plugins are job boards with applicant tracking, so the simple job is buried in features, and a reviewer of the leader calls it "A MESS". Google drops or flags job markup that is invalid or stale.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Owner or office manager | List openings, add one in minutes, close it when filled | A job appears on the careers page; after its end date it says "closed" |
| Job seeker | Read a job and apply | Plain page, one apply button that opens a link or an email |
| Site developer | Style it, avoid double markup | Theme templates override; nothing printed twice |

## 3. Evidence: the pains we fix

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | "A MESS."; "Support and Usability more than bad" | [WP Job Manager 1-star reviews](https://wordpress.org/support/plugin/wp-job-manager/reviews/?filter=1) | One post type, one block, one page; no board features (F1, F2) |
| P2 | "It's fine… unless you want to reskin it" | [WP Job Manager 2-star reviews](https://wordpress.org/support/plugin/wp-job-manager/reviews/?filter=2) | Server-rendered markup with plain classes; theme template override (F2, F3) |
| P3 | "Listing limit does not work" | same 1-star page | No listing limits in the free plugin (§7) |
| P4 | Job data that Google flags, or that stays after a job is filled | Google's job posting guidelines (§16) | Required-fields test; markup dropped on expiry (F4, F5) |

## 4. Competitors and our angle

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [WP Job Manager](https://wordpress.org/plugins/wp-job-manager/) | 70,000+ | 2026-12-15 | 88% (237) | Job board, submission, listings | 12% of ratings are 1–2 stars; reviewers cite usability and restyling |
| [HireZoot](https://wordpress.org/plugins/wp-job-openings/) | 30,000+ | 2026-12-17 | 96% (195) | Listings with applications | Applicant tracking is its focus |
| [Simple Job Board](https://wordpress.org/plugins/simple-job-board/) | 10,000+ | 2026-12-23 | 94% (133) | Listings with an application form | Applicant forms store personal data |

Figures from the factory research of 2026-12-25 (WordPress.org API). Feature rows were not re-read on the plugin pages; the developer reads them before the first release (§15, 1).

**Our angle in one sentence:** the smallest careers page that is easy to restyle and whose job data passes Google's check.

| Their free version | Ours (v0.1 / later / not doing) | Where |
| --- | --- | --- |
| Job listings | v0.1 | F1, F2 |
| Single job page | v0.1 | F3 |
| Apply by link or email | v0.1 | F3 |
| Job data for search engines | v0.1, with a required-fields test | F4 |
| Closing date and expiry | v0.1 | F5 |
| Categories and job types | later | §7 |
| Visitor job submission (board) | not doing | §7 |
| Application form with stored applicants | not doing in this plugin | §6 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | careers |
| Tags (up to 5) | careers, jobs, job listing, job posting, schema |
| Other phrases for the readme | careers page, job openings, job posting schema, apply link |

Chosen from the competitors' names and the seed searches in the research (volumes not measured). NAMING rule 4 needs no suffix.

## 6. Must never

1. Store applicant data: no form, no uploads, no applicant table. Applying is a link or an email address.
2. Call Google's Indexing API or any outside service.
3. Print JobPosting data that another plugin prints (F6).
4. Print JobPosting data for an expired or closed job, or for a job missing a required field (F4, F5).
5. Return a 404 for an expired job.
6. Load scripts or styles on pages with no job content.

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Post type `perfcareers_job` with a title, description, organisation, location or remote flag, employment type, end date, apply link, optional salary | yes |
| Block "Job list" (server-rendered) | yes |
| Single job page with the apply link | yes |
| Job data (JSON-LD) that passes the required-fields test | yes |
| Expiry on a date, shown as closed, markup dropped | yes |
| Filter that tells other plugins Careers owns job data | yes |

**Not doing (v1), and why:** job categories and filters, search, visitor submissions, application forms, feeds, multiple locations per job, email reminders, translations of job fields: each adds weight the small first version doesn't need. The list is by date, newest first, with no JavaScript.

## 8. User flows and acceptance criteria

1. **F1 Add a job:** Jobs → Add New → fill the fields → publish.
   - [ ] Given an editor with `edit_posts` on the job type, when they publish a job with a title, description, organisation, location and apply link, then it is saved with those fields.
   - [ ] Given an apply link that is not `http(s)://` or `mailto:`, when saved, then it is rejected with a message and not stored.
   - [ ] Given neither a location nor the remote flag, when saved as published, then it publishes but F4 prints no markup, and the editor shows "Job data not printed: add a location or mark remote".
2. **F2 Show the list:** insert the "Job list" block on a page.
   - **Markup (provisional, Mike reviews at the release gate):** `<ul class="perfcareers-list">`, one `<li class="perfcareers-list__item">` per open job: the linked title, then "Remote" or the location in `<span class="perfcareers-list__place">`. Empty: `<p class="perfcareers-list__empty">`. No listing limit (P3); published, not password-protected, open by `Expiry`.
   - [ ] Given three open jobs and one expired, when the page loads, then three are listed, newest first, each linking to its page.
   - [ ] Given no open jobs, then the block shows the text "No open positions." (editable in the block).
   - [ ] Given the block on a page, when the page loads, then no script from us is on the page.
3. **F3 Read and apply:** open a job page.
   - [ ] Given an open job with a URL apply link, then the page shows an "Apply" link to it with `rel="noopener"`.
   - [ ] Given a `mailto:` apply link, then the button opens the address, and the address is shown as text.
   - [ ] Given a block theme and a theme file `single-perfcareers_job.php`, then the theme's file is used.
4. **F4 Job data:** a single open job prints one `application/ld+json` block.
   - **Properties (Google's guide, read by the lead on 2026-12-25 for issue #21; page last updated 2026-09-08):** source https://developers.google.com/search/docs/appearance/structured-data/job-posting. Google's **required** properties: `datePosted`, `description`, `hiringOrganization`, `jobLocation`, `title`. **Recommended:** `applicantLocationRequirements`, `baseSalary`, `directApply`, `employmentType`, `identifier`, `jobLocationType`, `validThrough`. **Remote:** `jobLocationType` is `TELECOMMUTE` only for a fully remote job, and then `applicantLocationRequirements` names at least one eligible country (`jobLocation` is not required). **Salary:** the employer's actual base salary; `unitText` is one of HOUR, DAY, WEEK, MONTH, YEAR; a range uses `minValue` and `maxValue`. **validThrough:** ISO 8601, only when the posting has an end date. **Expired jobs:** markup must carry a past `validThrough`, or be removed; we remove it (no 404, see §7).
   - **Where `JobData\Builder` differs from Google (to be filed as a `ready` Builder issue, not changed here):** the Builder requires a country for every job (`missing()` flags `country`), where Google requires one only for a remote job; the Builder does not emit `directApply` or `identifier`; `applicantLocationRequirements` is emitted only for remote jobs. The Builder's salary output (a range, a unit, currency) appears to match Google's rules; the tests have not yet been checked against the guide. Description keeps p, br, ul, ol, li, strong, em, h2-h4.
   - [ ] Given a job with all required fields, then the block has `@type` `JobPosting` with title, description, datePosted, hiringOrganization and a location or remote marker, and the required-fields test passes.
   - [ ] Given a job with a field missing, then no block is printed.
   - [ ] Given a description containing `</script>`, then the block is still valid JSON and does not end early (`JSON_HEX_TAG`).
   - [ ] Given a salary range with a unit, then it prints in that unit; given none, no salary prints.
5. **F5 Expiry:** an end date passes.
   - [ ] Given an end date earlier than now (site time zone), when the page loads, then it returns 200, shows "This position is closed", has no apply link and no job data, and is left out of the list.
   - [ ] Given the end date is changed to the future, then the job is open again with no other action.
   - [ ] Given no end date, then it stays open until set to draft.
   - [ ] Given a page cache, then the cache is cleared for that page at the end date through a single scheduled event per job (§9).
6. **F6 One owner of job data:**
   - [ ] Given another plugin that prints JobPosting for our post type, when the filter `perfcareers_owns_jobposting` returns true (the default), then Schema Markup and other plugins can read it and skip; and given the filter returns false, then we print nothing.
   - [ ] Given Performant Schema Markup is active, then the page has exactly one JobPosting.

## 9. Design

- **Components** (9): `Lifecycle` (activation, uninstall, multisite), `PostType` (type and fields), `Fields` (sanitising and validating), `Expiry` (open or closed, the scheduled event), `ListBlock`, `Templates` (single page and the theme override), `JobData\Builder` (the array), `JobData\Printer` (the block and the filter), `Admin\Notice` (editor message on missing fields).

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Jobs | `wp_posts`, type `perfcareers_job` | none | yes (unless "keep data") |
| Job fields | post meta `perfcareers_*` | none | yes |
| Scheduled event per job | cron `perfcareers_expire` | none | yes |
| Keep data on uninstall | option `perfcareers_keep_data` | off | yes |

- **Hooks and REST:** the type is `show_in_rest`, so the block editor and the standard REST routes work; no custom routes. Filters: `perfcareers_owns_jobposting`, `perfcareers_jobposting( array $data, WP_Post $post )`, `perfcareers_capability`.
- **Admin UI:** the type's own menu; one meta box or sidebar panel for the fields; one setting, "Keep data", on the type's screen. Empty state: "No jobs yet. Add one."
- **Component → flows map:**

| Component | Flows | Roles |
| --- | --- | --- |
| `PostType`, `Fields` | F1 | editor, administrator |
| `ListBlock` | F2 | editor, visitor |
| `Templates` | F3 | visitor |
| `JobData\*` | F4, F6 | visitor |
| `Expiry` | F5 | editor, visitor |
| `Admin\Notice` | F1 | editor |
| `Lifecycle` | §14 | administrator |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page with no job content (active vs inactive) | +0 queries, 0 bytes of our code | QUALITY.md §5 PR gate |
| Careers page with the list block (50 open jobs) | ≤ 2 queries of ours (one for the jobs, meta primed together), no script | query-count test |
| Single job page | ≤ 1 query of ours beyond the post, ≤ 4 KB of job data | test on the page |
| Admin | no extra queries off our own screens | test |
| Background work | one single event per job with an end date; no recurring job | test |

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md`.
- Runs alongside: SEO plugins (job data is ours only, F6), page builders (the list is a block; shortcode later), caching plugins (F5).
- Multisite: per-site; activation on a network is allowed, data per site, uninstall loops sites.
- Block and classic editor: fields are post meta in a panel that works in both; the list is a block only.
- WooCommerce: not used.

## 12. Tests that prove it

| Pain / flow | Test (type, file) | Passes when |
| --- | --- | --- |
| P4, F4 | PHPUnit `JobDataTest`: required-fields fixture (one case per missing field) | complete job gives valid data; each missing field gives none |
| F4 | PHPUnit: hostile description | JSON decodes and holds no `<` or `>` |
| F5, P4 | PHPUnit with a frozen clock | open, closed, boundary second, no date |
| F5 | e2e: expired page | status 200, "closed" text, no JSON-LD, not in list |
| F1 | PHPUnit: link sanitiser (`javascript:`, `data:`, empty, `mailto:`) | only `http(s)` and `mailto` stored |
| F2, P1, P2 | e2e: list block, empty state, no script | as the criteria |
| F3 | e2e: theme override | theme file used |
| F6 | PHPUnit: filter true and false; e2e with Schema Markup | exactly one or zero blocks |
| §14 | uninstall leftover scan | nothing left |

Edge cases: end date today at midnight in another time zone; a job in draft or private (no markup, not listed); a password-protected job (no markup); the apply link with spaces; a very long description; multisite.

## 13. Privacy, security and outside connections

- Outside requests: none. No Indexing API (§6).
- Personal data: none collected. A `mailto:` address is content the owner types, shown on the page; the readme says so. No exporter or eraser is needed.
- Capabilities: the post type's own; every field saved with a nonce and `edit_post`; links sanitised with `esc_url_raw` and a scheme list; output escaped; JSON-LD through `wp_json_encode` with `JSON_HEX_TAG`.

## 14. Install, upgrade, deactivate, uninstall

- Install: registers the type and flushes rewrite rules once. Deactivate: removes the scheduled events and loses no data. Upgrade: no earlier version; re-schedule events on upgrade.
- Uninstall: removes jobs, fields, events and the option, unless "keep data" is ticked.

## 15. Open questions

1. ~~Read Google's current job posting guidelines~~ **Google's guide is read (2026-12-25), and §8 F4 now carries its required and recommended lists and the remote and salary rules.** Still open: the three competitor pages and the feature table in §4, to be read before the WordPress.org submission. *The developer.*
2. Does Google want `validThrough` as a date or date-time for a job with no end date? We print none when there is no end date. The guide's read does not settle the date-or-date-time question; it is still open. *The developer.*
3. Is the filter name enough for Schema Markup to skip JobPosting, or does it need a call from its side? *The developer, with the Schema Markup spec's owner.*

## 16. Sources

- Factory `research/performant-careers.md`: installs, ratings, review titles, the Google field list (2026-12-25).
- Google, Job posting structured data: https://developers.google.com/search/docs/appearance/structured-data/job-posting (read by the lead on 2026-12-25, recorded on issue #21; this session could not open it; see §15, 1).
- WP Job Manager reviews: https://wordpress.org/support/plugin/wp-job-manager/reviews/?filter=1
