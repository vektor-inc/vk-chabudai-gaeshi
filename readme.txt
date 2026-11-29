=== VK Chabudai Gaeshi ===
Contributors: vektor-inc,kurudrive
Tags: admin bar,fun,animation
Requires at least: 6.3
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 0.2.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

管理バーに「ちゃぶ台返し」ボタンを追加します。

== Description ==

管理バーの「(╯°□°)╯︵ ┻━┻ ちゃぶ台返し」を押すと、表示中の画面の要素がひっくり返って、回転しながら画面の下へ落ちていきます。

* 動かすのは見た目だけです。ページの内容や入力中の文章は変わりません。
* 「お皿を戻す」ボタン、Escape キー、または管理バーのボタンをもう一度押すと元に戻ります。
* ボタンは管理バーを表示しているログインユーザーにだけ表示されます。サイトの訪問者には表示されません。
* OS の「視差効果を減らす」設定が有効な場合は、動かさずに消すだけの演出になります。

新しいバージョンを GitHub でリリースすると、管理画面に更新の通知が表示され、そのまま更新できます。

ボタンを使える権限は、`vk_chabudai_gaeshi_capability` フィルターで変更できます（初期値は `read`）。

`
add_filter(
	'vk_chabudai_gaeshi_capability',
	function () {
		return 'manage_options';
	}
);
`

== Changelog ==

= 0.2.0 =
* [ 機能追加 ] 管理画面からの自動更新に対応

= 0.1.0 =
* [ 機能追加 ] 管理バーにちゃぶ台返しボタンを追加
