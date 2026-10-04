<?php
/**
 * Tick_Logger::maybe_register() under ALTERNATE_WP_CRON: the request method is
 * read through a core sanitizer and only a front-end GET with a due event
 * registers the run listeners.
 *
 * Each test runs in its own process because the constant cannot be undefined.
 *
 * @package DragonCronManager
 */

use DragonCronManager\Logger;
use DragonCronManager\Tick_Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState( false )]
final class WporgScanTickLoggerTest extends TestCase {

	protected function setUp(): void {
		dragoncronmanager_test_reset();
		defined( 'ALTERNATE_WP_CRON' ) || define( 'ALTERNATE_WP_CRON', true );
		unset( $_SERVER['REQUEST_METHOD'] );
		wp_schedule_single_event( time() - 5, 'due_hook' );
	}

	private function registered(): bool {
		( new Tick_Logger( new Logger() ) )->maybe_register();

		return has_action( 'due_hook' );
	}

	/**
	 * @return array<string, array{0: string|null, 1: bool}>
	 */
	public static function methods(): array {
		return array(
			'GET'       => array( 'GET', true ),
			'POST'      => array( 'POST', false ),
			'HEAD'      => array( 'HEAD', false ),
			'OPTIONS'   => array( 'OPTIONS', false ),
			'lowercase' => array( 'get', false ),
			'longer'    => array( 'GETS', false ),
			'empty'     => array( '', false ),
			'missing'   => array( null, false ),
		);
	}

	#[DataProvider( 'methods' )]
	public function test_only_a_get_request_registers_the_listeners( ?string $method, bool $expected ): void {
		if ( null !== $method ) {
			$_SERVER['REQUEST_METHOD'] = $method;
		}

		$this->assertSame( $expected, $this->registered() );
	}

	public function test_a_wp_admin_page_load_registers_the_listeners(): void {
		// Core runs alternate cron on any non-AJAX GET, wp-admin included.
		$_SERVER['REQUEST_METHOD']                  = 'GET';
		$GLOBALS['dragoncronmanager_test_is_admin'] = true;

		$this->assertTrue( $this->registered() );
	}

	public function test_an_ajax_request_registers_nothing(): void {
		$_SERVER['REQUEST_METHOD']                    = 'GET';
		$GLOBALS['dragoncronmanager_test_doing_ajax'] = true;

		$this->assertFalse( $this->registered() );
	}

	public function test_a_get_request_with_nothing_due_registers_nothing(): void {
		$_SERVER['REQUEST_METHOD']              = 'GET';
		$GLOBALS['dragoncronmanager_test_cron'] = array();
		wp_schedule_single_event( time() + HOUR_IN_SECONDS, 'due_hook' );

		$this->assertFalse( $this->registered() );
	}

	public function test_a_cron_request_registers_whatever_the_method(): void {
		$_SERVER['REQUEST_METHOD']                    = 'POST';
		$GLOBALS['dragoncronmanager_test_doing_cron'] = true;

		$this->assertTrue( $this->registered() );
	}

	public function test_the_request_method_is_read_through_a_core_sanitizer(): void {
		$source = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-tick-logger.php' );

		$this->assertStringContainsString( "sanitize_text_field( wp_unslash( \$_SERVER['REQUEST_METHOD'] ) )", $source );
		$this->assertSame( 1, substr_count( $source, '$_SERVER' ) - substr_count( $source, "isset( \$_SERVER['REQUEST_METHOD'] )" ) );
	}
}
