<?php
/**
 * 発売日時を販売サイトで確かめる (docs/domain.md §3.4)。
 *
 * 1 日 1 回と、発売日時が来たとき (sorting.php の on_release)。販売サイトの日時と違えば直し、延期なら予告中に戻る。
 * どの販売先を確かめるかは Domain\Shop::isCheckedAtShop()。持ち主が入れた日時は変えない。読めなければ何も変えない。
 */

namespace DoujinProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Domain\Shop;
use DoujinProfile\Import\ProductInfo;

/** 1 日 1 回の予定。 */
const CHECK_HOOK = 'doujin_profile_check_releases';

/**
 * 1 日 1 回の予定を入れる (サークルのサイトだけ)。
 */
function schedule_daily_check(): void {
	if ( ! ( is_multisite() && is_main_site() ) && ! wp_next_scheduled( CHECK_HOOK ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', CHECK_HOOK );
	}
}
add_action( 'init', __NAMESPACE__ . '\\schedule_daily_check' );

/**
 * 公開中のすべての作品を確かめる。
 */
function check_all_releases(): void {
	foreach ( work_posts( array( 'publish' ) ) as $post ) {
		check_releases( $post->ID );
	}
}
add_action( CHECK_HOOK, __NAMESPACE__ . '\\check_all_releases' );

/**
 * 作品 1 件の販売先を確かめ、変わっていれば直して保存する。
 */
function check_releases( int $post_id ): void {
	$shops = work( $post_id )?->shops;
	if ( ! $shops ) {
		return;
	}

	$checked = $shops->map(
		static function ( Shop $shop ): Shop {
			$info = $shop->isCheckedAtShop( time() ) ? read_product( $shop->definition, $shop->productId, true ) : null;
			if ( ! $info instanceof ProductInfo ) {
				return $shop;
			}
			if ( $info->releaseAt && $info->releaseAt->getTimestamp() !== $shop->releaseAt?->getTimestamp() ) {
				return $shop->withReleaseAtShop( $info->releaseAt );
			}

			// 日付が決まっていたのに、「下旬」「未定」に変わった。
			return $info->undecided && $shop->releaseAt ? $shop->withReleaseAtShop( null ) : $shop;
		}
	);
	if ( $checked->toArray() !== $shops->toArray() ) {
		save_shops( $post_id, $checked );
	}
}
