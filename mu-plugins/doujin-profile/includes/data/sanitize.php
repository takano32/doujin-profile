<?php
/**
 * 作品のデータ層の正規化 (spec §6.0)。中身は lib/Data/ の純粋なロジックで、ここは WordPress の関数を注ぐ橋。
 *
 * 型・上限・サニタイズは register_post_meta() / register_setting() (includes/data/meta.php・settings.php) に 1 度だけ書き、
 * マイページ (REST)・ブロックエディタ・WP-CLI のどこから書いても同じ検査を通る。
 * ここの関数名は、公開側のブロック (src/blocks/∗/render.php)・WP-CLI・検収の検査 (scripts/check-site.sh) が呼ぶ入口。
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Data\Links;
use DoujinProfile\Data\ReleaseLabel;
use DoujinProfile\Data\SampleIds;
use DoujinProfile\Data\Services;
use DoujinProfile\Shops\Entries;
use DoujinProfile\Shops\Shop;

const DOUJIN_PROFILE_MAX_LINKS   = Links::MAX;
const DOUJIN_PROFILE_MAX_SAMPLES = SampleIds::MAX;

/**
 * リンクのサービス種別 (spec §6.2)。キーが保存される値、値が表示名。
 *
 * @return array<string, string>
 */
function doujin_profile_services() {
	return Services::all();
}

/**
 * リンク 1 件の REST スキーマ (設定の doujin_profile_links)。
 *
 * @return array
 */
function doujin_profile_link_schema() {
	return Links::schema();
}

/**
 * リンクの正規化 (WordPress の sanitize_url() / sanitize_text_field() を注いだもの)。
 *
 * @return Links
 */
function doujin_profile_links() {
	static $links = null;
	if ( null === $links ) {
		$links = new Links(
			static function ( $url ) {
				return sanitize_url( $url, array( 'https' ) );
			},
			'sanitize_text_field'
		);
	}

	return $links;
}

/**
 * 販売先の正規化 (WordPress の関数とサイトのタイムゾーンを注いだもの)。サイトごとにタイムゾーンが違いうるので、使い回さない。
 *
 * @return Entries
 */
function doujin_profile_shop_entries() {
	return new Entries(
		static function ( $url ) {
			return sanitize_url( $url, array( 'https' ) );
		},
		'sanitize_text_field',
		wp_timezone()
	);
}

/**
 * 販売先の一覧を正規化する (docs/shops-design.md §2.1)。
 *
 * @param mixed $shops 入力値。
 * @return array
 */
function doujin_profile_sanitize_shops( $shops ) {
	return doujin_profile_shop_entries()->many( $shops );
}

/**
 * 作品の販売先 (正規化済み)。
 *
 * @param int $post_id 作品の投稿 ID。
 * @return array
 */
function doujin_profile_shops( $post_id ) {
	return doujin_profile_sanitize_shops( get_post_meta( $post_id, 'doujin_shops', true ) );
}

/**
 * アフィリエイト ID の対応を正規化する (店 → ID。形の違うもの・知らない店は落とす)。
 *
 * @param mixed $value 入力値。
 * @return array<string, string>
 */
function doujin_profile_sanitize_affiliate_ids( $value ) {
	$ids = array();
	foreach ( Shop::withProductId() as $shop ) {
		$id                     = is_array( $value ) && isset( $value[ $shop->service ] ) && is_string( $value[ $shop->service ] ) ? trim( $value[ $shop->service ] ) : '';
		$ids[ $shop->service ] = preg_match( '~' . Shop::AFFILIATE_ID_PATTERN . '~D', $id ) ? $id : '';
	}

	return $ids;
}

/**
 * このサイトのアフィリエイト ID (店 → ID。未設定は空)。
 *
 * @return array<string, string>
 */
function doujin_profile_affiliate_ids() {
	return doujin_profile_sanitize_affiliate_ids( get_option( 'doujin_profile_affiliate_ids', array() ) );
}

/**
 * 発売日の表記: プレーンテキスト 200 文字まで。
 *
 * @param mixed $value 入力値。
 * @return string
 */
function doujin_profile_sanitize_release_label( $value ) {
	return ReleaseLabel::sanitize( $value, 'sanitize_text_field' );
}

/**
 * リンク 1 件を正規化する。URL が https: でなければ捨てる (null)。
 *
 * @param mixed $link 入力値。
 * @return array|null
 */
function doujin_profile_sanitize_link( $link ) {
	return doujin_profile_links()->one( $link );
}

/**
 * リンクの一覧を正規化する (上限 30。壊れた件は捨てる)。
 *
 * @param mixed $links 入力値。
 * @return array
 */
function doujin_profile_sanitize_links( $links ) {
	return doujin_profile_links()->many( $links );
}

/**
 * サンプル画像の添付 ID の並びを正規化する (正の整数、重複なし、上限 80)。
 *
 * @param mixed $ids 入力値。
 * @return int[]
 */
function doujin_profile_sanitize_sample_ids( $ids ) {
	return SampleIds::sanitize( $ids );
}

/**
 * サイトのリンク集を正規化する (shops と accounts の 2 つの一覧。それ以外のキーは持たない)。
 *
 * @param mixed $value 入力値。
 * @return array{shops: array, accounts: array}
 */
function doujin_profile_sanitize_profile_links( $value ) {
	return doujin_profile_links()->profile( $value );
}
