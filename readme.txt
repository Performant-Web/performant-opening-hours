=== Performant Opening Hours ===
Tags: opening hours, business hours, holiday hours, open now, schema
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Weekly hours, holiday closures and an “open now” label that stays right behind page caches, with structured data. No outside service.

== Description ==

Performant Opening Hours is in development and not yet released.

= How to show your hours =

In the block editor, add the **Opening Hours** block. It shows the “open now” label, the weekly hours and the closures and changed hours coming up in the next 60 days, and the editor previews it with your saved hours. Two toggles in the block's settings, **Open now label** and **Upcoming closures and changed hours**, turn those parts off. The block also works in a block theme's widget areas and templates.

In the classic editor or a text widget, add the shortcode `[performant_opening_hours]` to a page, a post or a text widget. It shows the “open now” label, the weekly hours and the closures and changed hours coming up in the next 60 days.

Two attributes turn parts off:

* `label="no"` hides the “open now” label.
* `exceptions="no"` hides the upcoming closures and changed hours.
* `highlight="yes"`, `soon="yes"`, `countdown="yes"` and `until="yes"` turn on the highlighted day and the closing-soon, countdown and open-until label options. They are off by default, and only `yes` turns them on.

For example: `[performant_opening_hours label="no" exceptions="no"]` shows only the weekly hours. Any other value keeps the part. Until you enter hours, the shortcode shows nothing.

== Changelog ==

= 0.1.0 =
* In development.
* The hours table: the seven days from the site's first day of the week, times in the site's time format, and the exceptions in the next 60 days with their notes.
* The `[performant_opening_hours]` shortcode, with `label="no"` and `exceptions="no"` to hide the label or the upcoming exceptions. It works in text widgets.
* The Opening Hours block (`performant-opening-hours/hours`), with toggles for the label and the upcoming exceptions and a preview in the editor. No style file.
* The if-open block (`performant-opening-hours/if-open`): content shown only while open or only while closed, picked from the visitor's clock so it stays right behind a page cache; without JavaScript neither state shows.
* With no hours saved at all, the closed content shows once the script runs.
* Settings → Opening Hours: add dated exceptions (a date or span, Closed or hours, a note), listed under Upcoming and Past, each with Remove.
* The open-now label: a small deferred script (under 1 KB gzipped, no dependencies) compares the visitor's clock with the hours on the page, so the label stays right behind a page cache, and hides exceptions that have passed. It loads only on pages that show a label; without JavaScript the label keeps its neutral text.
* The highlighted day, closing-soon, countdown and open-until options run in a second small deferred script (under 1 KB gzipped, loaded after the open-now script), plus a 53-byte style that makes today's row bold (override `.perfhours-today`). Both load only on pages that use those options; without JavaScript the label keeps its neutral text and no row is marked.
* Settings → Opening Hours: the week (up to three ranges a day, or Closed), the time zone and the time now, the three label texts, and the structured-data and keep-data ticks. It works without JavaScript.
* Copy diagnostics: a plain-text block on the settings screen and in Site Health → Info, with the versions, the home URL's scheme and host, the theme and active plugins (names and versions), the time zone and its offset, the exception count, structured data, the first two ranges (times only) and the detected problems. It holds no emails, no notes and no URLs beyond the home URL's scheme and host.
* Accessibility: every field on the settings screen has a label, each day is a group with its name, the Closed box names its day, the refusal notice is an alert, the hours table has a (screen-reader-only) caption and the open-now label is a polite live region. No output carries an inline style, so right-to-left sites get the same structure. A refusal about one From or To field starts with that field's name, such as "Monday, To, range 2", and Remove stays on the exception's line.
