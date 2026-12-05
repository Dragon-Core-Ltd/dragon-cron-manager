=== Dragon Cron Manager - Cron Jobs, Scheduled Tasks & Cron Log ===

# Post-approval listing plan: Dragon Cron Manager

For the first release after WordPress.org approves the plugin. Written 2026-12-05, before submission. The line above is the readme title for that release (59 characters); only the readme title line changes, the main file's Plugin Name stays bare.

## Title descriptor

"Cron Jobs, Scheduled Tasks & Cron Log", three real search phrases, checked on 2026-12-05 against `api.wordpress.org/plugins/info/1.2/` (query_plugins):

- "cron jobs": 2,436 results; page 1 is led by Cron Jobs (leira-cron-jobs, 2,000) and Advanced Cron Manager (30,000).
- "scheduled tasks": 1,736 results; WP Crontrol (300,000) is 2nd and Advanced Cron Manager 7th, the rest are backup, cache and post-scheduling plugins, so a cron tool with the phrase in its title has room.
- "cron log": 3,197 results; Cron Logger (1,000) and Advanced Cron Manager are the only cron tools in the top 8. The run log is one of this plugin's tabs.
- No "WP" or "WP-Cron" (WordPress trademark rule for titles), no "plugin". A search for the full descriptor returns no plugin with the same title.

## Review prompt

The plugin fires no value action yet, so the release adds two, each named with the plugin prefix and fired only on success:

- `do_action( 'dragoncronmanager_diagnosis_finished' )` in `Ajax::handle_diagnose()` (includes/class-ajax.php), after `Doctor::diagnose()` returns and before `wp_send_json_success()`: a finished Cron Doctor run.
- `do_action( 'dragoncronmanager_event_restored' )` in `Ajax::handle_restore_event()`, inside the success branch before `wp_send_json_success()`: a trashed event put back.

Then stamp from the template, never by hand, from the workspace root:

```
bash tools/review-prompt/generate.sh dragon-cron-manager DragonCronManager dragoncronmanager_ "Dragon Cron Manager" "'dragoncronmanager_diagnosis_finished', 'dragoncronmanager_event_restored'"
```

- Screen and parent: the defaults are right (Tools submenu, screen id `tools_page_dragon-cron-manager`, parent `tools.php`).
- Wire it like the fleet: require the class in the main file next to the other classes, start it in Plugin::init_components(), and keep the stamped tests/ReviewPromptTest.php passing.

## Credits

None until a Lucide icon ships. The icon PNGs in `wporg-assets/dragon-cron-manager/` are the generic Dragon roundel, byte-identical across Cron Manager, Redirect Manager, Product Visibility and Email Log: a placeholder, not approved per-plugin art, and not drawn with Lucide. If a family icon is drawn later with `tools/animated-icon/fleet.py` (Lucide glyphs) and Rich approves it, the release that ships it adds the fleet's `== Credits ==` section (copy it from dragon-speed-doctor/readme.txt).

## Listing art

`wporg-assets/dragon-cron-manager/` holds banner-1544x500.png and banner-772x250.png (August 2026) and the placeholder icon PNGs. None is confirmed as approved: nothing goes to SVN assets until Rich says yes. The four unused PNGs that used to sit in the plugin's own `assets/images/` (screenshot-1-events.png to screenshot-4-schedules.png) were removed in 1.0.17 and remain in git history; listing screenshots belong in SVN assets, named screenshot-1.png and so on, after approval. Not part of the automated release.

## Store row

Set `products.wporg_slug` on the dragon-cron-manager store row to the slug WordPress.org assigns, so `dragoncore release` chains each release to SVN. Not plugin code: for the approval finisher or Rich.
