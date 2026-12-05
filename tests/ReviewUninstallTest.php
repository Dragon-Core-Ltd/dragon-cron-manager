<?php
/**
 * An opted-in uninstall removes this plugin's own legacy options by name and
 * leaves another plugin's dcm_ options and transients alone.
 *
 * @package DragonCronManager
 */

use PHPUnit\Framework\TestCase;

defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'dragon-cron-manager/dragon-cron-manager.php' );

final class ReviewUninstallTest extends TestCase {

	protected function setUp(): void {
		dragoncronmanager_test_reset();
	}

	public function test_only_the_four_legacy_options_are_removed(): void {
		$GLOBALS['dragoncronmanager_test_options'] = array(
			'dragoncronmanager_delete_data_on_uninstall' => '1',
			'dcm_db_version'                             => '1.0.0',
			'dcm_log_enabled'                            => true,
			'dcm_log_retention_days'                     => 7,
			'dcm_trashed_crons'                          => array(),
			'dcm_other_plugin_setting'                   => 'keep me',
		);

		include __DIR__ . '/../uninstall.php';

		foreach ( array( 'dcm_db_version', 'dcm_log_enabled', 'dcm_log_retention_days', 'dcm_trashed_crons' ) as $name ) {
			$this->assertArrayNotHasKey( $name, $GLOBALS['dragoncronmanager_test_options'], $name );
		}
		$this->assertSame( 'keep me', get_option( 'dcm_other_plugin_setting' ) );

		$sql = implode( "\n", $GLOBALS['wpdb']->queries );
		$this->assertStringNotContainsString( "'dcm\\_%'", $sql );
		$this->assertStringNotContainsString( 'transient\\_dcm', $sql );
		$this->assertStringNotContainsString( 'timeout\\_dcm', $sql );
		$this->assertStringContainsString( "option_name LIKE 'dragoncronmanager\\\\_%'", $sql );
	}
}
