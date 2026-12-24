/**
 * サークルのリンク: 販売サイトのサークルページ (販売ページ) と、ソーシャルアカウント (お知らせ・活動情報) の決まり (docs/domain.md §2)。
 * 作品の販売先は shop-list.js。
 *
 * サークルページは、サークル ID からリンクを作れる販売サイトなら circle_id を、ほかは URL を持つ。ソーシャルアカウントは URL だけ。
 */

import { normalizeId } from './id-format';
import { isHttpsUrl, urlProblem } from './url';

export const EMPTY_CIRCLE_PAGE = { shop: 'other', circle_id: '', url: '', label: '', sponsored: false };
export const EMPTY_SOCIAL_ACCOUNT = { service: 'other', url: '', label: '' };

/**
 * サークル ID の形。番号からリンクを作れない販売サイトなら null。
 *
 * @param {Object} definitions 販売サイトの定義。
 * @param {string} shop        販売サイト。
 * @return {Object|null}
 */
export function circleIdFormat( definitions, shop ) {
	return ( definitions[ shop ] && definitions[ shop ].circleId ) || null;
}

/**
 * 保存の前に、何も入っていない行を落とす。サークル ID があれば URL などは空にする。
 *
 * @param {Array} pages 販売サイトのサークルページ。
 * @return {Array}
 */
export function cleanCirclePages( pages ) {
	return ( pages || [] )
		.filter( ( page ) => String( page.circle_id || page.url || '' ).trim() )
		.map( ( page ) => ( page.circle_id ? { ...EMPTY_CIRCLE_PAGE, shop: page.shop, circle_id: page.circle_id } : page ) );
}

/**
 * 保存の前に、URL の無い行を落とす。
 *
 * @param {Array} accounts ソーシャルアカウント。
 * @return {Array}
 */
export function cleanSocialAccounts( accounts ) {
	return ( accounts || [] ).filter( ( account ) => String( account.url || '' ).trim() );
}

/**
 * 保存できない行があれば、その説明を返す (サーバが断ったり落としたりする前に知らせる)。
 *
 * @param {Array}  rows        一覧。
 * @param {string} where       どの一覧か (文に入れる)。
 * @param {Object} definitions 販売サイトの定義 (ソーシャルアカウントなら空)。
 * @return {string|null}
 */
export function linksProblem( rows, where, definitions = {} ) {
	for ( const row of rows || [] ) {
		const format = circleIdFormat( definitions, row.shop );
		const url = String( row.url || '' ).trim();
		if ( format && row.circle_id && ! normalizeId( format, row.circle_id ) ) {
			return `${ where }の ${ definitions[ row.shop ].name } のサークル ID の形が違います (${ row.circle_id })。例: ${ format.example }`;
		}
		if ( ! row.circle_id && url && ! isHttpsUrl( url ) ) {
			return urlProblem( where, url );
		}
	}
	return null;
}
