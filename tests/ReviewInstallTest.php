<?php
/**
 * The schema version is stamped only once SHOW TABLES finds the log table, so
 * a failed create is tried again on the next load.
 *
 * @package DragonCronManager
 */

use DragonCronManager\Plugin;
use PHPUnit\Framework\TestCase;

defined( 'DRAGONCRONMANAGER_VERSION' ) || define( 'DRAGONCRONMANAGER_VERSION', '1.0.16' );
require_once dirname( __DIR__ ) . '/includes/class-plugin.php';

final class ReviewInstallTest extends TestCase {

	protected function setUp(): void {
		dragoncronmanager_test_reset();
	}

	private static function maybe_upgrade(): void {
		$method = new ReflectionMethod( Plugin::class, 'maybe_upgrade' );
		$method->invoke( null );
	}

	public function test_a_table_that_was_not_created_is_not_stamped(): void {
		$GLOBALS['dragoncronmanager_test_dbdelta_creates'] = false;

		Plugin::activate();

		$this->assertCount( 1, $GLOBALS['dragoncronmanager_test_dbdelta'] );
		$this->assertFalse( get_option( 'dragoncronmanager_db_version' ) );
	}

	public function test_a_failed_create_is_tried_again_at_most_once_an_hour(): void {
		$GLOBALS['dragoncronmanager_test_dbdelta_creates'] = false;
		Plugin::activate();

		// Later loads inside the hour do not retry.
		self::maybe_upgrade();
		self::maybe_upgrade();
		$this->assertCount( 1, $GLOBALS['dragoncronmanager_test_dbdelta'] );
		$this->assertNotFalse( get_transient( 'dragoncronmanager_db_retry' ) );
		$this->assertFalse( get_option( 'dragoncronmanager_db_version' ) );

		// Once the hour is up, the next load tries again.
		delete_transient( 'dragoncronmanager_db_retry' );
		self::maybe_upgrade();
		$this->assertCount( 2, $GLOBALS['dragoncronmanager_test_dbdelta'] );
		$this->assertFalse( get_option( 'dragoncronmanager_db_version' ) );

		$GLOBALS['dragoncronmanager_test_dbdelta_creates'] = true;
		delete_transient( 'dragoncronmanager_db_retry' );
		self::maybe_upgrade();
		$this->assertSame( DRAGONCRONMANAGER_VERSION, get_option( 'dragoncronmanager_db_version' ) );
		$this->assertFalse( get_transient( 'dragoncronmanager_db_retry' ) );

		self::maybe_upgrade();
		$this->assertCount( 3, $GLOBALS['dragoncronmanager_test_dbdelta'], 'a stamped version stops the retries' );
	}

	public function test_activation_always_tries_even_inside_the_hour(): void {
		set_transient( 'dragoncronmanager_db_retry', 1, HOUR_IN_SECONDS );

		Plugin::activate();

		$this->assertCount( 1, $GLOBALS['dragoncronmanager_test_dbdelta'] );
		$this->assertSame( DRAGONCRONMANAGER_VERSION, get_option( 'dragoncronmanager_db_version' ) );
	}

	public function test_a_table_listed_in_lower_case_counts_as_present(): void {
		// MySQL with lower_case_table_names=1 lists every table in lower case,
		// so a mixed-case prefix comes back folded.
		$GLOBALS['wpdb']         = new class() extends DragonCronManager_Test_Wpdb {
			public function get_var( $sql ) {
				$folded = (string) preg_replace_callback( "/'[^']*'/", static fn( $m ) => strtolower( $m[0] ), (string) $sql );
				$found  = parent::get_var( $folded );
				return is_string( $found ) ? strtolower( $found ) : $found;
			}
		};
		$GLOBALS['wpdb']->prefix = 'wp_MySite_';
		$GLOBALS['wpdb']->tables = array( 'wp_mysite_dcm_log' );
		$GLOBALS['dragoncronmanager_test_dbdelta_creates'] = false;

		self::maybe_upgrade();
		self::maybe_upgrade();

		$this->assertSame( DRAGONCRONMANAGER_VERSION, get_option( 'dragoncronmanager_db_version' ) );
		$this->assertCount( 1, $GLOBALS['dragoncronmanager_test_dbdelta'] );
	}

	public function test_a_differently_named_table_is_not_taken_for_the_log(): void {
		$GLOBALS['wpdb']                                   = new class() extends DragonCronManager_Test_Wpdb {
			public function get_var( $sql ) {
				parent::get_var( $sql );
				return 'wp_dcm_log_old';
			}
		};
		$GLOBALS['dragoncronmanager_test_dbdelta_creates'] = false;

		Plugin::activate();

		$this->assertFalse( get_option( 'dragoncronmanager_db_version' ) );
	}

	public function test_an_existing_table_is_stamped(): void {
		Plugin::activate();

		$this->assertSame( DRAGONCRONMANAGER_VERSION, get_option( 'dragoncronmanager_db_version' ) );
		$this->assertContains( 'wp_dcm_log', $GLOBALS['wpdb']->tables );
		$this->assertStringContainsString( "SHOW TABLES LIKE 'wp\\\\_dcm\\\\_log'", implode( "\n", $GLOBALS['wpdb']->queries ) );
	}
}
