<?php
/**
 * 名前を変えた版 (T65) に入れ替えた直後に、データの名前もそろえる。
 *
 *   wp eval-file 2026-12-25-names.php [go]
 *
 * **新しい版が動いているとき**に実行する。既定は書かずに、何をするかだけを出す。何度実行してもよい。
 * 前の版に戻して、もう一度新しい版を出すときも、これを通す (前の版は準備中の印を古い名前にしか書かないため)。
 *
 * サイトごとに:
 *   1. 準備中の印を doujin_profile_preparing から doujin_profile_coming_soon に写す (古いほうが、直前まで動いていた版の値)
 *   2. パッケージ画像の OGP 画像を新しい名前で作り、前の名前 (share-….jpg と、添付の記録の doujin-profile-share) を消す
 *   3. トップページの見出し「お知らせ・活動情報」を「活動情報」にする
 */

use const DoujinProfile\COMING_SOON_OPTION;
use function DoujinProfile\is_cover;
use function DoujinProfile\make_og_image;

if ( ! defined( 'DoujinProfile\\COMING_SOON_OPTION' ) ) {
	WP_CLI::error( '新しい版がまだ動いていません。入れ替えてから実行してください。' );
}
$go = in_array( 'go', $args, true );
$ng = 0;
WP_CLI::log( $go ? '== 書き込みます' : '== 試し運転 (何も書きません)' );

foreach ( get_sites( array( 'number' => 0 ) ) as $site ) {
	switch_to_blog( $site->blog_id );
	WP_CLI::log( home_url( '/' ) );

	// 1. 準備中の印
	$old = get_option( 'doujin_profile_preparing', null );
	if ( null !== $old && (bool) $old !== (bool) get_option( COMING_SOON_OPTION, false ) ) {
		WP_CLI::log( '  準備中の印を写す: ' . ( $old ? '準備中' : '公開中' ) );
		if ( $go ) {
			update_option( COMING_SOON_OPTION, (bool) $old );
			$ng += (bool) get_option( COMING_SOON_OPTION, false ) === (bool) $old ? 0 : 1;
		}
	}

	// 2. OGP 画像
	$covers = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array( array( 'key' => '_wp_attachment_metadata', 'value' => '"doujin-profile-share"', 'compare' => 'LIKE' ) ),
		)
	);
	foreach ( $covers as $id ) {
		$name = wp_get_attachment_metadata( $id, true )['sizes']['doujin-profile-share']['file'] ?? '';
		if ( ! preg_match( "/^share-{$id}-[0-9a-f]{8}\\.jpg$/", $name ) ) {
			WP_CLI::warning( "  添付 {$id}: 前の画像の名前「{$name}」が想定と違うので、触りません。" );
			++$ng;
			continue;
		}
		WP_CLI::log( "  添付 {$id}: OGP 画像を新しい名前で作り、{$name} を消す" );
		if ( ! $go ) {
			continue;
		}
		if ( is_cover( $id ) && ! make_og_image( $id ) ) {
			WP_CLI::warning( "  添付 {$id}: 新しい画像を作れませんでした。前の画像は残します。" );
			++$ng;
			continue;
		}
		$metadata = wp_get_attachment_metadata( $id, true );
		unset( $metadata['sizes']['doujin-profile-share'] );
		wp_update_attachment_metadata( $id, $metadata );
		$dir = dirname( get_attached_file( $id ) );
		wp_delete_file_from_directory( path_join( $dir, $name ), $dir );
	}

	// 3. トップページの見出し
	$front = get_post( (int) get_option( 'page_on_front' ) );
	$from  = '>お知らせ・活動情報</h2>';
	if ( $front && 1 === substr_count( $front->post_content, $from ) ) {
		$content = str_replace( $from, '>活動情報</h2>', $front->post_content );
		WP_CLI::log( "  トップページ (ID {$front->ID}) の見出しを「活動情報」にする" );
		if ( $go ) {
			wp_update_post( array( 'ID' => $front->ID, 'post_content' => wp_slash( $content ) ) );
			if ( get_post( $front->ID )->post_content !== $content ) {
				WP_CLI::warning( '  保存した本文が、想定と違います。' );
				++$ng;
			}
		}
	} elseif ( $front && str_contains( $front->post_content, 'お知らせ・活動情報' ) ) {
		WP_CLI::warning( "  トップページ (ID {$front->ID}) に見出しが想定の形で無いので、触りません。" );
		++$ng;
	}
	restore_current_blog();
}

$ng ? WP_CLI::error( "確かめることが {$ng} 件あります。" ) : WP_CLI::success( $go ? '終わりました。' : '試し運転の終わり。' );
