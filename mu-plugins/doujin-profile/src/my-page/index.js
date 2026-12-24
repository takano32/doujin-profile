/**
 * マイページ (spec §8)。1 画面のタブ: プロフィール / リンク集 / 作品。スマホでは 1 列。
 *
 * WordPress 同梱の部品 (wp.components・wp.coreData・wp.data・wp.apiFetch・wp.mediaUtils) で描き、
 * 保存はすべて標準の REST (wp/v2/settings・wp/v2/posts・wp/v2/media・wp/v2/artist)。
 * 例外はパッケージ画像・サンプルの取り込み (import.js → includes/import/rest.php) だけ。
 * 外部の JS は、ドラッグで並べ替える SortableJS だけを npm で同梱する (sortable.js)。
 *
 * WordPress 同梱の部品は externals (wp.*) なので、ビルド物には含まれない。
 *
 *   profile.js      プロフィール (サークル名・リード文・アイコン・Google アナリティクスの測定 ID)
 *   links.js        リンク集 (販売ページ・お知らせ・活動情報・アフィリエイト ID)   circle-links.js  その一覧の編集
 *   works.js        作品の一覧・追加                       work-editor.js 作品の編集
 *   shops.js        作品の販売先 (どの販売サイトも同じ形の欄)   import.js  販売サイトからの取り込み
 *   cover.js        パッケージ画像 (ドロップ・選ぶ)                  artist-terms.js 作家の名前 → 用語の ID
 *   samples.js      サンプル画像 (まとめて上げる・並べ替え)  artists.js    作家 (候補つき・新規)
 *   media.js        アップロードと添付の読み出し           sortable.js   SortableJS の React 用の薄い包み
 *   site.js         サイト設定の保存 (共用)                 util.js       React の小物と PHP 側から渡される情報
 *   lib/            WordPress を読まない純粋なロジック (vitest で試験。npm test):
 *                   list.js (並び)・shop-list.js (販売先の決まり)・links.js (サークルのリンクの決まり)・id-format.js (番号の形)・status.js (状態の印とタイトル)・date-input.js (発売日時の入力)・
 *                   analytics.js (測定 ID)・errors.js (REST のエラーの文)・media.js (添付の読み方)・upload.js (まとめて上げる流れ)・import.js (取り込みの受け方)
 */

import { createRoot, useState } from '@wordpress/element';
import { ExternalLink, TabPanel } from '@wordpress/components';

import { data } from './util';
import { ProfileCard } from './profile';
import { LinksCard } from './links';
import { WorksList } from './works';
import { WorkEditor } from './work-editor';

import './my-page.css';

const TABS = [
	{ name: 'profile', title: 'プロフィール' },
	{ name: 'links', title: 'リンク集' },
	{ name: 'works', title: '作品' },
];

function MyPage() {
	// 開いている作品。タブを離れても覚えておく (タブの中身は切り替えで作り直されるため)。
	const [ selectedWork, setSelectedWork ] = useState( null );

	return (
		<div className="doujin-profile-my-page">
			{ /* 見出し「マイページ」は PHP 側 (includes/my-page/menu.php) の h1。管理画面の通知はその直後に差し込まれる。 */ }
			<TabPanel className="doujin-profile-tabs" tabs={ TABS } initialTabName="profile">
				{ ( tab ) => {
					if ( 'links' === tab.name ) {
						return <LinksCard />;
					}
					if ( 'works' === tab.name ) {
						return selectedWork ? (
							<WorkEditor id={ selectedWork } onBack={ () => setSelectedWork( null ) } />
						) : (
							<WorksList onSelect={ setSelectedWork } />
						);
					}
					return <ProfileCard />;
				} }
			</TabPanel>
			<p className="description doujin-profile-footer">
				見た目を変える: { data.themesUrl && <a href={ data.themesUrl }>テーマを選ぶ</a> }
				{ data.siteEditorUrl && (
					<>
						{ ' / ' }
						<a href={ data.siteEditorUrl }>色と文字・ページの編集</a>
					</>
				) }
				{ data.homeUrl && (
					<>
						{ ' / ' }
						<ExternalLink href={ data.homeUrl }>サイトを見る</ExternalLink>
					</>
				) }
			</p>
		</div>
	);
}

const container = document.getElementById( 'doujin-profile-my-page' );
if ( container ) {
	createRoot( container ).render( <MyPage /> );
}
