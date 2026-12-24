<?php

namespace DoujinProfile\Tests\Integration;

/**
 * Google アナリティクス (仕様 v0.2.1。T10): 測定 ID は持ち主が標準の REST で変えられ、公開ページの head に 1 回だけ出る。
 */
final class AnalyticsTest extends IntegrationTestCase {

	protected function tearDown(): void {
		$this->useSite();
		delete_option( DOUJIN_PROFILE_GA4_OPTION );
		parent::tearDown();
	}

	private function head(): string {
		ob_start();
		do_action( 'wp_head' );

		return (string) ob_get_clean();
	}

	public function test_owner_sets_the_id_and_the_tag_is_printed_once(): void {
		$this->useSite();
		$this->assertStringNotContainsString( 'googletagmanager', $this->head(), '測定 ID が無ければ出さない' );

		$this->loginAs( 'owner' );
		$response = $this->rest( 'POST', '/wp/v2/settings', array( DOUJIN_PROFILE_GA4_OPTION => 'G-WV8DKYNT45' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'G-WV8DKYNT45', $response->get_data()[ DOUJIN_PROFILE_GA4_OPTION ] );

		wp_set_current_user( 0 );
		$head = $this->head();
		$this->assertSame( 1, substr_count( $head, 'https://www.googletagmanager.com/gtag/js?id=G-WV8DKYNT45' ) );
		$this->assertSame( 1, substr_count( $head, "gtag('config', 'G-WV8DKYNT45');" ) );
	}

	public function test_bad_id_and_other_users_are_rejected(): void {
		$this->useSite();
		$this->loginAs( 'owner' );
		$this->assertSame( 400, $this->rest( 'POST', '/wp/v2/settings', array( DOUJIN_PROFILE_GA4_OPTION => 'UA-1234-1' ) )->get_status() );
		$this->loginAs( 'reader' );
		$this->assertSame( 403, $this->rest( 'POST', '/wp/v2/settings', array( DOUJIN_PROFILE_GA4_OPTION => 'G-WV8DKYNT45' ) )->get_status() );
		$this->assertSame( '', (string) get_option( DOUJIN_PROFILE_GA4_OPTION, '' ) );
	}

	public function test_other_sites_are_not_measured(): void {
		$this->useSite();
		update_option( DOUJIN_PROFILE_GA4_OPTION, 'G-WV8DKYNT45' );
		$this->restoreSite();
		$this->assertStringNotContainsString( 'googletagmanager', $this->head() );
	}
}
