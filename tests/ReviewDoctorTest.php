<?php
/**
 * The cron doctor: a failed loopback is always reported, never called a pass;
 * alternate cron is not blamed on the loopback; the test request behaves like
 * core's spawn (no redirects followed, the URL passed to the SSL filter); and
 * "last activity" counts automatic runs only.
 *
 * @package DragonCronManager
 */

use DragonCronManager\Cron;
use DragonCronManager\Doctor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReviewDoctorTest extends TestCase {

	protected function setUp(): void {
		dragoncronmanager_test_reset();
	}

	private static function signals( array $over ): array {
		return array_merge(
			array(
				'disable_wp_cron'   => false,
				'alternate_wp_cron' => false,
				'overdue_count'     => 0,
				'max_overdue'       => 0,
				'event_count'       => 3,
				'lock_age'          => 0,
				'loopback'          => array(
					'ok'     => true,
					'status' => 200,
					'error'  => '',
				),
				'last_log_activity' => 0,
				'site_url'          => 'https://example.test/wp-cron.php',
			),
			$over
		);
	}

	private static function failed_loopback(): array {
		return array(
			'ok'     => false,
			'status' => 401,
			'error'  => 'wp-cron.php answered HTTP 401',
		);
	}

	private static function text( array $findings ): string {
		return implode( ' | ', array_map( static fn( $f ) => $f['severity'] . ':' . $f['title'] . ' ' . $f['detail'], $findings ) );
	}

	/**
	 * @return array<string, array{0: int, 1: string}>
	 */
	public static function overdue_ages(): array {
		return array(
			'nothing overdue'   => array( 0, 'warning' ),
			'30 minutes'        => array( 1800, 'warning' ),
			'two hours overdue' => array( 2 * HOUR_IN_SECONDS, 'critical' ),
		);
	}

	#[DataProvider( 'overdue_ages' )]
	public function test_a_failed_loopback_is_always_reported( int $age, string $severity ): void {
		$findings = Doctor::verdict(
			self::signals(
				array(
					'max_overdue' => $age,
					'loopback'    => self::failed_loopback(),
				)
			)
		);

		$this->assertSame( 'Your site cannot reach its own cron endpoint', $findings[0]['title'] );
		$this->assertSame( $severity, $findings[0]['severity'] );
		$this->assertStringContainsString( 'HTTP 401', $findings[0]['detail'] );
		$this->assertStringNotContainsString( 'loopback test passed', self::text( $findings ) );
		$this->assertStringNotContainsString( 'healthy', self::text( $findings ) );
	}

	public function test_healthy_says_the_loopback_passed_only_when_it_did(): void {
		$findings = Doctor::verdict( self::signals( array() ) );

		$this->assertCount( 1, $findings );
		$this->assertSame( 'ok', $findings[0]['severity'] );
		$this->assertStringContainsString( 'loopback test passed', $findings[0]['detail'] );
	}

	public function test_a_system_cron_site_is_not_blamed_on_the_loopback(): void {
		$findings = Doctor::verdict(
			self::signals(
				array(
					'disable_wp_cron' => true,
					'loopback'        => self::failed_loopback(),
				)
			)
		);

		$this->assertSame( 'ok', $findings[0]['severity'] );
		$this->assertStringContainsString( 'DISABLE_WP_CRON', $findings[0]['detail'] );
	}

	public function test_alternate_cron_is_not_blamed_on_the_loopback_when_the_queue_is_behind(): void {
		$findings = Doctor::verdict(
			self::signals(
				array(
					'alternate_wp_cron' => true,
					'max_overdue'       => 2 * HOUR_IN_SECONDS,
					'loopback'          => array(
						'ok'     => false,
						'status' => 0,
						'error'  => 'cURL error 7: Failed to connect',
					),
				)
			)
		);
		$text = self::text( $findings );

		$this->assertCount( 1, $findings );
		$this->assertSame( 'Cron can run, but the queue is behind', $findings[0]['title'] );
		$this->assertStringContainsString( 'ALTERNATE_WP_CRON', $findings[0]['detail'] );
		$this->assertStringNotContainsString( 'cannot reach', $text );
		$this->assertStringNotContainsString( 'can reach its own wp-cron.php', $text );
	}

	public function test_alternate_cron_healthy_does_not_claim_a_loopback_pass(): void {
		$findings = Doctor::verdict(
			self::signals(
				array(
					'alternate_wp_cron' => true,
					'loopback'          => self::failed_loopback(),
				)
			)
		);

		$this->assertSame( 'ok', $findings[0]['severity'] );
		$this->assertStringContainsString( 'ALTERNATE_WP_CRON', $findings[0]['detail'] );
		$this->assertStringNotContainsString( 'loopback', $findings[0]['detail'] );
	}

	public function test_the_ssl_filter_gets_the_url_as_core_passes_it(): void {
		$seen = array();
		add_filter(
			'https_local_ssl_verify',
			static function ( $verify, $url ) use ( &$seen ) {
				$seen[] = $url;
				return $verify;
			},
			10,
			2
		);

		$request = Doctor::loopback_request( '1.5' );

		$this->assertSame( array( 'https://example.test/wp-cron.php?doing_wp_cron=1.5' ), $seen );
		$this->assertFalse( $request['args']['sslverify'] );
	}

	public function test_the_loopback_follows_no_redirects(): void {
		$this->assertSame( 0, Doctor::loopback_request( '1.5' )['args']['redirection'] );

		add_filter(
			'cron_request',
			static function ( $request ) {
				$request['args']['redirection'] = 5;
				return $request;
			}
		);

		$this->assertSame( 0, Doctor::loopback_request( '1.5' )['args']['redirection'] );
	}

	/**
	 * @return array<string, array{0: int}>
	 */
	public static function redirects(): array {
		return array(
			'301' => array( 301 ),
			'302' => array( 302 ),
			'307' => array( 307 ),
		);
	}

	#[DataProvider( 'redirects' )]
	public function test_a_redirected_wp_cron_php_is_a_failure_naming_the_target( int $code ): void {
		$GLOBALS['dragoncronmanager_test_http_response'] = array(
			'response' => array( 'code' => $code ),
			'headers'  => array( 'Location' => 'https://www.example.test/wp-cron.php' ),
		);

		$loopback = ( new Doctor( new Cron() ) )->gather_signals()['loopback'];

		$this->assertFalse( $loopback['ok'] );
		$this->assertSame( $code, $loopback['status'] );
		$this->assertStringContainsString( 'https://www.example.test/wp-cron.php', $loopback['error'] );
		$this->assertStringContainsString( 'does not follow redirects', $loopback['error'] );
		$this->assertSame( 0, $GLOBALS['dragoncronmanager_test_http_requests'][0][1]['redirection'] );
	}

	public function test_a_200_answer_passes(): void {
		$loopback = ( new Doctor( new Cron() ) )->gather_signals()['loopback'];

		$this->assertTrue( $loopback['ok'] );
		$this->assertSame( 200, $loopback['status'] );
	}

	public function test_last_activity_counts_automatic_runs_only(): void {
		$GLOBALS['wpdb']->get_var_result = '2026-09-24 12:00:00';

		$signals = ( new Doctor( new Cron() ) )->gather_signals();

		$this->assertSame( gmmktime( 12, 0, 0, 9, 24, 2026 ), $signals['last_log_activity'] );
		$query = '';
		foreach ( $GLOBALS['wpdb']->queries as $sql ) {
			if ( str_contains( $sql, 'MAX(start_time)' ) ) {
				$query = $sql;
			}
		}
		$this->assertSame( "SELECT MAX(start_time) FROM `wp_dcm_log` WHERE source = 'auto'", $query );
	}
}
