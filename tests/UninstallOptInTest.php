<?php
/**
 * Uninstall removes data only when the stored opt-in is a clear yes.
 *
 * @package DragonCronManager
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'dragon-cron-manager/dragon-cron-manager.php' );

final class UninstallOptInTest extends TestCase {

	protected function setUp(): void {
		dragoncronmanager_test_reset();
		wp_schedule_event( 1000, 'daily', 'dragoncronmanager_cleanup_logs' );
	}

	public static function opt_in_values(): array {
		return array(
			'true'          => array( true, true ),
			'int 1'         => array( 1, true ),
			'string 1'      => array( '1', true ),
			'string true'   => array( 'true', true ),
			'upper TRUE'    => array( 'TRUE', true ),
			'padded yes'    => array( ' yes ', true ),
			'on'            => array( 'on', true ),
			'false'         => array( false, false ),
			'int 0'         => array( 0, false ),
			'empty string'  => array( '', false ),
			'string 0'      => array( '0', false ),
			'string false'  => array( 'false', false ),
			'no'            => array( 'no', false ),
			'off'           => array( 'off', false ),
			'capital No'    => array( 'No', false ),
			'random string' => array( 'random', false ),
			'null'          => array( null, false ),
			'empty array'   => array( array(), false ),
		);
	}

	#[DataProvider( 'opt_in_values' )]
	public function test_only_a_clear_yes_deletes_the_data( $stored, bool $deletes ): void {
		$GLOBALS['dragoncronmanager_test_options'] = array( 'dragoncronmanager_delete_data_on_uninstall' => $stored );

		include __DIR__ . '/../uninstall.php';

		if ( $deletes ) {
			$sql = implode( "\n", $GLOBALS['wpdb']->queries );
			$this->assertStringContainsString( 'DROP TABLE IF EXISTS `wp_dcm_log`', $sql );
			$this->assertStringContainsString( "DELETE FROM `wp_options` WHERE option_name LIKE 'dragoncronmanager", $sql );
			$this->assertFalse( wp_next_scheduled( 'dragoncronmanager_cleanup_logs' ) );
		} else {
			$this->assertSame( array(), $GLOBALS['wpdb']->queries );
			$this->assertNotFalse( wp_next_scheduled( 'dragoncronmanager_cleanup_logs' ) );
		}
	}

	public function test_a_missing_opt_in_keeps_the_data(): void {
		include __DIR__ . '/../uninstall.php';

		$this->assertSame( array(), $GLOBALS['wpdb']->queries );
		$this->assertNotFalse( wp_next_scheduled( 'dragoncronmanager_cleanup_logs' ) );
	}
}
