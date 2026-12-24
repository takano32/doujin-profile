/**
 * サイト設定の保存の前の検査と整え。プロフィールとリンク集は同じ 1 つのレコードを編集するので、どちらの「保存」でも全部を見る。
 */

import { cleanGa4Id, ga4Problem } from './analytics';
import { cleanCirclePages, cleanSocialAccounts, linksProblem } from './links';

/**
 * @param {Object} site        編集中のサイト設定 (wp/v2/settings)。
 * @param {Object} definitions 販売サイトの定義。
 * @return {{ problem: string|null, edits: Object }} 問題があればその文。edits は保存の前に重ねる差分。
 */
export function checkSite( site, definitions ) {
	const badId = Object.values( site.doujin_profile_affiliate_ids || {} ).find( ( id ) => ! /^[A-Za-z0-9_-]{0,60}$/.test( id ) );
	const problem =
		ga4Problem( site.doujin_profile_ga4_id ) ||
		( badId !== undefined && `アフィリエイト ID に使えない文字があります (${ badId })。` ) ||
		linksProblem( site.doujin_profile_circle_pages, '「販売ページ」', definitions ) ||
		linksProblem( site.doujin_profile_social_accounts, '「お知らせ・活動情報」' ) ||
		null;
	const clean = {
		doujin_profile_ga4_id: cleanGa4Id,
		doujin_profile_circle_pages: cleanCirclePages, // 足しただけの行は落とす。
		doujin_profile_social_accounts: cleanSocialAccounts,
	};
	const edits = {};
	for ( const [ key, cleaner ] of Object.entries( clean ) ) {
		if ( ! problem && site[ key ] !== undefined ) {
			edits[ key ] = cleaner( site[ key ] );
		}
	}
	return { problem, edits };
}
