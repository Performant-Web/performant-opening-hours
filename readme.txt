=== Performant Opening Hours ===
Contributors: performantweb
Tags: opening hours, business hours, holiday hours, open now, schema
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Weekly hours, holiday closures and an “open now” label that stays right behind page caches, with structured data. No outside service.

== Description ==

Performant Opening Hours shows your weekly hours, the dated closures and changed hours you enter, and an “open now” label. The label is worked out in the visitor's browser from the site's time zone, so it stays right when the page comes from a cache. The plugin makes no requests to other sites and keeps no personal data.

= How to show your hours =

Enter your hours first, under **Settings → Opening Hours**. Until a day has hours, or an upcoming exception has hours, the block and shortcode show nothing.

In the block editor, add the **Opening Hours** block. It shows the “open now” label, the weekly hours and the closures and changed hours coming up in the next 60 days. The editor previews it with your saved hours. The block's settings have six toggles:

* **Open now label** and **Upcoming closures and changed hours** turn those parts off.
* **Highlight today**, **Closing soon and opening soon**, **Countdown** and **Open until and Opens** turn on the options described below. They are off by default.

In the classic editor or a text widget, add the shortcode `[performant_opening_hours]` to a page, a post or a text widget. It shows the same parts.

The shortcode takes these attributes:

* `label="no"` hides the “open now” label.
* `exceptions="no"` hides the upcoming closures and changed hours.
* `highlight="yes"` marks today's row in the hours table in bold.
* `soon="yes"` adds “Closing soon” and “Opening soon” messages.
* `countdown="yes"` adds a countdown such as “Closes in 12 min”.
* `until="yes"` adds “Open until 17:00” and “Opens 09:00” text for the day.

Any value other than `no` keeps a part shown. Only `yes` turns on one of the four options, so a typing mistake leaves the output as it was.

For example: `[performant_opening_hours label="no" exceptions="no"]` shows only the weekly hours.

= Show content only when open, or only when closed =

The **Opening Hours: show when** block, and the shortcode `[performant_opening_hours_if state="open"]` or `[performant_opening_hours_if state="closed"]`, show their content only while the business is open, or only while it is closed. The visitor's browser decides which state applies, so this also works behind a page cache. Without JavaScript neither state shows. Before you enter any hours, the “closed” content shows once the script runs.

= Business address and structured data =

Settings → Opening Hours can add the business's address and print structured data (schema.org LocalBusiness with its opening hours) in the page footer. It is off by default. It prints only when the owner turns it on, the street, town and country are filled in, and a page on the site shows the hours. The business name is the site's title. Nothing is sent anywhere; the address is only printed in that data. An SEO or schema plugin that also prints a LocalBusiness can take over; the plugin then prints nothing.

= Time zone =

Hours are in the site's time zone, shown on the settings screen. Choose a city rather than a UTC offset so that daylight saving changes are followed.

= Copy diagnostics =

Settings → Opening Hours, and Site Health → Info, have a Copy diagnostics block for a support request. It lists the plugin, WordPress, PHP and server versions, the active theme and plugins with their versions, the time zone, the number of exceptions, whether structured data is on, the first two ranges of the week (day and times) and any problems found. It holds no email addresses, no notes and no URLs other than the home URL's scheme and host.

= Uninstall =

Deleting the plugin removes its settings from the site unless **Keep the hours and settings when the plugin is deleted** is ticked on the settings screen. On a network, each site is handled on its own. Deactivating the plugin deletes nothing. While it is inactive the block and the shortcodes do not work: the shortcodes show as plain text on the page, and the label and structured data are not printed.

== External services ==

Performant Opening Hours connects to no outside service. It sends no data off your site, loads no fonts, scripts or styles from other sites, and has no telemetry.

== Changelog ==

= 0.1.0 =
* First release.
* Weekly hours: up to three ranges a day, days marked Closed, overnight ranges and 24-hour days, in the site's time format, starting from the site's first day of the week.
* Dated exceptions: a single date or a span of dates, Closed or changed hours, and an optional note of up to 120 characters. Up to 200 exceptions. Upcoming and past ones are listed separately, each with a Remove button. Nothing is removed unless you press it.
* The hours table shows the closures and changed hours coming up in the next 60 days.
* The Opening Hours block, with toggles for the open-now label, the upcoming closures and changed hours, the highlighted day, the closing-soon messages, the countdown and the open-until text. The block's preview in the editor shows your saved hours.
* The `[performant_opening_hours]` shortcode, with attributes that hide the label or the upcoming closures, and turn on the highlighted day, closing-soon messages, countdown and open-until text. It works in text widgets.
* The open-now label, which is worked out in the visitor's browser from the site's time zone, so it stays right behind a page cache. Without JavaScript the label shows neutral text. The list of closures leaves out the ones that have already ended.
* The show-when block and shortcode: content shown only while open or only while closed.
* Settings → Opening Hours: the week, the exceptions, the time zone and the current time, the label texts (you can change the wording of each state and the closing-soon window), the optional business address, the structured-data tick and the keep-data tick. It works without JavaScript.
* Structured data (LocalBusiness with its opening hours), off by default, printed once per page in the footer.
* Copy diagnostics, on the settings screen and in Site Health → Info, for support requests. It holds no email addresses, notes or URLs beyond the home URL's scheme and host.
* Accessibility: every field has a label, each day is a group with its name, the Closed box names its day, error messages are announced and name the field they are about, and the hours table has a screen-reader caption. The open-now label is announced as it changes.
* The hours table and the open-now label carry no inline styles, so right-to-left sites get the same layout.
