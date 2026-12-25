<?php
/**
 * 作品のページを X などで共有したときの画像 (仕様 docs/specs/v0.2.0.md の 7)。
 *
 * パッケージ画像の全体を、切り取らず・拡大せずに中央へ置き、まわりに余白を足した横長の 1 枚。
 * X は中央を 2:1 (880×440) に切り取るので、上下の余白 21px のうち 10px が残り、パッケージの上端と下端まで見える。
 */

declare( strict_types=1 );

namespace DoujinProfile\Head;

final class OgImage {

	public const int WIDTH  = 880;
	public const int HEIGHT = 462;

	/** 余白の色。ひとまず白で、あとで調整する (変えたら wp dp doctor --fix で全作品を作り直す)。 */
	private const string COLOR = 'ffffff';

	/** 上下左右の、いちばん狭い余白。 */
	private const int MARGIN = 21;

	private const int JPEG_QUALITY = 90;

	/**
	 * パッケージ画像を置く場所と大きさ。560×420 なら原寸で、左右 160px・上下 21px の余白。
	 *
	 * @return array{x: int, y: int, width: int, height: int}
	 */
	public static function place( int $width, int $height ): array {
		$scale  = min( 1, ( self::WIDTH - 2 * self::MARGIN ) / $width, ( self::HEIGHT - 2 * self::MARGIN ) / $height );
		$width  = max( 1, (int) round( $width * $scale ) );
		$height = max( 1, (int) round( $height * $scale ) );

		return array(
			'x'      => intdiv( self::WIDTH - $width, 2 ),
			'y'      => intdiv( self::HEIGHT - $height, 2 ),
			'width'  => $width,
			'height' => $height,
		);
	}

	/**
	 * ファイル名。元の画像・大きさ・余白の色のどれかが変われば名前も変わるので、作り直しが要るかは名前で分かり、
	 * X などに残った古い画像も使われない。元の名前が日本語でも、URL は英数字だけにする。
	 *
	 * @param int    $attachment_id パッケージ画像の添付 ID。
	 * @param string $source        パッケージ画像のファイル名。
	 */
	public static function fileName( int $attachment_id, string $source ): string {
		return sprintf( 'og-image-%d-%s.jpg', $attachment_id, substr( md5( implode( ' ', array( $source, self::WIDTH, self::HEIGHT, self::MARGIN, self::COLOR ) ) ), 0, 8 ) );
	}

	/**
	 * 描いて保存する (GD)。元の画像は変えない。
	 *
	 * @param string $source パッケージ画像の道筋。
	 * @param string $target 保存先の道筋。
	 * @return bool 読めない・書けないときは false。
	 */
	public static function draw( string $source, string $target ): bool {
		$package = is_file( $source ) && function_exists( 'imagecreatefromstring' ) ? @imagecreatefromstring( (string) file_get_contents( $source ) ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- 画像でなければ false
		if ( ! $package ) {
			return false;
		}
		imagepalettetotruecolor( $package );

		$canvas = imagecreatetruecolor( self::WIDTH, self::HEIGHT );
		imagefill( $canvas, 0, 0, (int) hexdec( self::COLOR ) );
		$at = self::place( imagesx( $package ), imagesy( $package ) );
		imagecopyresampled( $canvas, $package, $at['x'], $at['y'], 0, 0, $at['width'], $at['height'], imagesx( $package ), imagesy( $package ) );

		ob_start();
		imagejpeg( $canvas, null, self::JPEG_QUALITY );
		$jpeg = self::withColorProfile( (string) ob_get_clean(), $source );

		return strlen( $jpeg ) === @file_put_contents( $target, $jpeg ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- 書けなければ false
	}

	/**
	 * 元の JPEG の色の情報 (ICC プロファイル) を写す。GD は捨ててしまうので、Display P3 などの画像の色がくすむ。
	 * 1 区画に入る RGB のものだけ (ほとんどがこれ)。CMYK は、GD が RGB に直した時点で合わなくなるので写さない。
	 */
	private static function withColorProfile( string $jpeg, string $source ): string {
		$size    = @getimagesize( $source, $info ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$profile = $info['APP2'] ?? '';
		if ( 3 !== ( $size['channels'] ?? 0 ) || ! str_starts_with( $profile, "ICC_PROFILE\0\1\1" ) || ! str_starts_with( $jpeg, "\xFF\xD8\xFF\xE0" ) ) {
			return $jpeg;
		}
		$at = 4 + unpack( 'n', $jpeg, 4 )[1]; // 先頭の印 (2) と JFIF の区画のあと

		return substr( $jpeg, 0, $at ) . "\xFF\xE2" . pack( 'n', strlen( $profile ) + 2 ) . $profile . substr( $jpeg, $at );
	}
}
