#!/bin/sh
# 試験の入口 (T54)。JS は手元 (node)、PHP はターゲット (既定はさくら) の $HOME/doujin-profile-test/ で動かす。
# さくらは本番と同じ PHP・OS・拡張なので、PHP の試験はそこで行う (ユーザ裁定 2026-11-05「docker 使わずにリモートホストでテスト」)。
#
#   scripts/test.sh                 すべて: js → php (lint + 単体) → integration → layout
#   scripts/test.sh js              JS の単体試験 (vitest。手元の node)
#   scripts/test.sh php             さくらに同期して php -l と PHPUnit (単体。WordPress は読まない)
#   scripts/test.sh lint            php -l だけ
#   scripts/test.sh integration     さくらの使い捨ての WordPress (SQLite) に本体を入れて結合試験 (tests/integration/)
#   scripts/test.sh layout [all]    レイアウト: 見本の作品でページを組み立て、手元の Chrome で測る・撮る (tests/layout/。画像は板に差し替える)。
#                                   さくらに Chrome は無いので、これだけは手元。ふだんは 3 つの画面、all で全部 (公開の前に 1 回)
#   scripts/test.sh sync            同期だけ
#   DP_TARGET=sakura scripts/test.sh php   ターゲットの指定 (既定は scripts/targets/default)
#
# 約束 (docs/environment.md §10):
#   - ターゲットで触るのは $HOME/doujin-profile-test/ だけ。WordPress の設置先 (WP_PATH) には触れず、本番の DB も読まない
#   - 同期は rsync --delete だが、宛先は $HOME/doujin-profile-test/src/ の中だけ (配備の deploy.sh とは別物)
#   - PHPUnit は phar (tests/tools/phpunit-9.6.phar。無ければ手元で取ってくる。.gitignore 済み) を一緒に送る。composer は使わない
#   - 本番の WordPress には何も読み込ませない (配備済みの本体と二重に読まれるため)
set -eu
. "$(dirname "$0")/lib.sh"
cd "$DP_ROOT"

REMOTE_DIR='doujin-profile-test'   # ターゲットの $HOME からの相対
PHPUNIT_URL='https://phar.phpunit.de/phpunit-9.6.phar'   # PHP 8.0 と 8.3 の両方で動く版
PHPUNIT_PHAR="$DP_ROOT/tests/tools/phpunit-9.6.phar"

usage() {
	echo "使い方: scripts/test.sh [all|js|php|lint|integration|layout|sync]" >&2
	exit 1
}

run_js() {
	echo "== JS の単体試験 (手元): mu-plugins/doujin-profile で npm test"
	( cd mu-plugins/doujin-profile && npm test )
}

sync_remote() {
	if [ ! -f "$PHPUNIT_PHAR" ]; then
		echo "== PHPUnit の phar を取ってくる: $PHPUNIT_URL"
		mkdir -p "$(dirname "$PHPUNIT_PHAR")"
		curl -fsSL -o "$PHPUNIT_PHAR" "$PHPUNIT_URL"
	fi
	echo "== 同期 [$DP_TARGET]: → $SSH_TARGET:~/$REMOTE_DIR/src/"
	dp_remote "mkdir -p \"\$HOME/$REMOTE_DIR/src\""
	# 送るのは PHP・ビルド・テーマ・試験・交換形式の見本。JS のソースとビルドの道具は送らない (サーバに node は無い)
	rsync -rlt --delete -e "$DP_SSH" \
		--exclude='.DS_Store' --exclude='node_modules/' --exclude='*.map' \
		--exclude='/mu-plugins/doujin-profile/src/' --exclude='/mu-plugins/doujin-profile/package.json' \
		--exclude='/mu-plugins/doujin-profile/package-lock.json' --exclude='/mu-plugins/doujin-profile/webpack.config.js' \
		--exclude='/tests/tools/' --exclude='/tests/integration/.wp/' --exclude='/tests/layout/.out/' \
		mu-plugins themes tests data \
		"$SSH_TARGET:$REMOTE_DIR/src/"
	rsync -lt -e "$DP_SSH" "$PHPUNIT_PHAR" "$SSH_TARGET:$REMOTE_DIR/phpunit.phar"
}

run_remote() {
	dp_remote "sh \"\$HOME/$REMOTE_DIR/src/tests/remote/$1\" ${2:-}"
}

# 結合試験は本番と同じ版の WordPress で行う (本番の版を読むだけ。書かない)
run_integration() {
	version=$(dp_remote 'wp core version' | tail -1 | tr -d '\r')
	echo "== 結合試験 [$DP_TARGET]: 本番の WordPress は $version"
	run_remote integration.sh "$version"
}

# 結合試験が作った WordPress を使うので、先に integration が要る。静的なファイル (CSS・JS・書体) も試験の WordPress から取る
run_layout() {
	echo "== レイアウトの試験 [$DP_TARGET で組み立て、手元の Chrome で検査]"
	run_remote layout.sh
	out=tests/layout/.out
	mkdir -p "$out/static"
	rsync -a --delete -e "$DP_SSH" "$SSH_TARGET:$REMOTE_DIR/layout/html/" "$out/html/"
	# ページが指しているファイル (コアと親テーマの CSS・JS・書体) だけを取る
	grep -ohE '/wp-(includes|content/themes/twentytwentyfive)/[A-Za-z0-9_./-]+\.(css|js|woff2)' "$out"/html/*.html | sort -u > "$out/static.txt"
	rsync -a --files-from="$out/static.txt" -e "$DP_SSH" "$SSH_TARGET:$REMOTE_DIR/wp-layout/" "$out/static/"
	nice node tests/layout/run.mjs ${1:-}
}

what=${1:-all}
case "$what" in
	all)
		run_js
		sync_remote
		run_remote php.sh all
		run_integration
		run_layout all
		;;
	js) run_js ;;
	php) sync_remote; run_remote php.sh all ;;
	lint) sync_remote; run_remote php.sh lint ;;
	integration) sync_remote; run_integration ;;
	layout) sync_remote; run_layout "${2:-}" ;;
	sync) sync_remote ;;
	*) usage ;;
esac
