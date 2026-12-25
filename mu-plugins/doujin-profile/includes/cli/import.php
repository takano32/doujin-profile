<?php
/**
 * wp dp import: サイトの JSON (spec §6.4) から、サークル名・リード文・リンク・作品を入れる。
 *
 * 照合: 作品は slug (JSON の key。無ければパッケージ画像の商品 ID、それも無ければタイトル) で探し、あれば更新・無ければ作る。
 * 画像は出どころ (商品 ID の URL、https の URL、JSON に書かれた道筋) を添付のメタ _doujin_profile_source_url に持つので、
 * 同じ JSON を 2 回入れても二重にならない (includes/import/media.php)。英語 (en) は読み飛ばす (spec §6.0)。
 * 形の決まり (ja・key・リンク・画像の指定) は lib/Cli/SiteJson.php。
 */

namespace DoujinProfile\Commands;

use DoujinProfile\Cli\SiteJson;
use DoujinProfile\Head\GoogleAnalytics;
use DoujinProfile\Domain\Circle;
use DoujinProfile\Domain\CirclePage;
use DoujinProfile\Domain\ShopList;
use DoujinProfile\Domain\SocialAccount;
use DoujinProfile\Import\ProductInfo;
use DoujinProfile\Parts\ShopDefinition;
use WP_CLI;
use WP_Error;
use function DoujinProfile\circle;
use function DoujinProfile\cli_author_id;
use function DoujinProfile\cli_require_profile_site;
use function DoujinProfile\cli_site_name;
use function DoujinProfile\import_file;
use function DoujinProfile\import_image;
use function DoujinProfile\read_product;
use function DoujinProfile\sample_urls;
use function DoujinProfile\work;
use const DoujinProfile\AFFILIATE_IDS_OPTION;
use const DoujinProfile\ARTIST_TAXONOMY;
use const DoujinProfile\CIRCLE_PAGES_OPTION;
use const DoujinProfile\GA4_OPTION;
use const DoujinProfile\SAMPLE_PAGES_META;
use const DoujinProfile\SHOPS_META;
use const DoujinProfile\SOCIAL_ACCOUNTS_OPTION;
use const DoujinProfile\WORK_POST_TYPE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Import {

	/** @var bool dry-run か。 */
	private $dry = false;

	/** @var string 画像の相対の道筋の起点。 */
	private $images = '';

	/** @var array<string, string>|null この JSON に書かれたアフィリエイト ID (無ければサイトの設定を使う)。 */
	private ?array $affiliate_ids = null;

	/**
	 * サイトの JSON (spec §6.4) から、サークル名・リード文・リンク・作品を入れる。
	 *
	 * 作品は key (無ければパッケージ画像の商品 ID、それも無ければタイトル) を slug として照合し、あれば更新・無ければ作る。
	 * 同じ JSON を 2 回入れても二重にならない。パッケージ画像・サンプルは 3 つの書き方を受ける:
	 * 商品 ID {"shop":"fanza","product_id":"d_737824"} (サンプルはその作品の全部)、https の URL、JSON からの相対の道筋。
	 * 英語 (en) は読み飛ばす。
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : サイトの JSON ファイル。
	 *
	 * [--images=<dir>]
	 * : 画像の相対の道筋の起点。既定は JSON のあるディレクトリ。
	 *
	 * [--dry-run]
	 * : 何をするかを表示するだけで、何も書かない (画像も取らない)。
	 *
	 * [--force]
	 * : JSON の name とサイトの名前が違っても続ける。
	 *
	 * ## EXAMPLES
	 *
	 *     wp dp import ~/dumps/doujin-profile-import-f_tsf/f_tsf.json --url=https://ftsf.dp.no32.tk --dry-run
	 *     wp dp import ~/dumps/doujin-profile-import-f_tsf/f_tsf.json --url=https://ftsf.dp.no32.tk
	 */
	public function __invoke( $args, $assoc_args ) {
		cli_require_profile_site();

		$file = $args[0];
		if ( ! is_file( $file ) || ! is_readable( $file ) ) {
			WP_CLI::error( "ファイルが読めません: {$file}" );
		}
		$data = json_decode( (string) file_get_contents( $file ), true );
		if ( ! is_array( $data ) ) {
			WP_CLI::error( 'JSON を読めません: ' . json_last_error_msg() );
		}

		$this->dry    = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$this->images = isset( $assoc_args['images'] ) ? rtrim( (string) $assoc_args['images'], '/' ) : dirname( (string) realpath( $file ) );

		$site_name = cli_site_name();
		if ( isset( $data['name'] ) && $data['name'] !== $site_name && ! \WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false ) ) {
			WP_CLI::error( sprintf( 'JSON の name「%s」とこのサイト「%s」(%s) が違います。このサイトで合っているなら --force を付けてください。', $data['name'], $site_name, home_url( '/' ) ) );
		}
		if ( $this->dry ) {
			WP_CLI::log( '== dry-run: 何も書きません ==' );
		}

		$this->import_site( $data );

		$works   = isset( $data['works'] ) && is_array( $data['works'] ) ? array_values( $data['works'] ) : array();
		$created = 0;
		$updated = 0;
		$failed  = 0;
		foreach ( $works as $i => $work ) {
			$result = is_array( $work ) ? $this->import_work( $work, $i ) : new WP_Error( 'doujin_profile_invalid_work', sprintf( '%d 番目の作品の形が違います。', $i + 1 ) );
			if ( is_wp_error( $result ) ) {
				WP_CLI::warning( $result->get_error_message() );
				++$failed;
			} elseif ( 'created' === $result ) {
				++$created;
			} else {
				++$updated;
			}
		}

		$summary = sprintf( '作品 %d 件 (作成 %d・更新 %d・失敗 %d)', count( $works ), $created, $updated, $failed );
		WP_CLI::success( $this->dry ? "dry-run: {$summary} の予定。" : "{$summary}。" );
	}

	/**
	 * ログ 1 行 (dry-run なら印を付ける)。
	 *
	 * @param string $line 文。
	 */
	private function log( $line ) {
		WP_CLI::log( ( $this->dry ? '[dry-run] ' : '' ) . $line );
	}

	/**
	 * 落としたり直したりしたものを知らせる (間違った入力を黙って捨てない。docs/domain.md §3.5)。
	 *
	 * @param string   $label    何の (作品名など)。
	 * @param string[] $problems 理由。
	 */
	private static function warn( $label, $problems ) {
		foreach ( $problems as $problem ) {
			WP_CLI::warning( "{$label}: {$problem}" );
		}
	}

	/**
	 * 設定を 1 つ入れる (同じ値なら何もしない)。
	 *
	 * @param string $name  設定名。
	 * @param mixed  $value 値。
	 * @param string $label ログに出す名前。
	 */
	private function set_option( $name, $value, $label ) {
		if ( get_option( $name ) === $value ) {
			return;
		}
		$this->log( "{$label} を設定" );
		if ( ! $this->dry ) {
			update_option( $name, $value );
		}
	}

	/**
	 * サイトの項目: サークル名・リード文・アイコン・アフィリエイト ID・販売ページ・ソーシャルアカウント・成人向けの印・テーマ。
	 *
	 * @param array $data JSON 全体。
	 */
	private function import_site( $data ) {
		$title = SiteJson::ja( isset( $data['title'] ) ? $data['title'] : null );
		if ( '' !== $title ) {
			$this->set_option( 'blogname', $title, "サークル名「{$title}」" );
		}
		if ( array_key_exists( 'lead', $data ) ) {
			$this->set_option( 'blogdescription', SiteJson::ja( $data['lead'] ), 'リード文' );
		}

		if ( ! empty( $data['icon'] ) ) {
			$this->import_icon( $data['icon'], '' !== $title ? $title : cli_site_name() );
		}

		if ( array_key_exists( 'affiliate_ids', $data ) ) {
			$this->affiliate_ids = Circle::affiliateIds( $data['affiliate_ids'] );
			$this->set_option( AFFILIATE_IDS_OPTION, $this->affiliate_ids, 'アフィリエイト ID' );
		}

		$rows = SiteJson::circlePages( $data );
		if ( null !== $rows ) {
			$problems = array();
			$pages    = Circle::circlePages( $rows, $problems );
			self::warn( '販売ページ', $problems );
			$this->set_option( CIRCLE_PAGES_OPTION, array_map( static fn( CirclePage $page ): array => $page->toArray(), $pages ), sprintf( '販売ページ (%d 件)', count( $pages ) ) );
		}
		$rows = SiteJson::socialAccounts( $data );
		if ( null !== $rows ) {
			$problems = array();
			$accounts = Circle::socialAccounts( $rows, $problems );
			self::warn( 'ソーシャルアカウント', $problems );
			$this->set_option( SOCIAL_ACCOUNTS_OPTION, array_map( static fn( SocialAccount $account ): array => $account->toArray(), $accounts ), sprintf( 'ソーシャルアカウント (%d 件)', count( $accounts ) ) );
		}

		if ( array_key_exists( 'ga4_id', $data ) ) {
			$ga4_id = GoogleAnalytics::normalize( $data['ga4_id'] );
			if ( '' === $ga4_id && ! empty( $data['ga4_id'] ) ) {
				WP_CLI::warning( 'ga4_id が GA4 の測定 ID (G- で始まる番号) の形ではないので、空にします。' );
			}
			$this->set_option( GA4_OPTION, $ga4_id, 'Google アナリティクスの測定 ID' );
		}

		if ( array_key_exists( 'mature', $data ) && is_multisite() ) {
			$mature = empty( $data['mature'] ) ? 0 : 1;
			if ( (int) get_site()->mature !== $mature ) {
				$this->log( '成人向けの印を ' . ( $mature ? 'オン' : 'オフ' ) . ' に' );
				if ( ! $this->dry ) {
					update_blog_status( get_current_blog_id(), 'mature', $mature );
				}
			}
		}

		if ( ! empty( $data['theme'] ) && is_string( $data['theme'] ) && get_stylesheet() !== $data['theme'] ) {
			$theme = wp_get_theme( $data['theme'] );
			if ( ! $theme->exists() || ! $theme->is_allowed() ) {
				WP_CLI::warning( sprintf( 'テーマ %s はこのサイトで使えません (無いか、ネットワークで有効化されていない)。いまのテーマ %s のままにします。', $data['theme'], get_stylesheet() ) );
			} else {
				$this->log( "テーマを {$data['theme']} に" );
				if ( ! $this->dry ) {
					switch_theme( $theme->get_stylesheet() );
				}
			}
		}
	}

	/**
	 * サイトのアイコン (site_icon。公開側のサイトロゴのブロックが読む site_logo も同じ画像に。マイページと同じ。T57.5)。
	 * 画像の書き方はパッケージ画像と同じ (https の URL・JSON からの道筋)。同じものを 2 回入れても二重にならない。
	 *
	 * @param mixed  $spec  JSON の値。
	 * @param string $title サークル名 (添付の題名に使う)。
	 */
	private function import_icon( $spec, $title ) {
		$id = $this->image( $spec, 0, "{$title} のアイコン", 'site-icon', 'アイコン' );
		if ( is_wp_error( $id ) ) {
			WP_CLI::warning( 'アイコン: ' . $id->get_error_message() );
			return;
		}
		if ( $this->dry ) {
			return;
		}
		if ( (int) get_option( 'site_icon' ) !== $id || (int) get_option( 'site_logo' ) !== $id ) {
			$this->log( "  アイコンを添付 {$id} に" );
			update_option( 'site_icon', $id );
			update_option( 'site_logo', $id );
		}
	}

	/**
	 * 作品 1 件。slug で照合して作る・更新する。
	 *
	 * @param array $work  JSON の作品。
	 * @param int   $index 何番目か (0 から。ログ用)。
	 * @return string|WP_Error 'created' | 'updated'。
	 */
	private function import_work( $work, $index ) {
		$title = SiteJson::ja( isset( $work['title'] ) ? $work['title'] : null );
		$key   = SiteJson::workKey( $work, $title, 'sanitize_title' );
		if ( '' === $key ) {
			return new WP_Error( 'doujin_profile_no_key', sprintf( '%d 番目の作品: key もタイトルも無いので入れられません。', $index + 1 ) );
		}
		$label = sprintf( '作品「%s」(%s)', '' !== $title ? $title : $key, $key );

		$existing = get_posts(
			array(
				'post_type'      => WORK_POST_TYPE,
				'post_status'    => 'any',
				'name'           => $key,
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$post_id  = $existing ? (int) $existing[0] : 0;

		$status  = SiteJson::importStatus( $work );
		$postarr = array(
			'post_type'   => WORK_POST_TYPE,
			'post_name'   => $key,
			'post_status' => $status,
			'meta_input'  => array(),
		);
		if ( '' !== $title ) {
			$postarr['post_title'] = $title;
		}
		if ( array_key_exists( 'summary', $work ) ) {
			$postarr['post_excerpt'] = SiteJson::ja( $work['summary'] );
		}
		$rows = SiteJson::shops( $work, $post_id ? work( $post_id )->shops : new ShopList() );
		if ( null !== $rows ) {
			$shops = ShopList::fromArray( $rows );
			self::warn( $label, $shops->problems );
			foreach ( $shops as $shop ) {
				if ( $shop->isDateUnset() && $shop->definition->hasAnnouncePage() && '' !== $shop->productId ) {
					WP_CLI::warning( "{$label}: {$shop->definition->name} の発売日時が無いので、販売サイトで分かるまで予告中とみなします。" );
				}
				if ( '' !== $shop->productId && '' === ( ( $this->affiliate_ids ?? circle()->affiliateIds )[ $shop->definition->key ] ?? '' ) ) {
					WP_CLI::warning( "{$label}: {$shop->definition->name} のアフィリエイト ID が未設定なので、アフィリエイトなしのリンクになります。" );
				}
			}
			$postarr['meta_input'][ SHOPS_META ] = $shops->toArray();
		} elseif ( ! empty( $work['release_at'] ) ) {
			WP_CLI::warning( "{$label}: 発売日時だけの古い書き方なので、すでにある販売先はそのままにします (shops に販売先ごとに書いてください)。" );
		}
		if ( ! $post_id ) {
			$postarr['post_content'] = '<!-- wp:doujin-profile/work-card /-->'; // 本文に作品カードを 1 つ (spec §6.0。マイページと同じ)。
			$postarr['post_author']  = cli_author_id();
		}

		$verb = $post_id ? '更新' : '作成';
		$this->log( "{$label} を{$verb} (状態 {$status}" . ( $post_id ? "、ID {$post_id}" : '' ) . ')' );
		if ( ! $this->dry ) {
			$postarr = wp_slash( $postarr );
			$result  = $post_id ? wp_update_post( array( 'ID' => $post_id ) + $postarr, true ) : wp_insert_post( $postarr, true );
			if ( is_wp_error( $result ) ) {
				return new WP_Error( 'doujin_profile_save_failed', "{$label}: 保存できませんでした: " . $result->get_error_message() );
			}
			$post_id = (int) $result;
		}

		if ( array_key_exists( 'artists', $work ) ) {
			$artists = array_values( array_filter( array_map( 'strval', (array) $work['artists'] ), 'strlen' ) );
			$this->log( '  作家: ' . ( $artists ? implode( '、', $artists ) : '(なし)' ) );
			if ( ! $this->dry ) {
				wp_set_object_terms( $post_id, $artists, ARTIST_TAXONOMY );
			}
		}

		$image_title = '' !== $title ? $title : $key;
		if ( ! empty( $work['cover'] ) ) {
			$cover_id = $this->image( $work['cover'], $post_id, $image_title, $key, 'パッケージ画像' );
			if ( is_wp_error( $cover_id ) ) {
				WP_CLI::warning( "{$label}: パッケージ画像: " . $cover_id->get_error_message() );
			} elseif ( $cover_id && (int) get_post_thumbnail_id( $post_id ) !== $cover_id ) {
				set_post_thumbnail( $post_id, $cover_id );
			}
		}

		$pages = $work['sample_pages'] ?? $work['samples'] ?? null; // samples は古い名前。
		if ( null !== $pages ) {
			$ids = $this->sample_pages( $pages, $post_id, $image_title, $key, $label );
			if ( ! $this->dry ) {
				update_post_meta( $post_id, SAMPLE_PAGES_META, $ids );
			}
		}

		return '更新' === $verb ? 'updated' : 'created';
	}

	/**
	 * JSON の {shop, product_id} の販売サイトと商品 ID (service は古い名前)。形が違えば null。
	 *
	 * @param array $spec JSON の値。
	 * @return array{0: ShopDefinition, 1: string}|null
	 */
	private static function product( array $spec ): ?array {
		$shop       = ShopDefinition::find( $spec['shop'] ?? $spec['service'] ?? null );
		$product_id = $shop?->productId?->normalize( SiteJson::productId( $spec ) ) ?? '';

		return '' !== $product_id ? array( $shop, $product_id ) : null;
	}

	/**
	 * 画像 1 枚を添付にする。商品 ID ({shop,product_id}) / https の URL / JSON からの相対の道筋。
	 *
	 * @param mixed  $spec    JSON の値。
	 * @param int    $post_id 作品 (dry-run で新規なら 0)。
	 * @param string $title   添付の題名。
	 * @param string $key     作品の slug (メディアのファイル名の頭に付ける)。
	 * @param string $what    ログに出す名前 (空ならログを出さない)。
	 * @return int|WP_Error 添付 ID (dry-run では 0)。
	 */
	private function image( $spec, $post_id, $title, $key, $what ) {
		$kind = SiteJson::imageKind( $spec );

		if ( SiteJson::IMAGE_PRODUCT === $kind ) {
			$product = self::product( $spec );
			if ( ! $product ) {
				return new WP_Error( 'doujin_profile_invalid_product_id', sprintf( '商品 ID「%s」の形が違うか、販売サイトが書かれていません。', (string) SiteJson::productId( $spec ) ) );
			}
			if ( '' !== $what ) {
				$this->log( "  {$what}: {$product[0]->name} の {$product[1]} から取り込む" );
			}
			if ( $this->dry ) {
				return 0;
			}
			$info = read_product( ...$product );

			return $info instanceof ProductInfo ? import_image( $info->coverUrl, $post_id, $title ) : $info;
		}

		if ( SiteJson::IMAGE_INVALID === $kind ) {
			return new WP_Error( 'doujin_profile_invalid_image', '画像の書き方が違います (商品 ID {"shop","product_id"}・https の URL・道筋 のどれか)。' );
		}
		$spec = trim( $spec );

		if ( SiteJson::IMAGE_URL === $kind ) {
			$own = (int) attachment_url_to_postid( $spec ); // export したものを同じサイトに戻すときは、取り直さずその添付を使う。
			if ( '' !== $what ) {
				$this->log( "  {$what}: " . ( $own ? "このサイトの添付 {$own}" : "URL {$spec} から取り込む" ) );
			}
			if ( $this->dry ) {
				return 0;
			}

			return $own ? $own : import_image( $spec, $post_id, $title );
		}

		$path = SiteJson::resolvePath( $spec, $this->images );
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return new WP_Error( 'doujin_profile_file_missing', "ファイルが読めません: {$path}" );
		}
		if ( '' !== $what ) {
			$this->log( "  {$what}: ファイル {$spec}" );
		}
		if ( $this->dry ) {
			return 0;
		}

		return import_file( $path, $post_id, $title, $spec, $key . '-' . wp_basename( $spec ) );
	}

	/**
	 * サンプル画像。商品 ID なら全部、配列なら 1 枚ずつ。
	 *
	 * @param mixed  $spec    JSON の値。
	 * @param int    $post_id 作品。
	 * @param string $title   作品の題名 (添付の題名「<題名> サンプル 01」に使う)。
	 * @param string $key     作品の slug。
	 * @param string $label   ログに出す作品の名前。
	 * @return int[] 添付 ID の並び (dry-run では空)。
	 */
	private function sample_pages( $spec, $post_id, $title, $key, $label ) {
		$ids = array();

		if ( SiteJson::IMAGE_PRODUCT === SiteJson::imageKind( $spec ) ) {
			$product = self::product( $spec );
			if ( ! $product ) {
				WP_CLI::warning( sprintf( '%s: サンプル: 商品 ID「%s」の形が違うか、販売サイトが書かれていません。', $label, (string) SiteJson::productId( $spec ) ) );
				return $ids;
			}
			$this->log( "  サンプル: {$product[0]->name} の {$product[1]} から全部取り込む" );
			if ( $this->dry ) {
				return $ids;
			}
			$info = read_product( ...$product );
			$urls = $info instanceof ProductInfo ? sample_urls( ...$product, info: $info ) : $info;
			if ( is_wp_error( $urls ) ) {
				WP_CLI::warning( "{$label}: サンプル: " . $urls->get_error_message() );
				return $ids;
			}
			foreach ( $urls as $i => $url ) {
				$image = import_image( $url, $post_id, sprintf( '%s サンプル %02d', $title, $i + 1 ) );
				if ( is_wp_error( $image ) ) {
					WP_CLI::warning( sprintf( '%s: サンプル %d 枚目: %s', $label, $i + 1, $image->get_error_message() ) );
				} else {
					$ids[] = $image;
				}
			}
			$this->log( sprintf( '  サンプル: %d 枚', count( $ids ) ) );

			return $ids;
		}

		$items = is_array( $spec ) ? array_values( $spec ) : array();
		foreach ( $items as $i => $item ) {
			$id = $this->image( $item, $post_id, sprintf( '%s サンプル %02d', $title, $i + 1 ), $key, '' );
			if ( is_wp_error( $id ) ) {
				WP_CLI::warning( sprintf( '%s: サンプル %d 枚目: %s', $label, $i + 1, $id->get_error_message() ) );
			} elseif ( $id ) {
				$ids[] = $id;
			}
		}
		$this->log( SiteJson::describeSamples( $items ) );

		return $ids;
	}
}
