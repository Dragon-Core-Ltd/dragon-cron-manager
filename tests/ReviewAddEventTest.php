<?php
/**
 * Add Event takes a JSON list of arguments only: core passes string keys on
 * as named arguments, which breaks the event on every run.
 *
 * @package DragonCronManager
 */

use DragonCronManager\Ajax;
use DragonCronManager\Cron;
use DragonCronManager\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReviewAddEventTest extends TestCase {

	protected function setUp(): void {
		dragoncronmanager_test_reset();
	}

	private function add( string $args ): DragonCronManager_Test_Json_Exit {
		$fields   = array(
			'nonce'      => 'test-nonce',
			'hook'       => 'added_hook',
			'schedule'   => '',
			'local_time' => '2031-01-15T09:30',
			'args'       => addslashes( $args ),
		);
		$_POST    = $fields;
		$_REQUEST = $fields;
		try {
			( new Ajax( new Cron(), new Logger() ) )->handle_add_event();
		} catch ( DragonCronManager_Test_Json_Exit $e ) {
			return $e;
		}
		$this->fail( 'handler did not send a JSON response' );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function objects(): array {
		return array(
			'object'              => array( '{"post_id":5}' ),
			'numeric string keys' => array( '{"1":"a","0":"b"}' ),
			'gapped keys'         => array( '{"0":"a","2":"b"}' ),
			'mixed keys'          => array( '{"0":"a","x":"b"}' ),
		);
	}

	#[DataProvider( 'objects' )]
	public function test_a_json_object_is_refused( string $args ): void {
		$response = $this->add( $args );

		$this->assertFalse( $response->success );
		$this->assertSame( 'Arguments must be valid JSON (an array).', $response->data['message'] );
		$this->assertSame( array(), $GLOBALS['dragoncronmanager_test_cron'] );
	}

	/**
	 * @return array<string, array{0: string, 1: array}>
	 */
	public static function lists(): array {
		return array(
			'list'              => array( '[5,"abc"]', array( 5, 'abc' ) ),
			'empty list'        => array( '[]', array() ),
			'empty object'      => array( '{}', array() ),
			'object inside'     => array( '[{"post_id":5}]', array( array( 'post_id' => 5 ) ) ),
			'object keys 0 1 2' => array( '{"0":"a","1":"b"}', array( 'a', 'b' ) ),
		);
	}

	#[DataProvider( 'lists' )]
	public function test_a_json_list_is_booked_as_sent( string $args, array $expected ): void {
		$this->assertTrue( $this->add( $args )->success );
		$this->assertSame( $expected, wp_get_scheduled_event( 'added_hook', $expected )->args );
	}
}
