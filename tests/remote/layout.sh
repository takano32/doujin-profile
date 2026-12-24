#!/bin/sh
# さくらの $HOME/doujin-profile-test/ で動く: レイアウトの試験のページを組み立てる (tests/layout/)。
# 手元からは scripts/test.sh layout (同期 → これ → 結果を手元へ → 手元のブラウザで検査)。
#
# 結合試験が作った wp/ を wp-layout/ に写して使う (本番の WordPress・DB には触れない。本物の作品も使わない)。
set -eu
cd "$HOME/doujin-profile-test"
ROOT=$PWD; WP="$ROOT/wp-layout"; OUT="$ROOT/layout"
wp() { php -d memory_limit=512M -d display_errors=stderr "${WP_PHAR:-/usr/local/bin/wp-cli.phar}" "$@" --path="$WP" --url=https://ftsf.dp.test; }

[ ! -d integration.lock ] || { echo "結合試験が動いています。終わってから実行してください" >&2; exit 1; }
[ -d wp ] || { echo "wp/ がありません。先に scripts/test.sh integration を実行してください" >&2; exit 1; }
rm -rf "$WP" "$OUT"; mkdir -p "$OUT/html"
cp -R wp "$WP"
rm -rf "$WP/wp-content/mu-plugins/doujin-profile" "$WP/wp-content/themes/doujin-profile-tt5"
cp -R src/mu-plugins/. "$WP/wp-content/mu-plugins/"
cp -R src/themes/doujin-profile-tt5 "$WP/wp-content/themes/"
wp eval-file src/tests/layout/seed.php

php -r 'foreach ( json_decode( file_get_contents( $argv[1] ), true ) as $name => $path ) { echo $name, "\t", $path, "\n"; }' src/tests/layout/pages.json > "$OUT/pages.tsv"
while IFS="$(printf '\t')" read -r name path; do
	wp eval-file src/tests/layout/page.php "$path" > "$OUT/html/$name.html" < /dev/null &
done < "$OUT/pages.tsv"
wait
for f in "$OUT"/html/*.html; do
	grep -q '</html>' "$f" || { echo "[NG] 組み立てに失敗: $f"; exit 1; }
done
echo "== 組み立てたページ: $(ls "$OUT/html" | wc -l | tr -d ' ')"
