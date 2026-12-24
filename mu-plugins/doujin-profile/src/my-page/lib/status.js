/**
 * 作品の状態の印とタイトルの文 (一覧と編集で共用)。
 */

/**
 * 作品の状態の印。作品としての「予告」は持たないので、公開中の作品に、発売前の店を添える (docs/shops-design.md §2.4)。
 *
 * @param {Object}   work       投稿 (保存済みでも編集中でも)。
 * @param {string[]} [upcoming] 発売前の店の表示名 (lib/shops.js の upcomingShops())。名前の無い店は空文字。
 * @return {{ key: string, label: string }}
 */
export function workStatus( work, upcoming = [] ) {
	const status = work && work.status;
	if ( 'publish' === status ) {
		if ( ! upcoming.length ) {
			return { key: 'publish', label: '公開' };
		}
		const names = upcoming.filter( Boolean ).join( '・' );
		return { key: 'upcoming', label: names ? `公開 (予告: ${ names })` : '公開 (予告)' };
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
