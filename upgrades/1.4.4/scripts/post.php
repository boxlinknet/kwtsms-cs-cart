<?php

/*
 * FILE:      upgrades/1.4.4/scripts/post.php
 * AUTHOR:    kwtSMS
 * WHAT:      Post-upgrade script of the kwtSMS 1.4.4 upgrade packages (1.4.3 / 1.4.2 / 1.4.0 -> 1.4.4 and the chained
 *            1.3.0 / 1.2.0 / 1.1.0 / 1.0.0 -> 1.4.4): the same chain as upgrades/1.4.3/scripts/post.php, then
 *            PostUpgrade144 (the reworded texts), then the add-on version 1.4.4.
 * WHY:       The Upgrade Center runs only the NEWEST post script of a chained package, so it must repeat the chain.
 *            A store keeps its stored texts on an upgrade, so the reworded ones are refreshed here; a text the
 *            merchant edited stays. A failed step leaves the older version, so the upload can be repeated.
 * USAGE:     Named in content/package.json under "scripts": {"post": "post.php"}; included by the Upgrade Center.
 * DEPENDS:   Tygh\Addons\Kwtsms\Upgrade\{PostUpgrade,PostUpgrade130,PostUpgrade140,PostUpgrade144} (copied with the
 *            package); for 1.0.0 the migration ../migrations/20261022130000_kwtsms_1_1_0.php (the package carries it).
 */

defined('BOOTSTRAP') or die('Access denied');

$kwtsms_from = function_exists('fn_get_addon_version')
    ? (string) fn_get_addon_version('kwtsms')
    : (string) db_get_field('SELECT version FROM ?:addons WHERE addon = ?s', 'kwtsms');
if ($kwtsms_from === '1.0.0' || $kwtsms_from === '1.1.0') {
    if ($kwtsms_from === '1.0.0' && !class_exists('Kwtsms110', false)) {
        require_once __DIR__ . '/../migrations/20261022130000_kwtsms_1_1_0.php';
    }
    \Tygh\Addons\Kwtsms\Upgrade\PostUpgrade::runReported($kwtsms_from);
}
if ($kwtsms_from === '1.0.0' || $kwtsms_from === '1.1.0' || $kwtsms_from === '1.2.0') {
    $kwtsms_130_ok = \Tygh\Addons\Kwtsms\Upgrade\PostUpgrade130::runReported($kwtsms_from);
}
$kwtsms_140_ok = false;
if (!isset($kwtsms_130_ok) || $kwtsms_130_ok !== false) {
    $kwtsms_140_ok = \Tygh\Addons\Kwtsms\Upgrade\PostUpgrade140::runReported($kwtsms_from);
}
// 1.4.4: the changed texts, then the version, only after the 1.4.0 step succeeded.
if ($kwtsms_140_ok === true && \Tygh\Addons\Kwtsms\Upgrade\PostUpgrade144::runReported()) {
    if (function_exists('fn_update_addon_version')) {
        fn_update_addon_version('kwtsms', '1.4.4');
    } else {
        db_query('UPDATE ?:addons SET version = ?s WHERE addon = ?s', '1.4.4', 'kwtsms');
    }
}
