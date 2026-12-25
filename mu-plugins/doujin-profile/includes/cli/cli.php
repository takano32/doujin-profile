<?php
/**
 * WP-CLI (spec §8.5。T32.9)。運営者の道具。コア標準のコマンドで足りるものは作らない。
 *
 *   wp dp init-site --url=<サイト>                                        新しいサイトの初期設定を、作成済みのサイトに施す (includes/cli/init-site.php)
 *   wp dp import <file.json> --url=<サイト> [--images=<dir>] [--dry-run]  サイトの JSON (spec §6.4) から入れる (includes/cli/import.php)
 *   wp dp export --url=<サイト> [--out=<file>]                            同じ形で書き出す (画像は URL) (includes/cli/export.php)
 *   wp dp invite <名前> <メール> [--title=] [--mature] [--owner=] [--dry-run] 招待: サイトと持ち主を作り、準備中で始める (spec §7.4) (includes/cli/invite.php)
 *   wp dp publish <名前>                                                  準備中のサイトを公開する (spec §7.6。持ち主はマイページでも公開できる) (includes/cli/publish.php)
 *   wp dp unpublish <名前>                                                公開中のサイトを準備中に戻す (運営者だけ) (includes/cli/unpublish.php)
 *   wp dp doctor [--url=<サイト>] [--fix]                                 点検 (読み取り。--fix は安全な 3 つだけ直す) (includes/cli/doctor.php)
 *   wp dp fetch-icons --url=<サイト> [--refresh]                          リンクのカードのアイコンを取る・取り直す (includes/cli/fetch-icons.php)
 *
 * 親の「dp」は説明だけの入れ物 (includes/cli/command.php) で、子は 1 つずつ別のクラス (__invoke) として登録する。
 * サイトの JSONの決まり (lib/Cli/SiteJson.php)・点検の記録と判定 (lib/Cli/DoctorReport.php・DoctorRules.php) は WordPress を読まない純粋なロジック。
 * 書き込みはすべて標準の経路 (wp_insert_post の meta_input、wp_set_object_terms、update_option) で、
 * 検査は register_post_meta() / register_setting() のサニタイズに任せる。
 */

namespace DoujinProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_CLI;

if ( ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	return;
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/command.php';
require_once __DIR__ . '/init-site.php';
require_once __DIR__ . '/import.php';
require_once __DIR__ . '/export.php';
require_once __DIR__ . '/invite.php';
require_once __DIR__ . '/publish.php';
require_once __DIR__ . '/unpublish.php';
require_once __DIR__ . '/doctor.php';
require_once __DIR__ . '/fetch-icons.php';

WP_CLI::add_command( 'dp', 'DoujinProfile\Commands\Command' );
WP_CLI::add_command( 'dp init-site', 'DoujinProfile\Commands\InitSite' );
WP_CLI::add_command( 'dp import', 'DoujinProfile\Commands\Import' );
WP_CLI::add_command( 'dp export', 'DoujinProfile\Commands\Export' );
WP_CLI::add_command( 'dp invite', 'DoujinProfile\Commands\Invite' );
WP_CLI::add_command( 'dp publish', 'DoujinProfile\Commands\Publish' );
WP_CLI::add_command( 'dp unpublish', 'DoujinProfile\Commands\Unpublish' );
WP_CLI::add_command( 'dp doctor', 'DoujinProfile\Commands\Doctor' );
WP_CLI::add_command( 'dp fetch-icons', 'DoujinProfile\Commands\FetchIcons' );
