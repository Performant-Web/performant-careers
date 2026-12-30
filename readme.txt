=== Performant Careers ===
Contributors: performantweb
Tags: careers, jobs, job listing, job posting, schema
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A careers page with your openings, an apply link, and job data Google accepts. Closed jobs drop their markup. No applicant data stored.

== Description ==

Performant Careers is in development and not yet released.

Add the "Job list" block to any page to list your open jobs, newest first, each linking to its page. It has no listing limit and loads no script or stylesheet of ours: plain classes (`perfcareers-list`, `perfcareers-list__item`, `perfcareers-list__place`, `perfcareers-list__empty`) your theme can style.

Each job page shows the job's details and an Apply link, with plain classes your theme can style and no script or stylesheet of ours. A theme with its own `single-perfcareers_job.php` (or a block template of that name) is used instead; it can print the details with `Performant\Careers\Templates::details( $post )`.

== Frequently Asked Questions ==

= Another SEO plugin prints job data too =

Performant Careers prints one JobPosting block on an open job page. Two filters let other plugins work with it:

* `perfcareers_owns_jobposting` (default `true`): return `false` on a job to print no block there and leave JobPosting to the other plugin.
* `perfcareers_jobposting` (`$data`, `$post`): change the JobPosting array before it is printed. Return an array; anything else prints nothing.

= How do I show the job list in the classic editor or a page builder? =

Add the shortcode `[perfcareers_jobs]` where you want the list. It shows the same list as the "Job list" block. Three optional attributes:

* `type="FULL_TIME"`: only open jobs of one employment type. Use one of `FULL_TIME`, `PART_TIME`, `CONTRACTOR`, `TEMPORARY`, `INTERN`, `VOLUNTEER`, `PER_DIEM` or `OTHER`. Any other value shows the empty text.
* `category="engineering"`: only open jobs in one category, by its slug (Jobs > Categories). Jobs only in a sub-category are not listed. A slug that doesn't exist shows the empty text.
* `empty="…"`: the text shown when no job is open. Leave it out for "No open positions."

= How do I tell Google about new and closed jobs? =

In Google Search Console, add your Google service account as an owner of your site. Then, under Jobs > Settings, tick "Tell Google when a job is published, changed or closed" and save the service account's JSON key. From then on, each time a job is published, changed or closed, the plugin tells Google in the background, so new jobs show up in search sooner and closed ones drop out. It is off by default: nothing is sent to Google until you turn it on and save your own key.

= What happens when I delete the plugin? =

Deleting the plugin removes every job (published, draft and in the Bin) with its fields, the job categories and their links to jobs, the scheduled events and the plugin's setting. To keep your jobs, tick "Keep jobs when the plugin is deleted" under Jobs > Settings first; the jobs and their categories stay and only the scheduled events are removed then. On a network, each site follows its own setting.

== Privacy ==

Performant Careers stores no applicant data. When a job's apply link is a `mailto:` address, that address is shown as text on the job page. Nothing leaves your site unless you turn on "Tell Google when a job is published, changed or closed" (off by default); see External services.

== External services ==

Google Indexing API (optional, off by default). If an administrator turns on "Tell Google when a job is published, changed or closed" and saves their own Google service-account key, then each time a job is published, changed, closed or removed, the site, in the background:

1. asks `oauth2.googleapis.com` for a short-lived access token, sending an assertion signed with your key (the service account's email, the Indexing API scope and the time; no job or site data);
2. sends `indexing.googleapis.com` the job's web address and whether it was updated or removed.

Nothing else is sent. Google's terms: https://developers.google.com/terms and privacy policy: https://policies.google.com/privacy.

== Changelog ==

= Unreleased =
* Fixed: a key Google refuses now shows its error on Jobs > Settings; before, the page printed no settings notices.
* "Tell Google when a job is published, changed or closed" (Jobs > Settings, off by default): with your own Google service-account key, the site tells Google's Indexing API in the background when a job is published, changed, closed or removed. The readme's Privacy and External services sections say what is sent and when.
* Added the Google Indexing client: with "Tell Google" on and your own key, it gets a one-time token from oauth2.googleapis.com and sends one ping to indexing.googleapis.com with the job's URL and type. It makes no other requests.
* The Job details panel shows each job's last Google ping, in plain words: when Google was told, or why it did not accept it (with the HTTP code and Google's message) or could not be reached. It is shown only to people who can edit the job, and nothing shows for a job never pinged.
* Deleting the plugin always removes the Google Indexing API key and any pending Google pings, even with "Keep jobs when the plugin is deleted" ticked; the "Tell Google" setting and each job's last ping result go unless it is ticked. Deactivating clears pending pings, sends nothing and keeps the key and the setting.
* Deleting the plugin also removes the job categories and their links to jobs, unless "Keep jobs when the plugin is deleted" is ticked (each site on a network follows its own setting).
* The `[perfcareers_jobs]` shortcode takes a `category` attribute (a category's slug) and lists only the open jobs in that category, as the "Job list" block does. It combines with `type` and `empty`; a slug that doesn't exist shows the empty text.
* Jobs can be sorted into categories (Jobs > Categories). Editors pick them in the job editor and the Jobs list shows a Categories column; users who can manage categories create and rename them. Categories have no public pages and are not added to the job data.
* The "Job list" block can show one category only: pick it under "Category" in the block's settings ("All categories" is the default). Only open jobs that have that category themselves are listed (not those only in a sub-category), and it combines with the employment type. With none open, or a category that no longer exists, the block shows its empty text. Visitors can't change it, and still no script or stylesheet of ours loads.
* The "Job list" block can show one employment type only: pick it under "Employment type" in the block's settings ("All types" is the default). Jobs of other types, and closed jobs, are not listed; with none of that type open, the block shows its empty text. Visitors can't change it, and still no script or stylesheet of ours loads.
* The `[perfcareers_jobs]` shortcode shows the same list in the classic editor and page builders, with optional `type` (one employment type) and `empty` (the empty text) attributes. It loads nothing on pages that don't use it.

= 0.1.0 =
* Deleting the plugin removes jobs, their fields, events and the setting, unless "Keep jobs when the plugin is deleted" is ticked under Jobs > Settings.
* Activation flushes rewrite rules (every site on a network activation); deactivation clears scheduled events and keeps all data.
* A job with a closing date stays open through that day (site time zone) and closes at the next midnight. One scheduled event per job clears that job's cached copy at the close, so caching plugins that listen for it can drop the open page; no job data changes.
* Job pages show the organisation, location, employment type, salary and, while the job is open, the last day to apply, then an Apply link (with the address as text for an email link). After the closing date the page still loads and says "This position is closed", with no Apply link. A theme's own single job template is used instead when it has one.
* An open job page prints one schema.org JobPosting block (`application/ld+json`). Closed, draft, private and password-protected jobs, and jobs missing a required field, print none. Filters `perfcareers_owns_jobposting` and `perfcareers_jobposting` are documented in the FAQ.
* The "Job details" panel on a job says which required field stops the job data printing (for example "Job data not printed: add a location or mark remote"). The job still publishes; the message is shown only to editors in that panel, for drafts and published jobs.
* The "Job list" block lists every open job, newest first: the linked title, then "Remote" or the location. With no open jobs it shows "No open positions." (editable in the block's settings). Server-rendered, with no script or stylesheet of ours on the page.
