<?php
/**
 * The run listeners the tick logger brackets every scheduled hook with must
 * accept whatever arguments core passes, including string keys, which PHP 8
 * treats as named arguments.
 *
 * @package DragonCronManager
 */

use DragonCronManager\Logger;
use DragonCronManager\Tick_Logger;
use PHPUnit\Framework\TestCase;

final class ReviewTickLoggerTest extends TestCase {

	protected function setUp(): void {
		dragoncronmanager_test_reset();
		$GLOBALS['dragoncronmanager_test_doing_cron'] = true;
	}

	/**
	 * Book the event, register the listeners as a cron request does, then fire
	 * the hook the way wp-cron.php does.
	 *
	 * @param array $args Event arguments.
	 */
	private function tick( string $hook, array $args ): void {
		wp_schedule_single_event( time() - 5, $hook, $args );
		( new Tick_Logger( new Logger() ) )->maybe_register();
		do_action_ref_array( $hook, $args );
	}

	private function log_rows(): array {
		return array_values( $GLOBALS['wpdb']->rows['wp_dcm_log'] ?? array() );
	}

	public function test_string_keyed_arguments_reach_the_real_callback_and_are_logged(): void {
		$seen = null;
		add_action(
			'acme_send_welcome',
			static function ( $user_id, $template ) use ( &$seen ) {
				$seen = "user_id=$user_id template=$template";
			},
			10,
			2
		);

		$this->tick(
			'acme_send_welcome',
			array(
				'user_id'  => 7,
				'template' => 'welcome',
			)
		);

		$this->assertSame( 'user_id=7 template=welcome', $seen );
		$rows = $this->log_rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'acme_send_welcome', $rows[0]['hook'] );
		$this->assertSame( 'auto', $rows[0]['source'] );
		$this->assertSame( 'completed', $rows[0]['status'] );
		$this->assertSame( '{"user_id":7,"template":"welcome"}', $rows[0]['args'] );
	}

	public function test_mixed_keys_and_lists_are_still_logged_with_their_arguments(): void {
		$seen = null;
		add_action(
			'acme_mixed',
			static function ( ...$args ) use ( &$seen ) {
				$seen = $args;
			},
			10,
			3
		);

		$this->tick( 'acme_mixed', array( 'first', array( 'x' => 1 ), 'third' ) );

		$this->assertSame( array( 'first', array( 'x' => 1 ), 'third' ), $seen );
		$this->assertSame( '["first",{"x":1},"third"]', $this->log_rows()[0]['args'] );
		$this->assertSame( 'completed', $this->log_rows()[0]['status'] );
	}

	public function test_an_event_without_arguments_is_logged(): void {
		add_action( 'acme_plain', static function () {} );

		$this->tick( 'acme_plain', array() );

		$this->assertSame( '[]', $this->log_rows()[0]['args'] );
		$this->assertSame( 'completed', $this->log_rows()[0]['status'] );
	}
}
