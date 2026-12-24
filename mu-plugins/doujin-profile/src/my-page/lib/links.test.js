import { describe, expect, it } from 'vitest';

import table from '../../../../../tests/fixtures/domain.json';
import { readId } from './id-format';
import { EMPTY_CIRCLE_PAGE, circleIdFormat, cleanCirclePages, cleanSocialAccounts, linksProblem } from './links';

const definitions = table.shop_definitions;
const page = ( set ) => ( { ...EMPTY_CIRCLE_PAGE, ...set } );

describe( 'サークルのリンク', () => {
	it( 'サークル ID を持てるのは、番号からリンクを作れる販売サイトだけ', () => {
		expect( circleIdFormat( definitions, 'dlsite' ).example ).toBe( 'RG25306' );
		expect( circleIdFormat( definitions, 'melonbooks' ) ).toBeNull();
		expect( circleIdFormat( {}, 'dlsite' ) ).toBeNull();
	} );

	it( 'サークル ID の欄に URL を貼っても番号になる', () => {
		expect( readId( circleIdFormat( definitions, 'fanza' ), table.circle_pages[ 0 ].url ) ).toBe( '29820' );
		expect( readId( circleIdFormat( definitions, 'fanza' ), 'abc' ) ).toBe( 'abc' );
	} );

	it( '空の行を落とし、サークル ID があれば URL を持たない', () => {
		const melon = page( { shop: 'melonbooks', url: 'https://m/' } );
		expect( cleanCirclePages( [ page( {} ), page( { shop: 'dlsite', circle_id: 'RG25306', url: 'https://old/', sponsored: true } ), melon ] ) ).toEqual( [ page( { shop: 'dlsite', circle_id: 'RG25306' } ), melon ] );
		expect( cleanSocialAccounts( [ { service: 'x', url: ' ' }, { service: 'x', url: 'https://x.com/a' } ] ) ).toEqual( [ { service: 'x', url: 'https://x.com/a' } ] );
		expect( cleanCirclePages( undefined ) ).toEqual( [] );
	} );

	it( '間違いを先に知らせる', () => {
		expect( linksProblem( [ page( { shop: 'fanza', circle_id: 'RG1' } ) ], '「販売ページ」', definitions ) ).toBe( '「販売ページ」の FANZA のサークル ID の形が違います (RG1)。例: 29820' );
		expect( linksProblem( [ { service: 'x', url: 'http://a/' } ], '「お知らせ・活動情報」' ) ).toContain( 'https://' );
		expect( linksProblem( [ page( {} ), page( { url: 'https://a/' } ) ], '', definitions ) ).toBeNull();
	} );
} );
