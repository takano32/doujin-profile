<?php
/**
 * サークル (docs/domain.md) と WordPress のサイトの設定の対応。設定のキーと読み出しはここだけに置く。
 *
 *   blogname・blogdescription・site_icon   サークル名・リード文・アイコン (コアの項目)
 *   doujin_profile_affiliate_ids            アフィリエイト ID (販売サイト → ID)
 *   doujin_profile_circle_pages             販売サイトのサークルページ (画面の見出しは「販売ページ」)
 *   doujin_profile_social_accounts          ソーシャルアカウント (画面の見出しは「お知らせ・活動情報」)
 *
 * register_setting() で標準の REST (wp/v2/settings) に載せるので、マイページは標準の保存口だけで書く。
 */

namespace DoujinProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use DoujinProfile\Domain\Circle;
use DoujinProfile\Domain\CirclePage;
use DoujinProfile\Domain\SocialAccount;
use DoujinProfile\Parts\Link;

const AFFILIATE_IDS_OPTION   = 'doujin_profile_affiliate_ids';
const CIRCLE_PAGES_OPTION    = 'doujin_profile_circle_pages';
const SOCIAL_ACCOUNTS_OPTION = 'doujin_profile_social_accounts';

/**
 * このサイトのサークル。
 */
function circle(): Circle {
	return new Circle(
		name: (string) get_option( 'blogname' ),
		lead: (string) get_option( 'blogdescription' ),
		icon: (int) get_option( 'site_icon' ),
		affiliateIds: Circle::affiliateIds( get_option( AFFILIATE_IDS_OPTION, array() ) ),
		circlePages: Circle::circlePages( get_option( CIRCLE_PAGES_OPTION, array() ) ),
		socialAccounts: Circle::socialAccounts( get_option( SOCIAL_ACCOUNTS_OPTION, array() ) ),
	);
}

/**
 * 公開側に並べるリンク: 販売サイトのサークルページか、ソーシャルアカウント。
 *
 * @param string $list 'shops' (販売ページ) か 'accounts' (お知らせ・活動情報)。ブロックの属性に保存されている名前。
 * @return array<int, array{key: string, homepage: string, link: Link}> key は販売サイトかサービスのキー、homepage はアイコンを探すトップページ。
 */
function circle_links( string $list ): array {
	$circle = circle();

	return 'accounts' === $list
		? array_map(
			static fn( SocialAccount $account ): array => array(
				'key'      => $account->service,
				'homepage' => SocialAccount::SERVICES[ $account->service ]['homepage'],
				'link'     => $account->link(),
			),
			$circle->socialAccounts
		)
		: array_map(
			static fn( CirclePage $page ): array => array(
				'key'      => $page->definition->key,
				'homepage' => $page->definition->homepage,
				'link'     => $page->link( $circle->affiliateIds ),
			),
			$circle->circlePages
		);
}

/**
 * アフィリエイト ID を、保存する形にそろえる (設定の sanitize_callback)。
 */
function sanitize_affiliate_ids( mixed $value ): array {
	return Circle::affiliateIds( $value );
}

/**
 * 販売サイトのサークルページを、保存する形にそろえる (設定の sanitize_callback)。
 */
function sanitize_circle_pages( mixed $value ): array {
	return array_map( static fn( CirclePage $page ): array => $page->toArray(), Circle::circlePages( $value ) );
}

/**
 * ソーシャルアカウントを、保存する形にそろえる (設定の sanitize_callback)。
 */
function sanitize_social_accounts( mixed $value ): array {
	return array_map( static fn( SocialAccount $account ): array => $account->toArray(), Circle::socialAccounts( $value ) );
}

/**
 * 設定の登録 (サイト単位。init で毎回)。
 */
function register_circle_settings(): void {
	$ids = Circle::affiliateIds( array() );
	register_setting(
		'doujin_profile',
		AFFILIATE_IDS_OPTION,
		array(
			'type'              => 'object',
			'label'             => 'アフィリエイト ID',
			'description'       => '販売サイトごとのアフィリエイト ID。空なら、アフィリエイトなしのリンク',
			'default'           => $ids,
			'sanitize_callback' => __NAMESPACE__ . '\\sanitize_affiliate_ids',
			'show_in_rest'      => array(
				'schema' => array(
					'type'                 => 'object',
					'properties'           => array_map(
						static fn(): array => array(
							'type'    => 'string',
							'pattern' => Circle::AFFILIATE_ID_PATTERN,
						),
						$ids
					),
					'additionalProperties' => false,
				),
			),
		)
	);

	foreach ( array(
		CIRCLE_PAGES_OPTION    => array( '販売ページ', '販売サイトの中の、サークルのページ', 'sanitize_circle_pages', CirclePage::schema() ),
		SOCIAL_ACCOUNTS_OPTION => array( 'お知らせ・活動情報', 'サークルのソーシャルアカウント', 'sanitize_social_accounts', SocialAccount::schema() ),
	) as $name => list( $label, $description, $sanitize, $schema ) ) {
		register_setting(
			'doujin_profile',
			$name,
			array(
				'type'              => 'array',
				'label'             => $label,
				'description'       => $description,
				'default'           => array(),
				'sanitize_callback' => __NAMESPACE__ . '\\' . $sanitize,
				'show_in_rest'      => array(
					'schema' => array(
						'type'     => 'array',
						'maxItems' => Circle::MAX_LINKS,
						'items'    => $schema,
					),
				),
			)
		);
	}
}
add_action( 'init', __NAMESPACE__ . '\\register_circle_settings' );
