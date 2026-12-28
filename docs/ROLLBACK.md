# Rollback: Performant Opening Hours

This note is for a site owner or a developer who wants to undo the plugin, or go back to an earlier zip. Each claim names the code that proves it.

## Going back to a previous zip

- Version 0.1.0 is the first release, so there is no earlier version to go back to. To undo it, deactivate and delete the plugin (below).
- To go back to a later-released version, install its zip over the current one with **Plugins → Add New → Upload Plugin**, or replace the folder `wp-content/plugins/performant-opening-hours`.
- Settings are stored in options only. No table, file, upload or post meta is created. (`src/Lifecycle.php`, `src/Model/Store.php`, SPEC §9 Data.)

## What deactivating does

- Nothing is deleted. The plugin has no activation or deactivation hook: `grep -rn register_deactivation_hook` finds nothing in `performant-opening-hours.php` or `src/`.
- Nothing runs in the background: no cron event, no transient, no scheduled task. (SPEC §9 and §10; `src/Plugin.php` registers only front-end and admin hooks.)
- While inactive, the Opening Hours blocks print nothing on the page, and `[performant_opening_hours]` and `[performant_opening_hours_if]` print as plain text. The open-now label and the structured data are not printed.
- Reactivating restores everything; nothing needs re-entering.

## What deleting the plugin removes

Deleting the plugin runs `uninstall.php`, which calls `Lifecycle::uninstall()`. On each site it deletes these options, unless that site's **Keep the hours and settings when the plugin is deleted** tick is on (`src/Lifecycle.php`, `Lifecycle::OPTIONS`):

| Option | What it holds |
| --- | --- |
| `perfhours_week` | the weekly hours |
| `perfhours_exceptions` | the dated closures and changed hours, with their notes |
| `perfhours_texts` | the label texts and the closing-soon window |
| `perfhours_schema` | whether structured data is printed |
| `perfhours_address` | the business address typed for structured data |
| `perfhours_keep_data` | the keep-data tick itself |
| `perfhours_db_version` | the schema version |

- If the keep-data tick is on, nothing is deleted on that site, and the keep-data option stays too. Reinstalling restores the saved hours.
- On a network, uninstall visits every site and applies each site's own keep-data tick (`Lifecycle::uninstall()`, SPEC §11).
- The plugin creates no custom tables, transients, scheduled events, uploads or user data, so none of those are left behind. (SPEC §9 Data.)
- Block settings (the toggles and the if-open state) and shortcode attributes are part of each page's content, not options. They stay in the pages after uninstall; the blocks then show as unknown blocks, and the shortcodes print as plain text. Remove them from the pages first if that matters.

## If something goes wrong

- Turn on **Keep the hours and settings when the plugin is deleted** before you delete the plugin, if you may want them back.
- Copy diagnostics (Settings → Opening Hours, or Site Health → Info) lists the plugin version and the exception count for a support request. It contains no email addresses or notes.
