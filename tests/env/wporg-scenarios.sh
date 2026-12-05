#!/usr/bin/env bash
# Real-HTTP scenarios for the Cron Manager screen and its AJAX handlers.
#
# Usage: tests/env/wporg-scenarios.sh <wp-env dir>
#
# Drives the throwaway env the way a browser does: logs in through
# wp-login.php with a cookie jar, scrapes the real nonce and the real event
# rows from the Cron Manager screen, and posts the same fields admin.js posts.
# Only cron events whose hook starts with "dcm_scn_" are created, run, trashed
# or deleted, together with this plugin's own trash list and run log. A small
# must-use plugin gives those hooks a callback; it is removed at the end.

set -u -o pipefail

ENV_DIR="${1:?usage: $0 <wp-env dir>}"
ENV_DIR="$(cd "$ENV_DIR" && pwd)"
WORKSPACE=/Users/rich/Sites/wp-plugins
export NODE_OPTIONS="--require $WORKSPACE/force-ipv4.js"

PORT="$(sed -n 's/.*"port":[[:space:]]*\([0-9]*\).*/\1/p' "$ENV_DIR/.wp-env.json" | head -1)"
BASE="http://localhost:${PORT}"
ENV_NAME="$(basename "$ENV_DIR")"
CLI="$(docker ps --format '{{.Names}}' | grep -- "^wp-env-${ENV_NAME}-[0-9a-f]*-cli-1\$" | head -1)"

TMP="$(mktemp -d)"
RUN="$(date +%s)"

wp() {
	if [ -n "$CLI" ]; then
		docker exec -u www-data "$CLI" wp --path=/var/www/html "$@" 2>/dev/null < /dev/null
	else
		( cd "$ENV_DIR" && "$WORKSPACE/node_modules/.bin/wp-env" run cli wp "$@" 2>/dev/null < /dev/null )
	fi
}

# wpeval: PHP on stdin, run by `wp eval`, output without CR/LF.
wpeval() {
	local code
	code="$(cat)"
	wp eval "$code" | tr -d '\r\n'
}

PASS=0
FAIL=0
pass() { PASS=$(( PASS + 1 )); printf 'PASS  %s\n' "$1"; }
fail() { FAIL=$(( FAIL + 1 )); printf 'FAIL  %s  (%s)\n' "$1" "$2"; }
eq() { if [ "$2" = "$3" ]; then pass "$1"; else fail "$1" "expected [$2], got [$(printf '%.300s' "$3")]"; fi; }
ne() { if [ "$2" != "$3" ]; then pass "$1"; else fail "$1" "did not expect [$(printf '%.300s' "$3")]"; fi; }
has() { case "$3" in *"$2"*) pass "$1" ;; *) fail "$1" "missing [$2] in [$(printf '%.300s' "$3")]" ;; esac; }
hasnt() { case "$3" in *"$2"*) fail "$1" "unexpected [$2]" ;; *) pass "$1" ;; esac; }

LOG_START="$(wp eval 'echo (int) @filesize( WP_CONTENT_DIR . "/debug.log" );' | tr -d '\r\n')"
LOG_START="${LOG_START:-0}"

echo "env=$ENV_NAME base=$BASE run=$RUN log_start=$LOG_START"

# --- fixtures: a must-use plugin with the hooks, their arguments and a listener ---

cat > "$TMP/listener.php" <<'PHP'
<?php
/**
 * Dragon Cron Manager scenario fixtures (test only, removed after the run).
 *
 * @package DragonCronManager
 */

/**
 * Fixture id => array( hook, arguments ).
 */
function dcm_scn_fixtures() {
	$args = array(
		array( 'nested' => array( 1, 'two', array( 'deep' => array( 'x' => null ) ) ) ),
		'it\'s "quoted"',
		'back\\slash \\\\double \\n',
		'<b>tag</b> %41  two  spaces &amp; ünï',
		1.0,
		true,
	);

	return array(
		'plain'   => array( 'dcm_scn_plain', array() ),
		'single'  => array( 'dcm_scn_single', array( 'x' ) ),
		'tick'    => array( 'dcm_scn_tick', array( 'tick', array( 'a' => 1 ) ) ),
		'ghost'   => array( 'dcm_scn_ghost', array() ),
		'upper'   => array( 'dcm_scn_Upper.Case/path\\Name\\Space::method', $args ),
		'spaces'  => array( 'dcm_scn_ two  spaces and a trailing one ', $args ),
		'percent' => array( 'dcm_scn_%41percent%20sign', $args ),
		'multi'   => array( 'dcm_scn_мульти_日本語_ünï', $args ),
		'tags'    => array( 'dcm_scn_<b>bold</b> a > b <x', $args ),
		'added1'  => array( 'dcm_scn_added_daily', array() ),
		'added2'  => array( 'dcm_scn_added_single', array() ),
		'added3'  => array( 'dcm_scn_added_array', array() ),
		'added4'  => array( 'dcm_scn_added_unix', array() ),
		'named'   => array(
			'dcm_scn_named',
			array(
				'user_id'  => 7,
				'template' => 'welcome',
			),
		),
	);
}

// A wp-cron.php request carrying dcm_scn_only runs the due dcm_scn_ events and
// nothing else, under its own key, so other plugins' events and the shared
// cron lock are left alone.
if ( defined( 'DOING_CRON' ) && DOING_CRON && isset( $_GET['dcm_scn_only'], $_GET['doing_wp_cron'] ) ) {
	add_filter(
		'pre_get_ready_cron_jobs',
		static function () {
			$mine = array();
			foreach ( (array) _get_cron_array() as $ts => $hooks ) {
				if ( $ts > time() ) {
					continue;
				}
				foreach ( (array) $hooks as $hook => $events ) {
					if ( 0 === strpos( (string) $hook, 'dcm_scn_' ) ) {
						$mine[ $ts ][ $hook ] = $events;
					}
				}
			}
			return $mine;
		}
	);
	add_filter(
		'pre_transient_doing_cron',
		static function () {
			return (string) $_GET['doing_wp_cron'];
		}
	);
}

add_action(
	'plugins_loaded',
	static function () {
		foreach ( dcm_scn_fixtures() as $id => $fixture ) {
			add_action(
				$fixture[0],
				static function ( ...$args ) use ( $id ) {
					$fired   = (array) get_option( 'dcm_scn_fired', array() );
					$fired[] = array( $id, md5( serialize( $args ) ) );
					update_option( 'dcm_scn_fired', $fired, false );
				},
				10,
				20
			);
		}

		// A callback that takes the string keys as named parameters, as a
		// plugin booking array( 'user_id' => 7, 'template' => 'welcome' ) does.
		add_action(
			'dcm_scn_named',
			static function ( $user_id, $template ) {
				update_option( 'dcm_scn_named_seen', "user_id=$user_id template=$template", false );
			},
			10,
			2
		);
	}
);
PHP

MU_CREATED_DIR="$(wpeval <<'PHP'
echo is_dir( WPMU_PLUGIN_DIR ) ? 'no' : 'yes';
PHP
)"
LISTENER_B64="$(base64 < "$TMP/listener.php" | tr -d '\n')"
wp eval "wp_mkdir_p( WPMU_PLUGIN_DIR ); file_put_contents( WPMU_PLUGIN_DIR . '/dcm-scn-listener.php', base64_decode( '$LISTENER_B64' ) );" >/dev/null

# Remove every dcm_scn_ event, trash entry and option. Nothing else is touched.
wipe() {
	wp eval '
foreach ( (array) _get_cron_array() as $ts => $hooks ) {
	foreach ( (array) $hooks as $hook => $events ) {
		if ( 0 !== strpos( (string) $hook, "dcm_scn_" ) ) {
			continue;
		}
		foreach ( (array) $events as $event ) {
			wp_unschedule_event( (int) $ts, (string) $hook, (array) ( $event["args"] ?? array() ) );
		}
	}
}
$trash = (array) get_option( "dragoncronmanager_trashed_crons", array() );
$keep  = array();
foreach ( $trash as $id => $event ) {
	if ( 0 !== strpos( (string) ( $event["hook"] ?? "" ), "dcm_scn_" ) ) {
		$keep[ $id ] = $event;
	}
}
if ( $keep !== $trash ) {
	if ( $keep ) {
		update_option( "dragoncronmanager_trashed_crons", $keep, false );
	} else {
		delete_option( "dragoncronmanager_trashed_crons" );
	}
}
delete_option( "dcm_scn_fired" );
delete_option( "dcm_scn_named_seen" );
' >/dev/null
}

cleanup() {
	wipe
	wp eval '
wp_delete_file( WPMU_PLUGIN_DIR . "/dcm-scn-listener.php" );
if ( "yes" === "'"$MU_CREATED_DIR"'" && is_dir( WPMU_PLUGIN_DIR ) && 2 === count( (array) scandir( WPMU_PLUGIN_DIR ) ) ) {
	rmdir( WPMU_PLUGIN_DIR );
}
' >/dev/null
	rm -rf "$TMP"
}
trap cleanup EXIT

wipe

LOADED="$(wpeval <<'PHP'
echo function_exists( 'dcm_scn_fixtures' ) ? count( dcm_scn_fixtures() ) : 0;
PHP
)"
eq "fixture listener loaded as a must-use plugin" 14 "$LOADED"
if [ "$LOADED" != 14 ]; then
	echo "fixtures did not load; aborting"
	exit 1
fi

# Expected hook (exact bytes) and event key per fixture, as files.
wp eval 'foreach ( dcm_scn_fixtures() as $id => $f ) { echo $id, " ", base64_encode( $f[0] ), " ", md5( serialize( $f[1] ) ), "\n"; }' | tr -d '\r' > "$TMP/fixtures.txt"
while read -r fid fhook fkey; do
	[ -n "$fid" ] || continue
	printf '%s' "$fhook" | base64 -d > "$TMP/fix.$fid.hook"
	printf '%s' "$fkey" > "$TMP/fix.$fid.key"
done < "$TMP/fixtures.txt"

# Reads a saved screen the way the browser and admin.js do.
#   events <html> <hook file> <key> <out prefix> [timestamp]
#       finds the event row and writes <out>.hook/.key/.ts/.args: the decoded
#       data-* attributes, with args parsed and re-encoded as JSON.stringify does.
#   trash <html> <hook file> <out prefix>
#       finds the trash row by its hook and writes <out>.trash_id.
# Exit 0 when found, 1 when not listed, 2 when the key is listed under another hook.
cat > "$TMP/scrape.php" <<'PHP'
<?php
$mode = $argv[1];
$html = (string) file_get_contents( $argv[2] );
$hook = (string) file_get_contents( $argv[3] );
$dec  = static function ( string $s ): string {
	return html_entity_decode( $s, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
};

if ( 'trash' === $mode ) {
	$out = $argv[4];
	preg_match_all( '/<tr data-trash-id="([^"]*)">\s*<td class="dcm-col-hook">\s*<strong>(.*?)<\/strong>/s', $html, $rows, PREG_SET_ORDER );
	foreach ( $rows as $row ) {
		if ( $dec( $row[2] ) === $hook ) {
			file_put_contents( $out . '.trash_id', $dec( $row[1] ) );
			exit( 0 );
		}
	}
	exit( 1 );
}

$key  = $argv[4];
$out  = $argv[5];
$ts   = $argv[6] ?? '';
$seen = false;
preg_match_all( '/data-hook="([^"]*)"\s+data-key="([^"]*)"\s+data-timestamp="([^"]*)"\s+data-args="([^"]*)"/', $html, $rows, PREG_SET_ORDER );
foreach ( $rows as $row ) {
	if ( $dec( $row[2] ) !== $key || ( '' !== $ts && $dec( $row[3] ) !== $ts ) ) {
		continue;
	}
	if ( $dec( $row[1] ) !== $hook ) {
		$seen = true;
		continue;
	}
	$attr = $dec( $row[4] );
	$data = json_decode( $attr, true );
	$args = ( is_array( $data ) && JSON_ERROR_NONE === json_last_error() ) ? $data : $attr;
	file_put_contents( $out . '.hook', $dec( $row[1] ) );
	file_put_contents( $out . '.key', $dec( $row[2] ) );
	file_put_contents( $out . '.ts', $dec( $row[3] ) );
	file_put_contents( $out . '.args', json_encode( $args, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	exit( 0 );
}
exit( $seen ? 2 : 1 );
PHP

# --- users and cookies ---------------------------------------------------------

SUB=dcmscn_sub
wp user get "$SUB" --field=ID >/dev/null || wp user create "$SUB" "$SUB@example.test" --role=subscriber --user_pass=dcmscn-pass >/dev/null
wp user update "$SUB" --user_pass=dcmscn-pass >/dev/null

login() {
	local jar="$1" user="$2" pass="$3"
	curl -s -o /dev/null -c "$jar" "$BASE/wp-login.php"
	curl -s -o /dev/null -b "$jar" -c "$jar" \
		--data-urlencode "log=$user" --data-urlencode "pwd=$pass" \
		--data-urlencode "wp-submit=Log In" --data-urlencode "testcookie=1" \
		--data-urlencode "redirect_to=$BASE/wp-admin/" "$BASE/wp-login.php"
}

ADMIN_JAR="$TMP/admin.jar"
SUB_JAR="$TMP/sub.jar"
login "$ADMIN_JAR" admin password
login "$SUB_JAR" "$SUB" dcmscn-pass

SCREEN_URL="$BASE/wp-admin/tools.php?page=dragon-cron-manager"
SCREEN="$(curl -s -b "$ADMIN_JAR" "$SCREEN_URL")"
NONCE="$(printf '%s' "$SCREEN" | sed -n 's/.*var dragonCronManager = {.*"nonce":"\([0-9a-f]*\)".*/\1/p' | head -1)"
if [ -z "$NONCE" ]; then
	echo "could not scrape the admin nonce; aborting"
	exit 1
fi
pass "admin nonce scraped from the Cron Manager screen"

# A subscriber never sees the screen, so mint the nonce they would hold from
# their own session (the nonce is bound to the session token).
SUB_COOKIE="$(awk '$6 ~ /^wordpress_logged_in_/ { print $7 }' "$SUB_JAR" | head -1)"
SUB_NONCE="$(wpeval <<PHP
\$_COOKIE[ LOGGED_IN_COOKIE ] = urldecode( '$SUB_COOKIE' );
wp_set_current_user( get_user_by( 'login', '$SUB' )->ID );
echo wp_create_nonce( 'dragoncronmanager_admin_nonce' );
PHP
)"
[ -n "$SUB_NONCE" ] && pass "subscriber nonce minted from their own session" || fail "subscriber nonce minted" "empty"

# ajax <jar> <action> <nonce|-> [curl --data-urlencode items ...]
# Prints the body, then a line with the HTTP status.
ajax() {
	local jar="$1" action="$2" nonce="$3"
	shift 3
	local args=( -s -b "$jar" -w '\n%{http_code}' --data-urlencode "action=$action" )
	[ "$nonce" = - ] || args+=( --data-urlencode "nonce=$nonce" )
	local kv
	for kv in "$@"; do
		args+=( --data-urlencode "$kv" )
	done
	curl "${args[@]}" "$BASE/wp-admin/admin-ajax.php"
}

body_of() { printf '%s' "$1" | sed '$d'; }
code_of() { printf '%s' "$1" | tail -n 1; }

DENIED='{"success":false,"data":{"message":"Permission denied."}}'

# refused <label> <action> [items ...]: no nonce, a bad nonce and a subscriber
# are all refused. The caller checks that nothing changed.
refused() {
	local label="$1" action="$2"
	shift 2
	local r
	r="$(ajax "$ADMIN_JAR" "$action" - "$@")"
	eq "$label: missing nonce is refused with 403" 403 "$(code_of "$r")"
	eq "$label: missing nonce answers -1" -1 "$(body_of "$r")"
	r="$(ajax "$ADMIN_JAR" "$action" deadbeef00 "$@")"
	eq "$label: bad nonce is refused with 403" 403 "$(code_of "$r")"
	eq "$label: bad nonce answers -1" -1 "$(body_of "$r")"
	r="$(ajax "$SUB_JAR" "$action" "$SUB_NONCE" "$@")"
	eq "$label: subscriber is refused" "$DENIED" "$(body_of "$r")"
}

# --- state readers ---------------------------------------------------------------

# book <id> <single|recurrence> <timestamp>
book() {
	wp eval "\$f = dcm_scn_fixtures()['$1']; echo 'single' === '$2' ? (int) wp_schedule_single_event( $3, \$f[0], \$f[1] ) : (int) wp_schedule_event( $3, '$2', \$f[0], \$f[1] );" | tr -d '\r\n'
}
# slot <id>: the next timestamp of the fixture's event (exact hook and args), or "none".
slot() {
	wp eval "\$f = dcm_scn_fixtures()['$1']; \$t = wp_next_scheduled( \$f[0], \$f[1] ); echo \$t ? \$t : 'none';" | tr -d '\r\n'
}
# at <id> <timestamp>: "yes" when the fixture is booked in exactly that slot.
at() {
	wp eval "\$f = dcm_scn_fixtures()['$1']; echo wp_get_scheduled_event( \$f[0], \$f[1], $2 ) ? 'yes' : 'no';" | tr -d '\r\n'
}
# fired <id>: how often the listener ran with exactly the fixture's arguments.
fired() {
	wp eval "\$f = dcm_scn_fixtures()['$1']; \$n = 0; foreach ( (array) get_option( 'dcm_scn_fired', array() ) as \$r ) { if ( '$1' === \$r[0] && md5( serialize( \$f[1] ) ) === \$r[1] ) { ++\$n; } } echo \$n;" | tr -d '\r\n'
}
# trashed <id>: how many trash entries hold exactly the fixture's hook and args.
trashed() {
	wp eval "\$f = dcm_scn_fixtures()['$1']; \$n = 0; foreach ( (array) get_option( 'dragoncronmanager_trashed_crons', array() ) as \$e ) { if ( \$e['hook'] === \$f[0] && \$e['args'] === \$f[1] ) { ++\$n; } } echo \$n;" | tr -d '\r\n'
}
# state: fingerprint of every dcm_scn_ booking, the trash list and the listener record.
state() {
	wp eval '
$mine = array();
foreach ( (array) _get_cron_array() as $ts => $hooks ) {
	foreach ( (array) $hooks as $hook => $events ) {
		if ( 0 === strpos( (string) $hook, "dcm_scn_" ) ) {
			$mine[] = array( $ts, $hook, $events );
		}
	}
}
echo md5( serialize( array( $mine, get_option( "dragoncronmanager_trashed_crons", array() ), get_option( "dcm_scn_fired", array() ) ) ) );
' | tr -d '\r\n'
}
# my_logs: run-log rows for dcm_scn_ hooks.
my_logs() {
	wp eval 'global $wpdb; echo (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}dcm_log WHERE hook LIKE \"dcm\\\\_scn\\\\_%\"" );' | tr -d '\r\n'
}

# events_row <id> [timestamp]: scrape the fixture's row from the Events tab into $TMP/row.*
events_row() {
	rm -f "$TMP"/row.*
	curl -s -b "$ADMIN_JAR" "$SCREEN_URL&tab=events" > "$TMP/events.html"
	php "$TMP/scrape.php" events "$TMP/events.html" "$TMP/fix.$1.hook" "$(cat "$TMP/fix.$1.key")" "$TMP/row" "${2:-}"
}
# trash_row <id>: scrape the fixture's row from the Trash tab into $TMP/row.trash_id
trash_row() {
	rm -f "$TMP"/row.*
	curl -s -b "$ADMIN_JAR" "$SCREEN_URL&tab=trash" > "$TMP/trash.html"
	php "$TMP/scrape.php" trash "$TMP/trash.html" "$TMP/fix.$1.hook" "$TMP/row"
}
# The fields admin.js posts for the scraped row.
RUN_FIELDS=( "hook@$TMP/row.hook" "args@$TMP/row.args" "key@$TMP/row.key" "timestamp@$TMP/row.ts" )
TEST_FIELDS=( "hook@$TMP/row.hook" "args@$TMP/row.args" "key@$TMP/row.key" )
TRASH_FIELDS=( "hook@$TMP/row.hook" "key@$TMP/row.key" "timestamp@$TMP/row.ts" )

NOW="$(date +%s)"
FAR=$(( NOW + 2 * 86400 ))

# --- 1. the screen and its tab parameter ------------------------------------------

echo "--- screen"
for tab in "" "&tab=events" "&tab=trash" "&tab=logs" "&tab=schedules" "&tab=nope" "&tab=%3Cscript%3Ealert(1)%3C%2Fscript%3E" "&tab[]=events"; do
	r="$(curl -s -b "$ADMIN_JAR" -w '\n%{http_code}' "$SCREEN_URL$tab")"
	eq "screen renders with [$tab]" 200 "$(code_of "$r")"
	has "screen with [$tab] shows the dashboard" 'dcm-dashboard' "$(body_of "$r")"
	hasnt "screen with [$tab] echoes no script from the tab" '<script>alert(1)' "$(body_of "$r")"
done
r="$(curl -s -b "$ADMIN_JAR" "$SCREEN_URL")"
has "no tab shows the Events tab" 'dcm-events-table' "$r"
r="$(curl -s -b "$ADMIN_JAR" "$SCREEN_URL&tab=schedules")"
has "schedules tab lists the hourly schedule" '<code>hourly</code>' "$r"
r="$(curl -s -b "$SUB_JAR" -o /dev/null -w '%{http_code}' "$SCREEN_URL")"
eq "subscriber cannot open the screen" 403 "$r"

# --- 2. refusals: every handler, nothing changes -----------------------------------

echo "--- refusals"
eq "book plain recurring event" 1 "$(book plain daily "$FAR")"
eq "book upper recurring event" 1 "$(book upper daily "$FAR")"
events_row plain; eq "plain row is listed" 0 "$?"
cp "$TMP/row.hook" "$TMP/p.hook"; cp "$TMP/row.args" "$TMP/p.args"; cp "$TMP/row.key" "$TMP/p.key"; cp "$TMP/row.ts" "$TMP/p.ts"
P_RUN=( "hook@$TMP/p.hook" "args@$TMP/p.args" "key@$TMP/p.key" "timestamp@$TMP/p.ts" )
P_TRASH=( "hook@$TMP/p.hook" "key@$TMP/p.key" "timestamp@$TMP/p.ts" )

# One entry in the trash to aim restore/delete/empty at.
events_row upper; eq "upper row is listed" 0 "$?"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_trash_event "$NONCE" "${TRASH_FIELDS[@]}")"
has "trash upper (setup)" '"success":true' "$(body_of "$r")"
trash_row upper; eq "upper is listed on the Trash tab" 0 "$?"
cp "$TMP/row.trash_id" "$TMP/u.trash_id"

# One manual run so the run log holds a row of ours.
r="$(ajax "$ADMIN_JAR" dragoncronmanager_test_event "$NONCE" "hook@$TMP/p.hook" "args@$TMP/p.args" "key@$TMP/p.key")"
has "test plain (setup)" '"success":true' "$(body_of "$r")"
LOGS_BEFORE="$(my_logs)"
ne "run log holds rows for our hooks" 0 "$LOGS_BEFORE"

BEFORE="$(state)"
refused "run" dragoncronmanager_run_event "${P_RUN[@]}"
refused "test" dragoncronmanager_test_event "hook@$TMP/p.hook" "args@$TMP/p.args" "key@$TMP/p.key"
refused "trash" dragoncronmanager_trash_event "${P_TRASH[@]}"
refused "restore" dragoncronmanager_restore_event "trash_id@$TMP/u.trash_id"
refused "delete" dragoncronmanager_delete_event "trash_id@$TMP/u.trash_id"
refused "empty trash" dragoncronmanager_empty_trash
refused "clear logs" dragoncronmanager_clear_logs
refused "diagnose" dragoncronmanager_diagnose
refused "add" dragoncronmanager_add_event "hook=dcm_scn_added_daily" "schedule=daily" "local_time=2031-01-15T09:30" "args=[]"
eq "refused requests changed no booking, trash entry or run" "$BEFORE" "$(state)"
eq "refused clear left the run log alone" "$LOGS_BEFORE" "$(my_logs)"
eq "refused add scheduled nothing" none "$(slot added1)"

# --- 3. events are addressed exactly, whatever their hook and arguments ------------

echo "--- exact hooks and arguments"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_restore_event "$NONCE" "trash_id@$TMP/u.trash_id")"
has "restore upper (setup)" '"success":true' "$(body_of "$r")"
wipe

for id in upper spaces percent multi tags; do
	eq "[$id] booked daily" 1 "$(book "$id" daily "$FAR")"
	events_row "$id"; eq "[$id] row carries the exact hook" 0 "$?"

	r="$(ajax "$ADMIN_JAR" dragoncronmanager_test_event "$NONCE" "${TEST_FIELDS[@]}")"
	has "[$id] Test runs it" '"success":true' "$(body_of "$r")"
	has "[$id] Test leaves the schedule" 'schedule unchanged' "$(body_of "$r")"
	eq "[$id] Test ran the callback with the exact arguments" 1 "$(fired "$id")"
	eq "[$id] Test kept the booking" "$FAR" "$(slot "$id")"

	r="$(ajax "$ADMIN_JAR" dragoncronmanager_run_event "$NONCE" "${RUN_FIELDS[@]}")"
	has "[$id] Run runs it" '"success":true' "$(body_of "$r")"
	has "[$id] Run reschedules it" '"rescheduled":true' "$(body_of "$r")"
	eq "[$id] Run ran the callback with the exact arguments" 2 "$(fired "$id")"
	ne "[$id] Run moved the booking" "$FAR" "$(slot "$id")"
	ne "[$id] Run kept it scheduled" none "$(slot "$id")"
	eq "[$id] Run left nothing in the old slot" no "$(at "$id" "$FAR")"

	events_row "$id"; eq "[$id] rescheduled row is listed" 0 "$?"
	SLOT_BEFORE="$(slot "$id")"
	r="$(ajax "$ADMIN_JAR" dragoncronmanager_trash_event "$NONCE" "${TRASH_FIELDS[@]}")"
	has "[$id] Trash moves it to the trash" 'moved to trash' "$(body_of "$r")"
	eq "[$id] trashed event is unscheduled" none "$(slot "$id")"
	eq "[$id] trash holds the exact hook and arguments" 1 "$(trashed "$id")"

	trash_row "$id"; eq "[$id] Trash tab lists it" 0 "$?"
	r="$(ajax "$ADMIN_JAR" dragoncronmanager_restore_event "$NONCE" "trash_id@$TMP/row.trash_id")"
	has "[$id] Restore schedules it again" 'restored successfully' "$(body_of "$r")"
	eq "[$id] restored event is back in its own slot with the exact hook and arguments" "$SLOT_BEFORE" "$(slot "$id")"
	has "[$id] Restore says when it next runs" 'Its next run is ' "$(body_of "$r")"
	eq "[$id] restore emptied its trash entry" 0 "$(trashed "$id")"

	events_row "$id"; eq "[$id] restored row is listed" 0 "$?"
	r="$(ajax "$ADMIN_JAR" dragoncronmanager_trash_event "$NONCE" "${TRASH_FIELDS[@]}")"
	has "[$id] Trash again" 'moved to trash' "$(body_of "$r")"
	trash_row "$id"; eq "[$id] Trash tab lists it again" 0 "$?"
	r="$(ajax "$ADMIN_JAR" dragoncronmanager_delete_event "$NONCE" "trash_id@$TMP/row.trash_id")"
	eq "[$id] Delete removes it for good" '{"success":true,"data":{"message":"Cron event permanently deleted."}}' "$(body_of "$r")"
	eq "[$id] deleted event is gone from the trash" 0 "$(trashed "$id")"
	eq "[$id] deleted event is not scheduled" none "$(slot "$id")"
done

# --- 4. one-off events: the clicked booking, and only a scheduled one ---------------

echo "--- one-off events"
EARLY=$(( NOW + 86400 ))
LATE=$(( NOW + 3 * 86400 ))
eq "book single early" 1 "$(book single single "$EARLY")"
eq "book single late" 1 "$(book single single "$LATE")"
events_row single "$LATE"; eq "late single row is listed" 0 "$?"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_run_event "$NONCE" "${RUN_FIELDS[@]}")"
has "Run on the late row runs it" 'removed from the schedule' "$(body_of "$r")"
eq "the clicked booking is consumed" no "$(at single "$LATE")"
eq "the other booking is untouched" yes "$(at single "$EARLY")"
eq "the one-off ran once" 1 "$(fired single)"

events_row single "$EARLY"; eq "early single row is listed" 0 "$?"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_trash_event "$NONCE" "${TRASH_FIELDS[@]}")"
has "trash the early one-off" 'moved to trash' "$(body_of "$r")"
eq "the trashed one-off is unscheduled" no "$(at single "$EARLY")"
trash_row single; eq "the one-off is on the Trash tab" 0 "$?"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_restore_event "$NONCE" "trash_id@$TMP/row.trash_id")"
has "restore the one-off" 'restored successfully' "$(body_of "$r")"
eq "the restored one-off keeps its own time" yes "$(at single "$EARLY")"
eq "the restored one-off did not run" 1 "$(fired single)"

printf '%s' "dcm_scn_ghost" > "$TMP/g.hook"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_run_event "$NONCE" "hook@$TMP/g.hook" "args=[]")"
has "a hook with a callback but no booking is not run" 'No scheduled event matches this hook and arguments.' "$(body_of "$r")"
eq "the unscheduled hook did not fire" 0 "$(fired ghost)"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_run_event "$NONCE" "hook=dcm_scn_no_callback" "args=[]")"
has "a hook without callbacks is reported" 'No callbacks registered for this hook.' "$(body_of "$r")"

# --- 5. malformed requests ----------------------------------------------------------

echo "--- malformed input"
BEFORE="$(state)"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_run_event "$NONCE" "args=[]")"
eq "run without a hook" '{"success":false,"data":{"message":"Invalid hook."}}' "$(body_of "$r")"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_run_event "$NONCE" "hook[]=dcm_scn_single" "args[]=x" "key[]=y" "timestamp[]=1")"
eq "run with arrays for every field" '{"success":false,"data":{"message":"Invalid hook."}}' "$(body_of "$r")"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_test_event "$NONCE" "hook[]=dcm_scn_single")"
eq "test with an array hook" '{"success":false,"data":{"message":"Invalid hook."}}' "$(body_of "$r")"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_trash_event "$NONCE" "hook=dcm_scn_single")"
eq "trash without key and timestamp" '{"success":false,"data":{"message":"Invalid parameters."}}' "$(body_of "$r")"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_trash_event "$NONCE" "hook[]=dcm_scn_single" "key[]=x" "timestamp[]=5")"
eq "trash with arrays for every field" '{"success":false,"data":{"message":"Invalid parameters."}}' "$(body_of "$r")"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_trash_event "$NONCE" "hook=dcm_scn_single" "key=$(cat "$TMP/fix.single.key")" "timestamp=12345")"
has "trash at a slot with no such event" 'No scheduled event matches this hook, arguments and time.' "$(body_of "$r")"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_restore_event "$NONCE")"
eq "restore without an id" '{"success":false,"data":{"message":"Invalid trash ID."}}' "$(body_of "$r")"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_restore_event "$NONCE" "trash_id[]=x")"
eq "restore with an array id" '{"success":false,"data":{"message":"Invalid trash ID."}}' "$(body_of "$r")"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_restore_event "$NONCE" "trash_id=trash_nope.1")"
eq "restore of an unknown id" '{"success":false,"data":{"success":false,"message":"Trashed event not found."}}' "$(body_of "$r")"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_delete_event "$NONCE" "trash_id=trash_nope.1")"
eq "delete of an unknown id" '{"success":false,"data":{"message":"Failed to delete cron event."}}' "$(body_of "$r")"
eq "malformed requests changed nothing" "$BEFORE" "$(state)"

# --- 6. Add Event -------------------------------------------------------------------

echo "--- add event"
ADD_ARGS='[{"a":[1,"two",{"deep":null}]},"it'"'"'s \"quoted\"","back\\slash \\\\double","<b>x</b> %41  two & ünï"]'
printf '%s' "$ADD_ARGS" > "$TMP/add.args"
ADD_B64="$(base64 < "$TMP/add.args" | tr -d '\n')"
WANT_TS="$(wp eval 'echo ( new DateTimeImmutable( "2031-01-15 09:30:00", wp_timezone() ) )->getTimestamp();' | tr -d '\r\n')"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_add_event "$NONCE" "hook=dcm_scn_added_daily" "schedule=daily" "local_time=2031-01-15T09:30" "args@$TMP/add.args")"
eq "add a daily event with nested, quoted and backslashed arguments" '{"success":true,"data":{"message":"Event scheduled.","due_now":false}}' "$(body_of "$r")"
GOT="$(wp eval "\$e = wp_get_scheduled_event( 'dcm_scn_added_daily', json_decode( base64_decode( '$ADD_B64' ), true ), $WANT_TS ); echo \$e ? \$e->schedule : 'none';" | tr -d '\r\n')"
eq "the event holds exactly the posted arguments, at the site-time slot" daily "$GOT"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_add_event "$NONCE" "hook=dcm_scn_added_daily" "schedule=hourly" "local_time=2031-02-01T10:00" "args@$TMP/add.args")"
has "a second recurring booking with the same arguments is refused" 'is already scheduled to repeat with these arguments' "$(body_of "$r")"

r="$(ajax "$ADMIN_JAR" dragoncronmanager_add_event "$NONCE" "hook=dcm_scn_added_unix" "schedule=" "timestamp=$LATE" "args=[]")"
has "add a single event by Unix timestamp" '"message":"Event scheduled."' "$(body_of "$r")"
eq "the single event sits at that timestamp" yes "$(at added4 "$LATE")"

r="$(ajax "$ADMIN_JAR" dragoncronmanager_add_event "$NONCE" "hook=dcm_scn_added_array" "schedule[]=daily" "local_time=2031-03-01T10:00" "args[]=x")"
has "array schedule and args fall back to a single event without arguments" '"message":"Event scheduled."' "$(body_of "$r")"
GOT="$(wp eval '$e = wp_get_scheduled_event( "dcm_scn_added_array", array() ); echo $e ? var_export( $e->schedule, true ) : "none";' | tr -d '\r\n')"
eq "that event is a one-off with no arguments" false "$GOT"

r="$(ajax "$ADMIN_JAR" dragoncronmanager_add_event "$NONCE" "hook=dcm_scn_added_single" "schedule=" "local_time=" "args=[]")"
has "a single event with no first run is due now" '"due_now":true' "$(body_of "$r")"

BEFORE="$(state)"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_add_event "$NONCE" "hook=dcm_scn bad hook!" "schedule=" "args=[]")"
has "a hook with spaces or punctuation is refused" 'Enter a valid hook name' "$(body_of "$r")"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_add_event "$NONCE" "hook[]=dcm_scn_arr" "schedule=" "args=[]")"
has "an array hook is refused" 'Enter a valid hook name' "$(body_of "$r")"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_add_event "$NONCE" "hook=dcm_scn_added_x" "schedule=dcm_scn_nope" "args=[]")"
eq "an unknown schedule is refused" '{"success":false,"data":{"message":"Unknown schedule."}}' "$(body_of "$r")"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_add_event "$NONCE" "hook=dcm_scn_added_x" "schedule=" "local_time=next tuesday-ish" "args=[]")"
has "an unreadable first run is refused" 'Enter the first run as a date and time' "$(body_of "$r")"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_add_event "$NONCE" "hook=dcm_scn_added_x" "schedule=" "local_time=2031-01-15T09:30" "args={not json")"
has "invalid JSON arguments are refused" 'Arguments must be valid JSON' "$(body_of "$r")"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_add_event "$NONCE" "hook=dcm_scn_added_x" "schedule=" "local_time=2031-01-15T09:30" "args=\"text\"")"
has "JSON arguments that are not an array are refused" 'Arguments must be valid JSON' "$(body_of "$r")"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_add_event "$NONCE" "hook=dcm_scn_added_x" "schedule=" "local_time=2031-01-15T09:30" 'args={"post_id":5}')"
has "a JSON object (named arguments) is refused" 'Arguments must be valid JSON' "$(body_of "$r")"
GOT="$(wp eval 'echo wp_next_scheduled( "dcm_scn_added_x" ) ? "booked" : "none";' | tr -d '\r\n')"
eq "refused Add Event requests scheduled nothing" none "$GOT"

# --- 7. automatic runs through a real wp-cron.php request ---------------------------

echo "--- wp-cron.php tick"
eq "run logging is on" 1 "$(wp eval 'echo (int) (bool) get_option( "dragoncronmanager_log_enabled", true );' | tr -d '\r\n')"
eq "book a due one-off" 1 "$(book tick single $(( $(date +%s) - 5 )))"
TICKED=0
for _ in 1 2 3 4 5 6; do
	# Each request runs one due dcm_scn_ event (see the listener).
	curl -s -o /dev/null "$BASE/wp-cron.php?doing_wp_cron=$RUN.5&dcm_scn_only=1"
	TICKED="$(fired tick)"
	[ "$TICKED" = 0 ] || break
done
eq "wp-cron.php ran the due event with its arguments" 1 "$TICKED"
GOT="$(wp eval 'global $wpdb; echo (string) $wpdb->get_var( $wpdb->prepare( "SELECT CONCAT( source, \"/\", status ) FROM {$wpdb->prefix}dcm_log WHERE hook = %s ORDER BY id DESC LIMIT 1", "dcm_scn_tick" ) );' | tr -d '\r\n')"
eq "the automatic run is in the run log as completed" auto/completed "$GOT"
r="$(curl -s -b "$ADMIN_JAR" "$SCREEN_URL&tab=logs")"
has "the Run Log tab lists the automatic run" '<code>dcm_scn_tick</code>' "$r"

eq "book a due one-off with string-keyed arguments" 1 "$(book named single $(( $(date +%s) - 5 )))"
NAMED=0
for _ in 1 2 3 4 5 6; do
	curl -s -o /dev/null "$BASE/wp-cron.php?doing_wp_cron=$RUN.6&dcm_scn_only=1"
	NAMED="$(fired named)"
	[ "$NAMED" = 0 ] || break
done
eq "wp-cron.php ran the string-keyed event with its arguments" 1 "$NAMED"
eq "its named-parameter callback got both arguments" "user_id=7 template=welcome" "$(wp option get dcm_scn_named_seen | tr -d '\r\n')"
eq "the string-keyed event is no longer scheduled" none "$(slot named)"
GOT="$(wp eval 'global $wpdb; echo (string) $wpdb->get_var( $wpdb->prepare( "SELECT CONCAT( source, \"/\", status, \" \", args ) FROM {$wpdb->prefix}dcm_log WHERE hook = %s ORDER BY id DESC LIMIT 1", "dcm_scn_named" ) );' | tr -d '\r\n')"
eq "the string-keyed run is in the run log as completed" 'auto/completed {"user_id":7,"template":"welcome"}' "$GOT"
r="$(curl -s -o /dev/null -w '%{http_code}' "$BASE/")"
eq "the front page answers" 200 "$r"

# --- 8. cron doctor, empty trash, clear logs ----------------------------------------

echo "--- doctor, empty trash, clear logs"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_diagnose "$NONCE")"
has "diagnose answers with findings" '"success":true,"data":{"findings":[' "$(body_of "$r")"
has "diagnose reports the last activity" '"last_activity":"Last logged cron activity:' "$(body_of "$r")"

OTHERS="$(wp eval '$n = 0; foreach ( (array) get_option( "dragoncronmanager_trashed_crons", array() ) as $e ) { if ( 0 !== strpos( (string) $e["hook"], "dcm_scn_" ) ) { ++$n; } } echo $n;' | tr -d '\r\n')"
if [ "$OTHERS" = 0 ]; then
	eq "book plain" 1 "$(book plain daily "$FAR")"
	eq "book multi" 1 "$(book multi daily "$FAR")"
	for id in plain multi; do
		events_row "$id"
		r="$(ajax "$ADMIN_JAR" dragoncronmanager_trash_event "$NONCE" "${TRASH_FIELDS[@]}")"
		has "trash $id" 'moved to trash' "$(body_of "$r")"
	done
	r="$(ajax "$ADMIN_JAR" dragoncronmanager_empty_trash "$NONCE")"
	eq "empty trash deletes both entries" '{"success":true,"data":{"message":"2 cron events permanently deleted."}}' "$(body_of "$r")"
	eq "the trash is empty" 0 "$(wp eval 'echo count( (array) get_option( "dragoncronmanager_trashed_crons", array() ) );' | tr -d '\r\n')"
	r="$(ajax "$ADMIN_JAR" dragoncronmanager_empty_trash "$NONCE")"
	eq "emptying an empty trash" '{"success":true,"data":{"message":"0 cron events permanently deleted."}}' "$(body_of "$r")"
else
	fail "empty trash" "the trash holds $OTHERS entries that are not ours; not emptied"
fi

ne "run log holds our rows before clearing" 0 "$(my_logs)"
r="$(ajax "$ADMIN_JAR" dragoncronmanager_clear_logs "$NONCE")"
eq "clear logs" '{"success":true,"data":{"message":"Logs cleared successfully."}}' "$(body_of "$r")"
eq "our run-log rows are gone" 0 "$(my_logs)"

# --- 9. debug.log: nothing new from this plugin --------------------------------------

echo "--- debug.log"
NEW_LINES="$(wp eval '
$file = WP_CONTENT_DIR . "/debug.log";
$from = '"$LOG_START"';
if ( is_readable( $file ) && filesize( $file ) > $from ) {
	$h = fopen( $file, "r" );
	fseek( $h, $from );
	while ( false !== ( $line = fgets( $h ) ) ) {
		if ( false !== strpos( $line, "/plugins/dragon-cron-manager" ) ) {
			echo $line;
		}
	}
	fclose( $h );
}
')"
eq "no PHP notices, warnings or errors naming dragon-cron-manager since the run began" "" "$NEW_LINES"

TOTAL=$(( PASS + FAIL ))
echo "$PASS/$TOTAL passed"
[ "$FAIL" -eq 0 ]
