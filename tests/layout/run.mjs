/**
 * レイアウトの試験 (scripts/test.sh layout)。使い捨ての WordPress が組み立てたページを、手元の Chrome で開いて測る。
 *
 * 作品の画像は、名前と番号を書いた板に差し替える (「パッケージ画像 1」「サンプル 3 ページ目」)。題もあらすじも仮のもの
 * (tests/layout/seed.php) なので、作品の中身を見ずに、並びと大きさだけを確かめられる。外には何も取りに行かない。
 *
 * 検査の結果は [OK] / [NG] で出し、撮った画面は .out/shots/ に置く (版管理の外)。
 * 手元の機械に負担をかけないよう、ふだんは 3 つの画面 (pc・phone・landscape) だけを 1 つずつ。引数 all で全部 (公開の前に 1 回)。
 * Chrome は CHROME_PATH (既定 /usr/bin/google-chrome)。操作は @wordpress/scripts が連れてくる playwright-core。
 */

import { createRequire } from 'node:module';
import { existsSync, mkdirSync, readFileSync, rmSync } from 'node:fs';
import { dirname, extname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = dirname( fileURLToPath( import.meta.url ) );
const REPO = join( HERE, '../..' );
const OUT = join( HERE, '.out' );
const SHOTS = join( OUT, 'shots' );
const ORIGIN = 'https://ftsf.dp.test';
const { chromium } = createRequire( join( REPO, 'mu-plugins/doujin-profile/package.json' ) )( 'playwright-core' );
const pages = JSON.parse( readFileSync( join( HERE, 'pages.json' ), 'utf8' ) );
const TYPES = { '.css': 'text/css', '.js': 'text/javascript', '.woff2': 'font/woff2' };

const ALL_SCREENS = {
	pc: { viewport: { width: 1280, height: 800 } },
	window: { viewport: { width: 1024, height: 700 } },
	tablet: { viewport: { width: 820, height: 1180 }, hasTouch: true, isMobile: true },
	phone: { viewport: { width: 390, height: 780 }, hasTouch: true, isMobile: true },
	small: { viewport: { width: 320, height: 568 }, hasTouch: true, isMobile: true },
	landscape: { viewport: { width: 780, height: 360 }, hasTouch: true, isMobile: true },
};

const SCREENS = process.argv.includes( 'all' ) ? ALL_SCREENS : { pc: ALL_SCREENS.pc, phone: ALL_SCREENS.phone, landscape: ALL_SCREENS.landscape };

let failed = 0;
function check( ok, text, detail = '' ) {
	failed += ok ? 0 : 1;
	console.log( `[${ ok ? 'OK' : 'NG' }] ${ text }${ ok || ! detail ? '' : `: ${ typeof detail === 'string' ? detail : JSON.stringify( detail ) }` }` );
}

/* 画像の代わりの板。名前から、何の画像かを書く。 */
function board( path ) {
	const [ , kind, a, b ] = path.match( /(cover|page|icon)-?(\d+)?-?(\d+)?\.png$/ ) || [];
	const [ width, height, text, hue ] = {
		cover: [ 560, 420, `パッケージ画像 ${ a }`, 210 ],
		page: [ 1000, 1414, `サンプル ${ b } ページ目`, 130 ],
		icon: [ 512, 512, 'アイコン', 30 ],
	}[ kind ] || [ 100, 100, '画像', 0 ];
	return `<svg xmlns="http://www.w3.org/2000/svg" width="${ width }" height="${ height }" viewBox="0 0 ${ width } ${ height }"><rect width="100%" height="100%" fill="hsl(${ hue } 45% 82%)"/><rect x="6" y="6" width="${ width - 12 }" height="${ height - 12 }" fill="none" stroke="hsl(${ hue } 45% 35%)" stroke-width="12"/><text x="50%" y="50%" text-anchor="middle" font-family="sans-serif" font-weight="700" font-size="${ width / 12 }" fill="hsl(${ hue } 45% 25%)">${ text }</text></svg>`;
}

async function answer( route ) {
	const url = new URL( route.request().url() );
	if ( url.origin !== ORIGIN ) {
		return route.abort();
	}
	if ( route.request().resourceType() === 'image' ) {
		return route.fulfill( { contentType: 'image/svg+xml', body: board( url.pathname ) } );
	}
	const path = decodeURIComponent( url.pathname + url.search );
	const name = Object.keys( pages ).find( ( key ) => pages[ key ] === path );
	if ( name ) {
		return route.fulfill( { contentType: 'text/html; charset=utf-8', body: readFileSync( join( OUT, 'html', `${ name }.html` ), 'utf8' ) } );
	}
	const own = url.pathname.match( /^\/wp-content\/(mu-plugins|themes)\/(doujin-profile.*)$/ );
	const file = own ? join( REPO, own[ 1 ], own[ 2 ] ) : join( OUT, 'static', url.pathname );
	return existsSync( file ) ? route.fulfill( { path: file, contentType: TYPES[ extname( file ) ] } ) : route.fulfill( { status: 404, body: '' } );
}

const browser = await chromium.launch( { executablePath: process.env.CHROME_PATH || '/usr/bin/google-chrome', args: [ '--no-sandbox' ] } );

/* ページを開く。年齢確認は済みにする。 */
async function open( screen, name ) {
	const context = await browser.newContext( SCREENS[ screen ] );
	await context.addInitScript( () => localStorage.setItem( 'doujin_profile_age_ok_v1', 'yes' ) );
	const page = await context.newPage();
	page.problems = [];
	page.on( 'pageerror', ( error ) => page.problems.push( error.message ) );
	await page.route( '**/*', answer );
	await page.goto( ORIGIN + pages[ name ] );
	await page.evaluate( () => document.fonts.ready );
	return page;
}

const shot = ( page, name, options = {} ) => page.screenshot( { path: join( SHOTS, `${ name }.png` ), ...options } );

/* 開いているビューアの、部品の位置。 */
const measureViewer = () => {
	const box = ( element ) => ( ( { left, top, right, bottom, width, height } ) => ( { left, top, right, bottom, width, height } ) )( element.getBoundingClientRect() );
	const dialog = document.querySelector( '.doujin-profile-viewer[open]' );
	const shops = dialog.querySelector( '.doujin-profile-viewer__shops' );
	return {
		count: dialog.querySelector( 'output' ).value,
		images: [ ...dialog.querySelectorAll( '.doujin-profile-viewer__stage img' ) ].map( box ),
		shops: shops.hidden ? null : box( shops ),
		links: [ ...shops.querySelectorAll( 'a' ) ].map( ( link ) => ( { text: link.innerText, ...box( link ) } ) ),
		note: ( ( note ) => note && box( note ) )( shops.querySelector( '.doujin-profile-affiliate-note' ) ),
		bar: box( dialog.querySelector( '.doujin-profile-viewer__bar' ) ),
		nav: box( dialog.querySelector( '.doujin-profile-viewer__nav' ) ),
		screen: [ window.innerWidth, window.innerHeight ],
	};
};
const overlaps = ( a, b ) => a.left < b.right - 1 && b.left < a.right - 1 && a.top < b.bottom - 1 && b.top < a.bottom - 1;

/* どのページも、どの画面の幅でも、横にはみ出さない。画面のスクリプトの誤りも無い。 */
async function checkPage( name ) {
	const page = await open( 'pc', name );
	for ( const screen of Object.keys( SCREENS ) ) {
		await page.setViewportSize( SCREENS[ screen ].viewport );
		const over = await page.evaluate( ( width ) => document.documentElement.scrollWidth - width, SCREENS[ screen ].viewport.width );
		check( over <= 0 && ! page.problems.length, `${ screen } / ${ name }: 横にはみ出さず、誤りも無い`, { over, problems: page.problems } );
		if ( [ 'pc', 'phone' ].includes( screen ) ) {
			await shot( page, `${ screen }-${ name }`, { fullPage: true } );
		}
	}
	await page.context().close();
}

/* 一覧の、サンプルの入口 (仕様 v0.2.0 の 1)。 */
async function checkEntry( screen ) {
	const page = await open( screen, 'top' );
	const cards = await page.evaluate( () =>
		[ ...document.querySelectorAll( '.doujin-profile-work-card' ) ].map( ( card ) => {
			const button = card.querySelector( '.doujin-profile-work-card__sample' );
			const title = card.querySelector( '.doujin-profile-work-card__title' ).innerText;
			if ( ! button ) {
				return { title, link: !! card.querySelector( 'figure a' ), action: card.querySelector( '.doujin-profile-work-card__actions' ).innerText };
			}
			// 画像が画面より高いこともあるので、見る点ごとに画面の中へ動かす。
			const img = button.querySelector( 'img' );
			const corners = [ [ 0.02, 0.02 ], [ 0.98, 0.02 ], [ 0.02, 0.98 ], [ 0.98, 0.98 ], [ 0.5, 0.5 ] ].map( ( [ x, y ] ) => {
				window.scrollBy( 0, img.getBoundingClientRect().top + img.getBoundingClientRect().height * y - window.innerHeight / 2 );
				const at = img.getBoundingClientRect();
				return document.elementFromPoint( at.left + at.width * x, at.top + at.height * y )?.closest( 'button' ) === button;
			} );
			const [ outer, image, label ] = [ button, img, button.querySelector( 'span' ) ].map( ( element ) => element.getBoundingClientRect() );
			return {
				title,
				whole: corners.every( Boolean ) && Math.abs( outer.width - image.width ) < 2 && Math.abs( outer.height - image.height ) < 2,
				inside: label.left >= image.left && label.right <= image.right && label.top >= image.top && label.bottom <= image.bottom,
				visible: getComputedStyle( button.querySelector( 'span' ) ).opacity === '1' && label.height >= 24,
				ratio: ( label.width * label.height ) / ( image.width * image.height ),
			};
		} )
	);
	const entries = cards.filter( ( card ) => 'whole' in card );
	check( entries.length === 4 && entries.every( ( card ) => card.whole ), `${ screen }: パッケージ画像の全体が、サンプルの入口`, cards );
	check( entries.every( ( card ) => card.inside && card.visible ), `${ screen }: 「サンプルを見る」が、最初から画像の中に見えている`, entries );
	check( entries.every( ( card ) => card.ratio < 0.12 ), `${ screen }: 案内が画像を隠しすぎない (面積の 12% まで)`, entries );
	check( cards.find( ( card ) => /作品 4/.test( card.title ) )?.link === true, `${ screen }: サンプルの無い作品の画像は、作品のページへ` );
	check( /サンプルを見る/.test( cards.find( ( card ) => /作品 5/.test( card.title ) )?.action ), `${ screen }: パッケージ画像の無い作品は、ボタンが入口` );
	await page.context().close();
}

/* 最後のページの下のボタン (仕様 v0.2.0 の 2)。 */
async function checkLastPage( screen, name ) {
	const page = await open( screen, name );
	await page.locator( '[data-doujin-profile-viewer="open"]' ).first().click();
	await page.waitForTimeout( 200 );
	const first = await page.evaluate( measureViewer );
	await page.keyboard.press( 'End' );
	await page.waitForTimeout( 600 );
	const last = await page.evaluate( measureViewer );
	await shot( page, `${ screen }-viewer-last-${ name }` );
	const label = `${ screen } / ${ name } (${ last.count })`;
	const [ width, height ] = last.screen;

	if ( name !== 'work-one-page' && first.count !== last.count ) {
		check( ! first.shops, `${ label }: 最後のページまでは、ボタンを出さない`, first );
	}
	check( !! last.shops && last.links.length > 0, `${ label }: 「次へ」を押さなくても、最後のページにボタンが出ている`, last );
	if ( last.shops ) {
		check( ! last.images.some( ( image ) => overlaps( image, last.shops ) ), `${ label }: 最後の画像を隠さない`, last );
		check( last.shops.top >= last.bar.bottom - 1 && last.shops.bottom <= last.nav.top + 1 && last.shops.left >= 0 && last.shops.right <= width + 1, `${ label }: ボタンの欄が、画面の中に収まる`, last );
		check( last.links[ 0 ].bottom <= last.shops.bottom && last.links[ 0 ].height >= 40, `${ label }: 指で押せる大きさのボタンが見えている`, last.links );
		check( !! last.note && last.note.height > 0 && last.note.bottom <= last.shops.bottom + 1, `${ label }: アフィリエイトの注記が切れない`, last );
		const below = last.images.every( ( image ) => last.shops.top >= image.bottom - 1 );
		check( below || height <= 500, `${ label }: ボタンは画像の下 (高さの無い画面だけ横)`, last );
		const least = name === 'work-upcoming' ? 0.35 : 0.55; // 発売日の違う販売先が 3 つの見本だけは、欄が高くなる。
		check( last.images[ 0 ].height >= height * least, `${ label }: 最後の画像が、読める大きさで残る (画面の高さの ${ Math.round( least * 100 ) }% から)`, last );
	}
	await page.context().close();
}

/* ビューアの操作で、読んでいる人が迷子にならない。 */
async function checkViewerBehaviour() {
	const state = ( page ) => page.evaluate( () => {
		const dialog = document.querySelector( '.doujin-profile-viewer[open]' );
		return dialog && { count: dialog.querySelector( 'output' ).value, shops: ! dialog.querySelector( '.doujin-profile-viewer__shops' ).hidden, inside: dialog.contains( document.activeElement ) };
	} );
	const start = async ( screen, name = 'work-released' ) => {
		const page = await open( screen, name );
		await page.locator( '[data-doujin-profile-viewer="open"]' ).first().click();
		await page.waitForTimeout( 500 );
		return page;
	};

	let page = await start( 'pc' );
	await page.keyboard.press( 'End' );
	await page.waitForTimeout( 500 );
	await page.locator( '.doujin-profile-viewer[open] .doujin-profile-viewer__shops a' ).first().focus();
	await page.keyboard.press( 'ArrowRight' );
	const back = await state( page );
	await page.keyboard.press( 'ArrowLeft' );
	const again = await state( page );
	check( back.inside && ! back.shops && again.shops, '最後のページのボタンを選んだまま戻っても、キーでめくれる', [ back, again ] );
	await page.locator( '[data-doujin-profile-viewer="fullscreen"]' ).click();
	await page.waitForTimeout( 500 );
	check( await page.evaluate( () => !! document.fullscreenElement ), '全画面にできる' );
	await page.context().close();

	page = await start( 'landscape' );
	await page.keyboard.press( 'End' );
	await page.setViewportSize( SCREENS.phone.viewport );
	await page.waitForTimeout( 300 );
	const upright = await state( page );
	check( upright.count === '4 / 4' && upright.shops, '最後のページでスマホを縦にしても、最後のページのまま', upright );
	await page.context().close();

	page = await open( 'pc', 'top' );
	const cover = await page.locator( '.doujin-profile-work-card__sample' ).nth( 1 );
	await cover.scrollIntoViewIfNeeded();
	const box = await cover.boundingBox();
	await page.mouse.dblclick( box.x + 40, box.y + 200 );
	await page.waitForTimeout( 300 );
	const doubled = await state( page );
	check( doubled?.count.startsWith( '1' ), 'パッケージ画像をダブルクリックしても、1 ページ目から', doubled );
	await page.context().close();

	// 時計が止まっていたタブで、発売日時を過ぎてから押す。
	page = await start( 'pc', 'work-upcoming' );
	await page.keyboard.press( 'End' );
	await page.waitForTimeout( 600 );
	const link = page.locator( '.doujin-profile-viewer[open] .doujin-profile-link--dlsite a' );
	const before = await link.getAttribute( 'href' );
	await page.evaluate( () => {
		Date.now = () => Date.parse( '2099-12-25T09:00:00+09:00' );
		window.pressed = [];
		document.addEventListener( 'click', ( event ) => {
			const target = event.target.closest( 'a' );
			if ( target ) {
				window.pressed.push( target.href );
				event.preventDefault();
			}
		} );
	} );
	await link.click( { delay: 100 } );
	const pressed = await page.evaluate( () => window.pressed );
	check( /announce/.test( before ) && pressed.length === 1 && /dlaf\.jp/.test( pressed[ 0 ] ), '発売日時を過ぎてから押すと、発売後のリンクへ進む', { before, pressed } );
	await page.context().close();

	// 長い文言のボタンがあっても、横向きのスマホで画像が潰れない。
	page = await start( 'landscape' );
	await page.evaluate( () => ( document.querySelector( '.doujin-profile-viewer[open] .doujin-profile-viewer__shops a' ).textContent = 'とても長い文言のボタンを持ち主が入れたときの見本'.repeat( 3 ) ) );
	await page.keyboard.press( 'End' );
	await page.waitForTimeout( 500 );
	const long = await page.evaluate( measureViewer );
	check( long.images.every( ( image ) => image.width >= 120 ) && long.shops.right <= 781, '長い文言のボタンがあっても、横向きの画像が潰れない', long );
	await page.context().close();
}

/* ヘッダの検索欄。 */
async function checkSearch( screen, siteName ) {
	const page = await open( screen, 'top' );
	if ( siteName ) {
		await page.evaluate( ( text ) => ( document.querySelector( 'header .wp-block-site-title a' ).textContent = text ), siteName );
	}
	const label = `${ screen }${ siteName ? ' (長いサークル名)' : '' }`;
	const { width } = SCREENS[ screen ].viewport; // スマホの window.innerWidth は、はみ出した分だけ広がるので使わない。
	const header = () => page.evaluate( () => {
		const [ title, all ] = [ 'header .wp-block-site-title', 'header' ].map( ( selector ) => document.querySelector( selector ).getBoundingClientRect() );
		return [ title.width, all.height, document.documentElement.scrollWidth ].map( Math.round ).join( ' / ' );
	} );
	const before = await header();
	await page.locator( '.doujin-profile-header-search button' ).click();
	await page.waitForTimeout( 400 );
	const state = await page.evaluate( () => {
		const { left, right } = document.querySelector( '.doujin-profile-header-search input' ).getBoundingClientRect();
		return { left, right, focused: document.activeElement.matches( 'input' ) };
	} );
	await shot( page, `${ screen }-search-open${ siteName ? '-long' : '' }` );
	check( state.focused && state.right - state.left >= 140 && state.left >= 0 && state.right <= width, `${ label }: 虫めがねを押すと検索欄が開き、画面に収まる`, state );
	const during = await header();
	check( during === before, `${ label }: 検索欄を開いても、ヘッダが動かない (名前の幅 / 高さ / 全体の幅)`, [ before, during ] );

	// 開いたままメニューを押しても、1 回で効く。
	const burger = page.locator( 'header .wp-block-navigation__responsive-container-open' );
	if ( await burger.isVisible() ) {
		await burger.click( { delay: 120 } );
		await page.waitForTimeout( 300 );
		check( await page.evaluate( () => !! document.querySelector( 'header .is-menu-open' ) ), `${ label }: 検索欄を開いたままでも、メニューが 1 回で開く` );
	} else {
		await page.locator( 'header .wp-block-navigation a' ).nth( 1 ).click( { delay: 120 } );
		await page.waitForTimeout( 200 );
		check( page.url().endsWith( '#shops' ), `${ label }: 検索欄を開いたままでも、メニューが 1 回で効く`, page.url() );
	}
	await page.context().close();

	if ( ! siteName ) {
		const other = await open( screen, 'top' );
		await other.locator( '.doujin-profile-header-search button' ).click();
		await other.waitForTimeout( 400 );
		await other.keyboard.type( '見本' );
		await Promise.all( [ other.waitForURL( /\?s=/ ), other.keyboard.press( 'Enter' ) ] );
		check( decodeURIComponent( other.url() ).endsWith( '/?s=見本' ), `${ label }: 検索できる`, other.url() );
		await other.context().close();
	}
}

/* 一覧のページは、1 作品にカード 1 枚。 */
async function checkLists() {
	for ( const [ name, expected ] of Object.entries( { artist: 4, search: 7, 'search-none': 0 } ) ) {
		const page = await open( 'pc', name );
		const found = await page.evaluate( () => [ document.querySelectorAll( 'main .doujin-profile-work-card' ).length, document.querySelectorAll( 'main .wp-block-query .wp-block-post-title' ).length ] );
		check( found[ 0 ] === expected && found[ 1 ] === 0, `${ name }: 作品カード ${ expected } 枚だけ`, found );
		await page.context().close();
	}
}

rmSync( SHOTS, { recursive: true, force: true } );
mkdirSync( SHOTS, { recursive: true } );
try {
	const jobs = [
		...Object.keys( pages ).map( ( name ) => () => checkPage( name ) ),
		...Object.keys( SCREENS ).flatMap( ( screen ) => [
			() => checkEntry( screen ),
			...[ 'work-released', 'work-upcoming', 'work-one-page' ].map( ( name ) => () => checkLastPage( screen, name ) ),
			() => checkSearch( screen ),
			() => checkSearch( screen, 'とても長い名前の同人サークル「夜明けの図書館と猫」' ),
		] ),
		checkViewerBehaviour,
		checkLists,
	];
	for ( const job of jobs ) {
		await job();
	}
} finally {
	await browser.close();
}
console.log( `== レイアウトの試験: NG ${ failed } 件。画面は ${ SHOTS }` );
process.exitCode = failed ? 1 : 0;
