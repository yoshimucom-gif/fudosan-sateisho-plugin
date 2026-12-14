<?php
/**
 * Contact Form 7 の問い合わせを Chatwork へ流す
 *
 * 査定書の受付と同じトークン・同じルーム設定を使う。送信そのものは
 * fss_chatwork_post() に任せる（通知が失敗しても問い合わせは成立させる）。
 *
 * ★対象フォームは設定画面で指定する（カンマ区切りのフォームID）。
 *   空欄なら1件も送らない。全フォームを既定にすると、別のフォームを
 *   足したときに知らないうちに通知が増えるため。
 */

if (!defined('ABSPATH')) exit;

/** 通知するフォームIDの一覧 */
function fss_cf7_target_ids() {
    $raw = (string) fss_opt('cf7_forms', '');
    $ids = array();
    foreach (preg_split('/[^0-9]+/', $raw) as $n) {
        if ($n !== '') $ids[] = (int) $n;
    }
    return array_values(array_unique($ids));
}

/**
 * 投稿本文を組み立てる。
 * 査定書の通知と同じ形（1行目に発信元、ラベルと値は同じ行、URLは別の行）。
 */
function fss_cf7_body($form, $posted, $page_url) {
    $sep = str_repeat('-', 62);

    $lines = array();
    if (fss_opt('chatwork_toall', '') === '1') {
        $lines[] = '[toall]';
        $lines[] = $sep;
    }
    $lines[] = '【' . $form->title() . '】問い合わせが届きました';
    $lines[] = '受付日時：' . current_time('Y-m-d H:i');
    $lines[] = $sep;

    // 画面に出ている順でそのまま並べる。
    // 出さないもの: CF7の制御用フィールド（_ 始まり）と、同意チェック（acceptance 系）。
    // 同意は「1」としか入らず、通知に並べても読む人の役に立たない。
    $skip = apply_filters('fss_cf7_skip_fields', array('acceptance'));
    foreach ($posted as $key => $val) {
        if ($key === '' || $key[0] === '_') continue;
        $skipped = false;
        foreach ($skip as $pre) { if (strpos($key, $pre) === 0) { $skipped = true; break; } }
        if ($skipped) continue;
        if (is_array($val)) $val = implode('／', $val);
        $val = trim((string) $val);
        if ($val === '') continue;
        $lines[] = fss_cf7_label($key) . '：' . $val;
    }

    if ($page_url !== '') {
        $lines[] = $sep;
        $lines[] = '送信されたページ';
        $lines[] = $page_url;
    }
    return implode("\n", $lines);
}

/** フィールド名を日本語の見出しにする。表に無いものはそのまま出す */
function fss_cf7_label($key) {
    $map = array(
        'area'       => 'ご希望の市区町村',
        'company'    => '会社名',
        'your-name'  => 'ご担当者名',
        'your-email' => 'メールアドレス',
        'your-tel'   => '電話番号',
        'status'     => '現在の売却集客の状況',
        'message'    => 'お問い合わせ内容',
        'your-subject' => '件名',
        'your-message' => 'お問い合わせ内容',
    );
    $map = apply_filters('fss_cf7_labels', $map);
    return isset($map[$key]) ? $map[$key] : $key;
}

/**
 * CF7がメールを送り終えたところで流す。
 * mail_failed ではなく mail_sent を使う（迷惑メール対策で弾かれた分まで
 * 通知すると、同じ問い合わせが二重に見える）。
 */
add_action('wpcf7_mail_sent', function ($form) {
    if (!function_exists('fss_chatwork_post')) return;

    $ids = fss_cf7_target_ids();
    if (!$ids || !in_array((int) $form->id(), $ids, true)) return;

    $sub = class_exists('WPCF7_Submission') ? WPCF7_Submission::get_instance() : null;
    if (!$sub) return;

    $posted = $sub->get_posted_data();

    // 送信されたページ。フォームが置かれている投稿IDから作る（CF7が持つ url は
    // 送信の仕方によって空になることがあるので、そちらは控えとして使う）。
    $page_url = '';
    $pid = isset($_POST['_wpcf7_container_post']) ? (int) $_POST['_wpcf7_container_post'] : 0;
    if ($pid > 0) {
        $link = get_permalink($pid);
        if (is_string($link)) $page_url = $link;
    }
    if ($page_url === '') {
        $meta = $sub->get_meta('url');
        if (is_string($meta)) $page_url = $meta;
    }

    list($ok, $err) = fss_chatwork_post(fss_cf7_body($form, $posted, $page_url));
    if ($ok) {
        delete_option('fss_chatwork_last_error');
    } else {
        update_option('fss_chatwork_last_error',
            '[CF7 ' . $form->id() . '] ' . $err, false);
    }
}, 20);
