import { describe, expect, it } from 'vitest';

import { cleanGa4Id, ga4Problem } from './analytics';

describe( 'GA4 の測定 ID', () => {
	it( '空白を除いて大文字にする', () => {
		expect( cleanGa4Id( ' g-wv8dkynt45 ' ) ).toBe( 'G-WV8DKYNT45' );
		expect( cleanGa4Id( undefined ) ).toBe( '' );
	} );

	it( '空と G- で始まる番号だけを通す', () => {
		expect( ga4Problem( '' ) ).toBeNull();
		expect( ga4Problem( 'g-wv8dkynt45' ) ).toBeNull();
		for ( const bad of [ 'UA-1234-1', '385489419', 'GTM-ABCDEF', 'G-' ] ) {
			expect( ga4Problem( bad ) ).toContain( 'G-' );
		}
	} );
} );
