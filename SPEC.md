# SPEC: Performant Careers

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-careers` (free on WordPress.org: yes, checked 2026-12-25; recheck before submission) |
| Status | approved 2026-12-25 |
| Category | business-sites |
| Last updated | 2026-12-28 |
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
| Categories and job types | **v0.2** job types (F7); **v0.3** categories (F9) | F7, F9 |
| Visitor job submission (board) | not doing | §7 |
| Application form with stored applicants | not doing in this plugin | §6 |
| Filter the list by employment type (**v0.2**) | v0.2 | F7 |
| Job list shortcode for page builders and classic editor (**v0.2**) | v0.2 | F8 |
| Categories as a taxonomy (**v0.3**) | v0.3 | F9 |
| Tell Google when a job is published, changed or closed (Indexing API, owner's own key, off by default) (**v0.3**) | v0.3 | F10 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | careers |
| Tags (up to 5) | careers, jobs, job listing, job posting, schema |
| Other phrases for the readme | careers page, job openings, job posting schema, apply link |

Chosen from the competitors' names and the seed searches in the research (volumes not measured). NAMING rule 4 needs no suffix.

## 6. Must never

1. Store applicant data: no form, no uploads, no applicant table. Applying is a link or an email address.
2. Call any outside service unless the owner switched it on and gave their own key. The only one is Google, for F10: a token request to `oauth2.googleapis.com` (an assertion signed with the owner's key, no job or site data) and a ping to `indexing.googleapis.com` with the job's URL and the update type only (F10; DECISIONS row 136, issues #81 and #83).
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

**Not doing (v1), and why:** job categories (added in v0.3, F9), visitor-facing filters, search, visitor submissions, application forms, feeds, multiple locations per job, email reminders, translations of job fields: each adds weight the small first version doesn't need. The list is by date, newest first, with no JavaScript.

**v0.2 scope (written 2026-12-26 from the rows marked "later" in §4 and §11):**

| Capability | In v0.2 |
| --- | --- |
| **v0.2** Employment-type filter on the list: a block setting and a shortcode attribute, fixed by the page author, no visitor controls and no JavaScript. Uses the employment type already stored on each job: no new data | yes |
| **v0.2** Shortcode `[perfcareers_jobs]`, same output as the block | yes |
| **v0.2** Categories as a taxonomy | no, moved to v0.3 (F9, §17) |

Everything under "Not doing (v1)" above stays not doing in v0.2. Visitor-facing filters and search need JavaScript or extra queries and are not a "later" item.

**v0.3 scope (written 2026-12-28 from issue #43, Mike's decision, recorded in §17):**

| Capability | In v0.3 |
| --- | --- |
| **v0.3** Categories as a taxonomy `perfcareers_category` on the job type, with a category setting on the "Job list" block and the shortcode, fixed by the page author (F9). New stored terms: uninstall removes them unless "keep data" is ticked (§14) | yes |
| **v0.3** Job data (F4) is unchanged: categories are not printed in JobPosting | yes |
| **v0.3** Setting "Tell Google when a job is published, changed or closed", **off by default**, with the owner's own Google service-account key: a background ping to Google's Indexing API with the job's URL and the update type only (F10; DECISIONS row 136, issue #81). New stored data: the setting, the key (a secret) and each job's last ping result; uninstall removes them (§14) | yes |

Visitor-facing category filters, category archive pages and search stay not doing: they need JavaScript, extra queries or a public URL the decision does not ask for.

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
   - **Properties (Google's guide, read by the lead on 2026-12-25 for issue #21; page last updated 2026-09-08):** source https://developers.google.com/search/docs/appearance/structured-data/job-posting. Google's **required** properties: `datePosted`, `description`, `hiringOrganization`, `jobLocation`, `title`. **Recommended:** `applicantLocationRequirements`, `baseSalary`, `directApply`, `employmentType`, `identifier`, `jobLocationType`, `validThrough`. **Remote:** `jobLocationType` is `TELECOMMUTE` only for a fully remote job, and then `applicantLocationRequirements` names at least one eligible country (`jobLocation` is not required). **Salary:** the employer's actual base salary; `unitText` is one of HOUR, DAY, WEEK, MONTH, YEAR; a range uses `minValue` and `maxValue`. **validThrough:** ISO 8601, only when the posting has an end date. **Expired jobs:** markup must carry a past `validThrough`, or be removed; we remove it (no 404, see §7). Google also accepts a 404 or 410, which §7 rules out for us.
   - **Where `JobData\Builder` differs from Google (changed in #31):** a country is required only for a remote job (an on-site job prints `addressCountry` only when the country is set); `directApply` and `identifier` are not emitted (the apply link always leaves the page, and the SPEC has no reference field); salary was checked against the rule and is unchanged. Description keeps p, br, ul, ol, li, strong, em, h2-h4.
   - [ ] Given a job with all required fields, then the block has `@type` `JobPosting` with title, description, datePosted, hiringOrganization and a location or remote marker, and the required-fields test passes.
   - [ ] Given a job with a field missing, then no block is printed.
   - [ ] Given a description containing `</script>`, then the block is still valid JSON and does not end early (`JSON_HEX_TAG`).
   - [ ] Given a salary range with a unit, then it prints in that unit; given none, no salary prints.
5. **F5 Expiry:** an end date passes.
   - [ ] Given an end date earlier than now (site time zone), when the page loads, then it returns 200, shows "This position is closed", has no apply link and no job data, and is left out of the list.
   - [ ] Given the end date is changed to the future, then the job is open again with no other action.
   - [ ] Given no end date, then it stays open until set to draft.
   - [ ] Given a page cache, then the job's cached copy is cleared at the end date (WordPress's `clean_post_cache`, which caching plugins can act on) through a single scheduled event per job (§9). The plugin does not clear the page cache itself, and changes no job data.
6. **F6 One owner of job data:**
   - [ ] Given another plugin that prints JobPosting for our post type, when the filter `perfcareers_owns_jobposting` returns true (the default), then Schema Markup and other plugins can read it and skip; and given the filter returns false, then we print nothing.
   - [ ] Given Performant Schema Markup is active, then the page has exactly one JobPosting.
7. **F7 Filter the list by employment type (v0.2):** in the "Job list" block's sidebar, or `type="..."` on the shortcode (F8), the page author picks one employment type.
   - **Rules:** the filter is set by the author, never by the visitor; no URL parameter is read. It compares with the employment type saved by F1 (the same stored value). Everything else about the list is as F2, including the markup, the order and "No listing limit".
   - **Empty:** no jobs of that type are open: the block shows its empty text (F2). **Error:** a type that no job has (or a misspelt one) behaves as empty and never fails the page; in the editor the block shows "No job has this type." **Permission:** only a user who can edit the page can set it; the visitor sees only the result.
   - [ ] Given two open jobs of one type, one open job of another and one expired of the first type, when the block is set to the first type, then exactly the two open jobs of that type are listed, newest first.
   - [ ] Given a type no open job has, then the empty text shows and the page returns 200.
   - [ ] Given no type is set, then the list is as F2 and every open job is listed.
   - [ ] Given a URL such as `?type=other`, then the list does not change.
   - [ ] Given the filtered list, when the page loads, then no script or style of ours is added beyond F2.
8. **F8 Shortcode `[perfcareers_jobs]` (v0.2):** the same list in the classic editor, a shortcode block or a page builder.
   - **Rules:** attributes `type` (as F7) and `empty` (the empty text). It prints exactly what the block prints (one renderer, no second copy of the markup) and nothing outside the shortcode.
   - **Empty:** as F2. **Error:** an unknown attribute is ignored. **Permission:** the shortcode runs for the content's author as stored; it reads only published, open, unprotected jobs, so it exposes nothing the block does not.
   - [ ] Given `[perfcareers_jobs]` in a page, then the output equals the block's output for the same jobs.
   - [ ] Given `[perfcareers_jobs type="..."]`, then it lists as F7.
   - [ ] Given `[perfcareers_jobs empty="Nothing now."]` with no open jobs, then "Nothing now." shows in `<p class="perfcareers-list__empty">`, escaped.
   - [ ] Given a page with no shortcode, then nothing of ours loads (§6, 6).
   - [ ] Given a password-protected, draft or expired job, then the shortcode does not list it.
9. **F9 Filter the list by category (v0.3):** categories are a taxonomy `perfcareers_category` on the job type. In the "Job list" block's sidebar, or `category="..."` on the shortcode (F8), the page author picks one category.
   - **Setting up:** users who can edit jobs assign categories in the job editor; users who can manage categories create and rename them. The taxonomy is hierarchical, so a job can have several categories. It has no public archive or feed, and `show_in_rest` is on.
   - **Rules:** as F7: the author sets the category, no URL parameter is read, and the visitor sees only the result. A job matches a category only if it has that category itself (no child categories are included). Everything else about the list is as F2, including the markup, the order and "No listing limit". No category data is printed in the job data (F4).
   - **Setting list:** the block's "Category" setting offers every existing category by name, after "All categories" (no filter), including one no open job has yet, so a category set up before its first job can still be chosen.
   - **Empty:** no open job in that category: the block shows its empty text (F2). **Error:** a category that was deleted, or a misspelt slug in the shortcode, behaves as empty and never fails the page; in the editor the block shows "No job has this category."
   - [ ] Given two open jobs in category A, one open job in B and one expired job in A, when the block is set to A, then exactly the two open jobs in A are listed, newest first.
   - [ ] Given a job in categories A and B, when the block is set to B, then it is listed.
   - [ ] Given a category no open job has, then the empty text shows and the page returns 200.
   - [ ] Given no category set, then the list is as F2 and every open job is listed.
   - [ ] Given a URL such as `?category=a`, then the list does not change.
   - [ ] Given a deleted category in the block or a misspelt `category` in the shortcode, then the empty text shows and the page returns 200.
   - [ ] Given a category, then no public archive URL is registered for it (`publicly_queryable` and rewrite off).
10. **F10 Tell Google about job changes (v0.3, off by default):** Google's Indexing API is supported for job pages and gets new and closed jobs into search much faster than a crawl (DECISIONS row 136, issue #81; Mike: "off by default").
   - **Setting up:** on the type's screen, next to "Keep data", an administrator (`manage_options`) ticks "Tell Google when a job is published, changed or closed" and pastes their own Google service-account key (the JSON file Google gives). Help text says the service account must be added as an owner of the site in Google Search Console, and names what is sent (below). We ship no key and no Google project of ours. The tick does nothing until a valid key is saved; the screen says "Add your Google key to start."
   - **The key is a secret** (STANDARDS §3, 6): saved in an option with autoload off, not in REST, never printed again after saving (the screen says "A key is saved." with a "Remove key" checkbox), never in a log, an error message, the job's screen or any diagnostics. On save it is checked: valid JSON of `"type": "service_account"` with `client_email` and `private_key`, and the private key opens with OpenSSL; otherwise it is not saved and the screen says why (without echoing the key). Without the PHP OpenSSL extension the setting is disabled and says so.
   - **When it pings:** a published job is saved for the first time or changed → `URL_UPDATED`. The job closes (end date passed, F5) or is password-protected, so its page stays up (200) without job data → `URL_UPDATED`, so Google re-reads it and drops the posting. The job leaves `publish` (draft, private, trash, deleted) → `URL_DELETED`. Nothing else pings: not autosaves, revisions, other post types, or a job saved while the setting is off.
   - **Saving never waits:** the save schedules one single cron event for that job (`perfcareers_indexing_ping`, args: the post ID); if one is already pending for the job, no second one is added. The event works out the update type from the job's state when it runs, so several quick edits make one ping. The setting turned off, or the key removed, clears pending events.
   - **What leaves the site:** to `indexing.googleapis.com`, only `{"url": "<the job's permalink>", "type": "URL_UPDATED" | "URL_DELETED"}`. To get the access token Google requires, one request to `oauth2.googleapis.com` with an assertion signed by the owner's key (the service account's email, the Indexing API scope, issue and expiry times): no job or site data. The token is not stored. Requests use `wp_safe_remote_post` with a 10-second timeout and are sent only to those two hosts.
   - **Errors:** each ping's result (time, update type, and "Sent" or the HTTP status with Google's short message, or "Could not reach Google") is kept on the job and shown on the job's screen to users who can edit it. A failure is not retried in a loop: the next save of the job pings again. A failed ping never blocks saving, publishing or the job page.
   - [ ] Given a fresh install, then the setting is off and no job save sends any request.
   - [ ] Given the setting on and a valid key, when a job is published, then one event is scheduled, the save makes no outside request, and the event sends exactly the job's URL with `URL_UPDATED`.
   - [ ] Given a job that expires (F5), then the ping is `URL_UPDATED`; given a job moved to trash or draft, then the ping is `URL_DELETED`.
   - [ ] Given three saves of the job before the event runs, then one ping is sent.
   - [ ] Given an invalid key, then it is not saved and the message does not contain the pasted text.
   - [ ] Given a saved key, then neither the settings screen, the job screen, REST, `debug.log` nor any error message contains it.
   - [ ] Given Google answers 403 or 429, or does not answer, then the job saves, the job's screen shows the failure, and no further request is made until the next save.
   - [ ] Given any front-end page, then no outside request is made.

## 9. Design

- **Components** (9): `Lifecycle` (activation, uninstall, multisite), `PostType` (type and fields), `Fields` (sanitising and validating), `Expiry` (open or closed, the scheduled event), `ListBlock`, `Templates` (single page and the theme override), `JobData\Builder` (the array), `JobData\Printer` (the block and the filter), `Admin\Notice` (editor message on missing fields).
- **Added in v0.2:** `ListShortcode` (registers `[perfcareers_jobs]` and hands its attributes to `ListBlock`'s renderer; no markup of its own). `ListBlock` gains the employment-type attribute (F7). Component count after v0.2: 10. No new stored data, so the table below and uninstall (§14) are unchanged.
- **Added in v0.3:** `PostType` registers the category taxonomy `perfcareers_category` on the job type (F9); no new component, so the count stays 10. `ListBlock` gains the category attribute and `ListShortcode` its `category` attribute (F9), both through the one renderer. New stored data: the category terms and their links to jobs; the table below and uninstall (§14) change for it.
- **Added in v0.3 for F10:** `Indexing\Settings` (the setting and the key field on the type's screen: capability, nonce, key check, masking), `Indexing\Client` (signs the token request with the owner's key and sends one ping; knows only the two Google hosts) and `Indexing\Notifier` (watches job status changes, schedules the single event, runs it through `Client`, records the result on the job). Component count after v0.3: 13.

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Jobs | `wp_posts`, type `perfcareers_job` | none | yes (unless "keep data") |
| Job fields | post meta `perfcareers_*` | none | yes |
| Scheduled event per job | cron `perfcareers_expire` | none | yes |
| Categories (**v0.3**) | taxonomy `perfcareers_category`: terms and their links to jobs | none | yes (unless "keep data") |
| Keep data on uninstall | option `perfcareers_keep_data` | off | yes |
| Tell Google (**v0.3**, F10) | option `perfcareers_indexing_enabled` | off | yes |
| Google service-account key (**v0.3**, F10; a secret) | option `perfcareers_indexing_key`, autoload off, not in REST | none | yes, always, even with "keep data" |
| Last ping result per job (**v0.3**, F10) | post meta `perfcareers_indexing_status` | none | yes (with the job) |
| Pending ping per job (**v0.3**, F10) | cron `perfcareers_indexing_ping`, single event | none | yes |

- **Hooks and REST:** the type is `show_in_rest`, so the block editor and the standard REST routes work; no custom routes. Filters: `perfcareers_owns_jobposting`, `perfcareers_jobposting( array $data, WP_Post $post )`, `perfcareers_capability`.
- **Admin UI:** the type's own menu; one meta box or sidebar panel for the fields; one setting, "Keep data", on the type's screen; from v0.3 a Categories screen under the same menu (F9, the taxonomy's own admin list). Empty state: "No jobs yet. Add one."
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
| `ListBlock` (**v0.2**: type filter) | F7 | editor, visitor |
| `ListShortcode` (**v0.2**) | F8 | editor, visitor |
| `PostType` (**v0.3**: the category taxonomy) | F9 | editor, administrator |
| `ListBlock`, `ListShortcode` (**v0.3**: category setting) | F9 | editor, visitor |
| `Indexing\Settings` (**v0.3**) | F10 | administrator |
| `Indexing\Notifier`, `Indexing\Client` (**v0.3**) | F10 | editor (job screen), cron |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page with no job content (active vs inactive) | +0 queries, 0 bytes of our code | QUALITY.md §5 PR gate |
| Careers page with the list block (50 open jobs) | ≤ 2 queries of ours (one for the jobs, meta primed together), no script | query-count test |
| Single job page | ≤ 1 query of ours beyond the post, ≤ 4 KB of job data | test on the page |
| Admin | no extra queries off our own screens | test |
| Background work | one single event per job with an end date; no recurring job | test |
| **v0.2** Careers page with a filtered block or the shortcode (50 open jobs) | same as the block above: ≤ 2 queries of ours, no script, no style; the filter is part of the one jobs query | query-count test |
| **v0.2** Page with no shortcode and no block | +0 queries, 0 bytes of our code (registering the shortcode loads nothing on the page) | QUALITY.md §5 PR gate |
| **v0.3** Careers page with a category-filtered block or the shortcode (50 open jobs) | same as the block above: ≤ 2 queries of ours, no script, no style; the category filter is a tax query inside the one jobs query, and no category terms are loaded for the list | query-count test |
| **v0.3** Indexing ping (F10) | setting off: +0 queries, nothing scheduled. On: saving a job adds one cron row at most and no outside request; the event makes at most two requests (token, ping), 10-second timeout each; front end: +0 queries, no request | test with `pre_http_request` |

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md`.
- Runs alongside: SEO plugins (job data is ours only, F6), page builders (the list is a block; shortcode later), caching plugins (F5).
- Multisite: per-site; activation on a network is allowed, data per site, uninstall loops sites.
- Block and classic editor: fields are post meta in a panel that works in both; the list is a block only.
- WooCommerce: not used.
- **v0.2:** the shortcode is how the list works in the classic editor and in page builders that have no block (§11 above said "shortcode later"). It prints no JavaScript.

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
| F7 (v0.2) | PHPUnit `ListFilterTest`: two types, expired, none set, unknown type, `?type=` ignored | only open jobs of the set type, newest first |
| F7 (v0.2) | e2e: filtered block, empty state | as the criteria; status 200; no script |
| F8 (v0.2) | PHPUnit `ListShortcodeTest`: output equals the block's; `type`, `empty` (escaped), unknown attribute | same markup; escaped |
| F8 (v0.2) | PHPUnit: draft, private, password-protected, expired jobs | none listed |
| F7, F8 (v0.2) | query-count test: 50 jobs, filtered, and the shortcode | ≤ 2 queries of ours |
| §6, 6 (v0.2) | e2e: page without the shortcode or block | no script or style of ours |
| F9 (v0.3) | PHPUnit `ListCategoryTest`: job in two categories, expired, category with no open job, deleted or unknown slug, none set, `?category=` ignored; the shortcode's `category` equals the block's | only open jobs in the set category, newest first; same markup |
| F9 (v0.3) | PHPUnit `CategoryTest`: taxonomy registered for the type, `show_in_rest` on, no public archive | as F9 |
| F9 (v0.3) | e2e: category-filtered block, empty state | as the criteria; status 200; no script |
| F7, F8, F9 (v0.3) | query-count test: 50 jobs with the category filter, and the shortcode | ≤ 2 queries of ours |
| §14, F9 (v0.3) | uninstall leftover scan, with and without "keep data" | terms and links gone, or kept as the option says |
| F10 (v0.3) | PHPUnit `IndexingNotifierTest`: setting off; first publish, edit, expiry (F5), password, draft, trash, delete; autosave and revision; three saves before the event; setting turned off with an event pending | off: no event and no request; otherwise one event per job, the update type as F10, no request during the save |
| F10 (v0.3) | PHPUnit `IndexingClientTest` with `pre_http_request`: the requests made; 200, 403, 429, timeout | only the two Google hosts; the ping body is exactly the URL and type; the result is recorded on the job; no retry, no exception |
| F10 (v0.3) | PHPUnit `IndexingSettingsTest`: no capability, bad nonce, invalid JSON, wrong `type`, a key OpenSSL can't read, a valid key, "Remove key" | only `manage_options` with a nonce saves; invalid keys are refused with a message that holds no key text; the option is autoload off and not in REST |
| F10, §6 (v0.3) | PHPUnit: the saved key's private part searched for in the settings and job screens' HTML, REST responses, error messages and `debug.log` | not found |
| F10 (v0.3) | e2e: the setting is off on a fresh site; after saving a key the screen shows "A key is saved." and not the key; a job with a failed ping shows the failure | as the criteria |
| F10, §10 (v0.3) | `pre_http_request` on the home page, the careers page and a job page, setting on | no outside request |
| §14, F10 (v0.3) | uninstall leftover scan, with and without "keep data" | the key gone in both; the setting, meta and events gone as the table in §9 says |

Edge cases: end date today at midnight in another time zone; a job in draft or private (no markup, not listed); a password-protected job (no markup); the apply link with spaces; a very long description; multisite.

## 13. Privacy, security and outside connections

- Outside requests: none unless the owner turns on F10 (**v0.3**, off by default) and saves their own Google service-account key. Then, only in a background event after a job changes: one token request to `oauth2.googleapis.com` (an assertion signed by the owner's key; no job or site data) and one request to `indexing.googleapis.com` with the job's URL and the update type. Nothing else, nowhere else (§6, 2; DECISIONS row 136). The readme's privacy section names Google, both hosts, what is sent, when, and that it is off by default and uses the owner's own key (factory `legal/README.md`).
- Secrets: the Google key is stored as STANDARDS §3, 6 says (autoload off, never printed, masked) and never appears in logs or diagnostics (F10).
- Personal data: none collected. A `mailto:` address is content the owner types, shown on the page; the readme says so. No exporter or eraser is needed.
- Capabilities: the post type's own; every field saved with a nonce and `edit_post`; links sanitised with `esc_url_raw` and a scheme list; output escaped; JSON-LD through `wp_json_encode` with `JSON_HEX_TAG`.

## 14. Install, upgrade, deactivate, uninstall

- Install: registers the type and flushes rewrite rules once. Deactivate: removes the scheduled events and loses no data. Upgrade: no earlier version; re-schedule events on upgrade.
- Uninstall: removes jobs, fields, events and the option, unless "keep data" is ticked. **v0.3:** also removes the category terms and their links to jobs (taxonomy `perfcareers_category`), under the same rule. **v0.3 (F10):** removes `perfcareers_indexing_enabled` and the job meta `perfcareers_indexing_status` under the same rule, and always removes the key `perfcareers_indexing_key` and pending `perfcareers_indexing_ping` events, even with "keep data" (a secret is not left behind; events go as `perfcareers_expire` events do, issue #88). Deactivate clears pending ping events and sends nothing.

## 15. Open questions

1. ~~Read Google's current job posting guidelines~~ **Google's guide is read (2026-12-25), and §8 F4 now carries its required and recommended lists and the remote and salary rules.** Still open: the three competitor pages and the feature table in §4, to be read before the WordPress.org submission. *The developer.*
2. ~~Does Google want `validThrough` as a date or date-time for a job with no end date?~~ **`validThrough` is printed only when the job has an end date, as ISO 8601; a job with no end date prints none** (the lead's Decision on #21).
3. Is the filter name enough for Schema Markup to skip JobPosting, or does it need a call from its side? *The developer, with the Schema Markup spec's owner.*
4. ~~**v0.2:** Which employment-type values does F1 store, and does F7's block setting offer a fixed list or the types the open jobs have?~~ **F1 stores one of eight values (`Fields::EMPLOYMENT_TYPES`: `FULL_TIME`, `PART_TIME`, `CONTRACTOR`, `TEMPORARY`, `INTERN`, `VOLUNTEER`, `PER_DIEM`, `OTHER`). F7's "Employment type" setting offers that fixed list, labelled with the words the job page shows, after "All types" (no filter); not the types the open jobs have, which would need a query in the editor and hide a type set up before its first job. The value is trimmed and upper-cased before the check, so `full_time` matches** (the planner's Decision on #40).
5. **v0.2:** Should the shortcode's `type` accept several types? Not in v0.2 (one type); ask the first users. *The lead.*

## 16. Sources

- Factory `research/performant-careers.md`: installs, ratings, review titles, the Google field list (2026-12-25).
- Google, Job posting structured data: https://developers.google.com/search/docs/appearance/structured-data/job-posting (read by the lead on 2026-12-25, recorded on issue #21; this session could not open it; see §15, 1).
- WP Job Manager reviews: https://wordpress.org/support/plugin/wp-job-manager/reviews/?filter=1

## 17. Held items: decisions record

Written 2026-12-26 (issue #38). Each was a "later" item that the rules for v0.2 kept out until Mike decided.

- **Categories as a taxonomy** (§4 "Categories and job types"): **decided 2026-12-28 (issue #43), yes, after v0.2 ships.** Built as F9 (v0.3): one taxonomy `perfcareers_category` on the job type, `show_in_rest`, no public archive; the Job list block and shortcode get a category setting; uninstall removes its terms unless "keep data" is ticked (§14). Nothing is built until the v0.3 build issues are filed.
- **Google Indexing API ping** (§6, 2): **decided 2026-12-28 (issue #81, DECISIONS row 136), yes, off by default** (Mike: "off by default"). Row 136: an outside request is fine when the service is a core, disclosed part of what the plugin does and the owner chose it. The old rule "Call Google's Indexing API or any outside service" is reworded in §6. Built as F10 (v0.3): the owner's own service-account key, stored as a secret; only the job's URL and the update type go to Google; saving never waits. Nothing is built until the v0.3 build issues are filed.
