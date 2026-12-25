<?php

namespace DoujinProfile\Tests\Integration;

use WP_Query;

/**
 * サイト内検索で作家名でも当たること (spec §6.0。T31.2)。
 */
final class SearchTest extends IntegrationTestCase {

	public function test_search_matches_artist_names_and_still_matches_titles(): void {
		$this->useSite();
		wp_set_current_user( 0 );
		$one = self::workBySlug( 'work-one' );
		$two = self::workBySlug( 'work-two' );

		$by_artist = new WP_Query( array( 's' => '作家A', 'post_type' => 'post' ) );
		$this->assertContains( $one->ID, wp_list_pluck( $by_artist->posts, 'ID' ), 'タイトルに無い作家名でも当たる' );
		$this->assertNotContains( $two->ID, wp_list_pluck( $by_artist->posts, 'ID' ) );

		$by_title = new WP_Query( array( 's' => '作品その二', 'post_type' => 'post' ) );
		$this->assertSame( array( $two->ID ), wp_list_pluck( $by_title->posts, 'ID' ), 'コアの検索はそのまま' );

		$none = new WP_Query( array( 's' => 'zzz-no-such-artist', 'post_type' => 'post' ) );
		$this->assertSame( array(), $none->posts );
	}

	/** 全角の空白で区切っても、半角の空白と同じ結果になる (T66.1)。 */
	public function test_words_can_be_separated_by_a_wide_space(): void {
		$this->useSite();
		wp_set_current_user( 0 );
		$find = static fn( string $search ): array => wp_list_pluck( ( new WP_Query( array( 's' => $search, 'post_type' => 'post' ) ) )->posts, 'ID' );
		$two  = self::workBySlug( 'work-two' );

		$this->assertSame( array( $two->ID ), $find( '作品 その二' ) );
		$this->assertSame( array( $two->ID ), $find( '作品　その二' ), '全角の空白' );
		$this->assertSame( array( $two->ID ), $find( '　その二　' ), '前後の全角の空白' );
		$this->assertContains( self::workBySlug( 'work-one' )->ID, $find( '作家A　その一' ), '作家名と題' );
		$this->assertSame( array(), $find( '作品　zzz-no-such-word' ) );
	}

	/** 作家ごとの一覧と検索結果 (子テーマのひな形) は、作品カードだけを 1 作品に 1 枚並べる。固定ページは検索に出さない。 */
	public function test_artist_and_search_pages_show_each_work_once(): void {
		$this->useSite();
		wp_set_current_user( 0 );
		switch_theme( 'doujin-profile-tt5' );
		$term = get_term_by( 'name', '作家A', 'doujin_profile_artist' );
		$home = get_post( (int) get_option( 'page_on_front' ) );
		$show = static function ( string $template, array $vars ): array {
			global $wp_query, $wp_the_query;
			$before       = $wp_query;
			$wp_the_query = $wp_query = new WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$wp_query->query( $vars );
			$html     = do_blocks( get_block_template( "doujin-profile-tt5//{$template}" )->content );
			$found    = $wp_query->posts;
			$wp_query = $before; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			wp_reset_postdata();
			return array( $html, $found );
		};

		list( $html, $found ) = $show( 'archive', array( 'doujin_profile_artist' => $term->slug ) );
		$this->assertCount( 1, $found );
		$this->assertSame( array( 1, 0 ), array( substr_count( $html, '<article ' ), substr_count( $html, 'wp-block-post-title' ) ) );

		list( $html, $found ) = $show( 'search', array( 's' => '作家A' ) );
		$this->assertCount( 1, $found );
		$this->assertSame( array( 1, 0 ), array( substr_count( $html, '<article ' ), substr_count( $html, 'wp-block-post-title' ) ) );

		list( $html, $found ) = $show( 'search', array( 's' => '販売ページ' ) );
		$this->assertStringContainsString( '販売ページ', $home->post_content );
		$this->assertSame( array(), $found, '固定ページのホームは出さない' );
		$this->assertStringContainsString( '見つかりませんでした', $html );
	}
}
