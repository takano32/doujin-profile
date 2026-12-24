import { describe, expect, it } from 'vitest';

// PHP の試験 (tests/php/Unit/Parts/PartsTest.php) と同じ表。
import table from '../../../../../tests/fixtures/domain.json';
import { isHttpsUrl } from './url';

describe( 'isHttpsUrl', () => {
	it.each( table.https_urls )( '$url → $ok', ( { url, ok } ) => {
		expect( isHttpsUrl( url ) ).toBe( ok );
	} );

	it( '長さはバイトで数える', () => {
		expect( isHttpsUrl( 'https://a/' + 'a'.repeat( 1990 ) ) ).toBe( true );
		expect( isHttpsUrl( 'https://a/' + 'あ'.repeat( 700 ) ) ).toBe( false );
		expect( isHttpsUrl( undefined ) ).toBe( false );
	} );
} );
