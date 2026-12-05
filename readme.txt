=== Dragon Cron Manager ===
Contributors: dragoncoreltd
Tags: cron, scheduled tasks, wp-cron, debug, developer
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 1.0.17
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

View, manage, and debug WordPress cron jobs. Includes a trash bin for removed events, a test mode, and a run log.

== Description ==

Dragon Cron Manager lists and manages WordPress scheduled tasks (WP-Cron) under Tools > Cron Manager.

**Key Features:**

* **Cron Dashboard** - See all scheduled events with hook names, schedules, and next run times
* **Run Now** - Execute any cron job and automatically reschedule the next run
* **Test Mode** - Run a cron without changing its schedule (useful for debugging)
* **Trash Bin** - Deleted crons go to trash and can be restored for 30 days
* **Run Log** - Track when crons ran, how long they took, and any errors
* **Health Check + Cron Doctor** - Overdue and config issues at a glance, plus a one-click diagnosis that tells you WHY cron is stuck: missing system cron (with the crontab line), failing loopback (with the exact error), or a crashed run holding the lock
* **Schedules Overview** - See all registered cron intervals

**What makes it different:**

* **Trash bin recovery** - Removed a cron by mistake? Restore it with one click.
* **Test mode** - Run a cron without rescheduling. Great for debugging without disrupting schedules.
* **Clear tooltips** - Every action button explains what it does on hover.
* **WordPress-style screens** - Built on the standard WordPress admin tables, tabs and buttons.

**Useful for:**

* Debugging cron-related issues
* Monitoring plugin scheduled tasks
* Safely cleaning up orphaned cron jobs
* Testing cron handlers during development
* Recovering accidentally deleted cron events

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/dragon-cron-manager/`
2. Activate the plugin through the 'Plugins' screen in WordPress
3. Go to Tools → Cron Manager to view your scheduled tasks

== Frequently Asked Questions ==

= Is WP-Cron the same as system cron? =

No. WP-Cron is WordPress's built-in task scheduler that runs on page loads. For high-traffic or mission-critical sites, it's recommended to disable WP-Cron and use a real system cron instead.

= What's the difference between Run and Test? =

**Run** executes the cron and reschedules the next run based on now + interval. For example, an hourly cron run at 2:30pm will next run at 3:30pm. Running a one-time (single) event uses it up, as WP-Cron would, so it does not run again at its old time.

**Test** executes the cron but leaves the schedule unchanged, for one-time events too. The original next run time stays the same. This is useful for debugging without affecting the normal schedule.

= Can I recover a deleted cron event? =

Yes. Dragon Cron Manager has a Trash Bin. Deleted crons are kept for 30 days and can be restored with one click. After 30 days, they are automatically purged.

= Can I break my site by deleting cron events? =

Events that WordPress core itself schedules (update checks, trash emptying, scheduled post publishing and so on) are protected - you cannot trash them. Plugin crons can be trashed safely and restored if needed, including plugin events whose names start with wp_.

= Does the execution log slow down my site? =

No. Logging is lightweight, and a daily cleanup deletes entries older than 7 days (measured in your site's time zone). To keep them longer, set the number of days with `wp option update dragoncronmanager_log_retention_days 30`.

= What does "overdue" mean? =

A cron is overdue when its scheduled time has passed but it hasn't run yet. This usually happens because WP-Cron only runs when someone visits your site. In development environments with no traffic, crons can pile up.

== Changelog ==

= 1.0.17 =
* Now requires WordPress 6.2 or later. Sites on WordPress 6.0 or 6.1 keep 1.0.16 and are not offered this update.
* Translations now load from WordPress.org language packs.
* Fields in the Add Event form show focus in your admin colour scheme instead of a red ring that looked like an error.
* Every database query is now prepared by WordPress, including the table name. Nothing changes for your log, trash or settings.
* Removed four unused screenshot images from the plugin, so the download is about 1.5 MB smaller.

= 1.0.16 =
* Fixed: with run logging on, an event whose arguments use named keys (for example user_id => 7) failed on every automatic run before its own callback ran, and a one-time event was lost. Such events run and are logged again.
* Fixed: Restore puts an event back at its own time: a one-time event at its scheduled time if that is still ahead, a recurring event on its original schedule. An event that was already overdue when trashed runs a minute after Restore. The message says when it runs next.
* Fixed: Run, Test and Trash work for events whose hook name contains repeated or edge spaces, percent sequences such as %41, or angle brackets.
* Cron doctor: a failing loopback test is always reported and never called a pass, a redirected wp-cron.php is reported with its target, sites using ALTERNATE_WP_CRON are no longer told to fix the loopback, and "last logged cron activity" counts automatic runs only.
* With ALTERNATE_WP_CRON, cron runs started by a wp-admin page load are logged.
* Add Event takes arguments as a JSON list and refuses a JSON object, and accepts any registered schedule.
* Trash refuses an event whose stored arguments are not an array instead of failing halfway.
* Uninstall (when opted in) deletes only this plugin's own old dcm_ options, not other plugins' options that share the prefix.
* The log table version is recorded only once the table exists, so a failed create is retried (at most once an hour).
* Every request field is read inside the handler that verified the request. Hook names, arguments and schedule names are read exactly as sent and then checked against the scheduled events or the registered schedules; every other field goes through a WordPress sanitizer.

= 1.0.15 =
* Fixed: uninstall deletes data only when the opt-in is clearly on (1, true, yes or on), not for a value set to "false" or "no".

= 1.0.14 =
* Runs by a server cron (wp cron event run) appear in the Run Log, so the cron doctor sees them.
* The loopback test uses WordPress's own cron request settings, so sites behind basic auth no longer get a false failure.
* Run and Test use the event's stored arguments, and on multisite adding events needs network rights.

= 1.0.13 =
* Fixed: the cron doctor's last-activity time was off by your site's time zone offset.
* Only true WordPress core events are protected, so plugin events such as wp_rocket_* can be removed.
* Running a one-off event now removes its booking, so it doesn't run twice.
* Log pruning and added events use your site's time zone, and a duplicate recurring event is refused.

= 1.0.12 =
* Fixed: the cron doctor's "last logged cron activity" time was off by your site's UTC offset.
* Log times show in your site's time zone.
* Every screen, email and alert is now translatable, and translations bundled in the plugin's languages folder now load. Counts use proper plural forms, and numbers and dates follow your site's language.

= 1.0.11 =
* Fixed: the daily log and trash clean-ups were scheduled before WordPress had finished loading. On any site where the log clean-up needed re-creating, that made WordPress log "translation loading was triggered too early" notices naming other plugins. Scheduling now waits until WordPress is ready. The notices only appeared with debug logging switched on.
* Changed: the trash clean-up now also restores itself if it goes missing, as the log clean-up already did.

= 1.0.10 =
* Fixed: "Run" no longer reports a recurring event as rescheduled when WordPress refused the new booking. The existing booking is not removed until the replacement is confirmed in the schedule, and the reason is shown; previously the event was silently dropped.
* Fixed: trashing an event only unschedules it once the trash copy is confirmed saved, so a failed save can no longer remove an event that has no trash copy to restore.
* Fixed: restoring, permanently deleting and emptying the trash now check that the change was really saved and report a failure instead of a false success. Restoring an event that is already scheduled is refused instead of booking it twice.
* Fixed: "Clear logs" reports a failure when the database refuses the request instead of claiming the logs were cleared.

= 1.0.9 =
* New: automatic WP-Cron runs are now logged as they happen, with duration and success/failure, so the Run Log and the Cron Doctor reflect what really runs on schedule instead of only manual "Run Now" tests. A new Source column marks each entry as Automatic or Manual.
* New: "Add Event" - schedule a new single or recurring cron event, with arguments, right from the dashboard.

= 1.0.7 =
* Compatibility: tested up to WordPress 7.1.
* Housekeeping: corrected the contributor name in the plugin readme.

= 1.0.6 =
* Performance: the one-time settings migration no longer re-runs on every page load, and trashed-cron data no longer loads on every request.
* Clarity: the log tab is now "Run Log" and explains it records manual runs.

= 1.0.5 =
* Data safety: uninstalling the plugin no longer deletes its data unless you explicitly opt in first - a reinstall now picks up exactly where you left off.

= 1.0.4 =
* New look: the Dragon design system arrives - a consistent Dragon Core header, cleaner tables, and unified status colours. Purely visual; no behaviour changes.

= 1.0.3 =
* New: a Diagnose button in the health bar. When your cron is stuck it tells you WHY - a missing system cron (with the crontab line to add), a failing loopback request (with the exact error), a crashed run holding the lock, or a starved queue - instead of just listing overdue tasks.

= 1.0.2 =
* Fix: settings and trashed-cron recovery data are now carried safely on a deactivate then reactivate update.

= 1.0.1 =
* Renamed all option, hook, function and constant prefixes to the unique `dragoncronmanager_` / `DRAGONCRONMANAGER_` prefix. Existing settings and cleanup schedules are migrated automatically on update; the log table is unaffected.

= 1.0.0 =
* Initial release
* View all scheduled cron events
* Run cron jobs manually with automatic rescheduling
* Test mode - run without rescheduling
* Trash bin with 30-day recovery
* Restore cron events from trash
* Permanent delete from trash
* Empty trash (bulk delete)
* Execution history logging with duration and error tracking
* WP-Cron health check (overdue detection)
* Registered schedules overview
* Core cron protection (cannot trash WordPress system crons)
* Automatic trash cleanup after 30 days
* Tooltips explaining each action

== Upgrade Notice ==

= 1.0.17 =
Requires WordPress 6.2 or later. Translations load from WordPress.org language packs.

= 1.0.16 =
Events with named-key arguments run again while logging is on, and Restore keeps an event's time.

= 1.0.15 =
Uninstall deletes data only when the opt-in is clearly on.

= 1.0.14 =
Server cron runs appear in the Run Log.

= 1.0.13 =
Cron fixes for non-UTC sites and one-off events.

= 1.0.12 =
Fixed: the cron doctor's last-activity time was off by your site's time zone offset.

= 1.0.10 =
Fixes false success messages: Run leaves the existing booking in place when a reschedule is refused, and trash and log actions report failed saves.

= 1.0.0 =
Initial release.
