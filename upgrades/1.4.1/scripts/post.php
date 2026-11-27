<?php

/*
 * FILE:      upgrades/1.4.1/scripts/post.php
 * CREATED:   2026-11-27 05:48 +03
 * TASK:      596
 * AUTHOR:    kwtSMS
 * WHAT:      Post-upgrade script of the kwtSMS 1.4.1 upgrade packages (1.4.0 -> 1.4.1 and the chained 1.3.0 / 1.2.0 /
 *            1.1.0 / 1.0.0 -> 1.4.1): the same chain as upgrades/1.4.0/scripts/post.php (from 1.0.0 the 1.1.0
 *            migration file first; the 1.2.0, 1.3.0 and 1.4.0 content steps as the stored version needs), then the
 *            add-on version 1.4.1.
 * WHY:       The Upgrade Center runs only the NEWEST post script of a chained package, so it must repeat the 1.4.0
 *            chain. 1.4.1 has no content of its own (it only adds CS-Cart 4.22.1 support in addon.xml), so the last
 *            step is the version write, done only when the 1.4.0 step did not fail (a failed step leaves the older
 *            version so the self-heal retries). Nothing here turns a feature on or writes a switch (PRD 13).
 * USAGE:     Named in content/package.json under "scripts": {"post": "post.php"}; included by the Upgrade Center.
 * DEPENDS:   Tygh\Addons\Kwtsms\Upgrade\{PostUpgrade,PostUpgrade130,PostUpgrade140} (copied with the package); for
 *            1.0.0 the migration ../migrations/20261022130000_kwtsms_1_1_0.php (the package carries it).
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
// 2026-11-27 05:48 +03: task 596. 1.4.1: the version, only after the 1.4.0 step succeeded.
if ($kwtsms_140_ok === true) {
    if (function_exists('fn_update_addon_version')) {
        fn_update_addon_version('kwtsms', '1.4.1');
    } else {
        db_query('UPDATE ?:addons SET version = ?s WHERE addon = ?s', '1.4.1', 'kwtsms');
    }
}
