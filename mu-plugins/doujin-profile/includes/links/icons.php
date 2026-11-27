<?php
/**
 * リンクのカードのアイコン (T57.1)。サーバがサービスのトップページからアイコンを探して取り、サイトのメディアに置く
 * (ユーザ裁定 2026-11-27「サーバが取ってメディアに保存」。訪問者のブラウザは相手のサーバにつながない)。
 *
 * 対応は設定 doujin_profile_link_icons (アイコンを持つ単位 → 添付 ID。単位は lib/Links/IconSource.php の key())。
 * リンク集 (doujin_profile_links) が保存されたら、アイコンがまだ無い単位だけ取りに行く (マイページの保存と wp dp import)。
 * 取り直しは wp dp icons --refresh。候補の選び方は lib/Links/IconSource.php。
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Import\ImageResponse;
use DoujinProfile\Links\IconSource;

const DOUJIN_PROFILE_LINK_ICONS_OPTION = 'doujin_profile_link_icons';

/** トップページは先頭のこれだけを読む (<head> の中にアイコンの指定がある)。 */
const DOUJIN_PROFILE_ICON_PAGE_BYTES = 512 * 1024;

/** アイコンの画像の上限。 */
const DOUJIN_PROFILE_ICON_BYTES = 1024 * 1024;

/**
 * アイコンを持つ単位 → 添付 ID の対応 (消えた添付は除く)。
 *
 * @return array<string, int>
 */
function doujin_profile_link_icons() {
	$map = get_option( DOUJIN_PROFILE_LINK_ICONS_OPTION, array() );
	$out = array();
	foreach ( is_array( $map ) ? $map : array() as $key => $id ) {
		$id = (int) $id;
		if ( $id > 0 && 'attachment' === get_post_type( $id ) ) {
			$out[ (string) $key ] = $id;
		}
	}

	return $out;
}

/**
 * リンク 1 件のアイコンの URL (無ければ空)。
 *
 * @param array $link 正規化済みのリンク。
 * @return string
 */
function doujin_profile_link_icon_url( $link ) {
	$key = IconSource::key( (string) $link['service'], (string) $link['url'] );
	$map = doujin_profile_link_icons();
	if ( '' === $key || ! isset( $map[ $key ] ) ) {
		return '';
	}

	return (string) wp_get_attachment_url( $map[ $key ] );
}

/**
 * リンク集にあって、アイコンがまだ無い (refresh なら全部の) 単位のアイコンを取る。
 *
 * @param array $links   設定 doujin_profile_links の値 (shops・accounts)。
 * @param bool  $refresh すでにあるものも取り直すか。
 * @return array<string, int|WP_Error> 単位 → 添付 ID か失敗 (取りに行ったものだけ)。
 */
function doujin_profile_fetch_link_icons( $links, $refresh = false ) {
	$links = doujin_profile_sanitize_profile_links( $links );
	$map   = doujin_profile_link_icons();
	$done  = array();

	foreach ( array_merge( $links['shops'], $links['accounts'] ) as $link ) {
		$key = IconSource::key( $link['service'], $link['url'] );
		if ( '' === $key || isset( $done[ $key ] ) || ( ! $refresh && isset( $map[ $key ] ) ) ) {
			continue;
		}
		$label        = doujin_profile_link_label( $link );
		$done[ $key ] = doujin_profile_fetch_link_icon( $key, IconSource::homepage( $link['service'], $link['url'] ), $label );
		if ( ! is_wp_error( $done[ $key ] ) ) {
			$old = $map[ $key ] ?? 0;
			if ( $old && $old !== $done[ $key ] && get_post_meta( $old, DOUJIN_PROFILE_SOURCE_URL_META, true ) ) {
				wp_delete_attachment( $old, true ); // 前にここで取ったアイコン (手で上げた画像ではない)。
			}
			$map[ $key ] = $done[ $key ];
		}
	}

	if ( $done ) {
		update_option( DOUJIN_PROFILE_LINK_ICONS_OPTION, $map, false );
	}

	return $done;
}

/**
 * 1 つの単位のアイコンを、トップページの指定から順に試して取る。
 *
 * @param string $key      単位 (ファイル名に使う)。
 * @param string $homepage 探しに行くページ。
 * @param string $label    添付のタイトル。
 * @return int|WP_Error 添付 ID。
 */
function doujin_profile_fetch_link_icon( $key, $homepage, $label ) {
	if ( '' === $homepage ) {
		return new WP_Error( 'doujin_profile_icon_no_page', 'アイコンを探す所がありません (URL が https ではない)。' );
	}

	$response = wp_safe_remote_get(
		$homepage,
		array(
			'timeout'             => 10,
			'redirection'         => 3,
			'limit_response_size' => DOUJIN_PROFILE_ICON_PAGE_BYTES,
			'user-agent'          => doujin_profile_icon_user_agent(),
		)
	);
	$html = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
	$base = $homepage;
	if ( ! is_wp_error( $response ) && isset( $response['http_response'] ) && is_object( $response['http_response'] ) ) {
		$final = $response['http_response']->get_response_object()->url ?? '';
		$base  = is_string( $final ) && '' !== $final ? $final : $homepage;
	}

	$error = new WP_Error( 'doujin_profile_icon_not_found', "アイコンが見つかりませんでした ({$homepage})。" );
	foreach ( IconSource::candidates( $html, $base ) as $candidate ) {
		$id = doujin_profile_download_link_icon( $candidate, $key, $label );
		if ( ! is_wp_error( $id ) ) {
			return $id;
		}
		$error = $id;
	}

	return $error;
}

/**
 * アイコンの画像を 1 つ取ってメディアに置く (親なし。出どころの URL を持たせる)。
 *
 * @param string $url   画像の URL。
 * @param string $key   単位 (ファイル名に使う)。
 * @param string $label 添付のタイトル。
 * @return int|WP_Error 添付 ID。
 */
function doujin_profile_download_link_icon( $url, $key, $label ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';

	$tmp = wp_tempnam( 'doujin-profile-icon' );
	if ( ! $tmp ) {
		return new WP_Error( 'doujin_profile_download_failed', '一時ファイルを作れませんでした。' );
	}
	$response = wp_safe_remote_get(
		$url,
		array(
			'timeout'             => 10,
			'redirection'         => 3,
			'stream'              => true,
			'filename'            => $tmp,
			'limit_response_size' => DOUJIN_PROFILE_ICON_BYTES,
			'user-agent'          => doujin_profile_icon_user_agent(),
		)
	);
	$code    = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	$type    = is_wp_error( $response ) ? '' : strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
	$failure = ImageResponse::failure( $code, $type );
	$ext     = doujin_profile_icon_extension( $type );
	if ( $failure || '' === $ext || ! filesize( $tmp ) ) {
		@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return $failure
			? new WP_Error( 'doujin_profile_icon_download', "アイコンを取れませんでした ({$url}、HTTP {$code} {$type})。" )
			: new WP_Error( 'doujin_profile_icon_type', "アイコンにできない形式です ({$url}、{$type})。" );
	}

	$name = 'doujin-profile-icon-' . sanitize_title( str_replace( ':', '-', $key ) ) . '.' . $ext;
	add_filter( 'wp_check_filetype_and_ext', 'doujin_profile_allow_ico', 10, 3 );
	$id = doujin_profile_attach_file( $tmp, $name, 0, $label );
	remove_filter( 'wp_check_filetype_and_ext', 'doujin_profile_allow_ico', 10 );
	if ( ! is_wp_error( $id ) ) {
		update_post_meta( $id, DOUJIN_PROFILE_SOURCE_URL_META, esc_url_raw( $url ) );
	}

	return $id;
}

/**
 * ICO を通す (アイコンを置くあいだだけ)。コアの許可は ico = image/x-icon だが、中身の判定は image/vnd.microsoft.icon に
 * なって食い違い、弾かれる (WordPress 7.1 で確認)。フックに渡る中身の MIME は空のことがある (さくらで確認) ので、ここで自分で見る。
 *
 * @param array  $data     判定 (ext・type・proper_filename)。
 * @param string $file     ファイルの道筋。
 * @param string $filename ファイル名。
 * @return array
 */
function doujin_profile_allow_ico( $data, $file, $filename ) {
	if ( empty( $data['ext'] ) && preg_match( '/\.ico$/i', (string) $filename ) && in_array( wp_get_image_mime( $file ), array( 'image/vnd.microsoft.icon', 'image/x-icon' ), true ) ) {
		return array(
			'ext'             => 'ico',
			'type'            => 'image/x-icon',
			'proper_filename' => false,
		);
	}

	return $data;
}

/**
 * Content-Type からファイルの拡張子 (メディアに置ける形式だけ。SVG は置けない)。
 *
 * @param string $type Content-Type (小文字)。
 * @return string 置けなければ空。
 */
function doujin_profile_icon_extension( $type ) {
	$type = trim( explode( ';', $type )[0] );
	$map  = array(
		'image/png'                => 'png',
		'image/jpeg'               => 'jpg',
		'image/gif'                => 'gif',
		'image/webp'               => 'webp',
		'image/x-icon'             => 'ico',
		'image/vnd.microsoft.icon' => 'ico',
	);

	return $map[ $type ] ?? '';
}

/**
 * アイコンを取りに行くときの User-Agent (既定の WordPress の名乗りだと断るサイトがある)。
 *
 * @return string
 */
function doujin_profile_icon_user_agent() {
	return 'Mozilla/5.0 (compatible; doujin-profile; +' . network_home_url( '/' ) . ')';
}

/**
 * リンク集が保存されたら、アイコンがまだ無いものを取る (マイページの保存・wp dp import)。失敗しても保存は止めない。
 *
 * @param mixed $old_value 前の値 (使わない)。
 * @param mixed $value     新しい値。
 */
function doujin_profile_link_icons_on_update( $old_value, $value ) {
	doujin_profile_fetch_link_icons( $value );
}
add_action( 'update_option_doujin_profile_links', 'doujin_profile_link_icons_on_update', 10, 2 );

/**
 * 初めてリンク集が保存されたとき (add_option)。
 *
 * @param string $option 設定名 (使わない)。
 * @param mixed  $value  値。
 */
function doujin_profile_link_icons_on_add( $option, $value ) {
	doujin_profile_fetch_link_icons( $value );
}
add_action( 'add_option_doujin_profile_links', 'doujin_profile_link_icons_on_add', 10, 2 );
