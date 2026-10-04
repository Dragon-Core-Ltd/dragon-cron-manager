<?php
/**
 * Trash and restore keep an event's time, and an event booked with arguments
 * that are not an array is refused before anything is changed.
 *
 * @package DragonCronManager
 */

use DragonCronManager\Cron;
use PHPUnit\Framework\TestCase;

final class ReviewCronTest extends TestCase {

	private const TRASH = 'dragoncronmanager_trashed_crons';

	private Cron $cron;

	protected function setUp(): void {
		dragoncronmanager_test_reset();
		update_option( 'date_format', 'Y-m-d' );
		update_option( 'time_format', 'H:i' );
		$this->cron = new Cron();
	}

	private function trash_and_restore( string $hook, array $args, int $when ): array {
		$this->assertTrue( $this->cron->trash_event( $hook, md5( serialize( $args ) ), $when )['success'] );
		$trash_id = (string) array_key_first( get_option( self::TRASH ) );

		return $this->cron->restore_event( $trash_id );
	}

	public function test_the_trash_entry_records_the_booked_time(): void {
		$when = time() + 30 * DAY_IN_SECONDS;
		wp_schedule_single_event( $when, 'sale_end', array( 'x' ) );

		$this->cron->trash_event( 'sale_end', md5( serialize( array( 'x' ) ) ), $when );

		$entry = current( get_option( self::TRASH ) );
		$this->assertSame( $when, $entry['timestamp'] );
	}

	public function test_a_future_one_off_is_restored_at_its_own_time(): void {
		$when = time() + 30 * DAY_IN_SECONDS;
		wp_schedule_single_event( $when, 'sale_end', array( 'x' ) );

		$result = $this->trash_and_restore( 'sale_end', array( 'x' ), $when );

		$this->assertTrue( $result['success'], $result['message'] );
		$this->assertSame( $when, wp_next_scheduled( 'sale_end', array( 'x' ) ) );
		$this->assertStringContainsString( 'restored successfully', $result['message'] );
		$this->assertStringContainsString( wp_date( 'Y-m-d H:i', $when ), $result['message'] );
	}

	public function test_a_one_off_whose_time_passed_in_the_trash_runs_a_minute_after_restore(): void {
		$when = time() + 600;
		wp_schedule_single_event( $when, 'sale_end', array( 'x' ) );
		$this->cron->trash_event( 'sale_end', md5( serialize( array( 'x' ) ) ), $when );
		$trash = get_option( self::TRASH );
		$id    = (string) array_key_first( $trash );
		$trash[ $id ]['timestamp'] = time() - HOUR_IN_SECONDS;
		update_option( self::TRASH, $trash );
		$before = time();

		$result = $this->cron->restore_event( $id );

		$this->assertTrue( $result['success'] );
		$next = wp_next_scheduled( 'sale_end', array( 'x' ) );
		$this->assertGreaterThanOrEqual( $before + 60, $next );
		$this->assertLessThanOrEqual( time() + 60, $next );
		$this->assertStringContainsString( wp_date( 'Y-m-d H:i', $next ), $result['message'] );
	}

	public function test_a_recurring_event_keeps_its_slot_when_restored_before_it(): void {
		$when = time() + 20 * HOUR_IN_SECONDS;
		wp_schedule_event( $when, 'daily', 'nightly_digest', array() );

		$result = $this->trash_and_restore( 'nightly_digest', array(), $when );

		$this->assertTrue( $result['success'], $result['message'] );
		$this->assertSame( $when, wp_next_scheduled( 'nightly_digest' ) );
		$this->assertSame( 'daily', wp_get_scheduled_event( 'nightly_digest' )->schedule );
	}

	public function test_a_recurring_event_restored_after_its_slot_keeps_its_phase(): void {
		$when = time() + 600;
		wp_schedule_event( $when, 'daily', 'nightly_digest', array() );
		$this->cron->trash_event( 'nightly_digest', md5( serialize( array() ) ), $when );
		$trash = get_option( self::TRASH );
		$id    = (string) array_key_first( $trash );
		// Trashed before its slot; three and a half days have passed since the slot.
		$slot                       = time() - (int) ( 3.5 * DAY_IN_SECONDS );
		$trash[ $id ]['timestamp']  = $slot;
		$trash[ $id ]['trashed_at'] = $slot - HOUR_IN_SECONDS;
		update_option( self::TRASH, $trash );

		$result = $this->cron->restore_event( $id );

		$this->assertTrue( $result['success'] );
		$this->assertSame( $slot + 4 * DAY_IN_SECONDS, wp_next_scheduled( 'nightly_digest' ) );
	}

	public function test_a_recurring_slot_exactly_now_moves_to_the_next_interval(): void {
		wp_schedule_event( time() + 600, 'hourly', 'on_the_hour', array() );
		$this->cron->trash_event( 'on_the_hour', md5( serialize( array() ) ), time() + 600 );
		$trash = get_option( self::TRASH );
		$id    = (string) array_key_first( $trash );
		$now   = time();
		$trash[ $id ]['timestamp']  = $now - 2 * HOUR_IN_SECONDS;
		$trash[ $id ]['trashed_at'] = $now - 3 * HOUR_IN_SECONDS;
		update_option( self::TRASH, $trash );

		$this->assertTrue( $this->cron->restore_event( $id )['success'] );

		$next = wp_next_scheduled( 'on_the_hour' );
		$this->assertGreaterThan( $now, $next );
		$this->assertSame( 0, ( $next - ( $now - 2 * HOUR_IN_SECONDS ) ) % HOUR_IN_SECONDS );
	}

	public function test_a_recurring_event_overdue_when_trashed_runs_a_minute_after_restore(): void {
		// A daily run missed two hours ago, trashed and restored: its pending
		// run is not skipped, as with an overdue one-off.
		$slot = time() - 2 * HOUR_IN_SECONDS;
		wp_schedule_event( $slot, 'daily', 'backup_daily', array() );
		$before = time();

		$result = $this->trash_and_restore( 'backup_daily', array(), $slot );

		$this->assertTrue( $result['success'] );
		$next = wp_next_scheduled( 'backup_daily' );
		$this->assertGreaterThanOrEqual( $before + 60, $next );
		$this->assertLessThanOrEqual( time() + 60, $next );
		$this->assertSame( 'daily', wp_get_scheduled_event( 'backup_daily' )->schedule );
	}

	public function test_an_older_trash_entry_without_a_time_keeps_the_old_behaviour(): void {
		update_option(
			self::TRASH,
			array(
				'trash_old.1' => array(
					'hook'       => 'legacy_single',
					'args'       => array(),
					'schedule'   => false,
					'interval'   => 0,
					'trashed_at' => time(),
					'expires_at' => time() + DAY_IN_SECONDS,
				),
				'trash_old.2' => array(
					'hook'       => 'legacy_daily',
					'args'       => array(),
					'schedule'   => 'daily',
					'interval'   => DAY_IN_SECONDS,
					'trashed_at' => time(),
					'expires_at' => time() + DAY_IN_SECONDS,
				),
			)
		);
		$before = time();

		$single = $this->cron->restore_event( 'trash_old.1' );
		$daily  = $this->cron->restore_event( 'trash_old.2' );

		$this->assertTrue( $single['success'] );
		$this->assertTrue( $daily['success'] );
		$this->assertGreaterThanOrEqual( $before + 60, wp_next_scheduled( 'legacy_single' ) );
		$this->assertLessThanOrEqual( time() + 60, wp_next_scheduled( 'legacy_single' ) );
		$this->assertGreaterThanOrEqual( $before, wp_next_scheduled( 'legacy_daily' ) );
		$this->assertLessThanOrEqual( time(), wp_next_scheduled( 'legacy_daily' ) );
	}

	public function test_an_event_with_arguments_that_are_not_an_array_is_not_trashed(): void {
		$when = time() + 600;
		// Another plugin wrote this straight into the cron array.
		$GLOBALS['dragoncronmanager_test_cron'][ $when ]['odd_hook'][ md5( serialize( 5 ) ) ] = array(
			'schedule' => false,
			'args'     => 5,
		);
		$before = $GLOBALS['dragoncronmanager_test_cron'];

		$result = $this->cron->trash_event( 'odd_hook', md5( serialize( 5 ) ), $when );

		$this->assertFalse( $result['success'] );
		$this->assertStringContainsString( 'not an array', $result['message'] );
		$this->assertSame( $before, $GLOBALS['dragoncronmanager_test_cron'] );
		$this->assertSame( array(), get_option( self::TRASH, array() ) );
	}

	public function test_a_trash_entry_with_arguments_that_are_not_an_array_is_not_restored(): void {
		update_option(
			self::TRASH,
			array(
				'trash_odd.1' => array(
					'hook'       => 'odd_hook',
					'args'       => 5,
					'schedule'   => 'daily',
					'interval'   => DAY_IN_SECONDS,
					'trashed_at' => time(),
					'expires_at' => time() + DAY_IN_SECONDS,
				),
			)
		);

		$result = $this->cron->restore_event( 'trash_odd.1' );

		$this->assertFalse( $result['success'] );
		$this->assertStringContainsString( 'not an array', $result['message'] );
		$this->assertSame( array(), $GLOBALS['dragoncronmanager_test_cron'] );
		$this->assertArrayHasKey( 'trash_odd.1', get_option( self::TRASH ) );
	}
}
