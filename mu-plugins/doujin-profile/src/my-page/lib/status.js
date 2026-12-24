/**
 * 作品の状態の印とタイトルの文 (一覧と編集で共用)。
 */

/**
 * 作品の状態の印。作品としての「予告」は持たないので、公開中の作品に、予告中の販売サイトを添える (docs/domain.md §3.1)。
 *
 * @param {Object}   work       投稿 (保存済みでも編集中でも)。
 * @param {string[]} [upcoming] 予告中の販売サイトの名前 (shop-list.js の upcomingShopNames())。
 * @return {{ key: string, label: string }}
 */
export function workStatus( work, upcoming = [] ) {
	const status = work && work.status;
	if ( 'publish' === status ) {
		if ( ! upcoming.length ) {
			return { key: 'publish', label: '公開' };
		}
		return { key: 'upcoming', label: `公開 (予告: ${ upcoming.join( '・' ) })` };
	}
	if ( 'future' === status ) {
		return { key: 'future', label: '予約' }; // 保存のルールで publish になるはずだが、念のため。
	}
	if ( 'private' === status ) {
		return { key: 'private', label: '非公開' };
	}
	return { key: 'draft', label: '下書き' };
}

/**
 * 一覧のタイトル (REST の一覧は title が { raw, rendered })。
 *
 * @param {Object}   work     投稿。
 * @param {Function} [decode] rendered の HTML 実体を戻す (wp.htmlEntities.decodeEntities)。省くとそのまま。
 * @return {string}
 */
export function workTitle( work, decode = ( text ) => text ) {
	const title = work && work.title;
	const text = typeof title === 'string' ? title : ( title && ( title.raw || decode( title.rendered || '' ) ) ) || '';
	return text.trim() || '(タイトルなし)';
}
