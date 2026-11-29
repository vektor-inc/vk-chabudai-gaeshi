# VK Chabudai Gaeshi

WordPress の管理バーに「(╯°□°)╯︵ ┻━┻ ちゃぶ台返し」ボタンを追加するプラグインです。
押すと、表示中の画面の要素が回転しながら画面の下へ落ちていきます。

## 動作

- 動かすのは見た目（transform）だけです。ページの内容や入力中の文章は変わりません。
- 「お皿を戻す」ボタン、Escape キー、または管理バーのボタンをもう一度押すと元に戻ります。
- ボタンは管理バーを表示しているログインユーザーにだけ表示されます。
- OS の「視差効果を減らす」設定が有効な場合は、動かさずに消すだけの演出になります。
- 新しいバージョンを GitHub でリリースすると、管理画面に更新の通知が表示され、そのまま更新できます（[plugin-update-checker](https://github.com/YahnisElsts/plugin-update-checker) が最新の Release に添付された `vk-chabudai-gaeshi.zip` を取得します）。

## ボタンを使える権限を変える

初期値は `read`（ログインユーザー全員）です。

```php
add_filter(
	'vk_chabudai_gaeshi_capability',
	function () {
		return 'manage_options';
	}
);
```

## インストール

[Releases](https://github.com/vektor-inc/vk-chabudai-gaeshi/releases) から `vk-chabudai-gaeshi.zip` をダウンロードし、管理画面の「プラグイン > 新規追加 > プラグインのアップロード」からインストールしてください。

## 開発

```bash
npm install
composer install
echo '{ "port": 9300, "testsPort": 9301 }' > .wp-env.override.json # ポートは必要に応じて変更
npx wp-env start
npm run phpunit # PHPUnit
npm run phpcs   # コーディング規約のチェック
npm run dist    # 配布用 zip を dist/ に作る
```

## リリース

1. `vk-chabudai-gaeshi.php` の `Version` と `VK_CHABUDAI_GAESHI_VERSION`、`readme.txt` の `Stable tag` を新しいバージョンにそろえ、main にマージする
2. main のコミットに `1.2.3` 形式のタグ（先頭に `v` を付けない）を付けて push する
3. GitHub Actions（Release）が PHPUnit を実行して zip を作り、GitHub Release に添付する
