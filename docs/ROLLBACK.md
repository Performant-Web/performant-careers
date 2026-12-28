# Rolling back Performant Careers

This page says how to go back to an earlier zip of the plugin, and what the plugin leaves in the database at each step. Each claim is checked against `uninstall.php`, `src/Lifecycle.php` and `src/Expiry.php`.

## The one rule

**Deactivating keeps everything. Deleting removes every job, unless "Keep jobs when the plugin is deleted" is ticked.**

The setting is under Jobs > Settings. On a network it is per site: tick it on each site before you delete. Keep a copy of the zip you are going back to.

## Going back to an earlier zip

1. On each site, open Jobs > Settings and tick "Keep jobs when the plugin is deleted". Save.
2. Deactivate the plugin. On a network, network-deactivate it.
3. Delete the plugin, then upload the earlier zip under Plugins > Add New > Upload Plugin, and activate it.

Activating runs the activation steps again (see below).

If you skip step 1, deleting removes the jobs and their fields, and the setting itself. Those cannot be recovered from the plugin.

## What the plugin leaves in the database

| Where | What | After deactivate | After delete, keep ticked | After delete, keep not ticked |
| --- | --- | --- | --- | --- |
| `wp_posts` | Jobs (type `perfcareers_job`), with their revisions | kept | kept | removed (all statuses, including the Bin) |
| `wp_postmeta` | Every key starting `perfcareers_` (the 12 job fields) | kept | kept | removed |
| `wp_options` | `perfcareers_keep_data` (the setting) | kept | kept | removed |
| Cron | One single event `perfcareers_expire` per published job with an end date in the future | removed | removed | removed |
| `rewrite_rules` option | The `jobs/` rules, written while the plugin was active | kept | kept | kept |

Notes:

- The plugin creates no custom tables, user meta, transients, uploaded files or outside requests.
- Deactivating removes only the expiry events. Nothing is flushed, so the `rewrite_rules` option keeps the `jobs/` rules until the next permalink save or rewrite flush. Uninstall does not flush either.
- After deactivate or delete with keep ticked, the job post type is not registered. The jobs stay in the database but are not visible in the admin or on the front end until the plugin is active again.

## What deactivating stops

- The "Job list" block and the `[perfcareers_jobs]` shortcode stop working. The block prints nothing; the shortcode shows as plain text on the page.
- Job pages stop showing the details and the Apply link. Job URLs no longer show job pages.
- The JobPosting markup stops printing.
- The expiry events are removed, so nothing clears a job's cached copy at its close.

Pages that use the block or the shortcode keep that content, so they need checking after a rollback or reactivation.

## Activating again

Activation registers the job type and flushes rewrite rules, and schedules one expiry event for each published job with an end date in the future. On a network it does this for every site.

Updating the plugin also schedules the expiry events again. Updates do not delete data.

## Versions

- Version 0.1.0 has no employment-type setting on the block and no shortcode. Going back to it from a later version, check any page that used either.
- The later release adds no stored data (SPEC §9), so a rollback between those versions keeps every job and field.
