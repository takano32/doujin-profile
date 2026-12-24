<?php
/**
 * マイページのスクリプトの読み込み (spec §8)。build/my-page.js (@wordpress/scripts が手元で作る) と、画面が要るサイトの情報。
 */

namespace DoujinProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Domain\Circle;
use DoujinProfile\Domain\Sample;
use DoujinProfile\Domain\ShopList;
use DoujinProfile\Domain\SocialAccount;
use DoujinProfile\Parts\ShopDefinition;

/**
 * マイページを開いたときだけ、スクリプトとメディアの部品を読み込む。
 *
 * @param string $hook_suffix 開いている管理画面。
 */
function enqueue_my_page( $hook_suffix ) {
	if ( 'toplevel_page_' . MY_PAGE_SLUG !== $hook_suffix ) {
		return;
	}

	wp_enqueue_media(); // パッケージ画像・サンプルを選ぶメディアのモーダル (wp.media)。
	$handle = enqueue_build( 'my-page' );
	if ( ! $handle ) {
		return;
	}

	wp_add_inline_script( $handle, 'var doujinProfileData = ' . wp_json_encode( my_page_data() ) . ';', 'before' );
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_my_page' );

/**
 * 画面が要る、サイトの情報。保存はしない (保存は REST。パッケージ画像・サンプルの取り込みだけ独自の REST。includes/import/rest.php)。
 *
 * @return array
 */
function my_page_data() {
	return array(
		'homeUrl'          => home_url( '/' ),
		'adminUrl'         => admin_url(),
		'themesUrl'        => admin_url( 'themes.php' ),
		'siteEditorUrl'    => admin_url( 'site-editor.php' ),
		'shopDefinitions'  => my_page_shop_definitions(),
		'services'         => array_map( static fn( array $service ): string => $service['name'], SocialAccount::SERVICES ),
		'maxLinks'         => Circle::MAX_LINKS,
		'maxShops'         => ShopList::MAX,
		'maxSamplePages'   => Sample::MAX_PAGES,
		'productPath'      => '/' . REST_NAMESPACE . '/works/%d/product',
		'coverPath'        => '/' . REST_NAMESPACE . '/works/%d/cover',   // %d に作品の投稿 ID を入れる。
		'samplePagesPath'  => '/' . REST_NAMESPACE . '/works/%d/sample-pages',
	);
}

/**
 * 販売サイトの定義と、商品情報を読めるか。画面はこれだけを見て、販売サイトの名前では分岐しない。
 *
 * @return array<string, array<string, mixed>>
 */
function my_page_shop_definitions(): array {
	$readers = product_readers();

	return array_map( static fn( ShopDefinition $shop ): array => $shop->toArray() + array( 'readable' => isset( $readers[ $shop->key ] ) ), ShopDefinition::all() );
}

/**
 * build/<名前>.asset.php (@wordpress/scripts が作る依存とバージョン) を読む。
 *
 * @param string $name エントリの名前 (例 my-page)。
 * @return array|null 無ければ null。
 */
function build_asset( $name ) {
	$asset_file = DOUJIN_PROFILE_DIR . "/build/{$name}.asset.php";
	if ( ! is_readable( $asset_file ) ) {
		return null;
	}
	$asset = include $asset_file;

	return is_array( $asset ) ? $asset : null;
}

/**
 * ビルド済みのスクリプト (と、あれば同名の CSS) を読み込む。
 *
 * @param string $name エントリの名前 (例 my-page)。
 * @return string|null スクリプトのハンドル。ビルドが無ければ null。
 */
function enqueue_build( $name ) {
	$asset = build_asset( $name );
	if ( ! $asset ) {
		return null;
	}

	$handle  = "doujin-profile-{$name}";
	$version = isset( $asset['version'] ) ? (string) $asset['version'] : DOUJIN_PROFILE_VERSION;
	wp_enqueue_script(
		$handle,
		plugins_url( "build/{$name}.js", DOUJIN_PROFILE_FILE ),
		isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? $asset['dependencies'] : array(),
		$version,
		true
	);

	if ( is_readable( DOUJIN_PROFILE_DIR . "/build/{$name}.css" ) ) {
		// 同梱の部品 (wp.components) の見た目はスクリプトの依存では読まれないので、ここで一緒に読む。
		wp_enqueue_style( $handle, plugins_url( "build/{$name}.css", DOUJIN_PROFILE_FILE ), array( 'wp-components' ), $version );
	}

	return $handle;
}
