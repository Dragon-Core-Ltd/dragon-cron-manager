<?php
/**
 * Every query names its table through $wpdb->prepare() and %i, never by
 * interpolating a table name into the SQL string.
 *
 * @package DragonCronManager
 */

use DragonCronManager\Logger;
use PHPUnit\Framework\TestCase;

defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'dragon-cron-manager/dragon-cron-manager.php' );

final class PreparedSqlTest extends TestCase {

	protected function setUp(): void {
		dragoncronmanager_test_reset();
	}

	private function queries(): array {
		return $GLOBALS['wpdb']->queries;
	}

	public function test_get_logs_without_a_hook(): void {
		( new Logger() )->get_logs( 50 );

		$this->assertSame( array( 'SELECT * FROM `wp_dcm_log` ORDER BY start_time DESC LIMIT 50 OFFSET 0' ), $this->queries() );
	}

	public function test_get_logs_filtered_by_hook(): void {
		( new Logger() )->get_logs( 10, 20, 'my_hook' );

		$this->assertSame( array( "SELECT * FROM `wp_dcm_log` WHERE hook = 'my_hook' ORDER BY start_time DESC LIMIT 10 OFFSET 20" ), $this->queries() );
	}

	public function test_get_log_count_both_ways(): void {
		$logger = new Logger();
		$logger->get_log_count();
		$logger->get_log_count( 'my_hook' );

		$this->assertSame(
			array(
				'SELECT COUNT(*) FROM `wp_dcm_log`',
				"SELECT COUNT(*) FROM `wp_dcm_log` WHERE hook = 'my_hook'",
			),
			$this->queries()
		);
	}

	public function test_get_hook_history(): void {
		( new Logger() )->get_hook_history( 'my_hook', 5 );

		$this->assertSame( 1, count( $this->queries() ) );
		$this->assertMatchesRegularExpression( "/^SELECT \\* FROM `wp_dcm_log`\\s+WHERE hook = 'my_hook'\\s+ORDER BY start_time DESC\\s+LIMIT 5$/", $this->queries()[0] );
	}

	public function test_get_stats_names_the_table_in_every_query(): void {
		( new Logger() )->get_stats();

		$this->assertCount( 5, $this->queries() );
		foreach ( $this->queries() as $sql ) {
			$this->assertStringContainsString( 'FROM `wp_dcm_log`', $sql );
		}
		$this->assertContains( "SELECT COUNT(*) FROM `wp_dcm_log` WHERE status = 'completed'", $this->queries() );
		$this->assertContains( "SELECT COUNT(*) FROM `wp_dcm_log` WHERE status = 'error'", $this->queries() );
	}

	public function test_cleanup_deletes_from_the_log_table(): void {
		( new Logger() )->cleanup_old_logs();

		$this->assertStringStartsWith( "DELETE FROM `wp_dcm_log` WHERE start_time < '", (string) end( $GLOBALS['wpdb']->queries ) );
	}

	public function test_opted_in_uninstall_prepares_every_delete(): void {
		$GLOBALS['dragoncronmanager_test_options'] = array( 'dragoncronmanager_delete_data_on_uninstall' => '1' );

		include __DIR__ . '/../uninstall.php';

		$this->assertSame(
			array(
				'DROP TABLE IF EXISTS `wp_dcm_log`',
				"DELETE FROM `wp_options` WHERE option_name LIKE 'dragoncronmanager\\\\_%'",
				"DELETE FROM `wp_options` WHERE option_name LIKE '%\\\\_transient\\\\_dragoncronmanager\\\\_%'",
				"DELETE FROM `wp_options` WHERE option_name LIKE '%\\\\_transient\\\\_timeout\\\\_dragoncronmanager\\\\_%'",
			),
			$this->queries()
		);
	}

	public function test_no_shipped_file_interpolates_a_table_into_sql(): void {
		$root  = dirname( __DIR__ );
		$files = array_merge( glob( $root . '/includes/*.php' ), array( $root . '/uninstall.php' ) );
		foreach ( $files as $file ) {
			$code = (string) file_get_contents( $file );
			$this->assertStringNotContainsString( 'InterpolatedNotPrepared', $code, $file );
			$this->assertStringNotContainsString( 'UnescapedDBParameter', $code, $file );
			$this->assertDoesNotMatchRegularExpression( '/\b(?:FROM|INTO|UPDATE|EXISTS|(?<!CREATE )TABLE)\s+\{?\$/', $code, $file );
		}
	}
}
