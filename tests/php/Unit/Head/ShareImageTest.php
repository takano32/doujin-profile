<?php

namespace DoujinProfile\Tests\Unit\Head;

use DoujinProfile\Head\ShareImage;
use PHPUnit\Framework\TestCase;

/**
 * 共有用の画像 (仕様 v0.2.0 の 7)。画像はその場で作った色の板で、作品は使わない。
 */
final class ShareImageTest extends TestCase {

	/** @var string[] 作ったファイル。 */
	private $files = array();

	protected function tearDown(): void {
		array_map( 'unlink', array_filter( $this->files, 'is_file' ) );
	}

	public function test_the_package_is_placed_as_specified(): void {
		$this->assertSame( array( 'x' => 160, 'y' => 21, 'width' => 560, 'height' => 420 ), ShareImage::place( 560, 420 ), '原寸で、左右 160px・上下 21px の余白' );
	}

	/**
	 * どんな大きさでも、全体が入り、縦横比が変わらず、拡大せず、X の 2:1 の切り取りでも切れない。
	 *
	 * @dataProvider sizes
	 */
	public function test_any_size_fits_without_cropping_or_enlarging( int $width, int $height ): void {
		$at = ShareImage::place( $width, $height );
		$this->assertLessThanOrEqual( array( $width, $height ), array( $at['width'], $at['height'] ) );
		$this->assertLessThanOrEqual( max( $width, $height ), abs( $width * $at['height'] - $height * $at['width'] ), '縦横比 (1px の丸めまで)' );
		$this->assertGreaterThanOrEqual( 21, $at['x'] );
		$cut = ( ShareImage::HEIGHT - ShareImage::WIDTH / 2 ) / 2; // X が上と下から切る幅
		$this->assertGreaterThanOrEqual( $cut + 10, $at['y'] );
		$this->assertLessThanOrEqual( ShareImage::HEIGHT - $cut - 10, $at['y'] + $at['height'] );
		$this->assertLessThanOrEqual( 1, abs( ShareImage::WIDTH - 2 * $at['x'] - $at['width'] ), '中央' );
	}

	public static function sizes(): array {
		return array( array( 560, 420 ), array( 1200, 900 ), array( 700, 1000 ), array( 2000, 500 ), array( 200, 100 ), array( 2560, 2560 ), array( 50, 2000 ) );
	}

	public function test_name_is_ascii_and_changes_with_the_source(): void {
		$name = ShareImage::fileName( 296, 'パッケージ.jpg' );
		$this->assertMatchesRegularExpression( '/^share-296-[0-9a-f]{8}\.jpg$/', $name );
		$this->assertSame( $name, ShareImage::fileName( 296, 'パッケージ.jpg' ) );
		$this->assertNotSame( $name, ShareImage::fileName( 296, 'パッケージ-1.jpg' ) );
	}

	/** 上端・下端・左右の端に色の線を引いた板で、端まで入っていることを確かめる。 */
	public function test_drawing_keeps_every_edge_and_adds_white_margins(): void {
		$package = imagecreatetruecolor( 560, 420 );
		imagefill( $package, 0, 0, 0x3366cc );
		imagefilledrectangle( $package, 0, 0, 559, 7, 0xff0000 );      // 上端 赤
		imagefilledrectangle( $package, 0, 412, 559, 419, 0x00aa00 );  // 下端 緑
		imagefilledrectangle( $package, 0, 100, 7, 300, 0xffff00 );    // 左端 黄
		imagefilledrectangle( $package, 552, 100, 559, 300, 0xff00ff ); // 右端 紫
		$source = $this->file( '.png' );
		imagepng( $package, $source );
		$before = md5_file( $source );
		$target = $this->file( '.jpg' );

		$this->assertTrue( ShareImage::draw( $source, $target ) );
		$this->assertSame( $before, md5_file( $source ), '元の画像は変えない' );
		$this->assertSame( array( 880, 462, IMAGETYPE_JPEG ), array_slice( getimagesize( $target ), 0, 3 ) );
		$image = imagecreatefromjpeg( $target );
		foreach ( array( '左の余白' => array( 80, 231, 0xffffff ), '右の余白' => array( 800, 231, 0xffffff ), '上の余白' => array( 440, 8, 0xffffff ), '下の余白' => array( 440, 454, 0xffffff ), '上端' => array( 440, 24, 0xff0000 ), '下端' => array( 440, 437, 0x00aa00 ), '左端' => array( 163, 221, 0xffff00 ), '右端' => array( 716, 221, 0xff00ff ), '中' => array( 440, 231, 0x3366cc ) ) as $what => list( $x, $y, $color ) ) {
			$this->assertColor( $color, imagecolorat( $image, $x, $y ), $what );
		}
	}

	public function test_transparent_images_get_the_margin_color_and_broken_files_fail(): void {
		$clear = imagecreatetruecolor( 100, 100 );
		imagesavealpha( $clear, true );
		imagefill( $clear, 0, 0, imagecolorallocatealpha( $clear, 0, 0, 0, 127 ) );
		$source = $this->file( '.png' );
		imagepng( $clear, $source );
		$target = $this->file( '.jpg' );
		$this->assertTrue( ShareImage::draw( $source, $target ) );
		$this->assertColor( 0xffffff, imagecolorat( imagecreatefromjpeg( $target ), 440, 231 ), '透けた所は余白の色 (黒くならない)' );

		file_put_contents( $source, '画像ではない' );
		$this->assertFalse( ShareImage::draw( $source, $target ) );
		$this->assertFalse( ShareImage::draw( '/no/such/file.jpg', $target ) );
	}

	/** 元の JPEG の色の情報 (ICC プロファイル) を写す。 */
	public function test_color_profile_is_carried_over(): void {
		$image = imagecreatetruecolor( 560, 420 );
		$plain = $this->file( '.jpg' );
		imagejpeg( $image, $plain );
		$profile = "ICC_PROFILE\0\1\1" . str_repeat( 'p', 548 );
		$bytes   = (string) file_get_contents( $plain );
		$tagged  = $this->file( '.jpg' );
		file_put_contents( $tagged, substr( $bytes, 0, 20 ) . "\xFF\xE2" . pack( 'n', strlen( $profile ) + 2 ) . $profile . substr( $bytes, 20 ) );

		$target = $this->file( '.jpg' );
		$this->assertTrue( ShareImage::draw( $tagged, $target ) );
		$size = getimagesize( $target, $info );
		$this->assertSame( array( 880, 462 ), array_slice( $size, 0, 2 ) );
		$this->assertSame( $profile, $info['APP2'] );
		$this->assertNotFalse( imagecreatefromjpeg( $target ) );

		$this->assertTrue( ShareImage::draw( $plain, $target ) );
		getimagesize( $target, $none );
		$this->assertArrayNotHasKey( 'APP2', $none );
	}

	private function file( string $extension ): string {
		$this->files[] = $base = tempnam( sys_get_temp_dir(), 'doujin-profile-test-' );
		$this->files[] = $base . $extension;
		return $base . $extension;
	}

	private function assertColor( int $expected, int $actual, string $what ): void {
		foreach ( array( 16, 8, 0 ) as $shift ) {
			$this->assertEqualsWithDelta( ( $expected >> $shift ) & 255, ( $actual >> $shift ) & 255, 40, sprintf( '%s: %06x のはずが %06x', $what, $expected, $actual ) ); // JPEG なので少しずれる
		}
	}
}
