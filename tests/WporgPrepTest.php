<?php
/**
 * WordPress.org directory rules: translations come from language packs, and
 * view variables carry the full plugin prefix.
 *
 * @package DragonCronManager
 */

use PHPUnit\Framework\TestCase;

final class WporgPrepTest extends TestCase {

	public function test_the_plugin_does_not_load_its_own_textdomain(): void {
		$root = dirname( __DIR__ );
		foreach ( array_merge( array( $root . '/dragon-cron-manager.php' ), glob( $root . '/includes/*.php' ) ) as $file ) {
			$this->assertStringNotContainsString( 'load_plugin_textdomain', (string) file_get_contents( $file ), $file );
		}
	}

	public function test_view_variables_use_the_full_prefix(): void {
		$code = (string) file_get_contents( dirname( __DIR__ ) . '/admin/views/dashboard.php' );

		$this->assertDoesNotMatchRegularExpression( '/\$dcm_/', $code );
	}

	public function test_script_handles_and_the_js_object_use_the_plugin_name(): void {
		$root  = dirname( __DIR__ );
		$admin = (string) file_get_contents( $root . '/includes/class-admin.php' );
		$js    = (string) file_get_contents( $root . '/admin/js/admin.js' );

		$this->assertStringNotContainsString( "'dcm-admin'", $admin );
		$this->assertStringNotContainsString( 'dcmAdmin', $admin . $js );
		$this->assertStringContainsString( "'dragonCronManager'", $admin );
		$this->assertStringContainsString( 'dragonCronManager.nonce', $js );
	}
}
