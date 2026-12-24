<?php

namespace DoujinProfile\Tests\Unit\Head;

use DoujinProfile\Head\GoogleAnalytics;
use PHPUnit\Framework\TestCase;

final class GoogleAnalyticsTest extends TestCase {

	public function test_normalize_accepts_only_ga4_measurement_ids(): void {
		$this->assertSame( 'G-WV8DKYNT45', GoogleAnalytics::normalize( ' g-wv8dkynt45 ' ) );
		foreach ( array( '', 'UA-1234-1', 'GTM-ABCDEF', '385489419', "G-ABCD');alert(1", "G-WV8DKYNT45\n<script>", null, array( 'G-WV8DKYNT45' ) ) as $bad ) {
			$this->assertSame( '', GoogleAnalytics::normalize( $bad ) );
		}
	}

	public function test_tag_matches_the_requested_snippet(): void {
		// 仕様の原文 (docs/specs/v0.2.1.md) に書かれているタグと同じ文字列。
		$expected = <<<'HTML'
<!-- Google tag (gtag.js) -->
<script async src="https://www.googletagmanager.com/gtag/js?id=G-WV8DKYNT45"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', 'G-WV8DKYNT45');
</script>
HTML;
		$this->assertSame( $expected, trim( GoogleAnalytics::tag( 'G-WV8DKYNT45' ) ) );
	}

	public function test_no_tag_without_a_valid_id(): void {
		$this->assertSame( '', GoogleAnalytics::tag( '' ) );
		$this->assertSame( '', GoogleAnalytics::tag( 'UA-1234-1' ) );
	}
}
