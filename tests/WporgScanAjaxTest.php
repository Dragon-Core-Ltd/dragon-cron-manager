<?php
/**
 * The AJAX handlers: nonce and capability first in each handler's own body,
 * every posted field read through a core sanitizer, and hooks and arguments
 * read byte for byte so any scheduled event can be addressed.
 *
 * @package DragonCronManager
 */

use DragonCronManager\Ajax;
use DragonCronManager\Cron;
use DragonCronManager\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WporgScanAjaxTest extends TestCase {

	private const TRASH = 'dragoncronmanager_trashed_crons';

	private Ajax $ajax;

	/**
	 * Arguments the listener received, one entry per run.
	 *
	 * @var array<int, array>
	 */
	private array $received = array();

	protected function setUp(): void {
		dragoncronmanager_test_reset();
		update_option( 'dragoncronmanager_log_enabled', false );
		$_POST          = array();
		$_REQUEST       = array();
		$this->received = array();
		$this->ajax     = new Ajax( new Cron(), new Logger() );
	}

	protected function tearDown(): void {
		$_POST    = array();
		$_REQUEST = array();
	}

	/**
	 * Post fields the way admin-ajax.php sees them: slashed, mirrored into $_REQUEST.
	 *
	 * @param array       $fields Unslashed fields.
	 * @param string|null $nonce  Nonce, or null to leave it out.
	 */
	private function post( array $fields, ?string $nonce = 'test-nonce' ): void {
		if ( null !== $nonce ) {
			$fields['nonce'] = $nonce;
		}
		$slashed  = map_deep(
			$fields,
			static function ( $leaf ) {
				return is_string( $leaf ) ? addslashes( $leaf ) : $leaf;
			}
		);
		$_POST    = $slashed;
		$_REQUEST = $slashed;
	}

	private function call( string $method ): DragonCronManager_Test_Json_Exit {
		try {
			$this->ajax->$method();
		} catch ( DragonCronManager_Test_Json_Exit $e ) {
			return $e;
		}
		$this->fail( 'handler did not send a JSON response' );
	}

	private function expect_die( string $method ): DragonCronManager_Test_Die {
		try {
			$this->ajax->$method();
		} catch ( DragonCronManager_Test_Die $e ) {
			return $e;
		}
		$this->fail( 'handler did not end the request' );
	}

	/**
	 * Give a hook a callback that records what it was called with.
	 */
	private function listen( string $hook ): void {
		add_action(
			$hook,
			function ( ...$args ) {
				$this->received[] = $args;
			},
			10,
			20
		);
	}

	private static function key( array $args ): string {
		return md5( serialize( $args ) );
	}

	/**
	 * Everything a handler could change: the schedule, the options and what ran.
	 */
	private function state(): array {
		return array(
			$GLOBALS['dragoncronmanager_test_cron'],
			$GLOBALS['dragoncronmanager_test_options'],
			$GLOBALS['dragoncronmanager_test_fired'],
			$GLOBALS['wpdb']->queries,
		);
	}

	/**
	 * A booked recurring event, one trash entry and the fields each handler takes.
	 *
	 * @return array<string, array<string, string>> Handler method => fields.
	 */
	private function seed(): array {
		$when = time() + 600;
		wp_schedule_event( $when, 'hourly', 'seed_hook', array( 'a' ) );
		$this->listen( 'seed_hook' );
		update_option(
			self::TRASH,
			array(
				'trash_1.5' => array(
					'hook'       => 'trashed_hook',
					'args'       => array(),
					'schedule'   => 'daily',
					'interval'   => DAY_IN_SECONDS,
					'trashed_at' => time(),
					'expires_at' => time() + DAY_IN_SECONDS,
				),
			)
		);

		$event = array(
			'hook'      => 'seed_hook',
			'args'      => '["a"]',
			'key'       => self::key( array( 'a' ) ),
			'timestamp' => (string) $when,
		);

		return array(
			'handle_run_event'     => $event,
			'handle_test_event'    => $event,
			'handle_trash_event'   => $event,
			'handle_restore_event' => array( 'trash_id' => 'trash_1.5' ),
			'handle_delete_event'  => array( 'trash_id' => 'trash_1.5' ),
			'handle_empty_trash'   => array(),
			'handle_clear_logs'    => array(),
			'handle_diagnose'      => array(),
			'handle_add_event'     => array(
				'hook'       => 'added_hook',
				'schedule'   => 'daily',
				'local_time' => '2031-01-15T09:30',
				'args'       => '[]',
			),
		);
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function handlers(): array {
		$out = array();
		foreach ( array( 'handle_run_event', 'handle_test_event', 'handle_trash_event', 'handle_restore_event', 'handle_delete_event', 'handle_empty_trash', 'handle_clear_logs', 'handle_diagnose', 'handle_add_event' ) as $method ) {
			$out[ $method ] = array( $method );
		}
		return $out;
	}

	#[DataProvider( 'handlers' )]
	public function test_a_missing_nonce_is_refused_and_nothing_changes( string $method ): void {
		$fields = $this->seed()[ $method ];
		$before = $this->state();
		$this->post( $fields, null );

		$die = $this->expect_die( $method );

		$this->assertSame( '-1', $die->getMessage() );
		$this->assertSame( 403, $die->status );
		$this->assertSame( $before, $this->state() );
		$this->assertSame( array(), $this->received );
	}

	#[DataProvider( 'handlers' )]
	public function test_a_wrong_nonce_is_refused_and_nothing_changes( string $method ): void {
		$fields = $this->seed()[ $method ];
		$before = $this->state();
		$this->post( $fields, 'not-the-nonce' );

		$die = $this->expect_die( $method );

		$this->assertSame( 403, $die->status );
		$this->assertSame( $before, $this->state() );
		$this->assertSame( array(), $this->received );
	}

	#[DataProvider( 'handlers' )]
	public function test_a_nonce_sent_as_an_array_is_refused( string $method ): void {
		$fields          = $this->seed()[ $method ];
		$before          = $this->state();
		$fields['nonce'] = array( 'test-nonce' );
		$this->post( $fields, null );

		$this->assertSame( 403, $this->expect_die( $method )->status );
		$this->assertSame( $before, $this->state() );
	}

	#[DataProvider( 'handlers' )]
	public function test_a_user_without_the_capability_is_refused_and_nothing_changes( string $method ): void {
		$fields = $this->seed()[ $method ];
		$before = $this->state();
		$GLOBALS['dragoncronmanager_test_denied_caps'] = array( 'manage_options' );
		$this->post( $fields );

		$response = $this->call( $method );

		$this->assertFalse( $response->success );
		$this->assertSame( array( 'message' => 'Permission denied.' ), $response->data );
		$this->assertSame( $before, $this->state() );
		$this->assertSame( array(), $this->received );
	}

	public function test_valid_requests_do_what_they_did_before(): void {
		$fields = $this->seed();
		$when   = (int) $fields['handle_run_event']['timestamp'];

		$this->post( $fields['handle_test_event'] );
		$response = $this->call( 'handle_test_event' );
		$this->assertTrue( $response->success );
		$this->assertFalse( $response->data['rescheduled'] );
		$this->assertSame( array( array( 'a' ) ), $this->received );
		$this->assertSame( $when, wp_next_scheduled( 'seed_hook', array( 'a' ) ) );

		$this->post( $fields['handle_run_event'] );
		$response = $this->call( 'handle_run_event' );
		$this->assertTrue( $response->success );
		$this->assertTrue( $response->data['rescheduled'] );
		$this->assertCount( 2, $this->received );
		$moved = wp_next_scheduled( 'seed_hook', array( 'a' ) );
		$this->assertNotSame( $when, $moved );
		$this->assertFalse( wp_get_scheduled_event( 'seed_hook', array( 'a' ), $when ) );

		$this->post( array( 'timestamp' => (string) $moved ) + $fields['handle_trash_event'] );
		$response = $this->call( 'handle_trash_event' );
		$this->assertTrue( $response->success );
		$this->assertFalse( wp_next_scheduled( 'seed_hook', array( 'a' ) ) );
		$this->assertCount( 2, get_option( self::TRASH ) );

		$this->post( $fields['handle_restore_event'] );
		$response = $this->call( 'handle_restore_event' );
		$this->assertTrue( $response->success );
		$this->assertStringStartsWith( 'Cron event "trashed_hook" restored successfully. Its next run is ', $response->data['message'] );
		$this->assertNotFalse( wp_next_scheduled( 'trashed_hook' ) );
		$this->assertArrayNotHasKey( 'trash_1.5', get_option( self::TRASH ) );

		$trash_id = (string) array_key_first( get_option( self::TRASH ) );
		$this->post( array( 'trash_id' => $trash_id ) );
		$response = $this->call( 'handle_delete_event' );
		$this->assertTrue( $response->success );
		$this->assertSame( array( 'message' => 'Cron event permanently deleted.' ), $response->data );
		$this->assertSame( array(), get_option( self::TRASH ) );

		$this->post( $fields['handle_add_event'] );
		$response = $this->call( 'handle_add_event' );
		$this->assertTrue( $response->success );
		$this->assertSame(
			array(
				'message' => 'Event scheduled.',
				'due_now' => false,
			),
			$response->data
		);
		$this->assertSame( gmmktime( 9, 30, 0, 1, 15, 2031 ), wp_next_scheduled( 'added_hook' ) );
		$this->assertSame( 'daily', wp_get_scheduled_event( 'added_hook' )->schedule );
	}

	/**
	 * Hook names other plugins could have chosen.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function exotic_hooks(): array {
		return array(
			'uppercase'              => array( 'My_Plugin_DailySync' ),
			'dots and slashes'       => array( 'vendor.plugin/task.run' ),
			'namespaced callback'    => array( 'Vendor\\Plugin\\Tasks::run' ),
			'colons'                 => array( 'plugin:queue:flush' ),
			'single spaces'          => array( 'my plugin daily task' ),
			'double and edge spaces' => array( ' padded  hook ' ),
			'percent octet'          => array( 'sync%41batch%20two' ),
			'bare percent'           => array( '100% done' ),
			'plus and ampersand'     => array( 'a+b&c=d' ),
			'html entity'            => array( 'a&amp;b' ),
			'multibyte'              => array( 'задача_日本語_ünï' ),
			'tag'                    => array( '<b>bold</b>_hook' ),
			'angle brackets'         => array( 'a < b > c <unclosed' ),
			'quotes'                 => array( 'it\'s "quoted"' ),
			'trailing backslash'     => array( 'ends\\with\\' ),
			'tab and newline'        => array( "tab\there\nnewline" ),
			'brackets'               => array( 'hook[0]{x}' ),
			'zero'                   => array( '0' ),
			'digits'                 => array( '123' ),
		);
	}

	/**
	 * Arguments with nested arrays, quotes, backslashes and markup.
	 */
	private static function exotic_args(): array {
		return array(
			array(
				'nested' => array( 1, 'two', array( 'deep' => array( 'x' => null ) ) ),
			),
			'it\'s "quoted"',
			'back\\slash \\\\double \\n',
			'<b>tag</b> %41  two  spaces &amp; ünï',
			"line one\r\nline two\tend",
			'',
			0,
			false,
			-3.5,
		);
	}

	#[DataProvider( 'exotic_hooks' )]
	public function test_run_reschedules_a_recurring_event_whatever_its_hook( string $hook ): void {
		$args = self::exotic_args();
		$when = time() + 600;
		wp_schedule_event( $when, 'hourly', $hook, $args );
		$this->listen( $hook );
		$this->post(
			array(
				'hook'      => $hook,
				'args'      => json_encode( $args ),
				'key'       => self::key( $args ),
				'timestamp' => (string) $when,
			)
		);

		$response = $this->call( 'handle_run_event' );

		$this->assertTrue( $response->success, (string) ( $response->data['message'] ?? '' ) );
		$this->assertTrue( $response->data['rescheduled'] );
		$this->assertSame( array( $args ), $this->received );
		$this->assertFalse( wp_get_scheduled_event( $hook, $args, $when ) );
		$this->assertSame( 'hourly', wp_get_scheduled_event( $hook, $args )->schedule );
	}

	#[DataProvider( 'exotic_hooks' )]
	public function test_run_consumes_a_one_off_event_whatever_its_hook( string $hook ): void {
		$args = self::exotic_args();
		$when = time() + 600;
		wp_schedule_single_event( $when, $hook, $args );
		$this->listen( $hook );
		$this->post(
			array(
				'hook'      => $hook,
				'args'      => json_encode( $args ),
				'key'       => self::key( $args ),
				'timestamp' => (string) $when,
			)
		);

		$response = $this->call( 'handle_run_event' );

		$this->assertTrue( $response->success, (string) ( $response->data['message'] ?? '' ) );
		$this->assertSame( array( $args ), $this->received );
		$this->assertFalse( wp_next_scheduled( $hook, $args ) );
	}

	#[DataProvider( 'exotic_hooks' )]
	public function test_test_runs_an_event_and_keeps_its_booking_whatever_its_hook( string $hook ): void {
		$args = self::exotic_args();
		$when = time() + 600;
		wp_schedule_event( $when, 'daily', $hook, $args );
		$this->listen( $hook );
		$this->post(
			array(
				'hook' => $hook,
				'args' => json_encode( $args ),
				'key'  => self::key( $args ),
			)
		);

		$response = $this->call( 'handle_test_event' );

		$this->assertTrue( $response->success, (string) ( $response->data['message'] ?? '' ) );
		$this->assertSame( array( $args ), $this->received );
		$this->assertSame( $when, wp_next_scheduled( $hook, $args ) );
	}

	#[DataProvider( 'exotic_hooks' )]
	public function test_trash_restore_and_delete_address_an_event_whatever_its_hook( string $hook ): void {
		$args = self::exotic_args();
		$when = time() + 600;
		wp_schedule_event( $when, 'daily', $hook, $args );
		$this->post(
			array(
				'hook'      => $hook,
				'key'       => self::key( $args ),
				'timestamp' => (string) $when,
			)
		);

		$response = $this->call( 'handle_trash_event' );

		$this->assertTrue( $response->success, (string) ( $response->data['message'] ?? '' ) );
		$this->assertFalse( wp_next_scheduled( $hook, $args ) );
		$trash = get_option( self::TRASH );
		$this->assertCount( 1, $trash );
		$trash_id = (string) array_key_first( $trash );
		$this->assertSame( $hook, $trash[ $trash_id ]['hook'] );
		$this->assertSame( $args, $trash[ $trash_id ]['args'] );

		$this->post( array( 'trash_id' => $trash_id ) );
		$response = $this->call( 'handle_restore_event' );

		$this->assertTrue( $response->success, (string) ( $response->data['message'] ?? '' ) );
		$this->assertSame( 'daily', wp_get_scheduled_event( $hook, $args )->schedule );
		$this->assertSame( array(), get_option( self::TRASH ) );

		$this->post(
			array(
				'hook'      => $hook,
				'key'       => self::key( $args ),
				'timestamp' => (string) wp_next_scheduled( $hook, $args ),
			)
		);
		$this->assertTrue( $this->call( 'handle_trash_event' )->success );
		$trash_id = (string) array_key_first( get_option( self::TRASH ) );

		$this->post( array( 'trash_id' => $trash_id ) );
		$response = $this->call( 'handle_delete_event' );

		$this->assertTrue( $response->success );
		$this->assertSame( array(), get_option( self::TRASH ) );
		$this->assertFalse( wp_next_scheduled( $hook, $args ) );
	}

	public function test_posted_arguments_alone_find_the_event(): void {
		$args = self::exotic_args();
		wp_schedule_event( time() + 600, 'daily', 'args_hook', $args );
		$this->listen( 'args_hook' );
		// No key: the event is found from the posted JSON, which must arrive unaltered.
		$this->post(
			array(
				'hook' => 'args_hook',
				'args' => json_encode( $args ),
			)
		);

		$response = $this->call( 'handle_test_event' );

		$this->assertTrue( $response->success, (string) ( $response->data['message'] ?? '' ) );
		$this->assertSame( array( $args ), $this->received );

		$this->post(
			array(
				'hook' => 'args_hook',
				'args' => json_encode( $args, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ),
			)
		);

		$this->assertTrue( $this->call( 'handle_run_event' )->success );
		$this->assertCount( 2, $this->received );
	}

	public function test_the_key_wins_over_posted_arguments_json_cannot_carry(): void {
		$args = array( 1.0, 9007199254740993, array( 'q' => 'it\'s "x" \\ <b>' ) );
		$when = time() + 600;
		wp_schedule_single_event( $when, 'lossy_hook', $args );
		$this->listen( 'lossy_hook' );
		$this->post(
			array(
				'hook'      => 'lossy_hook',
				'args'      => '[1,9007199254740992,{"q":"changed"}]',
				'key'       => self::key( $args ),
				'timestamp' => (string) $when,
			)
		);

		$this->assertTrue( $this->call( 'handle_run_event' )->success );
		$this->assertSame( array( $args ), $this->received );
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function bad_keys(): array {
		return array(
			'missing'       => array( null ),
			'empty'         => array( '' ),
			'too short'     => array( 'abc123' ),
			'uppercase hex' => array( strtoupper( md5( 'x' ) ) ),
			'not hex'       => array( str_repeat( 'g', 32 ) ),
			'array'         => array( array( md5( 'x' ) ) ),
		);
	}

	/**
	 * @param mixed $key Posted key.
	 */
	#[DataProvider( 'bad_keys' )]
	public function test_a_key_that_is_not_an_event_key_falls_back_to_the_posted_arguments( $key ): void {
		wp_schedule_event( time() + 600, 'daily', 'keyed_hook', array( 'x' ) );
		$this->listen( 'keyed_hook' );
		$fields = array(
			'hook' => 'keyed_hook',
			'args' => '["x"]',
		);
		if ( null !== $key ) {
			$fields['key'] = $key;
		}
		$this->post( $fields );

		$this->assertTrue( $this->call( 'handle_test_event' )->success );
		$this->assertSame( array( array( 'x' ) ), $this->received );
	}

	public function test_a_key_of_another_event_does_not_run_this_one_with_other_arguments(): void {
		wp_schedule_event( time() + 600, 'daily', 'keyed_hook', array( 'x' ) );
		$this->listen( 'keyed_hook' );
		// A well-formed key no booking of this hook carries: the posted args decide.
		$this->post(
			array(
				'hook' => 'keyed_hook',
				'args' => '["y"]',
				'key'  => self::key( array( 'other' ) ),
			)
		);

		$response = $this->call( 'handle_test_event' );

		$this->assertFalse( $response->success );
		$this->assertSame( 'No scheduled event matches this hook and arguments.', $response->data['message'] );
		$this->assertSame( array(), $this->received );
	}

	/**
	 * @return array<string, array{0: string, 1: array}>
	 */
	public static function hookless(): array {
		$out = array();
		foreach ( array( 'handle_run_event', 'handle_test_event' ) as $method ) {
			$out[ "$method missing" ]      = array( $method, array( 'args' => '[]' ) );
			$out[ "$method empty" ]        = array( $method, array( 'hook' => '', 'args' => '[]' ) );
			$out[ "$method array" ]        = array( $method, array( 'hook' => array( 'seed_hook' ), 'args' => '["a"]' ) );
			$out[ "$method nested array" ] = array( $method, array( 'hook' => array( 'x' => array( 'seed_hook' ) ) ) );
		}
		return $out;
	}

	#[DataProvider( 'hookless' )]
	public function test_run_and_test_refuse_a_request_without_a_hook_string( string $method, array $fields ): void {
		$this->seed();
		$before = $this->state();
		$this->post( $fields );

		$response = $this->call( $method );

		$this->assertFalse( $response->success );
		$this->assertSame( array( 'message' => 'Invalid hook.' ), $response->data );
		$this->assertSame( $before, $this->state() );
		$this->assertSame( array(), $this->received );
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function unusable_args(): array {
		return array(
			'missing'       => array( null ),
			'empty string'  => array( '' ),
			'not json'      => array( '{not json' ),
			'json string'   => array( '"text"' ),
			'json number'   => array( '5' ),
			'json null'     => array( 'null' ),
			'posted array'  => array( array( 'a', 'b' ) ),
			'nested arrays' => array( array( 'x' => array( 'y' ) ) ),
		);
	}

	/**
	 * @param mixed $posted Posted args field.
	 */
	#[DataProvider( 'unusable_args' )]
	public function test_run_treats_unusable_arguments_as_no_arguments( $posted ): void {
		wp_schedule_event( time() + 600, 'daily', 'bare_hook' );
		wp_schedule_event( time() + 900, 'daily', 'bare_hook', array( 'a', 'b' ) );
		$this->listen( 'bare_hook' );
		$fields = array( 'hook' => 'bare_hook' );
		if ( null !== $posted ) {
			$fields['args'] = $posted;
		}
		$this->post( $fields );

		$response = $this->call( 'handle_test_event' );

		$this->assertTrue( $response->success, (string) ( $response->data['message'] ?? '' ) );
		$this->assertSame( array( array() ), $this->received );
	}

	public function test_run_takes_the_clicked_slot_and_ignores_a_malformed_one(): void {
		$early = time() + 600;
		$late  = time() + 7200;
		wp_schedule_single_event( $early, 'slot_hook', array( 'x' ) );
		wp_schedule_single_event( $late, 'slot_hook', array( 'x' ) );
		$this->listen( 'slot_hook' );

		// A one-off that is not in the posted slot is never consumed.
		$this->post(
			array(
				'hook'      => 'slot_hook',
				'args'      => '["x"]',
				'timestamp' => '12345',
			)
		);
		$this->assertFalse( $this->call( 'handle_run_event' )->success );
		$this->assertSame( array(), $this->received );

		// Text and arrays read as "no slot given": the earliest booking runs.
		$this->post(
			array(
				'hook'      => 'slot_hook',
				'args'      => '["x"]',
				'timestamp' => 'soon',
			)
		);
		$this->assertTrue( $this->call( 'handle_run_event' )->success );
		$this->assertFalse( wp_get_scheduled_event( 'slot_hook', array( 'x' ), $early ) );
		$this->assertNotFalse( wp_get_scheduled_event( 'slot_hook', array( 'x' ), $late ) );

		$this->post(
			array(
				'hook'      => 'slot_hook',
				'args'      => '["x"]',
				'timestamp' => (string) $late,
			)
		);
		$this->assertTrue( $this->call( 'handle_run_event' )->success );
		$this->assertFalse( wp_next_scheduled( 'slot_hook', array( 'x' ) ) );
	}

	public function test_run_never_fires_a_hook_that_is_not_scheduled(): void {
		$this->listen( 'unscheduled_hook' );
		$this->post(
			array(
				'hook' => 'unscheduled_hook',
				'args' => '[]',
			)
		);

		$response = $this->call( 'handle_run_event' );

		$this->assertFalse( $response->success );
		$this->assertSame( 'No scheduled event matches this hook and arguments.', $response->data['message'] );
		$this->assertSame( array(), $this->received );
		$this->assertSame( array(), $GLOBALS['dragoncronmanager_test_fired'] );
	}

	/**
	 * @return array<string, array{0: array}>
	 */
	public static function bad_trash_requests(): array {
		$key = md5( serialize( array( 'a' ) ) );
		return array(
			'nothing'          => array( array() ),
			'no key'           => array( array( 'hook' => 'seed_hook', 'timestamp' => '5' ) ),
			'no timestamp'     => array( array( 'hook' => 'seed_hook', 'key' => $key ) ),
			'zero timestamp'   => array( array( 'hook' => 'seed_hook', 'key' => $key, 'timestamp' => '0' ) ),
			'text timestamp'   => array( array( 'hook' => 'seed_hook', 'key' => $key, 'timestamp' => 'soon' ) ),
			'no hook'          => array( array( 'key' => $key, 'timestamp' => '5' ) ),
			'array hook'       => array( array( 'hook' => array( 'seed_hook' ), 'key' => $key, 'timestamp' => '5' ) ),
			'array key'        => array( array( 'hook' => 'seed_hook', 'key' => array( $key ), 'timestamp' => '5' ) ),
			'everything array' => array( array( 'hook' => array( 'x' ), 'key' => array( 'y' ), 'timestamp' => array( '5' ) ) ),
		);
	}

	#[DataProvider( 'bad_trash_requests' )]
	public function test_trash_refuses_incomplete_or_malformed_requests( array $fields ): void {
		$this->seed();
		$before = $this->state();
		$this->post( $fields );

		$response = $this->call( 'handle_trash_event' );

		$this->assertFalse( $response->success );
		$this->assertSame( array( 'message' => 'Invalid parameters.' ), $response->data );
		$this->assertSame( $before, $this->state() );
	}

	public function test_trash_needs_the_exact_slot_and_never_takes_a_core_event(): void {
		$fields = $this->seed()['handle_trash_event'];
		$before = $this->state();

		$this->post( array( 'timestamp' => '12345' ) + $fields );
		$response = $this->call( 'handle_trash_event' );
		$this->assertFalse( $response->success );
		$this->assertSame( 'No scheduled event matches this hook, arguments and time.', $response->data['message'] );

		// The slashed timestamp WordPress hands over is read as the number it is.
		$when = time() + 900;
		wp_schedule_event( $when, 'daily', 'wp_version_check' );
		$before = $this->state();
		$this->post(
			array(
				'hook'      => 'wp_version_check',
				'key'       => self::key( array() ),
				'timestamp' => (string) $when,
			)
		);
		$response = $this->call( 'handle_trash_event' );
		$this->assertFalse( $response->success );
		$this->assertSame( 'Cannot trash core WordPress cron events.', $response->data['message'] );
		$this->assertSame( $before, $this->state() );
	}

	/**
	 * @return array<string, array{0: string, 1: array, 2: string}>
	 */
	public static function bad_trash_ids(): array {
		$out = array();
		foreach ( array( 'handle_restore_event', 'handle_delete_event' ) as $method ) {
			$out[ "$method missing" ] = array( $method, array(), 'Invalid trash ID.' );
			$out[ "$method empty" ]   = array( $method, array( 'trash_id' => '' ), 'Invalid trash ID.' );
			$out[ "$method array" ]   = array( $method, array( 'trash_id' => array( 'trash_1.5' ) ), 'Invalid trash ID.' );
		}
		$out['restore unknown'] = array( 'handle_restore_event', array( 'trash_id' => 'trash_nope.1' ), 'Trashed event not found.' );
		$out['delete unknown']  = array( 'handle_delete_event', array( 'trash_id' => 'trash_nope.1' ), 'Failed to delete cron event.' );
		return $out;
	}

	#[DataProvider( 'bad_trash_ids' )]
	public function test_restore_and_delete_refuse_a_missing_or_unknown_trash_id( string $method, array $fields, string $message ): void {
		$this->seed();
		$before = $this->state();
		$this->post( $fields );

		$response = $this->call( $method );

		$this->assertFalse( $response->success );
		$this->assertSame( $message, $response->data['message'] );
		$this->assertSame( $before, $this->state() );
	}

	public function test_restore_and_delete_take_the_ids_the_trash_generates(): void {
		wp_schedule_event( time() + 600, 'daily', 'id_hook' );
		$cron   = new Cron();
		$result = $cron->trash_event( 'id_hook', self::key( array() ), (int) wp_next_scheduled( 'id_hook' ) );
		$this->assertTrue( $result['success'] );
		$trash_id = (string) array_key_first( get_option( self::TRASH ) );
		// uniqid( 'trash_', true ): a prefix, hex digits, a dot and digits.
		$this->assertMatchesRegularExpression( '/^trash_[0-9a-f]+\.\d+$/', $trash_id );

		$this->post( array( 'trash_id' => $trash_id ) );

		$this->assertTrue( $this->call( 'handle_restore_event' )->success );
		$this->assertNotFalse( wp_next_scheduled( 'id_hook' ) );
	}

	public function test_add_event_stores_the_posted_arguments_exactly(): void {
		$args = self::exotic_args();
		$this->post(
			array(
				'hook'       => 'added_hook',
				'schedule'   => 'daily',
				'local_time' => '2031-01-15T09:30',
				'args'       => json_encode( $args ),
			)
		);

		$this->assertTrue( $this->call( 'handle_add_event' )->success );

		$event = wp_get_scheduled_event( 'added_hook', $args, gmmktime( 9, 30, 0, 1, 15, 2031 ) );
		$this->assertNotFalse( $event );
		$this->assertSame( $args, $event->args );
		$this->assertSame( 'daily', $event->schedule );
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function empty_args(): array {
		return array(
			'missing'      => array( null ),
			'empty string' => array( '' ),
			'empty list'   => array( '[]' ),
			'posted array' => array( array( 'x' ) ),
		);
	}

	/**
	 * @param mixed $posted Posted args field.
	 */
	#[DataProvider( 'empty_args' )]
	public function test_add_event_without_usable_arguments_schedules_none( $posted ): void {
		$fields = array(
			'hook'       => 'added_hook',
			'schedule'   => '',
			'local_time' => '2031-01-15T09:30',
		);
		if ( null !== $posted ) {
			$fields['args'] = $posted;
		}
		$this->post( $fields );

		$this->assertTrue( $this->call( 'handle_add_event' )->success );
		$this->assertSame( array(), wp_get_scheduled_event( 'added_hook' )->args );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function invalid_json_args(): array {
		return array(
			'broken'  => array( '{not json' ),
			'string'  => array( '"text"' ),
			'number'  => array( '5' ),
			'null'    => array( 'null' ),
			'boolean' => array( 'true' ),
		);
	}

	#[DataProvider( 'invalid_json_args' )]
	public function test_add_event_refuses_arguments_that_are_not_a_json_array( string $posted ): void {
		$this->post(
			array(
				'hook'     => 'added_hook',
				'schedule' => '',
				'args'     => $posted,
			)
		);

		$response = $this->call( 'handle_add_event' );

		$this->assertFalse( $response->success );
		$this->assertSame( 'Arguments must be valid JSON (an array).', $response->data['message'] );
		$this->assertSame( array(), $GLOBALS['dragoncronmanager_test_cron'] );
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function invalid_new_hooks(): array {
		return array(
			'missing'     => array( null ),
			'empty'       => array( '' ),
			'space'       => array( 'my hook' ),
			'dot'         => array( 'my.hook' ),
			'slash'       => array( 'my/hook' ),
			'backslash'   => array( 'My\\Hook' ),
			'colon'       => array( 'my:hook' ),
			'multibyte'   => array( 'задача' ),
			'punctuation' => array( 'hook!' ),
			'array'       => array( array( 'my_hook' ) ),
		);
	}

	/**
	 * @param mixed $hook Posted hook.
	 */
	#[DataProvider( 'invalid_new_hooks' )]
	public function test_add_event_refuses_a_hook_name_outside_its_alphabet( $hook ): void {
		$fields = array(
			'schedule' => '',
			'args'     => '[]',
		);
		if ( null !== $hook ) {
			$fields['hook'] = $hook;
		}
		$this->post( $fields );

		$response = $this->call( 'handle_add_event' );

		$this->assertFalse( $response->success );
		$this->assertStringContainsString( 'Enter a valid hook name', $response->data['message'] );
		$this->assertSame( array(), $GLOBALS['dragoncronmanager_test_cron'] );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function valid_new_hooks(): array {
		return array(
			'lowercase' => array( 'my_custom_hook' ),
			'mixed'     => array( 'My-Custom_Hook-2' ),
			'digits'    => array( '2024_sync' ),
		);
	}

	#[DataProvider( 'valid_new_hooks' )]
	public function test_add_event_keeps_a_valid_hook_name_as_typed( string $hook ): void {
		$this->post(
			array(
				'hook'       => $hook,
				'schedule'   => 'hourly',
				'local_time' => '2031-01-15T09:30',
				'args'       => '[]',
			)
		);

		$this->assertTrue( $this->call( 'handle_add_event' )->success );
		$this->assertSame( 'hourly', wp_get_scheduled_event( $hook )->schedule );
	}

	public function test_add_event_takes_any_registered_schedule_name_exactly(): void {
		$name = 'Every 5  Minutes %41 <fast>';
		add_filter(
			'cron_schedules',
			static function ( array $schedules ) use ( $name ) {
				$schedules[ $name ] = array(
					'interval' => 300,
					'display'  => 'Every five minutes',
				);
				return $schedules;
			}
		);
		$this->post(
			array(
				'hook'       => 'added_hook',
				'schedule'   => $name,
				'local_time' => '2031-01-15T09:30',
				'args'       => '[]',
			)
		);

		$response = $this->call( 'handle_add_event' );

		$this->assertTrue( $response->success, (string) ( $response->data['message'] ?? '' ) );
		$this->assertSame( $name, wp_get_scheduled_event( 'added_hook' )->schedule );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function unknown_schedules(): array {
		return array(
			'unregistered'     => array( 'fortnightly' ),
			'case differs'     => array( 'Daily' ),
			'padded'           => array( ' daily ' ),
			'trailing newline' => array( "daily\n" ),
		);
	}

	#[DataProvider( 'unknown_schedules' )]
	public function test_add_event_refuses_an_unregistered_schedule( string $schedule ): void {
		$this->post(
			array(
				'hook'     => 'added_hook',
				'schedule' => $schedule,
				'args'     => '[]',
			)
		);

		$response = $this->call( 'handle_add_event' );

		$this->assertFalse( $response->success );
		$this->assertSame( array( 'message' => 'Unknown schedule.' ), $response->data );
		$this->assertSame( array(), $GLOBALS['dragoncronmanager_test_cron'] );
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function single_schedules(): array {
		return array(
			'missing' => array( null ),
			'empty'   => array( '' ),
			'array'   => array( array( 'daily' ) ),
		);
	}

	/**
	 * @param mixed $schedule Posted schedule.
	 */
	#[DataProvider( 'single_schedules' )]
	public function test_add_event_without_a_schedule_string_books_a_single_event( $schedule ): void {
		$fields = array(
			'hook'       => 'added_hook',
			'local_time' => '2031-01-15T09:30',
			'args'       => '[]',
		);
		if ( null !== $schedule ) {
			$fields['schedule'] = $schedule;
		}
		$this->post( $fields );

		$this->assertTrue( $this->call( 'handle_add_event' )->success );
		$this->assertFalse( wp_get_scheduled_event( 'added_hook' )->schedule );
	}

	public function test_add_event_reads_the_first_run_fields_as_before(): void {
		$when = gmmktime( 12, 0, 0, 6, 1, 2031 );

		// A date the legacy timestamp field takes through strtotime().
		$this->post(
			array(
				'hook'      => 'added_text',
				'schedule'  => '',
				'timestamp' => '2031-06-01 12:00:00 UTC',
				'args'      => '[]',
			)
		);
		$this->assertTrue( $this->call( 'handle_add_event' )->success );
		$this->assertSame( $when, wp_next_scheduled( 'added_text' ) );

		// Arrays in either field read as blank: the event is due now.
		$this->post(
			array(
				'hook'       => 'added_now',
				'schedule'   => '',
				'local_time' => array( '2031-01-15T09:30' ),
				'timestamp'  => array( (string) $when ),
				'args'       => '[]',
			)
		);
		$response = $this->call( 'handle_add_event' );
		$this->assertTrue( $response->success );
		$this->assertTrue( $response->data['due_now'] );
		$this->assertLessThanOrEqual( time(), wp_next_scheduled( 'added_now' ) );
	}

	public function test_no_shipped_file_suppresses_the_input_or_nonce_sniffs(): void {
		$root  = dirname( __DIR__ );
		$files = array_merge(
			array( $root . '/dragon-cron-manager.php', $root . '/uninstall.php' ),
			glob( $root . '/includes/*.php' ),
			glob( $root . '/admin/views/*.php' )
		);

		foreach ( $files as $file ) {
			$this->assertSame(
				0,
				preg_match( '/phpcs:(ignore|disable)[^\n]*(ValidatedSanitizedInput|NonceVerification\.Missing|NonceVerification(?![.\w]))/', (string) file_get_contents( $file ) ),
				basename( $file ) . ' suppresses an input or nonce sniff'
			);
		}
	}

	public function test_only_handlers_that_verify_the_nonce_read_the_request(): void {
		$source = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-ajax.php' );
		preg_match_all( '/function\s+(\w+)\s*\([^)]*\)[^{]*\{(.*?)\n\t\}/s', $source, $methods, PREG_SET_ORDER );
		$this->assertNotEmpty( $methods );

		foreach ( $methods as $method ) {
			if ( ! str_contains( $method[2], '$_POST' ) && ! str_contains( $method[2], '$_REQUEST' ) ) {
				continue;
			}
			$nonce = strpos( $method[2], 'check_ajax_referer(' );
			$cap   = strpos( $method[2], 'current_user_can(' );
			$read  = strpos( $method[2], '$_POST' );
			$this->assertNotFalse( $nonce, $method[1] . '() reads the request without checking the nonce itself' );
			$this->assertNotFalse( $cap, $method[1] . '() reads the request without checking the capability itself' );
			$this->assertLessThan( $cap, $nonce, $method[1] . '() checks the nonce first' );
			$this->assertLessThan( $read, $cap, $method[1] . '() checks the capability before reading' );
		}
	}
}
