# SPEC: Performant Opening Hours

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-opening-hours` (free on WordPress.org: yes, checked 2026-12-25; recheck before the repo is created) |
| Status | approved 2026-12-25 |
| Category | business-sites |
| Last updated | 2026-12-25 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-opening-hours.md` |
| Prefix | `perfhours_` (options, hooks, functions); namespace `Performant\OpeningHours`; block `performant-opening-hours/hours` |

## 1. One-liner

Weekly hours, holiday closures and an “open now” label that stays right behind page caches, with structured data. No outside service.

## 2. The problem and who has it

A shop, showroom or office needs to show when it is open, including the days it is closed or different, and to say "open now" without the label going stale in a cached page. Wrong hours cost customers who drive to a closed door; a stale label is worse than none.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Site owner | Enter weekly hours and a few holidays once; show them on any page | Right in a minute; the label is right at midnight and on a cached page |
| Developer or agency | Hours that other code can read, and valid structured data | One function and one filter; no duplicate schema |
| Visitor | See whether the business is open now | A clear label, never a wrong one |

## 3. Evidence: the pains we fix

Titles of 1–2★ reviews read 2026-12-25 (bodies not read). The two best-liked hours plugins have almost no low-star reviews to learn from, so P4 and P5 come from how cached pages and time zones fail, and are tested for that reason.

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | "Doesn't work" (4 of 9 titles for one store-hours plugin; 8 of 13 for a store-vacation plugin) | [Open Close Store reviews](https://wordpress.org/support/plugin/woc-open-close/reviews/?filter=1), [Store Vacation Lite reviews](https://wordpress.org/support/plugin/woo-store-vacation/reviews/?filter=1) | One job, small, every flow in §8 has a test; it never closes a store |
| P2 | "Useless unless you pay for the 'pro' version" | [Open Close Store reviews](https://wordpress.org/support/plugin/woc-open-close/reviews/?filter=1) | Weekly hours, exceptions, label, block, shortcode and structured data are all free (§7) |
| P3 | "Doesn't work with a theme" (2 titles); upgrade or review nags (2) | [Store Vacation Lite reviews](https://wordpress.org/support/plugin/woo-store-vacation/reviews/?filter=1) | Block and shortcode render plain markup that takes the theme's styles; no nags (STANDARDS N1) |
| P4 | The open-now status is sometimes wrong when the time zone is wrong (a competitor's own FAQ answers it) | [We're Open! FAQ](https://wordpress.org/plugins/opening-hours/#faq) | Always the site's time zone; the Settings screen shows it and the time now, with a link to fix it (F1) |
| P5 | An "open now" label stays wrong inside a cached page | [We're Open! description](https://wordpress.org/plugins/opening-hours/) (it names the same problem) | The label is decided in the browser from precomputed intervals; neutral text without JavaScript (F4) |

## 4. Competitors and our angle

Public facts, read 2026-12-25 (WordPress.org API and plugin pages; install counts are lower bounds).

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Business Hours Indicator](https://wordpress.org/plugins/business-hours-indicator/) | 7,000+ | 2026-11-04 | 98% (60 ratings; 1 is 1–2★) | Block and shortcodes, special dates, vacations, open or closed content, highlight of the current day, a developer API | Free version is limited to 3 locations; its page lists a Pro version |
| [Five Star Business Profile and Schema](https://wordpress.org/plugins/business-profile/) | 6,000+ | 2026-12-22 | 96% (52; 1 is 1–2★) | Hours inside a wider business profile with schema | Hours are one part of a bigger plugin |
| [We're Open!](https://wordpress.org/plugins/opening-hours/) | 5,000+ | 2026-11-12 | 100% (45) | Hours, special hours, refresh of the status in the browser, conditional shortcodes, optional sync with a Google listing (needs an API key) | Needs settings before anything shows; the status is wrong if the time zone is not set |
| [Open Close Store for WooCommerce](https://wordpress.org/plugins/woc-open-close/) | 600+ | 2026-12-18 | 68% (41; 16 are 1–2★) | Closes a store by hours | See P1 and P2 |

**Our angle in one sentence:** the small, whole, well-built hours plugin: weekly hours, holidays, a label that is right behind a cache, and structured data that other plugins can read, with nothing to pay for and nothing sent anywhere.

**Parity with the closest competitor's free version** (Business Hours Indicator, read 2026-12-25 from its WordPress.org description; We're Open! read the same day).

| Their free version | Ours (v0.1 / later / not doing) | Where |
| --- | --- | --- |
| Shortcode to display business hours | v0.1 | F3 |
| Block to display hours | v0.1 | F3 |
| Shortcode and block for open or closed now | v0.1 (the label) | F4 |
| Show content only when open, or only when closed (shortcode or block) | later: v0.1 has the label, not conditional content | §7 |
| Choose a time zone | not doing: the site's time zone is the only one, so two plugins cannot disagree; the screen links to the setting | F1 |
| 12 or 24 hour display | v0.1: follows the site's time format | F3 |
| Special dates and holiday hours | v0.1 | F2 |
| Vacation hours | v0.1: an exception can span dates | F2 |
| Highlight the current day | later (needs the visitor's day; the label does not) | §7 |
| "Almost opening or closing" message; countdown | later | §7 |
| Widgets | not doing: the block works in widget areas of block themes, and the shortcode in text widgets | F3 |
| Up to 3 locations | later (with Dealer Locator); v0.1 has one set of hours | §7 |
| Developer API | v0.1: functions and filters | F5 |
| Structured data | v0.1 | F5 |
| Many translations | v0.1: all strings translatable | §11 |
| Closing a store by hours (Open Close Store) | not doing (a different job; see §6) | §6 |
| Sync from a Google listing (We're Open!) | not doing: an outside service | §6 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | opening hours |
| Tags (up to 5) | opening hours, business hours, holiday hours, open now, schema |
| Other phrases for the readme | store hours, closed on holidays, open now label, cache-safe, openingHoursSpecification |

How these were chosen: the competitors' names and the four searches run 2026-12-25 ("opening hours", "business hours", "holiday hours closed", "store hours woocommerce"). Search volumes were not measured.

## 6. Must never

1. Call another site or service: no Google listing sync, no geocoding, no fonts or scripts from outside (STANDARDS N4). **[test: zero outbound requests on every page and admin action]**
2. Ship a country or region holiday list. The owner types the dates. **[test: no holiday data in the package]**
3. Close a store, hide products, block checkout or change anything but its own output.
4. Print a label from the server's clock. Without JavaScript the label shows the neutral text only. **[test: no-JavaScript page has no "Open now" or "Closed now"]**
5. Use any time zone but the site's (`wp_timezone()`), or change a PHP or WordPress time zone setting.
6. Print structured data unless the owner turned it on, or print a second copy when another source has taken it over (F5). **[test]**
7. Add a menu except one submenu under Settings, a dashboard widget, an admin-bar item or a notice outside its own screen (STANDARDS N1 to N3).
8. Delete an exception or any entered hours without the owner's action. Past exceptions stay until removed.

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Weekly hours: up to 3 ranges a day, closed days, overnight ranges, 24-hour days | yes |
| Dated exceptions: one date or a span, closed or different hours, an optional note | yes |
| Block, shortcode and a plain PHP function for the hours table | yes |
| Open-now label that survives page caching | yes |
| `openingHoursSpecification` data, readable by other plugins; optional printed JSON-LD | yes |
| Several locations; conditional content; highlight of the current day; countdown or "closes in" text; per-day "until 17:00" text | later |
| Imports from other hours plugins; event calendars; WooCommerce order cut-offs | later |

**Not doing (v1), and why:** a holiday list (yearly upkeep and wrong in every region); closing a store (another job, a risk to orders); a Google sync (an outside service, a key to keep); widgets (blocks and shortcodes cover them); any time zone but the site's (two places to be wrong).

## 8. User flows and acceptance criteria

Times in examples are the site's time zone. "Now" is the moment the visitor's browser reads.

1. **F1 Enter the weekly hours.** Settings → Opening Hours: for each day, three optional From/To fields and a "Closed" tick; the screen shows the site's time zone and the current time in it, with a link to Settings → General.
   - [ ] Given a fresh install, when the screen opens, then every day is closed and the screen says so; nothing prints on the site.
   - [ ] Given Monday 09:00–12:00 and 13:00–17:00 saved, when the screen reloads, then both ranges show.
   - [ ] Given a To earlier than or equal to the From, when saved, then it is an overnight range (22:00–02:00 ends at 02:00 the next day) except `00:00–00:00` which is refused with a message ("Use 00:00 to 24:00 for a full day").
   - [ ] Given two ranges on one day that overlap, when saved, then the save is refused naming the day and nothing is changed.
   - [ ] Given a value that is not `HH:MM` (or 24:00 as a To), when saved, then it is refused with the field named.
   - [ ] Given a user without `manage_options`, or a missing or wrong nonce, when the form posts, then nothing changes.
   - [ ] Given the site time zone is a UTC offset such as `UTC+5:30` rather than a city, when the screen opens, then it says a city is better for daylight saving, and everything still works.

2. **F2 Dated exceptions.** On the same screen: add an exception with a date or a date span, "Closed" or hours (up to 3 ranges), and a note. The list shows upcoming ones first and past ones under "Past", each with Remove.
   - [ ] Given an exception for 2026-12-25 marked closed, when the hours for that date are asked, then there are no ranges, whatever the weekly hours say.
   - [ ] Given an exception for 2026-12-24 with 09:00–13:00, when asked, then only that range applies.
   - [ ] Given a span 2027-01-02 to 2027-01-09, when any date inside is asked, then the exception applies; the first and last dates are included.
   - [ ] Given two exceptions that share a date, when the second is added, then it is refused naming the first.
   - [ ] Given a To date before the From date, or a date that is not a real date (2027-02-30), when added, then it is refused.
   - [ ] Given 200 exceptions, when another is added, then it is refused with the cap message and what to do (remove past ones).
   - [ ] Given an overnight range on the day before a closed exception, when asked, then the range still ends at its time on the closed day (a range belongs to the day it starts).
   - [ ] Given the note contains `<script>`, when shown on the screen or the site, then it is escaped.

3. **F3 Show the hours: block, shortcode, function.** The block `performant-opening-hours/hours` (options: show the label, show upcoming closures), `[performant_opening_hours label="yes|no" exceptions="yes|no"]` and `perfhours_render( array $args ): string` print the same markup: a `<table>` of the seven days (the first day follows the site's "Week starts on"), times in the site's time format, "Closed" for closed days, and, if asked, a list of exceptions in the next 60 days with their notes.
   - [ ] Given the saved weekly hours, when the shortcode renders, then the table has seven rows in the site's week order with the times formatted by the site's time format.
   - [ ] Given an overnight range, when shown, then it reads as one range on its starting day (`22:00 – 02:00`), with the next day's note "(next day)" as translatable text.
   - [ ] Given a 24-hour day, when shown, then it reads "Open 24 hours" (translatable).
   - [ ] Given a block theme, a classic theme and a text widget, when each shows it, then the table is present and unstyled apart from the theme's table styles.
   - [ ] Given exceptions inside 60 days, when `exceptions="yes"`, then they are listed by date with their notes; when `no`, none.
   - [ ] Given the block in the editor, when it is added, then a server-side preview shows with the current saved data.
   - [ ] Given a page without our block or shortcode, when it loads, then our script, style and queries are not on it (§10).

4. **F4 The open-now label.** The label element carries `data-perfhours-intervals` (a JSON list of `[start, end]` Unix times, in seconds, for the next 14 days from when the page was built), `data-perfhours-until` (the end of that window), and three texts. The server decides the intervals with the site's time zone, so the script has no time zone logic: it compares the visitor's clock with the list. Default texts: neutral "See our opening hours" ; open "Open now"; closed "Closed now". The owner can change all three on the screen.
   - [ ] Given no JavaScript, when the page is shown, then the label has the neutral text only.
   - [ ] Given JavaScript and now inside an interval, when the script runs, then the label reads the open text and the element gets `data-perfhours-state="open"`.
   - [ ] Given now outside every interval and before `until`, when it runs, then it reads the closed text and `state="closed"`.
   - [ ] Given now after `until` (a page cached for more than 14 days), when it runs, then the neutral text stays.
   - [ ] Given a page cached at 16:59 and viewed at 17:01 on an open-until-17:00 day, when the script runs, then the label reads closed.
   - [ ] Given 22:00–02:00 on Friday, when now is Saturday 01:00, then the label reads open; at Saturday 02:00 it reads closed.
   - [ ] Given the site's time zone is not the visitor's, when the script runs, then the result is the same as for a visitor in the site's zone (the intervals are absolute times).
   - [ ] Given a daylight-saving change inside the window (clocks go forward at 02:00, or back), when the intervals are built, then each range lasts from its local From to its local To (a start in the skipped hour moves forward; in the repeated hour the first one is used), and a range whose end is not after its start is dropped.
   - [ ] Given the label appears twice on a page, when the script runs, then both are updated and one script is on the page.
   - [ ] Given the label has the exceptions list, when an exception's end passes in the visitor's clock, then its row is hidden (`data-perfhours-expires`).
   - [ ] Given the label is rendered inside the editor preview, when shown, then it has the neutral text.

5. **F5 Other plugins read the hours; structured data.** `perfhours_get_hours( string $from = 'today', int $days = 7 ): array` returns, for each date from `$from` (a `Y-m-d` date or `today`), `[ 'date' => '2026-12-24', 'ranges' => [ [ 'open' => '09:00', 'close' => '13:00' ] ], 'exception' => null|[ 'note' => '…' ] ]`, at most 366 days. `perfhours_is_open( ?int $timestamp = null ): bool` answers on the server (for code that is not cached). `perfhours_get_specification(): array` returns the `openingHoursSpecification` list. The filter `perfhours_hours` can replace the stored data before any of these use it, and `perfhours_print_schema` (default: the owner's tick) decides whether we print.
   - [ ] Given saved hours, when `perfhours_get_specification()` is called, then each distinct set of ranges is one `OpeningHoursSpecification` with `dayOfWeek` (the full English day names), `opens` and `closes` as `HH:MM`; an overnight range has `closes` as the next day's time; a 24-hour day is `00:00` to `23:59`.
   - [ ] Given an exception with hours, then it has `validFrom` and `validThrough` (the dates) and its own `opens` and `closes`; a closed exception has `opens` and `closes` both `00:00` with the same dates.
   - [ ] Given exceptions that ended before today, when the specification is built, then they are left out.
   - [ ] Given "Print structured data" is off (the default), when a page loads, then nothing is printed.
   - [ ] Given it is on but the business address (street, town and country) is not filled, when a page loads, then nothing is printed and the tick's help on the settings screen says "Add your address (street, town and country) to print structured data."
   - [ ] Given it is on and the address is filled, when a page that has our block or shortcode loads, then one `<script type="application/ld+json">` with a `LocalBusiness` node (site name, URL, `address` as a `PostalAddress`, the specification) is printed once, in the footer (§15 Q3), and valid JSON.
   - [ ] Given a plugin returns `false` from `perfhours_print_schema`, when the page loads, then nothing is printed but the function still returns the data.
   - [ ] Given the filter `perfhours_hours` returns a different week, when the functions are called, then they all use it, and invalid data from the filter is ignored with one line in the log (the stored data is used).
   - [ ] Given a call with a date that is not `Y-m-d`, or `$days` over 366, when called, then `$days` is capped and a bad date uses today.

6. **F6 Lifecycle and diagnostics.** Activation changes nothing visible. Deactivation changes nothing stored. Uninstall removes the options. The Copy diagnostics block (CORE C8) shows the plugin version, the site time zone and its offset, the count of exceptions, whether structured data is on, and the first two ranges' shape (not notes).
   - [ ] Given uninstall with "keep data" off, when WordPress deletes the plugin, then every option of ours is gone (leftover scan).
   - [ ] Given deactivate then activate, then the hours and exceptions are as they were.

## 9. Design

**Components** (CORE components C1 Bootstrap, C2 Settings, C3 Admin UI kit, C8 Copy diagnostics, C12 Lifecycle are used as they are and not counted):

| # | Component | Job | Depends on |
| --- | --- | --- | --- |
| 1 | `Model\Week` | Validate and hold the seven days and their ranges | none |
| 2 | `Model\Exceptions` | Validate and hold the dated exceptions: dates, overlaps, cap | none |
| 3 | `Model\Store` | Read and write the two options; apply the `perfhours_hours` filter | 1, 2, C2 |
| 4 | `Time\Intervals` | Turn the week and exceptions into dates, ranges and absolute intervals in the site's time zone (overnight, 24:00, daylight saving) | 3 |
| 5 | `Render\Table` | The hours table and the exceptions list | 4 |
| 6 | `Render\Label` | The label element, its data attributes and texts | 4 |
| 7 | `Block` | Register the block and its server-side render | 5, 6 |
| 8 | `Shortcode` | Register `[performant_opening_hours]` | 5, 6 |
| 9 | `Assets\LabelScript` | Register and enqueue the small script only when a label renders | 6 |
| 10 | `Schema\Specification` | Build `openingHoursSpecification` from intervals | 4 |
| 11 | `Schema\Output` | Print the JSON-LD when on, once, and not when another source took over | 10 |
| 12 | `Api` | The public functions and their filters | 3, 4, 10 |
| 13 | `Admin\Screen` | The one Settings → Opening Hours screen | 3 |
| 14 | `Admin\Save` | Capability, nonce, sanitising and refusal messages | 1, 2, 3 |
| 15 | `Diagnostics` | The block for Copy diagnostics | 3 |

**Data:**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Weekly hours: `{ "mon": [["09:00","17:00"]], … }`, up to 3 ranges a day | option `perfhours_week` (autoload off) | all days closed | yes |
| Exceptions: list of `{ from, to, closed, ranges, note }` (note up to 120 characters), at most 200 | option `perfhours_exceptions` (autoload off) | none | yes |
| Texts: neutral, open, closed (up to 80 characters each) | option `perfhours_texts` (autoload off) | the three defaults in F4 | yes |
| Print structured data | option `perfhours_schema` (autoload off) | off | yes |
| Business address, for structured data only: street, town, region, postal code, country (up to 120 characters each; typed by the owner, never geocoded or sent anywhere) | option `perfhours_address` (autoload off) | empty | yes |
| Keep data on uninstall | option `perfhours_keep_data` (autoload off) | off | yes |
| Schema version | option `perfhours_db_version` (autoload off) | current | yes |

No custom tables, transients, scheduled events or uploads. Dates are `Y-m-d` strings, times `HH:MM` strings; nothing is stored as a timestamp, so a change of time zone or daylight-saving rules cannot leave wrong values.

**Hooks and REST:** no REST routes. Admin posts go through `admin-post.php` (`manage_options`, nonce `perfhours_save`, `perfhours_remove_exception`). Functions: `perfhours_get_hours`, `perfhours_is_open`, `perfhours_get_specification`, `perfhours_render`. Filters: `perfhours_hours` (replace the data), `perfhours_print_schema` (bool), `perfhours_label_texts` (the three texts). They are a public API (STANDARDS N7).

**Admin UI:** one screen, Settings → Opening Hours, without JavaScript: the week (7 rows, 3 ranges each), the exception list and an add form, the three texts, the optional business address, the structured-data tick, keep data, time-zone line, Copy diagnostics. Empty state: "No exceptions yet." Errors appear on the screen with the field named. No dashboard widget, notice or admin-bar item.

**Component → flows map**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Model/*` | F1, F2, F5 | administrator |
| `src/Time/Intervals` | F2, F3, F4, F5 | administrator, visitor |
| `src/Render/*` | F3, F4 | administrator (editor), visitor |
| `src/Block`, `src/Shortcode` | F3 | editor, administrator, visitor |
| `src/Assets/LabelScript` | F4 | visitor |
| `src/Schema/*` | F5 | administrator, visitor |
| `src/Api` | F5 | developer (a test plugin) |
| `src/Admin/*` | F1, F2, F6 | administrator, editor (refused) |
| `src/Diagnostics` | F6 | administrator |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page without our block or shortcode (active vs inactive) | +0 queries, 0 bytes of our code (PR gate); time recorded, judged nightly | QUALITY.md §5 |
| Page with the block and the label | at most 1 query beyond the baseline (one read of the options at most, none with a persistent object cache), one script of at most 1 KB gzipped and no style file; the intervals are at most 14 days × 3 ranges × the label's data | the perf job on a page with the block |
| Building the intervals | at most 1,000 range checks; 366 days at most for `perfhours_get_hours` | a unit test with the largest input |
| Our admin screen | at most 8 queries; time recorded on the large fixture (200 exceptions) | the perf job |
| Background work | none | no scheduled event exists (leftover scan) |

## 11. Compatibility

- Versions: WordPress 6.8, PHP 8.0 and the matrix in `research/PRODUCTION_PROFILE.md`.
- Runs alongside: page caches (any that serve stored HTML), the block editor and classic themes, an SEO or schema plugin that also prints LocalBusiness (it turns ours off with `perfhours_print_schema`), Performant Schema Markup and Performant Dealer Locator (reading the functions; their own specs make the change).
- Multisite: each site has its own hours; network activation is allowed and the options are per site; uninstall removes them on every site.
- Block editor: the block. Classic editor, widgets: the shortcode. No widget.
- WooCommerce: not used, no HPOS or checkout contact. The plugin does not touch the store.
- Translation: every string, including the days and "(next day)", uses the plugin's text domain; day and date names come from `wp_date`.

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F1 | PHPUnit `WeekTest`, e2e `settings-week.spec` | the F1 criteria; the screen saves and reloads |
| F2 | PHPUnit `ExceptionsTest` | the F2 criteria |
| P4, F4 | PHPUnit `IntervalsTest` with fixed time zones (`America/Toronto`, `Europe/London`, `Australia/Lord_Howe`, `UTC+5:30`) | overnight, 24:00, spring-forward and fall-back days, exception days give the stated intervals |
| P5, F4 | e2e `label.spec` with a fake clock and a cached copy of the page | the F4 label criteria, including the cached page at 17:01 |
| P5, Must never 4 | e2e `no-js.spec` | JavaScript off shows the neutral text only |
| P3, F3 | e2e `render.spec` on a block theme and a classic theme; PHPUnit `RenderTest` | the table, the week order, the time format, escaped notes |
| F5 | PHPUnit `SpecificationTest` against the schema.org terms; e2e `schema.spec` | valid JSON, once, only when on, suppressed by the filter |
| P2, §7 | PHPUnit `ScopeTest` | the free package has every capability in §7 with no licence check |
| Must never 1 | e2e `outbound.spec` | zero outbound requests on every page and admin action |
| Must never 2 | PHPUnit `NoHolidayListTest` | no holiday data in the package |
| §10 | perf job | the budgets |
| F6 | upgrade and leftover-scan jobs | uninstall leaves nothing; deactivate keeps data |
| F1, F2 security | PHPUnit `SecurityTest` | subscriber, editor and no-nonce posts change nothing |

Edge cases to test: no ranges anywhere; every day 24 hours; a range ending 24:00; a range from 00:00; the same time on two exceptions' edge dates; the 29th of February; a time zone change after saving (the stored values stay as typed); a site in a zone with a half-hour offset and one with a 45-minute offset; a 14-day window that crosses a daylight-saving change; a page cached for 15 days; two labels on a page; the label inside a block pattern; multisite with different time zones; `perfhours_hours` returning garbage; right-to-left language admin.

## 13. Privacy, security and outside connections

- **External requests:** none, ever. No feature calls another site. The readme says so in "External services".
- **Personal data:** none stored (the optional business address is the business's, typed by the owner). No cookies, no storage in the browser, no visitor data read apart from the clock in the browser.
- **Security beyond STANDARDS §3:** only an administrator can change anything; the front end has no inputs. The note, texts and times are validated on save and escaped on output (`esc_html`, `esc_attr`, and `wp_json_encode` with the hex flags for the data attributes and the JSON-LD, with `</script>` made safe).

## 14. Install, upgrade, deactivate, uninstall

Install creates nothing but options when the owner first saves; the screen works on defaults. Upgrade: `perfhours_db_version` and idempotent migrations tested from every released version. Deactivate stops nothing because nothing runs in the background and removes no data. Uninstall removes all options unless "keep data" is ticked.

## 15. Open questions

1. **JSON-LD node.** Answered (#30, the lead, from [Google's LocalBusiness structured-data page](https://developers.google.com/search/docs/appearance/structured-data/local-business), last updated 2026-09-08, read 2026-12-25): `name` and `address` are required; `openingHoursSpecification`, `url`, `telephone` and `geo` are recommended. So a node without an address is not eligible. The node is `{"@context":"https://schema.org","@type":"LocalBusiness","@id":"<home>/#perfhours-business","name":<site name>,"url":<home>,"address":{"@type":"PostalAddress",…},"openingHoursSpecification":[…]}`, printed only when the owner turned it on and the site name and the address (street, town and country) are filled. The address is typed by the owner on the settings screen and stored in `perfhours_address`; it is never geocoded and never sent anywhere.
2. **Editor preview.** Decided (#14): `ServerSideRender`. It shows exactly what the page prints, through core's block-renderer route (`edit_posts`), with no second copy of the markup in JavaScript; the block has no style file, so a static preview would gain nothing.
3. **Where the JSON-LD prints.** Decided (#30): the footer (`wp_footer`). A block or shortcode in the middle of a classic-theme page renders after `wp_head` has run, and one place keeps "once" simple: `Render\Table` marks the request when it returns markup and `Schema\Output` prints at most one block in the footer. Not in REST (the editor preview), admin or feed requests. Source: §15 Q3 above ("both are valid").

## 16. Sources

- [Business Hours Indicator](https://wordpress.org/plugins/business-hours-indicator/) and [We're Open!](https://wordpress.org/plugins/opening-hours/) plugin pages and the [WordPress.org plugins API](https://api.wordpress.org/plugins/info/1.0/opening-hours.json) (checked 2026-12-25).
- Low-star review lists: `https://wordpress.org/support/plugin/woc-open-close/reviews/?filter=1`, `https://wordpress.org/support/plugin/woo-store-vacation/reviews/?filter=1` (checked 2026-12-25).
- [schema.org OpeningHoursSpecification](https://schema.org/OpeningHoursSpecification) and [wp_timezone()](https://developer.wordpress.org/reference/functions/wp_timezone/).
