<?php
/**
 * wp dp doctor: 点検 (読み取りだけ。--fix は安全な 3 つだけ直す)。
 *
 * ここは WordPress から事実を読む側。1 件ずつの記録 (OK / NG / FIXED と NG の数) は lib/Cli/DoctorReport.php、
 * 読まなくても決まる判定 (画像でない形式・https とドメイン・書き換え規則・容量の割合・まとめの文) は lib/Cli/DoctorRules.php。
 */

namespace DoujinProfile\Commands;

use DoujinProfile\Cli\DoctorReport;
use DoujinProfile\Cli\DoctorRules;
use DoujinProfile\Cli\SiteJson;
use DoujinProfile\Domain\Sample;
use DoujinProfile\Domain\Shop;
use DoujinProfile\Domain\Work;
use WP_Block_Type_Registry;
use WP_CLI;
use WP_Theme;
use function DoujinProfile\has_share_image;
use function DoujinProfile\is_out_of_order;
use function DoujinProfile\make_share_image;
use function DoujinProfile\product_readers;
use function DoujinProfile\resave_work;
use function DoujinProfile\schedule_release;
use function DoujinProfile\work;
use function DoujinProfile\work_posts;
use const DoujinProfile\ARTIST_TAXONOMY;
use const DoujinProfile\PREPARING_OPTION;
use const DoujinProfile\RELEASE_HOOK;
use const DoujinProfile\SAMPLE_PAGES_META;
use const DoujinProfile\SHOPS_META;
use const DoujinProfile\WORK_POST_TYPE;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Doctor {

	/** @var DoctorReport 記録。 */
	private $report;

	/**
	 * 点検 (読み取りだけ)。--url でサイト 1 つ、無ければネットワークの設定と全サイト。直し方を添える。
	 *
	 * 見るもの: ネットワーク設定 (登録停止・画像だけ・容量)、堅牢化のプラグイン、本体のファイルとビルド、子テーマ、
	 * サイトごとに home/siteurl の https・トップページ・パーマリンクと分類 artist の書き換え規則・テーマ・初期データの残り・
	 * 準備中/公開・成人向けの印と年齢確認・検索エンジン・容量・作品 (本文の作品カード、サンプルの消えた添付、公開日時のルール)。
	 *
	 * ## OPTIONS
	 *
	 * [--fix]
	 * : 安全な直しだけ行う: 書き換え規則の作り直し、発売日を過ぎた作品の公開日時の再計算 (保存し直すだけ)、
	 * サンプル画像の一覧から消えた添付を外す。ほかは直し方を表示するだけ。
	 *
	 * ## EXAMPLES
	 *
	 *     wp dp doctor
	 *     wp dp doctor --url=https://ftsf.dp.no32.tk
	 *     wp dp doctor --url=https://ftsf.dp.no32.tk --fix
	 */
	public function __invoke( $args, $assoc_args ) {
		$this->report = new DoctorReport(
			(bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'fix', false ),
			static function ( string $line ): void {
				WP_CLI::log( $line );
			}
		);

		WP_CLI::log( sprintf( '== 本体 (WordPress %s, PHP %s, doujin-profile %s)', get_bloginfo( 'version' ), PHP_VERSION, DOUJIN_PROFILE_VERSION ) );
		$this->doctor_plugin();

		if ( is_multisite() && is_main_site() ) {
			WP_CLI::log( '== ネットワーク ' . network_home_url( '/' ) );
			$this->doctor_network();
			$sites = get_sites(
				array(
					'number'       => 500,
					'site__not_in' => array( get_main_site_id() ),
				)
			);
			$this->report->info( sprintf( 'プロフィールのサイト %d 件', count( $sites ) ) );
			foreach ( $sites as $site ) {
				switch_to_blog( $site->blog_id );
				WP_CLI::log( "== サイト https://{$site->domain}{$site->path} (blog_id {$site->blog_id})" );
				$this->doctor_site( $site );
				restore_current_blog();
			}
		} else {
			WP_CLI::log( '== サイト ' . home_url( '/' ) );
			$this->doctor_site( is_multisite() ? get_site() : null );
		}

		if ( $this->report->ng() ) {
			WP_CLI::warning( $this->report->summary() );
			WP_CLI::halt( 1 );
		}
		WP_CLI::success( 'NG はありません。' );
	}

	/**
	 * 本体のファイルとビルド (どのサイトでも同じ)。
	 */
	private function doctor_plugin() {
		$this->check( is_file( WPMU_PLUGIN_DIR . '/doujin-profile.php' ), 'ローダ mu-plugins/doujin-profile.php がある', 'scripts/deploy.sh --go' );
		$this->check( is_file( WPMU_PLUGIN_DIR . '/doujin-profile-discard-original-image.php' ), '元の巨大画像を消す mu-plugin がある (T51.5)', 'scripts/deploy.sh --go' );
		$this->check( is_readable( DOUJIN_PROFILE_DIR . '/build/my-page.asset.php' ) && is_readable( DOUJIN_PROFILE_DIR . '/build/my-page.js' ), 'マイページのビルド build/my-page.js がある', 'npm run build → コミット → scripts/deploy.sh --go' );
		foreach ( array( 'work-card', 'links', 'more-works' ) as $block ) {
			$dir = DOUJIN_PROFILE_DIR . "/build/blocks/{$block}";
			$ok  = is_readable( "{$dir}/block.json" ) && is_readable( "{$dir}/render.php" ) && is_readable( "{$dir}/index.js" )
				&& WP_Block_Type_Registry::get_instance()->is_registered( "doujin-profile/{$block}" );
			$this->check( $ok, "ブロック doujin-profile/{$block} のビルドがあり、登録されている", 'npm run build → コミット → scripts/deploy.sh --go' );
		}
		$this->check( taxonomy_exists( ARTIST_TAXONOMY ) && registered_meta_key_exists( 'post', SHOPS_META, WORK_POST_TYPE ), '作家の分類と作品のメタが登録されている', '本体 (includes/data/) の読み込みを確かめる' );
		$this->check( has_action( 'wp_footer', 'DoujinProfile\age_gate_dialog' ) && has_action( 'template_redirect', 'DoujinProfile\preparing_gate' ), '年齢確認と準備中の仕組みが読み込まれている', '本体の配備 (scripts/deploy.sh --go)' );
		if ( version_compare( PHP_VERSION, '8.3', '<' ) ) {
			$this->check( false, 'PHP 8.3 以上', 'ホストの PHP の設定を上げる' );
		}
	}

	/**
	 * ネットワークの設定と堅牢化 (spec §10)。
	 */
	private function doctor_network() {
		$this->check( is_subdomain_install(), 'サブドメイン型の Multisite', 'spec §4 (サブディレクトリ型は想定外)' );
		$this->check( 'none' === get_site_option( 'registration' ), 'ユーザ登録は停止 (招待制)', 'wp network meta update 1 registration none' );
		$this->check( ! (int) get_site_option( 'add_new_users' ), 'サイト管理者は新しいユーザを作れない', 'wp network meta update 1 add_new_users 0' );

		$bad = DoctorRules::nonImageTypes( (string) get_site_option( 'upload_filetypes' ) );
		$this->check( ! $bad, 'アップロードできる形式は画像だけ' . ( $bad ? ' (画像でない: ' . implode( ' ', $bad ) . ')' : '' ), 'wp network meta update 1 upload_filetypes "jpg jpeg jpe png gif webp avif heic heif"' );
		$space = (int) get_site_option( 'blog_upload_space' );
		$this->check( $space > 0 && ! (int) get_site_option( 'upload_space_check_disabled' ), sprintf( 'サイトあたりの容量の上限が効いている (%d MB)', $space ), 'wp network meta update 1 upload_space_check_disabled 0; wp network meta update 1 blog_upload_space 1024' );
		$illegal = (array) get_site_option( 'illegal_names', array() );
		$this->report->info( sprintf( '禁止名 %d 語 (%s …)', count( $illegal ), implode( ' ', array_slice( $illegal, 0, 8 ) ) ) );

		$active = array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) );
		foreach ( array(
			'disable-comments'              => 'コメントとピンバックを止める (Disable Comments)',
			'disable-xml-rpc'               => 'XML-RPC を止める (Disable XML-RPC)',
			'limit-login-attempts-reloaded' => 'ログイン試行の制限 (Limit Login Attempts Reloaded)',
		) as $slug => $what ) {
			$this->check( DoctorRules::pluginActive( $active, $slug ), "{$what} がネットワークで有効", "wp plugin install {$slug} --activate-network" );
		}

		$theme = wp_get_theme( 'doujin-profile-tt5' );
		$this->check( $theme->exists(), '子テーマ doujin-profile-tt5 がある', 'scripts/deploy.sh --themes --go' );
		if ( $theme->exists() ) {
			$this->check( array_key_exists( 'doujin-profile-tt5', WP_Theme::get_allowed_on_network() ), '子テーマ doujin-profile-tt5 がネットワークで有効', 'wp theme enable doujin-profile-tt5 --network' );
		}
	}

	/**
	 * サイト 1 つ (いまのサイト)。
	 *
	 * @param \WP_Site|null $site サイト (単一サイトなら null)。
	 */
	private function doctor_site( $site ) {
		$url      = $site ? "https://{$site->domain}{$site->path}" : home_url( '/' );
		$fix_init = "wp dp init-site --url={$url}";

		// URL。
		foreach ( array( 'home', 'siteurl' ) as $name ) {
			$value = (string) get_option( $name );
			$this->check( DoctorRules::isHttpsForDomain( $value, $site ? $site->domain : null ), "{$name} が https でサイトのドメインと一致 ({$value})", $fix_init . ' (https にする) / ドメインが違うなら wp option update ' . $name );
		}

		// 状態。
		if ( $site ) {
			$preparing = (bool) get_option( PREPARING_OPTION, false );
			$this->report->info( $preparing ? '準備中 (ログインしていない人には「準備中です」だけ。公開は持ち主のマイページか wp dp publish ' . strtok( $site->domain, '.' ) . ')' : '公開中' );
			$this->report->info( '成人向けの印: ' . ( (int) $site->mature ? 'オン (年齢確認と rating=adult が出る)' : 'オフ (年齢確認は出ない。付けるなら wp site mature ' . $site->blog_id . ')' ) );
			$this->check( ! (int) $site->archived && ! (int) $site->spam && ! (int) $site->deleted, 'アーカイブ・スパム・削除の印が無い', "wp site unarchive/unspam {$site->blog_id}" );
		}
		$this->check( 1 === (int) get_option( 'blog_public' ), '検索エンジンに載せる (blog_public = 1。所有者の裁定「広報なんだから載せろ」)', "wp option update blog_public 1 --url={$url}" );

		// 初期設定。
		$this->check( DoctorRules::hasTimezone( (string) get_option( 'timezone_string' ), (float) get_option( 'gmt_offset' ) ), 'タイムゾーンが設定されている (' . DoctorRules::timezoneLabel( (string) get_option( 'timezone_string' ), get_option( 'gmt_offset' ) ) . ')', $fix_init );
		$structure = (string) get_option( 'permalink_structure' );
		$this->check( str_contains( $structure, '%postname%' ), "パーマリンクに %postname% が入っている ({$structure})", $fix_init . " / wp rewrite structure '/%postname%/' --url={$url}" );
		$this->check(
			DoctorRules::hasArtistRules( get_option( 'rewrite_rules' ), ARTIST_TAXONOMY ),
			'書き換え規則に作家のページ (/artist/<slug>/) が入っている',
			"wp rewrite flush --url={$url}",
			static function () {
				$GLOBALS['wp_rewrite']->init();
				flush_rewrite_rules();
			}
		);

		$front_id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		$this->check( $front_id && 'publish' === get_post_status( $front_id ), 'トップページが公開済みの固定ページ' . ( $front_id ? " (ID {$front_id})" : '' ), $fix_init );
		if ( $front_id ) {
			$front = get_post( $front_id );
			$this->check( $front && has_block( 'doujin-profile/work-card', $front ), 'トップページに作品カード (クエリーループ) がある', 'ブロックエディタでパターン「サークル紹介のトップページ」を入れる' );
		}
		foreach ( array( 'post' => 'hello-world', 'page' => 'sample-page' ) as $type => $slug ) {
			$left = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => 'any',
					'name'           => $slug,
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			$this->check( ! $left, "初期の{$slug} が残っていない", $fix_init );
		}

		$theme = wp_get_theme();
		$this->check( $theme->exists() && ( ! is_multisite() || $theme->is_allowed() ), "テーマ {$theme->get_stylesheet()} があり、使える", 'wp theme enable <テーマ> --network / wp theme activate <テーマ> --url=' . $url );

		// 容量。
		if ( is_multisite() && function_exists( 'get_space_used' ) ) {
			$used    = get_space_used();
			$allowed = get_space_allowed();
			$percent = DoctorRules::spacePercent( (float) $used, (float) $allowed );
			$this->check( $percent < 90, sprintf( '容量 %.0f MB / %d MB (%.0f%%)', $used, $allowed, $percent ), '不要な画像を消す / wp site meta update ' . ( $site ? $site->blog_id : '' ) . ' blog_upload_space <MB>' );
		}

		// 作品。
		$this->doctor_works( $url );

		// 管理者。
		$admins = get_users(
			array(
				'role'   => 'administrator',
				'fields' => array( 'user_login' ),
			)
		);
		$this->check( (bool) $admins, 'このサイトの administrator: ' . implode( ', ', wp_list_pluck( $admins, 'user_login' ) ), "wp user set-role <ログイン名> administrator --url={$url}" );
	}

	/**
	 * 作品 (投稿) の点検。
	 *
	 * @param string $url サイトの URL (直し方の表示用)。
	 */
	private function doctor_works( $url ) {
		$posts    = work_posts();
		$counts   = array_count_values( wp_list_pluck( $posts, 'post_status' ) );
		$upcoming = 0;
		$no_cover = 0;
		$now      = time();

		foreach ( $posts as $post ) {
			$label = sprintf( '作品「%s」(ID %d)', $post->post_title, $post->ID );

			$this->check( has_block( 'doujin-profile/work-card', $post ), "{$label} の本文に作品カードがある", 'マイページで作品を開いて保存する (本文が空なら作品カードが入る) / ブロックエディタで「作品カード」を足す' );

			$work    = work( $post->ID );
			$pages   = $work->sample->pages;
			$missing = array_values( array_filter( $pages, static fn( $id ) => ! wp_attachment_is_image( $id ) ) );
			$this->check(
				! $missing,
				"{$label} のサンプル " . count( $pages ) . ' ページ' . ( $missing ? ' (消えた・画像でない添付: ' . implode( ', ', $missing ) . ')' : '' ),
				'マイページでサンプルを並べ直して保存する',
				static function () use ( $post, $pages, $missing ) {
					update_post_meta( $post->ID, SAMPLE_PAGES_META, array_values( array_diff( $pages, $missing ) ) );
				}
			);

			if ( has_post_thumbnail( $post ) ) {
				$cover = (int) get_post_thumbnail_id( $post );
				$this->check( has_share_image( $cover ), "{$label} の共有用の画像 (X などに出るもの) がある", '--fix で作る (作れなければ、画像を読めないか、uploads に書けない)', static fn() => make_share_image( $cover ) );
			} else {
				++$no_cover;
			}

			$this->doctor_shops( $work, $label, $now );

			// 並び (docs/domain.md §3.3)。
			if ( ! in_array( $post->post_status, array( 'publish', 'future' ), true ) ) {
				continue;
			}
			$resave = static fn() => resave_work( $post->ID ); // 保存し直すだけ。並びは保存時のルール (includes/data/sorting.php) が決める。
			$first  = $work->shops->firstReleaseAt();
			$this->check( 'future' !== $post->post_status, "{$label} が予約 (future) になっていない", '販売先に発売日時を入れて保存する', is_out_of_order( $post, $work->shops ) ? $resave : null );
			$this->check(
				! is_out_of_order( $post, $work->shops ),
				"{$label} の並びが販売先と合っている (最初の発売日時 " . ( $first ? $first->format( 'Y-m-d H:i' ) : 'なし' ) . "、いまの公開日時 {$post->post_date})",
				"wp dp doctor --fix --url={$url}",
				$resave
			);
			if ( $work->shops->allUpcoming( $now ) ) {
				++$upcoming;
			}
			$next = $work->shops->nextReleaseTime( $now );
			if ( null !== $next ) {
				$this->check( wp_next_scheduled( RELEASE_HOOK, array( $post->ID ) ) === $next, "{$label} の次の発売日時に、確かめて並べ直す予定が入っている", "wp dp doctor --fix --url={$url}", static fn() => schedule_release( $post->ID ) );
			}
		}

		$this->report->info( DoctorRules::worksSummary( $counts, count( $posts ), $upcoming, $no_cover ) );
	}

	/**
	 * 作品の販売先の点検。
	 *
	 * @param Work   $work  作品。
	 * @param string $label ログに出す作品の名前。
	 * @param int    $now   今。
	 */
	private function doctor_shops( Work $work, $label, $now ) {
		foreach ( $work->shops->problems as $problem ) {
			$this->check( false, "{$label}: {$problem}", 'マイページで販売先を直して保存する' );
		}

		// 日時が無く、予告中のままになっているもの。販売サイトを読める所は 1 日 1 回確かめるので、待っていればよい。
		$statuses = $work->shops->statuses( $now );
		foreach ( $work->shops as $i => $shop ) {
			if ( ! $shop->releaseAt && 'upcoming' === $statuses[ $i ]->value ) {
				$reads = $shop->isCheckedAtShop( $now ) && isset( product_readers()[ $shop->definition->key ] );
				$this->report->info( "{$label}: {$shop->definition->name} は発売日時が無く、予告中" . ( $reads ? ' (1 日 1 回、販売サイトで確かめる)' : '。発売されたら、マイページで直す' ) );
			}
		}

		// 前の版の画面や、前の版に戻しているあいだに足された販売先が、新しい形に入っていない (includes/data/old-version.php と一緒に消す)。
		$known = array_map( static fn( Shop $shop ): string => $shop->identity(), iterator_to_array( $work->shops ) );
		$links = get_post_meta( $work->id, 'doujin_shop_links', true );
		foreach ( is_array( $links ) ? $links : array() as $link ) {
			$shop = Shop::fromArray( SiteJson::shopFromLink( $link ) );
			if ( $shop && ! in_array( $shop->identity(), $known, true ) ) {
				$this->check( false, "{$label}: 前の版で入れた " . $shop->definition->name . ' の ' . ( '' !== $shop->productId ? $shop->productId : $shop->url ) . ' が、販売先に入っている', 'マイページで販売先に足して保存する' );
			}
		}
		$pages = Sample::fromArray( get_post_meta( $work->id, 'doujin_sample_ids', true ) )->pages;
		if ( $pages && $pages !== $work->sample->pages ) {
			$this->check( false, "{$label}: 前の版で直したサンプルの並びが、いまの並びと同じ", 'マイページでサンプルを直して保存する' );
		}
	}

	/**
	 * 点検 1 件 (記録は DoctorReport)。
	 *
	 * @param mixed         $ok    合格か。
	 * @param string        $what  見たこと。
	 * @param string        $fix   直し方 (人向け)。
	 * @param callable|null $fixer --fix で行う直し (安全なものだけ)。
	 */
	private function check( $ok, $what, $fix = '', $fixer = null ) {
		$this->report->check( $ok, $what, $fix, $fixer );
	}
}
