=== Performant Script Manager ===
Tags: dequeue scripts, disable scripts, performance, asset manager, speed
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See every script and style a page loads, switch off what it doesn't need, test it first, and undo it in one click. Safe mode included.

== Description ==

Pages often load scripts and styles that they never use: a slider plugin's CSS on a contact page, WooCommerce's scripts on a blog post. Performant Script Manager lets you find them and switch them off, page by page, without touching the plugins that add them. It is an asset cleanup alternative for disabling plugin scripts on specific pages, and for keeping WooCommerce scripts only on shop pages.

* **See the list.** Open any page while signed in as an administrator, then choose "Scripts on this page" in the admin bar. You see every script and style the page loaded, grouped by owner (a plugin, the theme, WordPress or another host), with its size where it is known.
* **Switch things off where they are not needed.** Apply a rule to this page, to a URL pattern with `*`, to a post type, or to everywhere except the pages you name.
* **Warnings before a break.** If switching an item off would stop another loaded item from working, the screen warns you and names it. You can switch that one off too, save anyway, or cancel.
* **Test first.** A new rule is saved in test mode, and only you, signed in as an administrator, see its effect. Publish makes it live for every visitor, one rule at a time or all at once.
* **Undo in one click.** Every change is kept in a change log of the last 200 changes, with who made it and when. Undo reverses one of them.
* **Safe mode.** If something breaks, turn safe mode on from Tools → Script Manager, or add a line to wp-config.php. No rule applies while it is on, and no rule is deleted.
* **Compare.** "View this page without rules" loads the same page with every rule off for that one request, so you can compare the two.
* **Command line.** Everything the screen does for rules, publishing, undo and safe mode is available through WP-CLI.

What the plugin will not do: it only stops WordPress from loading a script or style. It never deregisters anything and never edits another plugin's files or options. Nothing applies until you save it. Test rules are seen only by administrators. Nothing runs for visitors except the check that decides whether a rule applies. Nothing is sent off your site.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from the Plugins screen.
2. Activate Performant Script Manager.
3. Open a page of your site while signed in as an administrator, and choose "Scripts on this page" in the admin bar. Or go to Tools → Script Manager and use "Open a page's list" to enter a page's address.

Activation creates no table and no rules. Nothing changes on any page until you save a rule.

== Frequently Asked Questions ==

= My site broke after I switched something off. =

Turn on safe mode. It is on the Tools → Script Manager screen, or add this line to `wp-config.php`:

`define( 'PERFORMANT_SCRIPT_MANAGER_OFF', true );`

While safe mode is on no rule applies, and nothing is deleted. Remove the line, or switch the screen's safe mode off, to apply your rules again.

= Visitors still see the script after I published. =

A page cache is still serving the old page. The screen and WP-CLI both say: "If a page cache is on, purge it so visitors get the change." A published rule changes cached pages only after the cache is purged.

= A rule says "Not applied: needed by …". Why? =

Another script or style that stays loaded needs the item you asked to switch off, so WordPress still loads it. The message names the item that needs it. Either keep the item, or switch that one off too.

= Some scripts are missing from the list, or cannot be switched off. Why? =

Scripts and styles printed directly into the page are not listed here and cannot be switched off. WordPress did not enqueue them, so the plugin cannot see them as separate items. Only enqueued scripts and styles can be switched off.

= This site already has 150 rules, the most it can keep. Delete one before adding another. Why? =

The plugin keeps at most 150 rules per site. Delete a rule you no longer need, then add the new one.

= Undo says "This rule changed again in log line N. Undo that change first." Why? =

A later change to the same rule came after the one you are trying to undo. Undo the later change first, then this one.

= Does it work with LiteSpeed Cache and Autoptimize? =

Yes. Rules apply at the enqueue stage, before the caching or combining plugin runs, and the plugin was tested with both of them combining files on the same site. No conflict was found.

= What counts as a phone or tablet? =

A device rule uses the WordPress function `wp_is_mobile()`, which reads the browser's User-Agent. Phones count as "Phones and tablets", and so do Android tablets, an iPad that sends a mobile User-Agent, and Kindle Silk. An iPad whose browser sends a desktop-class User-Agent (iPadOS 13 and later, which looks like a Mac) counts as "other devices". A request with no User-Agent also counts as "other devices". The device is read for each request and never stored.

= Device rules and page caches =

A page cache serves one saved copy to everyone unless it keeps a separate copy for each device. If a rule applies to phones and tablets only (or to other devices only), set your cache plugin to keep a separate mobile cache, or visitors may get the copy made for the other kind of device. Check this in the settings of your caching plugin; the setting is named differently in each.

== WP-CLI ==

The `wp script-manager` commands do the same as the screen:

* `wp script-manager rules` lists the rules, by id. Add `--format=json`, `csv` or `ids` for another format.
* `wp script-manager publish <id>` makes one test rule live. `wp script-manager publish --all` makes every test rule live, one change-log line each.
* `wp script-manager undo <log-id>` undoes one change from the change log.
* `wp script-manager safe on` or `wp script-manager safe off` turns safe mode on or off. No rule is deleted.

After publishing, the command reminds you: "If a page cache is on, purge it so visitors get the change."

== Privacy ==

The change log keeps the user ID of the administrator who made each change, for the last 200 changes. The WordPress personal-data exporter lists a user's change-log lines and the rules they last changed. The personal-data eraser replaces their user ID with 0. The plugin adds a suggested paragraph to your privacy policy that describes these stored user IDs.

== External services ==

This plugin connects to no outside service and sends nothing off your site.

== Changelog ==

= 0.1.0 =
* The panel: "Scripts on this page" in the admin bar lists the scripts and styles a page loaded, grouped by owner, with a link to the screen.
* Switching items off from the panel, with a warning when another loaded item needs one, and test mode with Publish from the panel.
* Rules applied on the front end, with one-click Undo and a change log of the last 200 changes.
* WP-CLI commands for rules, publishing, undo and safe mode.
* REST routes for the panel and the screen: save rules (in test mode), publish one or all, delete, undo, the safe-mode switch and a page's inspect link by URL. Administrators only; every change is logged.
* Tools → Script Manager: safe mode, the rules table with Publish, Delete and Undo, the change log, and two settings.
* Copy diagnostics at the bottom of Tools → Script Manager: a read-only text of the plugin, site, safe mode, rules and active plugins for a support request. It holds no names or email addresses and is copied to the clipboard only; nothing is sent.
* Privacy: the WordPress personal-data exporter lists a user's change-log lines and the rules they last changed; the eraser replaces their user ID with 0; a privacy-policy suggestion describes the stored user IDs.
