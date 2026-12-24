/**
 * 作品カードの表示側 (素の JS。ビルドは @wordpress/scripts)。
 *
 *   - サンプルビューア (T32.3.3.1): <dialog> を開き、PC は見開き・スマホは 1 ページ。右から左へめくる。
 *     クリック (左半分 = 次、右半分 = 前)・スワイプ・← → ・つまみ (range)・全画面・Esc で閉じる。
 *     最後のページが見えているあいだだけ、画像の下に販売先のボタンを出す。
 *     自動めくりと目次は作らない。
 *   - シェア: Web Share API。無いブラウザでは URL をコピーする。
 *   - 発売日時での切り替え: 販売先のリンク・文言・日付・「予告」の印を、現在時刻で替える (docs/domain.md §3.2)。
 *
 * イベントは document で受ける (「さらに作品を見る」で継ぎ足したカードにもそのまま効く)。
 * ページの数え方・めくる向きは logic.js、切り替えの計算は release.js (どちらも DOM に触らない。vitest で試験)。
 */

import { clampIndex, countText, isSpread, keyAction, pointerDirection, stepSize, visibleRange } from './logic';
import { isDue, nextDelay, parseRelease } from './release';

/* 見開きにするか: いまの画面で。 */
const spreadNow = () => isSpread( window.innerWidth, window.innerHeight );

const viewers = new WeakMap();

function getViewer( dialog ) {
	let viewer = viewers.get( dialog );
	if ( viewer ) {
		return viewer;
	}

	let pages = [];
	try {
		pages = JSON.parse( dialog.querySelector( '.doujin-profile-viewer__pages' ).textContent ) || [];
	} catch {
		pages = [];
	}

	const stage = dialog.querySelector( '[data-doujin-profile-viewer="stage"]' );
	const range = dialog.querySelector( '[data-doujin-profile-viewer="range"]' );
	const count = dialog.querySelector( '.doujin-profile-viewer__count' );
	const shops = dialog.querySelector( '.doujin-profile-viewer__shops' );
	const screen = dialog.querySelector( '.doujin-profile-viewer__screen' ); // 全画面にするのはこの箱 (dialog そのものはできない)。
	const fullscreenButton = dialog.querySelector( '[data-doujin-profile-viewer="fullscreen"]' );
	if ( ! document.fullscreenEnabled || ! screen.requestFullscreen ) {
		fullscreenButton.hidden = true;
	}

	viewer = {
		index: 0,
		atEnd: false, // 最後のページが見えているか。
		openedAt: 0,

		/* 表示を描き直す。index は見開きなら偶数にそろえる。 */
		render() {
			const { first, last, spread } = visibleRange( this.index, pages.length, spreadNow() );
			this.index = first;
			this.atEnd = last === pages.length - 1;

			stage.classList.toggle( 'is-spread', spread );
			stage.replaceChildren();
			for ( let i = first; i <= last; i++ ) {
				const img = document.createElement( 'img' );
				img.src = pages[ i ].src;
				if ( pages[ i ].srcset ) {
					img.srcset = pages[ i ].srcset;
					img.sizes = spread ? '50vw' : '100vw';
				}
				img.alt = pages[ i ].alt || `${ i + 1 } ページ`;
				img.draggable = false;
				stage.append( img );
			}

			if ( shops ) {
				// 選んでいるボタンを隠すと、キー操作の行き先が無くなるので、先につまみへ移す。
				if ( ! this.atEnd && shops.contains( document.activeElement ) ) {
					range.focus();
				}
				shops.hidden = ! this.atEnd;
			}
			range.value = String( first + 1 );
			count.value = countText( first, last, pages.length );
		},

		go( index ) {
			this.index = clampIndex( index, pages.length );
			this.render();
		},

		step( direction ) {
			this.go( this.index + direction * stepSize( spreadNow(), pages.length ) );
		},

		open() {
			this.index = 0;
			this.openedAt = performance.now();
			dialog.showModal();
			this.render();
		},

		close() {
			if ( document.fullscreenElement === screen ) {
				document.exitFullscreen();
			}
			dialog.close();
		},

		toggleFullscreen() {
			if ( document.fullscreenElement === screen ) {
				document.exitFullscreen();
			} else {
				screen.requestFullscreen().catch( () => {} );
			}
		},
	};

	/* 右から左なので、← が次、→ が前。 */
	dialog.addEventListener( 'keydown', ( event ) => {
		const action = keyAction( event.key );
		if ( ! action ) {
			return;
		}
		event.preventDefault();
		( { next: () => viewer.step( 1 ), prev: () => viewer.step( -1 ), first: () => viewer.go( 0 ), last: () => viewer.go( pages.length - 1 ) } )[ action ]();
	} );
	dialog.addEventListener( 'close', () => {
		if ( document.fullscreenElement === screen ) {
			document.exitFullscreen();
		}
		stage.replaceChildren();
	} );
	range.addEventListener( 'input', () => viewer.go( Number( range.value ) - 1 ) );

	/* 画像のクリック (左半分 = 次、右半分 = 前) とスワイプ (右へ = 次、左へ = 前)。 */
	let pointerStartX = null;
	stage.addEventListener( 'pointerdown', ( event ) => {
		pointerStartX = event.clientX;
	} );
	stage.addEventListener( 'pointerup', ( event ) => {
		if ( pointerStartX === null ) {
			return;
		}
		const dx = event.clientX - pointerStartX;
		pointerStartX = null;
		if ( performance.now() - viewer.openedAt < 400 ) {
			return; // パッケージ画像をダブルクリックした 2 回目で、めくらない。
		}
		const rect = stage.getBoundingClientRect();
		viewer.step( pointerDirection( dx, event.clientX, rect.left, rect.width ) );
	} );
	stage.addEventListener( 'pointercancel', () => {
		pointerStartX = null;
	} );

	window.addEventListener( 'resize', () => {
		if ( dialog.open ) {
			// 最後のページを見ていたなら、見開きと 1 ページが替わっても最後のページのまま (下のボタンも消えない)。
			viewer.go( viewer.atEnd ? pages.length - 1 : viewer.index );
		}
	} );

	viewers.set( dialog, viewer );
	return viewer;
}

async function share( button ) {
	const data = { title: button.dataset.title || document.title, url: button.dataset.url || location.href };
	if ( navigator.share ) {
		try {
			await navigator.share( data );
		} catch {
			/* 取り消し。 */
		}
		return;
	}
	if ( ! navigator.clipboard ) {
		return;
	}
	await navigator.clipboard.writeText( data.url );
	const label = button.textContent;
	button.textContent = 'URL をコピーしました';
	setTimeout( () => {
		button.textContent = label;
	}, 2000 );
}

/* 1 か所を発売後の形にする。発売日の表記なら文だけ、販売先ならその 1 行をまとめて。 */
function applyRelease( element, next, leaving ) {
	element.removeAttribute( 'data-doujin-profile-release' );
	if ( ! element.classList.contains( 'doujin-profile-shop' ) ) {
		element.textContent = next.date;
		return;
	}
	const link = element.querySelector( 'a' );
	if ( link && next.link ) {
		link.href = next.link.url;
		link.textContent = next.link.text;
		link.rel = next.link.rel;
		if ( next.link.sponsored ) {
			// 注記は、カードとビューアの両方にある。
			element.closest( '.doujin-profile-work-card' )?.querySelectorAll( '.doujin-profile-affiliate-note' ).forEach( ( note ) => note.removeAttribute( 'hidden' ) );
		}
	}
	const mark = element.querySelector( '.doujin-profile-shop__upcoming' );
	if ( mark && leaving ) {
		mark.style.visibility = 'hidden'; // 押している途中でボタンが動くと、押したことにならない。離してから消す。
		leaving.push( mark );
	} else {
		mark?.remove();
	}
	const date = element.querySelector( '.doujin-profile-shop__date' );
	if ( date ) {
		date.textContent = next.date;
	}
}

/* 発売日時を過ぎた所を替え、次の時刻に見直す。古い HTML がキャッシュから出ても、発売前から開いたままでも、古いリンクを残さない。 */
let releaseTimer = null;
let leaving = [];
function refreshReleases( event ) {
	const pressing = event?.type === 'pointerdown';
	if ( ! pressing ) {
		leaving.forEach( ( mark ) => mark.remove() );
		leaving = [];
	}
	const now = Date.now();
	const waiting = [];
	document.querySelectorAll( '[data-doujin-profile-release]' ).forEach( ( element ) => {
		const next = parseRelease( element.dataset.doujinProfileRelease );
		if ( isDue( next, now ) ) {
			applyRelease( element, next, pressing ? leaving : null );
		} else {
			waiting.push( next );
		}
	} );
	clearTimeout( releaseTimer );
	const delay = nextDelay( waiting, now );
	if ( delay !== null ) {
		releaseTimer = setTimeout( () => refreshReleases(), delay );
	}
}

document.addEventListener( 'click', ( event ) => {
	const control = event.target.closest( '[data-doujin-profile-viewer], [data-doujin-profile-share]' );
	if ( ! control ) {
		return;
	}
	if ( control.hasAttribute( 'data-doujin-profile-share' ) ) {
		share( control );
		return;
	}
	const action = control.dataset.doujinProfileViewer;
	if ( action === 'open' ) {
		const dialog = control.closest( '.doujin-profile-work-card' )?.querySelector( '.doujin-profile-viewer' );
		if ( dialog ) {
			getViewer( dialog ).open();
		}
		return;
	}
	const dialog = control.closest( '.doujin-profile-viewer' );
	if ( ! dialog || action === 'stage' || action === 'range' ) {
		return;
	}
	const viewer = getViewer( dialog );
	( { close: () => viewer.close(), fullscreen: () => viewer.toggleFullscreen(), next: () => viewer.step( 1 ), prev: () => viewer.step( -1 ) } )[ action ]?.();
} );

refreshReleases();
document.addEventListener( 'doujin-profile:appended', refreshReleases );
/* タイマーは、眠っていた PC や止められていたタブでは遅れる。戻ったときと、押そうとしたとき (中クリック・長押し・キー操作も) に見直す。 */
document.addEventListener( 'visibilitychange', refreshReleases );
window.addEventListener( 'pageshow', refreshReleases );
[ 'pointerdown', 'click', 'auxclick', 'contextmenu', 'focusin' ].forEach( ( type ) => document.addEventListener( type, refreshReleases, true ) );
