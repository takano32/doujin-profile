<?php
/**
 * リンクのカードのアイコン (T57.1)。サーバが販売サイトやサービスのトップページからアイコンを探して取り、サイトのメディアに置く
 * (ユーザ裁定 2026-11-27「サーバが取ってメディアに保存」。訪問者のブラウザは相手のサーバにつながない)。
 *
 * 対応は設定 doujin_profile_link_icons (アイコンを持つ単位 → 添付 ID。単位は lib/Links/IconSource.php の key())。
 * 販売サイトのサークルページかソーシャルアカウントが保存されたら、アイコンがまだ無い単位だけ取りに行く (マイページの保存と wp dp import)。
 * 取り直しは wp dp fetch-icons --refresh。候補の選び方は lib/Links/IconSource.php。
 */

namespace DoujinProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Import\ImageResponse;
use DoujinProfile\Links\IconSource;
use WP_Error;

const LINK_ICONS_OPTION = 'doujin_profile_link_icons';

/** トップページは先頭のこれだけを読む (<head> の中にアイコンの指定がある)。 */
const ICON_PAGE_BYTES = 512 * 1024;

/** アイコンの画像の上限。 */
const ICON_BYTES = 1024 * 1024;

/**
 * アイコンを持つ単位 → 添付 ID の対応 (消えた添付は除く)。
 *
 * @return array<string, int>
 */
function link_icons() {
	$map = get_option( LINK_ICONS_OPTION, array() );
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
 * アイコンの URL (無ければ空)。
 *
 * @param string $unit アイコンを持つ単位 (IconSource::key())。
 */
function link_icon_url( string $unit ): string {
	$map = link_icons();

	return isset( $map[ $unit ] ) ? (string) wp_get_attachment_url( $map[ $unit ] ) : '';
}

/**
 * 公開側に並べるリンクのうち、アイコンがまだ無い (refresh なら全部の) 単位のアイコンを取る。
 *
 * @param bool $refresh すでにあるものも取り直すか。
 * @return array<string, int|WP_Error> 単位 → 添付 ID か失敗 (取りに行ったものだけ)。
 */
function fetch_link_icons( bool $refresh = false ): array {
	$map  = link_icons();
	$done = array();

	foreach ( array( ...circle_links( 'shops' ), ...circle_links( 'accounts' ) ) as $item ) {
		$link = $item['link'];
		$unit = IconSource::key( $item['key'], $item['homepage'], $link->url );
		if ( '' === $unit || isset( $done[ $unit ] ) || ( ! $refresh && isset( $map[ $unit ] ) ) ) {
			continue;
		}
		$done[ $unit ] = fetch_link_icon( $unit, IconSource::page( $item['homepage'], $link->url ), $link->text );
		if ( ! is_wp_error( $done[ $unit ] ) ) {
			$old = $map[ $unit ] ?? 0;
			if ( $old && $old !== $done[ $unit ] && get_post_meta( $old, SOURCE_URL_META, true ) ) {
				wp_delete_attachment( $old, true ); // 前にここで取ったアイコン (手で上げた画像ではない)。
			}
			$map[ $unit ] = $done[ $unit ];
		}
	}

	if ( $done ) {
		update_option( LINK_ICONS_OPTION, $map, false );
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
function fetch_link_icon( $key, $homepage, $label ) {
	if ( '' === $homepage ) {
		return new WP_Error( 'doujin_profile_icon_no_page', 'アイコンを探す所がありません (URL が https ではない)。' );
	}

	$response = wp_safe_remote_get(
		$homepage,
		array(
			'timeout'             => 10,
			'redirection'         => 3,
			'limit_response_size' => ICON_PAGE_BYTES,
			'user-agent'          => icon_user_agent(),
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
		$id = download_link_icon( $candidate, $key, $label );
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
function download_link_icon( $url, $key, $label ) {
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
			'limit_response_size' => ICON_BYTES,
			'user-agent'          => icon_user_agent(),
		)
	);
	$code    = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	$type    = is_wp_error( $response ) ? '' : strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
	$failure = ImageResponse::failure( $code, $type );
	$ext     = icon_extension( $type );
	if ( $failure || '' === $ext || ! filesize( $tmp ) ) {
		@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return $failure
			? new WP_Error( 'doujin_profile_icon_download', "アイコンを取れませんでした ({$url}、HTTP {$code} {$type})。" )
			: new WP_Error( 'doujin_profile_icon_type', "アイコンにできない形式です ({$url}、{$type})。" );
	}

	$name = 'doujin-profile-icon-' . sanitize_title( str_replace( ':', '-', $key ) ) . '.' . $ext;
	add_filter( 'wp_check_filetype_and_ext', __NAMESPACE__ . '\\allow_ico', 10, 3 );
	$id = attach_file( $tmp, $name, 0, $label );
	remove_filter( 'wp_check_filetype_and_ext', __NAMESPACE__ . '\\allow_ico', 10 );
	if ( ! is_wp_error( $id ) ) {
		update_post_meta( $id, SOURCE_URL_META, esc_url_raw( $url ) );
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
function allow_ico( $data, $file, $filename ) {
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
function icon_extension( $type ) {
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
function icon_user_agent() {
	return 'Mozilla/5.0 (compatible; doujin-profile; +' . network_home_url( '/' ) . ')';
}

/**
 * 販売サイトのサークルページかソーシャルアカウントが保存されたら、アイコンがまだ無いものを取る (マイページの保存・wp dp import)。
 * 失敗しても保存は止めない。
 */
function fetch_link_icons_on_save(): void {
	fetch_link_icons();
}
foreach ( array( CIRCLE_PAGES_OPTION, SOCIAL_ACCOUNTS_OPTION ) as $links_option ) {
	add_action( "add_option_{$links_option}", __NAMESPACE__ . '\\fetch_link_icons_on_save', 10, 0 );
	add_action( "update_option_{$links_option}", __NAMESPACE__ . '\\fetch_link_icons_on_save', 10, 0 );
}
