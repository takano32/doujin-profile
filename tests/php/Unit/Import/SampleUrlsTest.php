<?php

namespace DoujinProfile\Tests\Unit\Import;

use DoujinProfile\Import\SampleUrls;
use PHPUnit\Framework\TestCase;

final class SampleUrlsTest extends TestCase {

	private const FORMAT = 'https://img.example/d_1jp-%03d.jpg';

	public function test_count_stops_at_first_non_image(): void {
		$seen  = array();
		$probe = static function ( $url ) use ( &$seen ) {
			$seen[] = $url;
			$n      = (int) substr( $url, -7, 3 );

			return $n <= 3 ? array( 'code' => 200, 'type' => 'image/jpeg' ) : array( 'code' => 302, 'type' => 'text/html' );
		};
		$this->assertSame( 3, SampleUrls::count( self::FORMAT, 80, $probe ) );
		$this->assertCount( 4, $seen ); // 4 枚目で止まる
		$this->assertSame( 'https://img.example/d_1jp-004.jpg', end( $seen ) );
	}

	public function test_count_treats_non_image_200_as_end_and_respects_max(): void {
		$this->assertSame( 0, SampleUrls::count( self::FORMAT, 80, static fn( $url ) => array( 'code' => 200, 'type' => 'text/html; charset=utf-8' ) ) );
		$this->assertSame( 5, SampleUrls::count( self::FORMAT, 5, static fn( $url ) => array( 'code' => 200, 'type' => 'image/jpeg' ) ) );
	}

	public function test_count_is_null_when_connection_fails(): void {
		$this->assertNull( SampleUrls::count( self::FORMAT, 80, static fn( $url ) => null ) );
	}

	public function test_numbered(): void {
		$this->assertSame( array(), SampleUrls::numbered( self::FORMAT, 0 ) );
		$this->assertSame( array( 'https://img.example/d_1jp-001.jpg', 'https://img.example/d_1jp-002.jpg' ), SampleUrls::numbered( self::FORMAT, 2 ) );
	}

	public function test_one_uses_the_list_or_the_numbering(): void {
		$list = array( 'samples' => array( 'https://a/1.jpg', 'https://a/2.jpg' ), 'sample_format' => '' );
		$this->assertSame( 'https://a/2.jpg', SampleUrls::one( $list, 2 ) );
		$this->assertSame( '', SampleUrls::one( $list, 3 ) );
		$this->assertSame( 'https://img.example/d_1jp-007.jpg', SampleUrls::one( array( 'samples' => null, 'sample_format' => self::FORMAT ), 7 ) );
		$this->assertSame( '', SampleUrls::one( array( 'samples' => null, 'sample_format' => '' ), 1 ), 'サンプルの取り方の無い店' );
	}
}
