<?php

namespace DoujinProfile\Tests\Integration;

/**
 * 公開側のブロック (spec §6.2): 見本 (works.json) を入れたサイトで、投稿のデータから描けること。
 */
final class BlocksTest extends IntegrationTestCase {

	protected function setUp(): void {
		parent::setUp();
		$this->useSite();
		wp_set_current_user( 0 );
	}

	public function test_work_card_renders_from_post_data(): void {
		$post = self::workBySlug( 'work-one' );
		$this->assertNotNull( $post );
		$html = self::renderBlocks( '<!-- wp:doujin-profile/work-card /-->', $post );

		$this->assertStringContainsString( 'doujin-profile-work-card', $html );
		$this->assertStringContainsString( '作品その一', $html );
		$this->assertStringContainsString( '作家: ', $html );
		$this->assertStringContainsString( '作家A', $html );
		$this->assertStringContainsString( 'あらすじ一', $html );
		$this->assertStringContainsString( 'doujin-profile-work-card__cover', $html ); // 単体ページではないので書影とタイトルを出す

		// 販売先: どの店も同じ形の 1 行。リンクは商品 ID から作り、日が違うので日付も「予告」の印も店ごと。
		$this->assertSame( 3, substr_count( $html, '<div class="doujin-profile-shop"' ) );
		$this->assertStringContainsString( 'href="https://dlaf.jp/maniax/dlaf/=/t/m/link/work/aid/aff2/id/RJ00000001.html" target="_blank" rel="noopener sponsored">DLsiteで見る</a>', $html );
		$this->assertStringContainsString( 'href="https://www.dmm.co.jp/dc/doujin/-/detail/=/cid=d_000001/" target="_blank" rel="noopener">FANZAで見る</a>', $html ); // アフィリエイト ID が未設定の店
		$this->assertStringContainsString( '<span class="doujin-profile-shop__date">2026年1月11日発売</span>', $html );
		$this->assertStringContainsString( '<span class="doujin-profile-shop__date">2026年1月10日発売</span>', $html );
		$this->assertStringContainsString( '>紙の本</a></div><span class="doujin-profile-shop__release"><span class="doujin-profile-shop__upcoming">予告</span></span>', $html );
		$this->assertSame( 1, substr_count( $html, '予告' ), '予告は発売前の店だけ' );
		$this->assertStringNotContainsString( 'doujin-profile-work-card__release', $html );
		$this->assertStringNotContainsString( 'data-doujin-switch', $html );
		$this->assertStringContainsString( '※ アフィリエイトリンクを含みます', $html );

		// サンプルビューア: 3 枚。
		$this->assertStringContainsString( 'data-doujin-viewer="open">サンプルを見る', $html );
		$this->assertStringContainsString( 'max="3"', $html );
		$this->assertSame( 1, preg_match( '#<script type="application/json" class="doujin-profile-viewer__pages">(.*?)</script>#s', $html, $m ) );
		$pages = json_decode( $m[1], true );
		$this->assertCount( 3, $pages );
		$this->assertStringContainsString( '/uploads/sites/', $pages[0]['src'] );
		$this->assertSame( '作品その一 サンプル 01', $pages[0]['alt'] );
	}

	public function test_upcoming_work_uses_label_and_shows_the_badge(): void {
		$post = self::workBySlug( 'work-two' );
		$html = self::renderBlocks( '<!-- wp:doujin-profile/work-card /-->', $post );
		// 古い形の JSON (release_at だけ) から入れた、番号もリンクも決まっていない予告。
		$this->assertStringContainsString( '<span class="doujin-profile-shop__upcoming">予告</span>', $html );
		$this->assertStringContainsString( '<span class="doujin-profile-work-card__release-label">2099年末</span>', $html );
		$this->assertStringNotContainsString( 'サンプルを見る', $html );
		$this->assertStringNotContainsString( 'doujin-profile-link', $html ); // 販売先なし
	}

	public function test_upcoming_shop_carries_what_it_becomes_at_release(): void {
		$id = wp_insert_post(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
				'post_title'  => '予告の作品',
				'meta_input'  => array( 'doujin_shops' => array( array( 'service' => 'fanza', 'product_id' => 'd_000002' ), array( 'service' => 'dlsite', 'product_id' => 'RJ00000002', 'release_at' => '2099-12-24T00:00:00+09:00' ) ) ),
			)
		);
		$html = self::renderBlocks( '<!-- wp:doujin-profile/work-card /-->', get_post( $id ) );
		wp_delete_post( $id, true );

		$this->assertStringContainsString( 'href="https://www.dlsite.com/maniax/announce/=/product_id/RJ00000002.html" target="_blank" rel="noopener">DLsiteで予告を見る</a>', $html );
		$this->assertSame( 2, substr_count( $html, '<span class="doujin-profile-shop__upcoming">予告</span>' ), '空の FANZA も DLsite と同じ日とみなす' );
		$this->assertSame( 3, preg_match_all( '/data-doujin-switch="([^"]+)"/', $html, $m ), '発売日の表記と 2 店' );
		$switches = array_map( static fn( $json ) => json_decode( html_entity_decode( $json, ENT_QUOTES ), true ), $m[1] );
		$at       = strtotime( '2099-12-24T00:00:00+09:00' );
		$this->assertSame( array( $at, $at, $at ), array_column( $switches, 'at' ) );
		$this->assertSame( '2099年12月24日発売', $switches[0]['date'] );
		$this->assertSame( array( 'url' => 'https://dlaf.jp/maniax/dlaf/=/t/m/link/work/aid/aff2/id/RJ00000002.html', 'text' => 'DLsiteで見る', 'rel' => 'noopener sponsored' ), $switches[2]['link'] );
		$this->assertStringContainsString( '<p class="doujin-profile-affiliate-note" hidden>', $html, '発売後にアフィリエイトになるので、注記は隠して入れておく' );
	}

	public function test_work_card_outside_a_post_renders_nothing_for_visitors(): void {
		$this->assertSame( '', trim( self::renderBlocks( '<!-- wp:doujin-profile/work-card /-->' ) ) );
		$this->assertSame( '', doujin_profile_editor_notice( '案内' ) );
	}

	public function test_links_block_renders_the_site_links(): void {
		$shops = self::renderBlocks( '<!-- wp:doujin-profile/links {"list":"shops"} /-->' );
		$this->assertStringContainsString( 'doujin-profile-links doujin-profile-links--shops', $shops );
		$this->assertStringContainsString( 'is-content-justification-center', $shops );
		$this->assertStringContainsString( 'rel="noopener">FANZA の店</a>', $shops );
		$this->assertStringContainsString( 'doujin-profile-link--booth', $shops );
		$this->assertStringContainsString( 'rel="noopener sponsored">BOOTH</a>', $shops );
		$this->assertStringNotContainsString( 'insecure', $shops ); // http のリンクは入っていない

		$accounts = self::renderBlocks( '<!-- wp:doujin-profile/links {"list":"accounts"} /-->' );
		$this->assertStringContainsString( 'doujin-profile-links--accounts', $accounts );
		$this->assertStringContainsString( 'href="https://x.com/example"', $accounts );
		$this->assertStringContainsString( '>X</a>', $accounts );

		add_filter( 'pre_option_doujin_profile_links', '__return_empty_array' );
		$this->assertSame( '', trim( self::renderBlocks( '<!-- wp:doujin-profile/links {"list":"shops"} /-->' ) ), '空の一覧は公開側では何も出さない' );
		remove_filter( 'pre_option_doujin_profile_links', '__return_empty_array' );
	}

	public function test_front_page_pattern_renders_query_loop_and_more_works(): void {
		$front = get_post( (int) get_option( 'page_on_front' ) );
		$this->assertNotNull( $front );
		$this->assertTrue( has_block( 'doujin-profile/work-card', $front ) );
		$this->assertTrue( has_block( 'doujin-profile/more-works', $front ) );

		$html = self::renderBlocks( $front->post_content, $front );
		$this->assertStringContainsString( '試験サークル', $html ); // サイトのタイトル
		$this->assertStringContainsString( '結合試験のリード文', $html ); // キャッチフレーズ
		$this->assertSame( 2, preg_match_all( '/<article[^>]*doujin-profile-work-card/', $html ), '公開の作品 2 件 (下書きは出ない)' );
		$this->assertStringContainsString( 'doujin-profile-more-works', $html );
		$this->assertStringContainsString( 'data-query-id="1"', $html );
		$this->assertStringNotContainsString( 'data-doujin-more-works', $html ); // 6 件以下なので次のページは無い
		$this->assertStringContainsString( 'doujin-profile-links--shops', $html );
		$this->assertStringContainsString( 'doujin-profile-links--accounts', $html );
	}

	public function test_render_helpers(): void {
		$post = self::workBySlug( 'work-one' );
		$this->assertSame( array( 'dlsite', 'fanza', 'booth' ), array_column( doujin_profile_shops_view( $post->ID )['shops'], 'service' ) );
		$this->assertSame( '', doujin_profile_render_shops( array() ) );
		$this->assertSame( '', doujin_profile_render_release( null ) );

		$pages = doujin_profile_sample_pages( $post->ID );
		$this->assertCount( 3, $pages );
		$this->assertSame( array( 'src', 'srcset', 'alt' ), array_keys( $pages[2] ) );
		$this->assertSame( '作品その一 サンプル 03', $pages[2]['alt'] );

		$this->assertSame( '', doujin_profile_render_link_buttons( array() ) );
	}
}
