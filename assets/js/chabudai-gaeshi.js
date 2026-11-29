/**
 * 管理バーの「ちゃぶ台返し」ボタンの演出
 *
 * ボタンを押すと、画面に見えている要素を「お皿」として放り上げ、回転させながら画面の下へ落とす。
 * 要素の位置は transform だけで動かすので、ページの中身（DOM・入力内容）は変わらない。
 * 「お皿を戻す」ボタンか Escape キーで元の位置に戻す。
 */
( function () {
	'use strict';

	const config = window.vkChabudaiGaeshi || {};
	const NODE_ID = config.nodeId || 'vk-chabudai-gaeshi';
	const ROOT_FLIPPED_CLASS = 'vk-chabudai-gaeshi-is-flipped';
	const UI_CLASS = 'vk-chabudai-gaeshi-ui';

	// お皿として選ばない要素.
	const EXCLUDE_SELECTOR = [
		'#wpadminbar',
		'.' + UI_CLASS,
		'script',
		'style',
		'link',
		'meta',
		'noscript',
		'template',
		'br',
	].join( ',' );

	// 1 回に飛ばすお皿の上限（多すぎると重くなる）.
	const MAX_PIECES = 160;
	// この面積の割合（画面に対する比）より大きい要素は、ちゃぶ台として残して中身を飛ばす.
	const MAX_PIECE_AREA_RATIO = 0.15;
	// 重力（px/秒^2）.
	const GRAVITY = 2600;
	// 落ちきらなくても演出を打ち切る時間（ミリ秒）.
	const MAX_DURATION = 4000;
	const RESTORE_DURATION = 600;

	let state = 'idle';
	let pieces = [];
	let animationId = 0;
	let restoreButton = null;
	let liveRegion = null;
	let previousFocus = null;

	/**
	 * 0 から 1 の乱数を min〜max の範囲に広げる
	 *
	 * @param {number} min 最小値。
	 * @param {number} max 最大値。
	 * @return {number} 範囲内の乱数。
	 */
	function random( min, max ) {
		return min + Math.random() * ( max - min );
	}

	/**
	 * 要素の矩形が画面に入っているか判定する
	 *
	 * @param {DOMRect} rect 要素の矩形。
	 * @return {boolean} 画面に一部でも見えていれば true。
	 */
	function isInViewport( rect ) {
		return (
			rect.width > 0 &&
			rect.height > 0 &&
			rect.bottom > 0 &&
			rect.right > 0 &&
			rect.top < window.innerHeight &&
			rect.left < window.innerWidth
		);
	}

	/**
	 * 子要素にインライン以外の要素があるか判定する
	 *
	 * @param {Element} element 調べる要素。
	 * @return {boolean} ブロックなどの子要素があれば true。
	 */
	function hasNonInlineChild( element ) {
		return Array.from( element.children ).some( ( child ) => {
			if ( child.matches( EXCLUDE_SELECTOR ) ) {
				return false;
			}
			return window.getComputedStyle( child ).display !== 'inline';
		} );
	}

	/**
	 * 画面に見えている要素から、飛ばすお皿を集める
	 *
	 * 大きな要素は中へ潜り、小さな要素か、それ以上分けられない要素をお皿にする。
	 * インライン要素は transform が効かないため選ばない（親のブロックごと飛ぶ）。
	 *
	 * @param {Element}   root    探し始める要素。
	 * @param {number}    maxArea お皿にする面積の上限。
	 * @param {Element[]} found   見つけたお皿を入れる配列。
	 * @return {Element[]} お皿の配列。
	 */
	function collectPieces( root, maxArea, found ) {
		for ( const element of root.children ) {
			if ( found.length >= MAX_PIECES ) {
				break;
			}
			if ( element.matches( EXCLUDE_SELECTOR ) ) {
				continue;
			}

			const style = window.getComputedStyle( element );
			if ( style.display === 'none' || style.visibility === 'hidden' ) {
				continue;
			}
			// display: contents は自分の箱を持たないので、子要素から探す.
			if ( style.display === 'contents' ) {
				collectPieces( element, maxArea, found );
				continue;
			}
			if ( style.display === 'inline' ) {
				continue;
			}

			const rect = element.getBoundingClientRect();
			// 子要素が float や position で外へ出ていると箱の大きさが 0 になるため、中から探す（管理画面の左メニューなど）.
			if ( rect.width === 0 || rect.height === 0 ) {
				collectPieces( element, maxArea, found );
				continue;
			}
			if ( ! isInViewport( rect ) ) {
				continue;
			}

			if ( rect.width * rect.height <= maxArea || ! hasNonInlineChild( element ) ) {
				found.push( element );
			} else {
				collectPieces( element, maxArea, found );
			}
		}
		return found;
	}

	/**
	 * お皿ごとの初速・回転を決めて、元の状態を記録する
	 *
	 * @param {Element} element お皿にする要素。
	 * @return {Object} 動きの状態。
	 */
	function createPiece( element ) {
		const rect = element.getBoundingClientRect();
		const centerX = rect.left + rect.width / 2;
		const centerY = rect.top + rect.height / 2;
		// 画面の中央から外側へ散らばるよう、横方向の初速を位置で偏らせる.
		const spread = ( centerX - window.innerWidth / 2 ) / window.innerWidth;
		const computedTransform = window.getComputedStyle( element ).transform;

		return {
			element,
			originalInlineTransform: element.style.transform,
			originalInlineTransition: element.style.transition,
			originalInlineWillChange: element.style.willChange,
			baseTransform: computedTransform === 'none' ? '' : computedTransform,
			centerY,
			// 回転すると横長の要素も縦に伸びるため、対角線の半分まで上に張り出す前提で落下を判定する.
			halfDiagonal: Math.hypot( rect.width, rect.height ) / 2,
			x: 0,
			y: 0,
			rotation: 0,
			velocityX: spread * 1400 + random( -300, 300 ),
			velocityY: -random( 700, 1300 ),
			velocityRotation: random( -720, 720 ),
			// 手前（画面の下）のお皿から先に浮き上がる.
			delay: ( 1 - Math.min( Math.max( centerY / window.innerHeight, 0 ), 1 ) ) * 150,
			done: false,
		};
	}

	/**
	 * お皿の現在位置を transform に反映する
	 *
	 * 演出の移動は元の transform の外側（画面の座標）にかけるため、先頭に書く。
	 *
	 * @param {Object} piece 動きの状態。
	 * @return {void}
	 */
	function applyTransform( piece ) {
		piece.element.style.transform =
			'translate(' + piece.x + 'px, ' + piece.y + 'px) rotate(' + piece.rotation + 'deg) ' + piece.baseTransform;
	}

	/**
	 * 読み上げ用の領域にメッセージを入れる
	 *
	 * @param {string} message 読み上げる文言。
	 * @return {void}
	 */
	function announce( message ) {
		if ( ! liveRegion ) {
			liveRegion = document.createElement( 'div' );
			liveRegion.className = UI_CLASS + ' vk-chabudai-gaeshi-live';
			liveRegion.setAttribute( 'role', 'status' );
			liveRegion.setAttribute( 'aria-live', 'polite' );
			document.body.appendChild( liveRegion );
		}
		liveRegion.textContent = message || '';
	}

	/**
	 * 「お皿を戻す」ボタンを表示する
	 *
	 * @return {void}
	 */
	function showRestoreButton() {
		if ( ! restoreButton ) {
			restoreButton = document.createElement( 'button' );
			restoreButton.type = 'button';
			restoreButton.className = UI_CLASS + ' vk-chabudai-gaeshi-restore';
			restoreButton.textContent = config.restoreLabel || 'Put the dishes back';
			restoreButton.addEventListener( 'click', restore );
			document.body.appendChild( restoreButton );
		}
		restoreButton.hidden = false;
		restoreButton.focus();
	}

	/**
	 * 演出を終えて、元に戻せる状態にする
	 *
	 * @return {void}
	 */
	function finishFlip() {
		animationId = 0;
		state = 'flipped';
		showRestoreButton();
		announce( config.flippedMessage );
	}

	/**
	 * 1 フレーム分、お皿を動かす
	 *
	 * @param {number} elapsed  演出の中で進んだ時間（ミリ秒）。
	 * @param {number} lastTime 前のフレームの時刻。
	 * @return {void}
	 */
	function runPhysics( elapsed, lastTime ) {
		animationId = window.requestAnimationFrame( ( now ) => {
			// タブを裏に回したときなどに、一気に飛ばないよう経過時間の上限を設ける.
			// 打ち切り判定も実時間ではなくこの経過時間で行う（描画が遅い環境で、落ちきる前に打ち切られて画面の途中に残るのを防ぐ）.
			const delta = Math.min( ( now - lastTime ) / 1000, 0.05 );
			elapsed += delta * 1000;
			let moving = false;

			// お皿を 1 枚ずつ動かす.
			pieces.forEach( ( piece ) => {
				if ( piece.done || elapsed < piece.delay ) {
					moving = moving || ! piece.done;
					return;
				}
				piece.velocityY += GRAVITY * delta;
				piece.x += piece.velocityX * delta;
				piece.y += piece.velocityY * delta;
				piece.rotation += piece.velocityRotation * delta;
				applyTransform( piece );

				// 画面の下まで落ちたら止める.
				if ( piece.centerY + piece.y - piece.halfDiagonal > window.innerHeight ) {
					piece.done = true;
				} else {
					moving = true;
				}
			} );

			if ( moving && elapsed < MAX_DURATION ) {
				runPhysics( elapsed, now );
			} else {
				finishFlip();
			}
		} );
	}

	/**
	 * 動きを減らす設定の環境向けに、お皿を消すだけの演出にする
	 *
	 * @return {void}
	 */
	function fadeOut() {
		pieces.forEach( ( piece ) => {
			piece.originalInlineOpacity = piece.element.style.opacity;
			piece.element.style.transition = 'opacity 200ms ease';
			piece.element.style.opacity = '0';
		} );
		window.setTimeout( finishFlip, 200 );
	}

	/**
	 * ちゃぶ台を返す
	 *
	 * @return {void}
	 */
	function flip() {
		const maxArea = window.innerWidth * window.innerHeight * MAX_PIECE_AREA_RATIO;
		const elements = collectPieces( document.body, maxArea, [] );
		if ( elements.length === 0 ) {
			return;
		}

		// 元の状態を記録してから、ページのスクロールを止める.
		state = 'flipping';
		previousFocus = document.activeElement;
		pieces = elements.map( createPiece );
		document.documentElement.classList.add( ROOT_FLIPPED_CLASS );

		if ( window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
			fadeOut();
			return;
		}

		pieces.forEach( ( piece ) => {
			piece.element.style.transition = 'none';
			piece.element.style.willChange = 'transform';
		} );
		runPhysics( 0, window.performance.now() );
	}

	/**
	 * お皿を元の位置に戻す
	 *
	 * @return {void}
	 */
	function restore() {
		if ( state !== 'flipped' && state !== 'flipping' ) {
			return;
		}
		if ( animationId ) {
			window.cancelAnimationFrame( animationId );
			animationId = 0;
		}
		state = 'restoring';
		if ( restoreButton ) {
			restoreButton.hidden = true;
		}

		// 元の transform へ向けて、アニメーションで戻す.
		const restoringPieces = pieces;
		restoringPieces.forEach( ( piece ) => {
			piece.element.style.transition =
				'transform ' + RESTORE_DURATION + 'ms cubic-bezier(0.22, 1, 0.36, 1), opacity ' + RESTORE_DURATION + 'ms ease';
			piece.element.style.transform = piece.originalInlineTransform;
			if ( 'originalInlineOpacity' in piece ) {
				piece.element.style.opacity = piece.originalInlineOpacity;
			}
		} );

		// 戻し終えたら、演出用に書き換えたインラインスタイルを元の値に戻す.
		window.setTimeout( () => {
			restoringPieces.forEach( ( piece ) => {
				piece.element.style.transition = piece.originalInlineTransition;
				piece.element.style.willChange = piece.originalInlineWillChange;
			} );
			pieces = [];
			state = 'idle';
			document.documentElement.classList.remove( ROOT_FLIPPED_CLASS );
			announce( config.restoredMessage );
			if ( previousFocus && typeof previousFocus.focus === 'function' && document.contains( previousFocus ) ) {
				previousFocus.focus();
			}
			previousFocus = null;
		}, RESTORE_DURATION );
	}

	// 管理バーのボタンで、返す・戻すを切り替える.
	document.addEventListener( 'click', ( event ) => {
		const trigger = event.target.closest( '#wp-admin-bar-' + NODE_ID + ' > .ab-item' );
		if ( ! trigger ) {
			return;
		}
		event.preventDefault();
		if ( state === 'idle' ) {
			flip();
		} else {
			restore();
		}
	} );

	// Escape キーで元に戻す.
	document.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'Escape' ) {
			restore();
		}
	} );
}() );
