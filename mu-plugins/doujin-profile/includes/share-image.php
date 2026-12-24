<?php
/**
 * 作品の共有用の画像を作って置く (仕様 docs/specs/v0.2.0.md の 7。形は lib/Head/ShareImage.php)。
 *
 * パッケージ画像の添付の「大きさ違い」の 1 つ (SHARE_SIZE) として、同じディレクトリに保存する。コアの仕組みに乗るので、
 * パッケージ画像を消せば一緒に消え、メディアの一覧は増えず、サイトの表示 (srcset) には混ざらない (縦横比が違うため)。
 *
 * 作るのは、作品のパッケージ画像 (アイキャッチ) を登録・差し替えたとき。まとめて作る・作り直すのは wp dp doctor --fix。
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
 * 共有用の画像を描いて、添付のメタデータに書き足す (保存はしない)。
 *
 * @param array $metadata      添付のメタデータ。
 * @param int   $attachment_id 添付 ID。
 * @return array 描けなければ、そのまま。
 */
function with_share_image( array $metadata, int $attachment_id ): array {
	$name = share_image_name( $attachment_id );
	if ( '' === $name ) {
		return $metadata;
	}

	$dir    = dirname( get_attached_file( $attachment_id ) );
	$target = path_join( $dir, $name );
	if ( ! ShareImage::draw( get_attached_file( $attachment_id ), $target ) ) {
		return $metadata;
	}
	chmod( $target, ( fileperms( $dir ) & 0666 ) ?: 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod, Universal.Operators.DisallowShortTernary.Found -- コアの画像と同じ

	$old = $metadata['sizes'][ SHARE_SIZE ]['file'] ?? $name;
	if ( $old !== $name ) {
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

/**
 * 共有用の画像を作る。もうあれば何もしない。
 *
 * @return bool 作れた (か、もうある) か。作れなければ、共有にはパッケージ画像をそのまま使う (includes/head.php)。
 */
function make_share_image( int $attachment_id ): bool {
	if ( ! has_share_image( $attachment_id ) ) {
		$metadata = wp_get_attachment_metadata( $attachment_id );
		$with     = with_share_image( is_array( $metadata ) ? $metadata : array(), $attachment_id );
		if ( $with !== $metadata ) {
			wp_update_attachment_metadata( $attachment_id, $with );
		}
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
 * 画像の大きさ違いを作り直したとき (wp media regenerate など) に、パッケージ画像の分も作り直す。
 * メタデータが丸ごと書き直されて、共有用の画像が外れるため。
 *
 * @param mixed $metadata      添付のメタデータ。
 * @param int   $attachment_id 添付 ID。
 * @return mixed
 */
function keep_share_image( $metadata, $attachment_id ) {
	$works = is_array( $metadata ) ? get_posts(
		array(
			'post_type'      => WORK_POST_TYPE,
			'post_status'    => 'any',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_key'       => '_thumbnail_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'     => (int) $attachment_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	) : array();

	return $works ? with_share_image( $metadata, (int) $attachment_id ) : $metadata;
}
add_filter( 'wp_generate_attachment_metadata', __NAMESPACE__ . '\\keep_share_image', 100, 2 ); // 元の巨大画像を消したあと。
