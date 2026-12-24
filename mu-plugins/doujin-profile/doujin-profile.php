<?php
/**
 * doujin-profile 本体。mu-plugins/doujin-profile.php (ローダ) から読み込まれる。
 *
 * 構成 (spec §12)。言葉と決まりは docs/domain.md が正。PHP はすべて名前空間 DoujinProfile\ に入れ、関数にもクラスにも接頭辞を付けない。
 * WordPress やほかのプラグインと共有する場所の名前 (設定・投稿メタ・フック・REST・CSS・ブロック) は doujin_profile_ / doujin-profile- で始める。
 *
 * lib/ は WordPress を読まない (tests/php の PHPUnit で試験):
 *   lib/Domain/     業務の型と決まり: Circle・CirclePage・SocialAccount・Work・Sample・Shop・ShopList・ReleaseStatus
 *   lib/Parts/      部品: ShopDefinition (販売サイトの定義)・IdFormat・Link・SortKey (並び)・JapanTime・Text
 *   lib/View/       販売先を公開側に描く形にする (発売日時に替わる中身も)
 *   lib/Import/     販売サイトごとの商品情報の読み方 (*Reader)・サンプルの画像の取り方・応答の判定・添付の題名
 *   lib/Cli/        サイトの JSON の決まり・メールの伏せ字・点検の記録と判定
 *   lib/Links/・Head/・Login/・Search/   アイコンの探し方・head の meta と Google タグと共有用の画像・ログイン後の送り先・作家名の検索の SQL
 *   lib/Autoloader.php・Failure.php      クラスの読み込み (Composer は使わない)・失敗の値 (includes/failure.php が WP_Error にする)
 *
 * includes/ はその糊 (フック・REST・WP-CLI):
 *   includes/data/circle.php          サークルとサイトの設定の対応 (キーはここだけ)
 *   includes/data/works.php           作品と投稿の対応 (メタのキーはここだけ)
 *   includes/data/artists.php         作家の分類
 *   includes/data/sorting.php         作品の並び (予告作品が先頭) と、発売日時が来たときの並べ直し
 *   includes/data/release-check.php   発売日時を販売サイトで確かめる (1 日 1 回と、発売日時が来たとき)
 *   includes/data/old-version.php     前の版へ戻せるようにしておくための仮のもの (T58 が落ち着いたら消す)
 *   includes/import/                  販売サイトからの取り込み (REST の入口・商品情報・HTTP・メディアへの保存。唯一の独自 REST)
 *   includes/blocks/                  公開側の独自ブロックの登録と、render.php が共用する描き方 (ブロックの定義は src/blocks/)
 *   includes/links/icons.php          リンクのカードのアイコンを取ってメディアに置く
 *   includes/my-page/                 マイページの入れ物 (メニュー・スクリプトの読み込み)
 *   includes/search.php・login-redirect.php・head.php・share-image.php・analytics.php・age-gate.php・preparing.php
 *                                     作家名での検索・ログイン後の送り先・説明文と OGP・GA4・年齢確認・準備中
 *   includes/patterns.php・init-site.php   パターンと、新しいサイトの初期設定
 *   includes/cli/                     WP-CLI (wp dp …。子コマンドごとに 1 ファイル)
 *
 * src/ は JS のソース。build/ に手元でビルドしてコミットする (サーバに node は無い)。純粋なロジックは src/∗/lib/ (vitest で試験)。
 *
 * Multisite ではネットワーク内の全サイトで読み込まれる。登録はどれもサイト単位 (init で毎回)。
 * 有効化フックは無いので、登録以外の初期化は持たない (サイト単位の初期設定はサイト作成時のフックで)。PHP 8.3 以上 (本番のさくらに合わせる)。
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DOUJIN_PROFILE_VERSION', '0.1.0' );
define( 'DOUJIN_PROFILE_FILE', __FILE__ );
define( 'DOUJIN_PROFILE_DIR', __DIR__ );

require_once DOUJIN_PROFILE_DIR . '/lib/Autoloader.php';
DoujinProfile\Autoloader::register( DOUJIN_PROFILE_DIR . '/lib' );

require_once DOUJIN_PROFILE_DIR . '/includes/failure.php';
require_once DOUJIN_PROFILE_DIR . '/includes/data/works.php';
require_once DOUJIN_PROFILE_DIR . '/includes/data/artists.php';
require_once DOUJIN_PROFILE_DIR . '/includes/data/circle.php';
require_once DOUJIN_PROFILE_DIR . '/includes/data/sorting.php';
require_once DOUJIN_PROFILE_DIR . '/includes/data/release-check.php';
require_once DOUJIN_PROFILE_DIR . '/includes/data/old-version.php';
require_once DOUJIN_PROFILE_DIR . '/includes/search.php';
require_once DOUJIN_PROFILE_DIR . '/includes/login-redirect.php';
require_once DOUJIN_PROFILE_DIR . '/includes/my-page/menu.php';
require_once DOUJIN_PROFILE_DIR . '/includes/my-page/assets.php';
require_once DOUJIN_PROFILE_DIR . '/includes/import/http.php';
require_once DOUJIN_PROFILE_DIR . '/includes/import/products.php';
require_once DOUJIN_PROFILE_DIR . '/includes/import/rest.php';
require_once DOUJIN_PROFILE_DIR . '/includes/import/media.php';
require_once DOUJIN_PROFILE_DIR . '/includes/links/icons.php';
require_once DOUJIN_PROFILE_DIR . '/includes/blocks/register.php';
require_once DOUJIN_PROFILE_DIR . '/includes/blocks/render.php';
require_once DOUJIN_PROFILE_DIR . '/includes/blocks/shops.php';
require_once DOUJIN_PROFILE_DIR . '/includes/patterns.php';
require_once DOUJIN_PROFILE_DIR . '/includes/init-site.php';
require_once DOUJIN_PROFILE_DIR . '/includes/preparing.php';
require_once DOUJIN_PROFILE_DIR . '/includes/cli/cli.php';
require_once DOUJIN_PROFILE_DIR . '/includes/age-gate.php';
require_once DOUJIN_PROFILE_DIR . '/includes/share-image.php';
require_once DOUJIN_PROFILE_DIR . '/includes/head.php';
require_once DOUJIN_PROFILE_DIR . '/includes/analytics.php';
