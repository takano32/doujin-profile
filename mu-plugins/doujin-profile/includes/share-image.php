<?php
/**
 * 作品の共有用の画像を作って置く (仕様 docs/specs/v0.2.0.md の 7。形は lib/Head/ShareImage.php)。
 *
 * パッケージ画像の添付の「大きさ違い」の 1 つ (SHARE_SIZE) として、同じディレクトリに保存する。コアの仕組みに乗るので、
 * パッケージ画像を消せば一緒に消え、メディアの一覧は増えない。
 *
 * 作るのは、作品のパッケージ画像 (アイキャッチ) を登録・差し替えたときと、その画像を管理画面で切り抜いたりしたとき。
 * まとめて作る・作り直すのは wp dp doctor --fix。
 */

namespace DoujinProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Head\ShareImage;

/** 添付のメタデータの sizes の中の名前。 */
const SHARE_SIZE = 'doujin-profile-share';

/**
 * 共有用の画像の、あるべきファイル名。画像の添付でなければ空。
 */
function share_image_name( int $attachment_id ): string {
	$file = wp_attachment_is_image( $attachment_id ) ? get_attached_file( $attachment_id ) : false;

	return $file ? ShareImage::fileName( $attachment_id, wp_basename( $file ) ) : '';
}

/**
 * いまのパッケージ画像から作った共有用の画像があるか。
 */
function has_share_image( int $attachment_id ): bool {
	$name = share_image_name( $attachment_id );
	$made = wp_get_attachment_metadata( $attachment_id )['sizes'][ SHARE_SIZE ]['file'] ?? '';

	return '' !== $name && $made === $name && is_file( path_join( dirname( get_attached_file( $attachment_id ) ), $name ) );
}

/**
 * 作品のパッケージ画像として使われているか。
 */
function is_cover( int $attachment_id ): bool {
	return (bool) get_posts(
		array(
			'post_type'      => WORK_POST_TYPE,
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => '_thumbnail_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'     => $attachment_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
}

/**
 * 添付のメタデータを保存する前に、パッケージ画像なら共有用の画像を描いて書き足す。
 *
 * 登録・差し替え (make_share_image())、管理画面での切り抜き・回転、大きさ違いの作り直し (wp media regenerate) は、
 * どれもここを通る。描けなければ、そのまま (共有にはパッケージ画像を使う。includes/head.php)。
 *
 * @param mixed $metadata      添付のメタデータ。
 * @param int   $attachment_id 添付 ID。
 * @return mixed
 */
function add_share_image( $metadata, $attachment_id ) {
	if ( ! is_array( $metadata ) || empty( $metadata['file'] ) || ! is_cover( (int) $attachment_id ) ) {
		return $metadata;
	}

	$name   = share_image_name( (int) $attachment_id );
	$dir    = dirname( (string) get_attached_file( $attachment_id ) );
	$target = path_join( $dir, $name );
	$old    = $metadata['sizes'][ SHARE_SIZE ]['file'] ?? '';
	if ( '' === $name || ( $old === $name && is_file( $target ) ) || ! ShareImage::draw( get_attached_file( $attachment_id ), $target ) ) {
		return $metadata;
	}
	chmod( $target, ( fileperms( $dir ) & 0666 ) ?: 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod, Universal.Operators.DisallowShortTernary.Found -- コアの画像と同じ
	if ( '' !== $old && $old !== $name ) {
		wp_delete_file_from_directory( path_join( $dir, $old ), $dir );
	}

	$metadata['sizes'][ SHARE_SIZE ] = array(
		'file'      => $name,
		'width'     => ShareImage::WIDTH,
		'height'    => ShareImage::HEIGHT,
		'mime-type' => 'image/jpeg',
		'filesize'  => wp_filesize( $target ),
	);

	return $metadata;
}
add_filter( 'wp_update_attachment_metadata', __NAMESPACE__ . '\\add_share_image', 100, 2 );

/**
 * パッケージ画像の共有用の画像を作る。もうあれば何もしない。
 *
 * @return bool いまの画像から作ったものがあるか。
 */
function make_share_image( int $attachment_id ): bool {
	if ( ! has_share_image( $attachment_id ) ) {
		wp_update_attachment_metadata( $attachment_id, wp_get_attachment_metadata( $attachment_id ) );
	}

	return has_share_image( $attachment_id );
}

/**
 * 作品のパッケージ画像を登録・差し替えたとき (マイページ・取り込み・WP-CLI・管理画面のどこからでも)。
 *
 * @param int    $meta_id    メタ ID。
 * @param int    $post_id    投稿 ID。
 * @param string $meta_key   メタのキー。
 * @param mixed  $meta_value 値 (添付 ID)。
 */
function on_cover_changed( $meta_id, $post_id, $meta_key, $meta_value ): void {
	if ( '_thumbnail_id' === $meta_key && WORK_POST_TYPE === get_post_type( (int) $post_id ) ) {
		make_share_image( (int) $meta_value );
	}
}
add_action( 'added_post_meta', __NAMESPACE__ . '\\on_cover_changed', 10, 4 );
add_action( 'updated_post_meta', __NAMESPACE__ . '\\on_cover_changed', 10, 4 );

/**
 * サイトの表示 (srcset) には混ぜない。1200×630 のような横長のパッケージ画像だと、縦横比が同じなので候補に入ってしまう。
 *
 * @param array $image_meta 添付のメタデータ。
 * @return array
 */
function leave_share_image_out_of_srcset( $image_meta ) {
	unset( $image_meta['sizes'][ SHARE_SIZE ] );

	return $image_meta;
}
add_filter( 'wp_calculate_image_srcset_meta', __NAMESPACE__ . '\\leave_share_image_out_of_srcset' );
