import { describe, expect, it } from 'vitest';

import table from '../../../../../tests/fixtures/domain.json';
import { checkSite } from './site-check';

const site = {
	title: 'サークル',
	doujin_profile_ga4_id: ' g-abcd1234 ',
	doujin_profile_affiliate_ids: { fanza: 'ftsf-005', dlsite: '' },
	doujin_profile_circle_pages: [ { shop: 'fanza', circle_id: '29820' }, { shop: 'other', circle_id: '', url: '' } ],
	doujin_profile_social_accounts: [ { service: 'x', url: 'https://x.com/a' }, { service: 'other', url: '' } ],
};
const check = ( patch ) => checkSite( { ...site, ...patch }, table.shop_definitions );

describe( 'checkSite', () => {
	it( '測定 ID をそろえ、足しただけの行を落とす', () => {
		const { problem, edits } = check( {} );
		expect( problem ).toBeNull();
		expect( edits.doujin_profile_ga4_id ).toBe( 'G-ABCD1234' );
		expect( edits.doujin_profile_circle_pages.map( ( page ) => page.circle_id ) ).toEqual( [ '29820' ] );
		expect( edits.doujin_profile_social_accounts ).toEqual( [ { service: 'x', url: 'https://x.com/a' } ] );
	} );

	it.each( [
		[ { doujin_profile_ga4_id: 'UA-1' }, 'G-' ],
		[ { doujin_profile_affiliate_ids: { fanza: 'a&b' } }, 'アフィリエイト ID' ],
		[ { doujin_profile_circle_pages: [ { shop: 'fanza', circle_id: '2982O' } ] }, 'サークル ID の形が違います' ],
		[ { doujin_profile_social_accounts: [ { service: 'x', url: "https://x.com/L'a" } ] }, '「お知らせ・活動情報」の URL' ],
	] )( 'どちらの「保存」でも、間違いを先に知らせる: %o', ( patch, text ) => {
		const { problem, edits } = check( patch );
		expect( problem ).toContain( text );
		expect( edits ).toEqual( {} );
	} );

	it( '設定がまだ無いサイト', () => {
		expect( checkSite( {}, {} ) ).toEqual( { problem: null, edits: {} } );
	} );
} );
