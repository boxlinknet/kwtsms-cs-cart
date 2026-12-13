<?php

/*
 * FILE:      app/addons/kwtsms/schemas/permissions/trusted_controllers.post.php
 * AUTHOR:    kwtSMS
 * WHAT:      Declares kwtsms_cron.run as reachable without an administrator login.
 * WHY:       PRD 6.11: the optional cron URL mode calls admin.php?dispatch=kwtsms_cron.run from outside;
 *            the controller accepts it only with the cron key (header or POST body, compared
 *            with hash_equals) and while the URL mode setting is on. Only the run mode is trusted.
 * USAGE:     Loaded by CS-Cart (fn_get_schema('permissions', 'trusted_controllers')); the area defaults to
 *            the admin panel.
 * DEPENDS:   Controller kwtsms_cron.
 */

defined('BOOTSTRAP') or die('Access denied');

/** @var array $schema */
$schema['kwtsms_cron'] = [
    'allow' => [
        'run' => true,
    ],
];

// The code page of the second step is reached by an
// administrator
// who has not signed in yet: exactly these four modes are anonymous (verify, send, cancel and the backup-code mode of
// M2.2b, which has no controller code yet and answers 404). Every other mode, profile included, needs a login. Each
// POST checks the session security hash itself (the page has no core CSRF cover), and every mode answers only when
// this session holds a pending second step.
$schema['kwtsms_twofa'] = [
    'allow' => [
        'verify' => true,
        'send' => true,
        'cancel' => true,
        'backup' => true,
    ],
];

return $schema;
