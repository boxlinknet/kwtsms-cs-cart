<?php

/*
 * FILE:      app/addons/kwtsms/controllers/backend/kwtsms.php
 * AUTHOR:    kwtSMS
 * WHAT:      The kwtsms admin controller: the security gate of every mode, the add-on navigation and the seven
 *            pages (Dashboard, Settings, Templates, Integrations, Admin SMS alerts, Logs, Help) with their POST
 *            actions (login, save, test SMS, template save and test, brand names, alerts, Logs clear, resend,
 *            export and the rest).
 * WHY:       PRD 7 and 10. Before any work: 1 only GET and POST (anything else: 405 and the access-denied page),
 *            2 RequestGate::deny(): a mode outside the explicit map is denied, each mode answers its own method only,
 *            root administrators on All storefronts only, fn_check_current_user_access() with the mode's
 *            privilege, and on every POST our own hash_equals() of the session security hash (on top of the core
 *            check, so switching core anti_csrf off cannot expose these POST modes). No state changes on GET.
 * USAGE:     admin.php?dispatch=kwtsms.settings (GET); forms post dispatch[kwtsms.<mode>] (POST). Mode map, methods and
 *            privileges: Admin\RequestGate::MODES. Pages (GET), in navigation order: dashboard, settings, templates,
 *            integrations, admin_alerts, logs (with log_details and export_logs), help. Conventions for later pages:
 *              - add the mode's handler below; never add a mode that is not in RequestGate::MODES and
 *                schemas/permissions/admin.post.php;
 *              - a POST handler ends with a redirect (PRG) to its page; a GET handler never writes;
 *              - add the page to Admin\Navigation::PAGES and a kwtsms.nav.<mode> language variable;
 *              - wrap the work in the try block: a Throwable is logged (class, message, file:line) and the admin sees
 *                a generic error, never a trace.
 * DEPENDS:   Admin\{RequestGate,Navigation,CronLine}, the page classes Admin\{Settings,Dashboard,Templates,Alerts,
 *            Integrations,Logs,Help}Page and Admin\Log{Clearer,Export,Resender}, Tygh::$app['kwtsms.*']
 *            (ServiceProvider), the page templates in design/backend/templates/addons/kwtsms/views/kwtsms/.
 */

// the shared cron line helper, Tasks 1.13 and 1.15.
use Tygh\Addons\Kwtsms\Admin\CronLine;
use Tygh\Addons\Kwtsms\Admin\DashboardPage;
use Tygh\Addons\Kwtsms\Admin\AlertsPage;
use Tygh\Addons\Kwtsms\Admin\HelpPage;
use Tygh\Addons\Kwtsms\Admin\IntegrationsPage;
// the Logs page classes.
use Tygh\Addons\Kwtsms\Admin\LogClearer;
use Tygh\Addons\Kwtsms\Admin\LogExport;
use Tygh\Addons\Kwtsms\Admin\LogResender;
use Tygh\Addons\Kwtsms\Admin\LogsPage;
use Tygh\Addons\Kwtsms\Admin\Navigation;
use Tygh\Addons\Kwtsms\Admin\OrderSmsSender;
use Tygh\Addons\Kwtsms\Admin\RequestGate;
use Tygh\Addons\Kwtsms\Admin\SettingsPage;
use Tygh\Addons\Kwtsms\Admin\TemplatesPage;
// the Vendor SMS page.
use Tygh\Addons\Kwtsms\Admin\VendorsPage;
use Tygh\Addons\Kwtsms\Templates\TemplateTransfer;
use Tygh\Registry;
use Tygh\Tygh;

defined('BOOTSTRAP') or die('Access denied');

/** @var string $mode */
/** @var array $auth */

// 1. The request method, before anything else.
$kwtsms_method = isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : '';
if ($kwtsms_method !== RequestGate::GET && $kwtsms_method !== RequestGate::POST) {
    if (!headers_sent()) {
        http_response_code(405);
        header('Allow: GET, POST');
    }

    return [CONTROLLER_STATUS_DENIED];
}

// 2. Mode map, mode method, root context, privilege, security hash.
$kwtsms_session = Tygh::$app['session'];
$kwtsms_denied = RequestGate::deny(
    $kwtsms_method,
    $mode,
    is_array($auth) ? $auth : [],
    Registry::get('runtime.company_id'),
    static function (string $privilege): bool {
        return fn_check_current_user_access($privilege) === true;
    },
    isset($kwtsms_session['security_hash']) ? $kwtsms_session['security_hash'] : null,
    isset($_POST['security_hash']) ? $_POST['security_hash'] : null
);
if ($kwtsms_denied !== null) {
    // The "too large" notice of an import is
    // chosen INSIDE the gate's 'token' refusal (it comes after the mode, method, privilege and scope checks): a body
    // above post_max_size reaches PHP as an empty POST and would fail the security hash with a generic notice; say
    // "too large" instead. No data is read. It was before the gate.
    if (
        $kwtsms_denied === 'token' && $kwtsms_method === RequestGate::POST && (string) $mode === 'import_templates'
        && isset($_SERVER['CONTENT_LENGTH']) && (int) $_SERVER['CONTENT_LENGTH'] > 0 && $_POST === [] && $_FILES === []
    ) {
        fn_set_notification('E', __('error'), fn_html_escape((string) __('kwtsms.templates.import_reason_too_large')));

        return [CONTROLLER_STATUS_REDIRECT, 'kwtsms.templates#kwtsms_import'];
    }
    if ($kwtsms_denied === 'token') {
        // Only reachable with core anti_csrf off (core refuses a missing hash first): worth a warning row.
        Tygh::$app['kwtsms.logs.debug']->log('warning', 'admin.denied', 'token', ['mode' => (string) $mode]);
    }
    // a GET page refused only because a storefront or vendor is selected says so and switches to
    // All stores, once (a request that already asked for the switch is refused); POST stays refused (final review
    if (
        $kwtsms_denied === 'scope'
        && !isset($_GET['switch_company_id'])
        && RequestGate::switchToAllStores(
            $kwtsms_method,
            $mode,
            is_array($auth) ? $auth : [],
            Registry::get('runtime.company_id'),
            static function (string $privilege): bool {
                return fn_check_current_user_access($privilege) === true;
            }
        )
    ) {
        fn_set_notification('W', __('warning'), __('kwtsms.scope.select_all_stores'));

        return [
            CONTROLLER_STATUS_REDIRECT,
            fn_link_attach((string) Registry::get('config.current_url'), 'switch_company_id=0'),
        ];
    }

    return [CONTROLLER_STATUS_DENIED];
}

$kwtsms_settings_url = 'kwtsms.settings';

// the Dashboard buttons (Refresh balance, Sync now, Retry now, Resume now) post
// kwtsms_return=dashboard and come back to the Dashboard; anything else, or an administrator who may not open the
// Dashboard, goes back to Settings (fixed targets, no open redirect).
$kwtsms_back_url = isset($_REQUEST['kwtsms_return']) && $_REQUEST['kwtsms_return'] === 'dashboard'
    && fn_check_current_user_access('view_kwtsms') === true ? 'kwtsms.dashboard' : $kwtsms_settings_url;

try {
    if ($kwtsms_method === RequestGate::POST) {
        $kwtsms_page = SettingsPage::fromContainer(Tygh::$app);

        switch ($mode) {
            case 'login':
                // PRD 4.4 / 10: the raw values (bootstrap strip_tags would cut a password that holds "<").
                fn_trusted_vars('kwtsms_gw_u', 'kwtsms_gw_p');
                // Only from the POST body (fn_trusted_vars would also take a query string value, which servers log).
                $kwtsms_user = isset($_POST['kwtsms_gw_u'], $_REQUEST['kwtsms_gw_u'])
                    && is_string($_REQUEST['kwtsms_gw_u']) ? $_REQUEST['kwtsms_gw_u'] : '';
                $kwtsms_pass = isset($_POST['kwtsms_gw_p'], $_REQUEST['kwtsms_gw_p'])
                    && is_string($_REQUEST['kwtsms_gw_p']) ? $_REQUEST['kwtsms_gw_p'] : '';
                unset($_POST['kwtsms_gw_p'], $_REQUEST['kwtsms_gw_p']);
                $kwtsms_ok = $kwtsms_page->login($kwtsms_user, $kwtsms_pass);
                unset($kwtsms_user, $kwtsms_pass);

                // A failed "Change account" keeps the login form open (the old account stays connected).
                return [
                    CONTROLLER_STATUS_REDIRECT,
                    $kwtsms_ok ? $kwtsms_settings_url : $kwtsms_settings_url . '?change_account=1',
                ];

            case 'logout':
                $kwtsms_page->logout();

                return [CONTROLLER_STATUS_REDIRECT, $kwtsms_settings_url];

            case 'save_settings':
                // turning SMS on (or test mode on while SMS are on) raises the "test mode is on"
                // bell notice at once (PRD 6.13); the switches before and after the save decide.
                $kwtsms_was_on = Tygh::$app['kwtsms.config']->enabled();
                $kwtsms_was_test = Tygh::$app['kwtsms.config']->testMode();
                $kwtsms_saved = $kwtsms_page->save(
                    isset($_REQUEST['kwtsms_settings']) ? $_REQUEST['kwtsms_settings'] : [],
                    isset($_REQUEST['kwtsms_ack_test_sender']) ? $_REQUEST['kwtsms_ack_test_sender'] : ''
                );
                // the keys the form saved go along: a saved default country ticks that step
                // of the Dashboard checklist, SMS switched on starts the cron watch. fix
                DashboardPage::fromContainer(Tygh::$app)->afterSettingsSaved(
                    $kwtsms_was_on,
                    $kwtsms_was_test,
                    isset($kwtsms_saved['saved']) && is_array($kwtsms_saved['saved']) ? $kwtsms_saved['saved'] : []
                );

                return [CONTROLLER_STATUS_REDIRECT, $kwtsms_settings_url];

            // the Sender ID per storefront. The page checks the storefront
            // ids against the
            // storefronts of the store and the Sender IDs against the synced list; KWT-SMS needs its acknowledgement.
            case 'update_storefront_senders':
                $kwtsms_page->saveStorefrontSenders(
                    isset($_REQUEST['kwtsms_sf_senders']) ? $_REQUEST['kwtsms_sf_senders'] : [],
                    isset($_REQUEST['kwtsms_sf_ack']) ? $_REQUEST['kwtsms_sf_ack'] : ''
                );

                return [CONTROLLER_STATUS_REDIRECT, $kwtsms_settings_url . '#kwtsms_storefront_senders'];

            // the "Phone and codes" section of Settings. The gate
            // has asked for POST, manage_kwtsms_gateway and the security hash. The fields are read from the POST body
            // only (a query string is logged by servers and must never supply a value), raw, because the Turnstile
            // secret key must reach Config unchanged; it is dropped from both request arrays right after.
            case 'update_codes':
                $kwtsms_codes = isset($_POST['kwtsms_codes']) && is_array($_POST['kwtsms_codes'])
                    ? $_POST['kwtsms_codes']
                    : [];
                unset($_POST['kwtsms_codes'], $_REQUEST['kwtsms_codes']);
                // The proof code and the tick of "required for
                // administrators",
                // from the POST body only; the saver is the signed-in account, never a request field.
                $kwtsms_twofa_proof = isset($_POST['kwtsms_twofa_proof']) && is_string($_POST['kwtsms_twofa_proof'])
                    ? $_POST['kwtsms_twofa_proof'] : '';
                $kwtsms_twofa_ack = !empty($_POST['kwtsms_twofa_ack']);
                // The tick of "required for vendors".
                $kwtsms_twofa_ack_vendors = !empty($_POST['kwtsms_twofa_ack_vendors']);
                unset($_POST['kwtsms_twofa_proof'], $_REQUEST['kwtsms_twofa_proof']);
                $kwtsms_saved = $kwtsms_page->saveCodes($kwtsms_codes, [
                    'saver_id' => isset($auth['user_id']) ? (int) $auth['user_id'] : 0,
                    'proof' => $kwtsms_twofa_proof,
                    'ack' => $kwtsms_twofa_ack,
                    'ack_vendors' => $kwtsms_twofa_ack_vendors,
                    'session_hash' => \Tygh\Addons\Kwtsms\Codes\CodeRequest::sessionHash(),
                    'ip' => \Tygh\Addons\Kwtsms\Security\ClientIp::current(),
                ]);
                unset($kwtsms_codes, $kwtsms_twofa_proof, $kwtsms_twofa_ack, $kwtsms_twofa_ack_vendors);
                // The root administrator who saved
                // "required" was enrolled by that save: the ten backup codes are shown once, in this response
                // (no-store, nothing in the session), with a button to Settings.
                if (!empty($kwtsms_saved['backup_codes']) && is_array($kwtsms_saved['backup_codes'])) {
                    \Tygh\Addons\Kwtsms\Auth\TwoFactorController::showBackupCodes(
                        $kwtsms_saved['backup_codes'],
                        false,
                        $kwtsms_settings_url . '#kwtsms_signin'
                    );
                    unset($kwtsms_saved);

                    return [CONTROLLER_STATUS_OK];
                }
                unset($kwtsms_saved);

                // The Turnstile section posts to this mode too and names
                // its own anchor; any other value goes back to the "Phone and codes" section.
                // The "Sign-in and security" section names its anchor too.
                $kwtsms_anchor = isset($_POST['kwtsms_anchor']) && in_array(
                    $_POST['kwtsms_anchor'],
                    ['kwtsms_turnstile', 'kwtsms_signin'],
                    true
                ) ? $_POST['kwtsms_anchor'] : 'kwtsms_codes';

                return [CONTROLLER_STATUS_REDIRECT, $kwtsms_settings_url . '#' . $kwtsms_anchor];

            // A code to the signed-in root administrator's own
            // mobile number.
            case 'twofa_proof_send':
                $kwtsms_page->sendTwoFactorProof(
                    isset($auth['user_id']) ? (int) $auth['user_id'] : 0,
                    \Tygh\Addons\Kwtsms\Codes\CodeRequest::sessionHash(),
                    \Tygh\Addons\Kwtsms\Security\ClientIp::current(),
                    0,
                    (string) CART_LANGUAGE
                );

                return [CONTROLLER_STATUS_REDIRECT, $kwtsms_settings_url . '#kwtsms_signin'];

            // "Check keys" of the Turnstile section. The gate has asked
            // for POST, manage_kwtsms_gateway and the security hash. One siteverify call with the dummy token,
            // against the typed keys or the saved ones; nothing is stored. The fields are dropped from both request
            // arrays right after, like update_codes.
            case 'turnstile_check':
                $kwtsms_codes = isset($_POST['kwtsms_codes']) && is_array($_POST['kwtsms_codes'])
                    ? $_POST['kwtsms_codes']
                    : [];
                unset($_POST['kwtsms_codes'], $_REQUEST['kwtsms_codes']);
                $kwtsms_page->checkTurnstile($kwtsms_codes);
                unset($kwtsms_codes);

                return [CONTROLLER_STATUS_REDIRECT, $kwtsms_settings_url . '#kwtsms_turnstile'];

            case 'test_sms':
                $kwtsms_ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
                $kwtsms_result = $kwtsms_page->testSms(
                    isset($_REQUEST['kwtsms_test']) ? $_REQUEST['kwtsms_test'] : [],
                    isset($auth['user_id']) ? (int) $auth['user_id'] : 0,
                    filter_var($kwtsms_ip, FILTER_VALIDATE_IP) !== false ? $kwtsms_ip : '',
                    (string) CART_LANGUAGE
                );
                if ($kwtsms_result !== null) {
                    $kwtsms_session['kwtsms_test_sms_result'] = $kwtsms_result;
                }

                return [CONTROLLER_STATUS_REDIRECT, $kwtsms_settings_url . '#kwtsms_test_sms'];

            // the manual SMS of the admin order page. Gate passed
            // already: POST, root administrator on All storefronts, manage_kwtsms_gateway, our security hash. Here:
            // core's view_orders and the order's company (defence in depth), then Admin\OrderSmsSender (server-side
            // phone and text checks, the one send pipeline, the per-number manual caps, test mode). PRG back to the
            // order; the result panel sits on the order's SMS tab (selected_section=kwtsms_sms) and a notice says
            // the outcome.
            case 'send_order_sms':
                $kwtsms_oid = isset($_REQUEST['kwtsms_order_id']) && is_scalar($_REQUEST['kwtsms_order_id'])
                    && ctype_digit((string) $_REQUEST['kwtsms_order_id']) ? (int) $_REQUEST['kwtsms_order_id'] : 0;
                if (
                    $kwtsms_oid < 1
                    || fn_check_current_user_access('view_orders') !== true
                    || !fn_check_company_id('orders', 'order_id', $kwtsms_oid)
                ) {
                    return [CONTROLLER_STATUS_DENIED];
                }
                // The raw text (bootstrap strip_tags would cut at a "<"); only from the POST body.
                fn_trusted_vars('kwtsms_order_text');
                $kwtsms_text = isset($_POST['kwtsms_order_text'], $_REQUEST['kwtsms_order_text'])
                    && is_string($_REQUEST['kwtsms_order_text']) ? $_REQUEST['kwtsms_order_text'] : '';
                $kwtsms_phone = isset($_POST['kwtsms_order_phone']) && is_string($_POST['kwtsms_order_phone'])
                    ? $_POST['kwtsms_order_phone'] : '';
                $kwtsms_ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
                $kwtsms_sent = OrderSmsSender::fromContainer(Tygh::$app)->send(
                    $kwtsms_oid,
                    $kwtsms_phone,
                    $kwtsms_text,
                    isset($auth['user_id']) ? (int) $auth['user_id'] : 0,
                    filter_var($kwtsms_ip, FILTER_VALIDATE_IP) !== false ? $kwtsms_ip : ''
                );
                $kwtsms_order_url = 'orders.details?order_id=' . $kwtsms_oid;
                if ($kwtsms_sent['outcome'] === '') {
                    // Refused before the pipeline: nothing was sent and no row written.
                    // a fixed list of reasons, escaped text (package gate).
                    $kwtsms_known = [
                        'order_not_found', 'phone_required', 'phone_invalid', 'text_empty', 'text_too_long',
                    ];
                    $kwtsms_why = in_array($kwtsms_sent['reason'], $kwtsms_known, true)
                        ? $kwtsms_sent['reason'] : 'failed';
                    $kwtsms_text = (string) __('kwtsms.order_sms.err.' . $kwtsms_why);
                    fn_set_notification('E', __('error'), fn_html_escape($kwtsms_text));

                    return [CONTROLLER_STATUS_REDIRECT, $kwtsms_order_url];
                }
                $kwtsms_logs = LogsPage::fromContainer(Tygh::$app);
                $kwtsms_session['kwtsms_order_sms_result'] = [
                    'order_id' => $kwtsms_oid,
                    'ok' => $kwtsms_sent['ok'],
                    'outcome' => $kwtsms_sent['outcome'],
                    'outcome_text' => $kwtsms_logs->outcomeLabel($kwtsms_sent['outcome']),
                    'reason_text' => $kwtsms_logs->reasonLabel($kwtsms_sent['reason'], $kwtsms_sent['outcome']),
                    'message_id' => $kwtsms_sent['message_id'],
                    'points' => $kwtsms_sent['points'],
                    'balance_after' => $kwtsms_sent['balance_after'] === null
                        ? '' : rtrim(rtrim(number_format((float) $kwtsms_sent['balance_after'], 2, '.', ''), '0'), '.'),
                    'test' => $kwtsms_sent['ok'] && Tygh::$app['kwtsms.config']->testMode(),
                ];
                // The notice carries the outcome and the
                // reason (an
                // administrator without view_kwtsms_logs reads it nowhere else), and the redirect lands on the SMS tab
                // only when that tab exists for this administrator.
                fn_set_notification(
                    $kwtsms_sent['ok'] ? 'N' : 'W',
                    __('kwtsms.order_sms.notice_title'),
                    fn_html_escape(OrderSmsSender::noticeText(
                        $kwtsms_logs->outcomeLabel($kwtsms_sent['outcome']),
                        $kwtsms_logs->reasonLabel($kwtsms_sent['reason'], $kwtsms_sent['outcome'])
                    ))
                );

                return [
                    CONTROLLER_STATUS_REDIRECT,
                    fn_check_current_user_access('view_kwtsms_logs') === true
                        ? $kwtsms_order_url . '&selected_section=kwtsms_sms' : $kwtsms_order_url,
                ];

            case 'sync':
                $kwtsms_page->syncNow();

                return [CONTROLLER_STATUS_REDIRECT, $kwtsms_back_url];

            case 'refresh_balance':
                $kwtsms_page->refreshBalance();

                return [CONTROLLER_STATUS_REDIRECT, $kwtsms_back_url];

            case 'retry_gateway':
                $kwtsms_page->retryGateway();

                return [CONTROLLER_STATUS_REDIRECT, $kwtsms_back_url];

            case 'resume_daily_cap':
                $kwtsms_page->resumeDailyCap();

                return [CONTROLLER_STATUS_REDIRECT, $kwtsms_back_url];

            // (default country, brand name, SMS switches). The gate has checked POST, manage_kwtsms and the security
            // hash; DashboardState accepts only those three step ids.
            case 'mark_step':
                $kwtsms_step = isset($_REQUEST['kwtsms_step']) && is_string($_REQUEST['kwtsms_step'])
                    ? $_REQUEST['kwtsms_step']
                    : '';
                if (DashboardPage::fromContainer(Tygh::$app)->markStep($kwtsms_step)) {
                    fn_set_notification('N', __('notice'), (string) __('kwtsms.dash.mark.done'));
                } else {
                    fn_set_notification('E', __('error'), (string) __('kwtsms.dash.mark.invalid'));
                }

                return [CONTROLLER_STATUS_REDIRECT, $kwtsms_back_url];

            case 'regenerate_cron_key':
                $kwtsms_page->regenerateCronKey();

                return [CONTROLLER_STATUS_REDIRECT, $kwtsms_settings_url . '#kwtsms_cron'];

            // the Admin SMS Alerts page. Admin\AlertsPage holds the rules;
            // "dispatch[kwtsms.update_admin_alerts.check]" is the Check helper (nothing saved). The result of the
            // update (a table of the typed numbers and their verdicts) waits in the session for the one redirect.
            case 'update_admin_alerts':
                $kwtsms_flash = AlertsPage::fromContainer(Tygh::$app)->update(
                    isset($_REQUEST['kwtsms_alerts']) ? $_REQUEST['kwtsms_alerts'] : [],
                    isset($action) && $action === 'check'
                );
                $kwtsms_session['kwtsms_alerts_result'] = $kwtsms_flash;

                return [CONTROLLER_STATUS_REDIRECT, 'kwtsms.admin_alerts#kwtsms_alerts_result'];

            // the Vendor SMS page. The gate has asked for a
            // root administrator on
            // All storefronts, manage_kwtsms and the security hash, so a vendor administrator never gets here.
            // update_vendor_phone.approve | .revoke act on one vendor; update_vendor_quotas saves the quota fields.
            case 'update_vendor_phone':
            case 'update_vendor_quotas':
                $kwtsms_vendors = VendorsPage::fromContainer(Tygh::$app);
                if ($mode === 'update_vendor_phone') {
                    $kwtsms_vendors->updatePhone(
                        isset($_POST['kwtsms_vendor']) ? $_POST['kwtsms_vendor'] : [],
                        isset($action) && is_string($action) ? $action : '',
                        isset($auth['user_id']) ? (int) $auth['user_id'] : 0
                    );
                } else {
                    $kwtsms_vendors->updateQuotas(isset($_POST['kwtsms_quota']) ? $_POST['kwtsms_quota'] : []);
                }
                $kwtsms_vendor_page = isset($_POST['kwtsms_page']) && is_string($_POST['kwtsms_page'])
                    && ctype_digit($_POST['kwtsms_page']) && strlen($_POST['kwtsms_page']) <= 6
                    ? (int) $_POST['kwtsms_page'] : 1;

                return [
                    CONTROLLER_STATUS_REDIRECT,
                    'kwtsms.vendors' . ($kwtsms_vendor_page > 1 ? '?page=' . $kwtsms_vendor_page : ''),
                ];

            // One vendor's Sender ID from the Vendor SMS
            // page. The
            // gate has asked for a root administrator on All storefronts, manage_kwtsms_gateway and the security hash.
            case 'update_vendor_senders':
                VendorsPage::fromContainer(Tygh::$app)->updateSender(
                    isset($_POST['kwtsms_vendor']) ? $_POST['kwtsms_vendor'] : [],
                    isset($auth['user_id']) ? (int) $auth['user_id'] : 0
                );
                $kwtsms_vendor_page = isset($_POST['kwtsms_page']) && is_string($_POST['kwtsms_page'])
                    && ctype_digit($_POST['kwtsms_page']) && strlen($_POST['kwtsms_page']) <= 6
                    ? (int) $_POST['kwtsms_page'] : 1;

                return [
                    CONTROLLER_STATUS_REDIRECT,
                    'kwtsms.vendors' . ($kwtsms_vendor_page > 1 ? '?page=' . $kwtsms_vendor_page : ''),
                ];

            // Unlock of one number locked by wrong codes.
            // The gate has asked for POST, a root administrator on All storefronts, manage_kwtsms_gateway and the
            // security hash. CodeKpis::unlockByToken() accepts only the token of a number locked right now (the
            // page holds no number). Always back to the Dashboard.
            case 'unlock_number':
                // No key, no unlock: refused with a notice.
                if (!Tygh::$app['kwtsms.code_kpis']->canUnlock()) {
                    fn_set_notification(
                        'W',
                        __('warning'),
                        fn_html_escape((string) __('kwtsms.dash.codes.unlock_key'))
                    );

                    return [CONTROLLER_STATUS_REDIRECT, 'kwtsms.dashboard'];
                }
                $kwtsms_unlocked = Tygh::$app['kwtsms.code_kpis']->unlockByToken(
                    isset($_POST['kwtsms_unlock']) && is_string($_POST['kwtsms_unlock']) ? $_POST['kwtsms_unlock'] : '',
                    isset($auth['user_id']) ? (int) $auth['user_id'] : 0
                );
                if ($kwtsms_unlocked > 0) {
                    fn_set_notification(
                        'N',
                        __('notice'),
                        fn_html_escape((string) __('kwtsms.dash.codes.unlocked'))
                    );
                } else {
                    fn_set_notification(
                        'W',
                        __('warning'),
                        fn_html_escape((string) __('kwtsms.dash.codes.unlock_none'))
                    );
                }

                return [CONTROLLER_STATUS_REDIRECT, 'kwtsms.dashboard'];

            // the Integrations page, Multi-Vendor settings.
            case 'update_integrations':
                IntegrationsPage::fromContainer(Tygh::$app)->update(
                    isset($_REQUEST['kwtsms_integrations']) ? $_REQUEST['kwtsms_integrations'] : []
                );

                return [CONTROLLER_STATUS_REDIRECT, 'kwtsms.integrations'];

            // the SMS brand-name editor of the Templates page (
            // Read from the raw POST array like the template fields; the page checks the
            // storefront ids against the storefronts of the store and the language against the installed ones.
            case 'update_brand_names':
                $kwtsms_brand = isset($_POST['kwtsms_brand']) && is_array($_POST['kwtsms_brand'])
                    ? $_POST['kwtsms_brand']
                    : [];
                $kwtsms_result = TemplatesPage::fromContainer(Tygh::$app)->saveBrandNames($kwtsms_brand);

                return [
                    CONTROLLER_STATUS_REDIRECT,
                    'kwtsms.templates?lang=' . rawurlencode($kwtsms_result['lang']) . '#kwtsms_brand',
                ];

            // the Templates page actions. Admin\TemplatesPage holds the
            // rules; this only reads the posted form (the body raw, from the POST body only), calls it and redirects
            // (PRG).
            case 'update_template':
            case 'reset_template':
            case 'load_template_defaults':
            case 'toggle_event':
            case 'preview_template':
            case 'test_template':
            case 'update_storefront_switch':
            case 'update_event_conditions':
                // PRD 10: a template body is raw text ("<", "&" must reach the cleaner as typed), and so is every other
                // field (the confirmation of an unknown name such as {a<b} holds a "<" too). Core strips tags from the
                // merged request array, so every field is read from the raw POST array, after the gate: the POST body
                // only (a query string is logged by servers and proxies and must never supply a field).
                // was the merged request array cut down to the posted keys, with
                // fn_trusted_vars() for the body alone; the confirmation of a name with a "<" arrived cut short.
                $kwtsms_tpl = isset($_POST['kwtsms_tpl']) && is_array($_POST['kwtsms_tpl']) ? $_POST['kwtsms_tpl'] : [];
                $kwtsms_templates_page = TemplatesPage::fromContainer(Tygh::$app);
                // the storefront stays selected after an action. The page
                // returns the
                // storefront id it accepted (0 for All storefronts or one it refused), never the posted text.
                $kwtsms_templates_url = static function ($lang, $edit = '', $anchor = '', $sf = 0) {
                    $query = [];
                    if (is_string($lang) && $lang !== '') {
                        $query[] = 'lang=' . rawurlencode($lang);
                    }
                    if (is_int($sf) && $sf > 0) {
                        $query[] = 'storefront_id=' . $sf;
                    }
                    if ($edit !== '') {
                        $query[] = 'edit=' . rawurlencode($edit);
                    }

                    return 'kwtsms.templates' . ($query !== [] ? '?' . implode('&', $query) : '') . $anchor;
                };

                if ($mode === 'update_template') {
                    $kwtsms_result = $kwtsms_templates_page->save($kwtsms_tpl);
                    if ($kwtsms_result['draft'] !== null) {
                        $kwtsms_session['kwtsms_template_draft'] = $kwtsms_result['draft'];
                    }

                    return [
                        CONTROLLER_STATUS_REDIRECT,
                        $kwtsms_templates_url(
                            $kwtsms_result['lang'],
                            $kwtsms_result['edit'],
                            '#kwtsms_editor',
                            $kwtsms_result['storefront_id']
                        ),
                    ];
                }
                if ($mode === 'reset_template') {
                    $kwtsms_result = $kwtsms_templates_page->reset($kwtsms_tpl);

                    return [
                        CONTROLLER_STATUS_REDIRECT,
                        $kwtsms_templates_url($kwtsms_result['lang'], '', '', $kwtsms_result['storefront_id']),
                    ];
                }
                if ($mode === 'update_storefront_switch') {
                    // the storefront's own override; like toggle_event it also needs core's
                    // manage_notification_settings.
                    $kwtsms_result = $kwtsms_templates_page->storefrontSwitch(
                        $kwtsms_tpl,
                        fn_check_current_user_access('manage_notification_settings') === true
                    );
                    $kwtsms_anchor = '';
                    $kwtsms_event = isset($kwtsms_tpl['event_id']) ? $kwtsms_tpl['event_id'] : null;
                    $kwtsms_receiver = isset($kwtsms_tpl['receiver']) ? $kwtsms_tpl['receiver'] : null;
                    if (is_string($kwtsms_event) && is_string($kwtsms_receiver)) {
                        $kwtsms_anchor = '#' . TemplatesPage::domId(
                            TemplatesPage::rowKey($kwtsms_event, $kwtsms_receiver)
                        );
                    }

                    return [
                        CONTROLLER_STATUS_REDIRECT,
                        $kwtsms_templates_url(
                            $kwtsms_result['lang'],
                            '',
                            $kwtsms_anchor,
                            $kwtsms_result['storefront_id']
                        ),
                    ];
                }
                if ($mode === 'update_event_conditions') {
                    // The Conditions dialog of one row: min
                    // total,
                    // payment and shipping methods, staff quiet hours. TemplatesPage validates every field and the
                    // row; the gate already asked for manage_kwtsms and the CSRF hash.
                    $kwtsms_result = $kwtsms_templates_page->saveConditions($kwtsms_tpl);
                    $kwtsms_anchor = '';
                    $kwtsms_event = isset($kwtsms_tpl['event_id']) ? $kwtsms_tpl['event_id'] : null;
                    $kwtsms_receiver = isset($kwtsms_tpl['receiver']) ? $kwtsms_tpl['receiver'] : null;
                    if (is_string($kwtsms_event) && is_string($kwtsms_receiver)) {
                        $kwtsms_anchor = '#' . TemplatesPage::domId(
                            TemplatesPage::rowKey($kwtsms_event, $kwtsms_receiver)
                        );
                    }

                    return [
                        CONTROLLER_STATUS_REDIRECT,
                        $kwtsms_templates_url(
                            $kwtsms_result['lang'],
                            '',
                            $kwtsms_anchor,
                            $kwtsms_result['storefront_id']
                        ),
                    ];
                }
                if ($mode === 'load_template_defaults') {
                    $kwtsms_result = $kwtsms_templates_page->loadDefaults(
                        isset($kwtsms_tpl['lang']) && is_string($kwtsms_tpl['lang']) ? $kwtsms_tpl['lang'] : ''
                    );

                    return [CONTROLLER_STATUS_REDIRECT, $kwtsms_templates_url($kwtsms_result['lang'])];
                }
                if ($mode === 'toggle_event') {
                    // PRD 7: the switch is core's own, so changing it also needs core's manage_notification_settings.
                    $kwtsms_result = $kwtsms_templates_page->toggle(
                        $kwtsms_tpl,
                        fn_check_current_user_access('manage_notification_settings') === true
                    );
                    $kwtsms_anchor = '';
                    $kwtsms_event = isset($kwtsms_tpl['event_id']) ? $kwtsms_tpl['event_id'] : null;
                    $kwtsms_receiver = isset($kwtsms_tpl['receiver']) ? $kwtsms_tpl['receiver'] : null;
                    if (is_string($kwtsms_event) && is_string($kwtsms_receiver)) {
                        $kwtsms_key = TemplatesPage::rowKey($kwtsms_event, $kwtsms_receiver);
                        $kwtsms_anchor = '#' . TemplatesPage::domId($kwtsms_key);
                    }
                    $kwtsms_to = $kwtsms_templates_url($kwtsms_result['lang'], '', $kwtsms_anchor);

                    return [CONTROLLER_STATUS_REDIRECT, $kwtsms_to];
                }

                if ($mode === 'test_template') {
                    // "Send a test of this template".
                    // The gate has asked for manage_kwtsms_gateway; the cap and the send are SettingsPage's. The typed
                    // text comes back into the editor (a draft) and the result panel shows once.
                    $kwtsms_ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
                    $kwtsms_result = $kwtsms_templates_page->testTemplate(
                        $kwtsms_tpl,
                        isset($auth['user_id']) ? (int) $auth['user_id'] : 0,
                        filter_var($kwtsms_ip, FILTER_VALIDATE_IP) !== false ? $kwtsms_ip : ''
                    );
                    if ($kwtsms_result['draft'] !== null) {
                        $kwtsms_session['kwtsms_template_draft'] = $kwtsms_result['draft'];
                    }
                    if ($kwtsms_result['result'] !== null) {
                        $kwtsms_session['kwtsms_template_test_result'] = $kwtsms_result['result'];
                    }

                    return [
                        CONTROLLER_STATUS_REDIRECT,
                        $kwtsms_templates_url(
                            $kwtsms_result['lang'],
                            $kwtsms_result['edit'],
                            '#kwtsms_template_test',
                            $kwtsms_result['storefront_id']
                        ),
                    ];
                }

                // preview_template: JSON for the script, which shows it with textContent. Sends nothing, writes
                // nothing. Showing an order needs core's view_orders.
                $kwtsms_may_see_orders = fn_check_current_user_access('view_orders') === true;
                $kwtsms_answer = $kwtsms_templates_page->preview($kwtsms_tpl, $kwtsms_may_see_orders);
                if (!headers_sent()) {
                    header('Content-Type: application/json; charset=utf-8');
                    header('Cache-Control: no-store');
                    header('X-Content-Type-Options: nosniff');
                }
                echo json_encode(
                    $kwtsms_answer,
                    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
                    | JSON_INVALID_UTF8_SUBSTITUTE
                ) ?: '{"ok":false}';
                exit;
        }

        // Templates import. Step 1 (import_templates) reads
        // the uploaded file (size-capped, never executed, included or moved to a web path: it is read from PHP's
        // upload temp file into memory only), parses it strictly and keeps the JSON and its sha256 in the session for
        // the preview. Step 2 (import_templates_confirm) writes only what that preview showed: the posted sha must be
        // the session's, and apply() checks the sha of the JSON again.
        if ($mode === 'import_templates' || $mode === 'import_templates_confirm') {
            $kwtsms_transfer = TemplateTransfer::fromContainer(Tygh::$app);
            $kwtsms_admin_id = isset($auth['user_id']) ? (int) $auth['user_id'] : 0;
            $kwtsms_pending = isset($kwtsms_session['kwtsms_import']) && is_array($kwtsms_session['kwtsms_import'])
                ? $kwtsms_session['kwtsms_import'] : null;
            if ($mode === 'import_templates') {
                unset($kwtsms_session['kwtsms_import']);
                $kwtsms_file = isset($_FILES['kwtsms_import_file']) && is_array($_FILES['kwtsms_import_file'])
                    ? $_FILES['kwtsms_import_file'] : [];
                $kwtsms_tmp = isset($kwtsms_file['tmp_name']) && is_string($kwtsms_file['tmp_name'])
                    ? $kwtsms_file['tmp_name'] : '';
                $kwtsms_json = '';
                $kwtsms_import_error = '';
                if (
                    !isset($kwtsms_file['error']) || $kwtsms_file['error'] !== UPLOAD_ERR_OK
                    || $kwtsms_tmp === '' || !is_uploaded_file($kwtsms_tmp)
                ) {
                    $kwtsms_import_error = isset($kwtsms_file['error']) && in_array(
                        $kwtsms_file['error'],
                        [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE],
                        true
                    ) ? 'too_large' : 'no_file';
                } elseif ((int) filesize($kwtsms_tmp) > TemplateTransfer::MAX_BYTES) {
                    $kwtsms_import_error = 'too_large';
                } else {
                    $kwtsms_json = (string) file_get_contents(
                        $kwtsms_tmp,
                        false,
                        null,
                        0,
                        TemplateTransfer::MAX_BYTES + 1
                    );
                }
                if ($kwtsms_import_error !== '') {
                    fn_set_notification(
                        'E',
                        __('error'),
                        fn_html_escape((string) __('kwtsms.templates.import_reason_' . $kwtsms_import_error))
                    );

                    return [CONTROLLER_STATUS_REDIRECT, 'kwtsms.templates#kwtsms_import'];
                }
                $kwtsms_preview = $kwtsms_transfer->preview($kwtsms_json);
                // Every row that is not unchanged is shown
                // (the transfer refuses a file with more than MAX_SHOWN of them), so the write set is the shown set.
                $kwtsms_shown = [];
                $kwtsms_counts = ['new' => 0, 'changed' => 0, 'unchanged' => 0, 'refused' => 0];
                foreach ($kwtsms_preview['rows'] as $kwtsms_import_row) {
                    $kwtsms_counts[$kwtsms_import_row['status']]++;
                    if ($kwtsms_import_row['status'] !== 'unchanged') {
                        $kwtsms_shown[] = $kwtsms_import_row;
                    }
                }
                $kwtsms_session['kwtsms_import'] = [
                    'sha' => $kwtsms_preview['sha'],
                    'json' => $kwtsms_preview['errors'] === [] ? $kwtsms_json : '',
                    'at' => time(),
                    'rows' => $kwtsms_shown,
                    'counts' => $kwtsms_counts,
                    'errors' => $kwtsms_preview['errors'],
                    // The previewed write set.
                    'fingerprints' => $kwtsms_preview['errors'] === [] ? $kwtsms_preview['fingerprints'] : [],
                ];
                Tygh::$app['kwtsms.logs.debug']->log('info', 'templates.import_preview', 'Import previewed', [
                    'admin_id' => $kwtsms_admin_id,
                    'counts' => $kwtsms_counts,
                    'errors' => $kwtsms_preview['errors'],
                ]);

                return [CONTROLLER_STATUS_REDIRECT, 'kwtsms.templates#kwtsms_import'];
            }

            // import_templates_confirm
            unset($kwtsms_session['kwtsms_import']);
            $kwtsms_in = isset($_POST['kwtsms_import']) && is_array($_POST['kwtsms_import'])
                ? $_POST['kwtsms_import'] : [];
            $kwtsms_sha = isset($kwtsms_in['sha']) && is_string($kwtsms_in['sha']) ? $kwtsms_in['sha'] : '';
            if (isset($action) && $action === 'discard') {
                fn_set_notification(
                    'N',
                    __('notice'),
                    fn_html_escape((string) __('kwtsms.templates.import_discarded'))
                );
            } elseif (
                $kwtsms_pending === null || (int) $kwtsms_pending['at'] < time() - 1800
                || !is_string($kwtsms_pending['json'] ?? null) || $kwtsms_pending['json'] === ''
                || !is_string($kwtsms_pending['sha'] ?? null) || !hash_equals($kwtsms_pending['sha'], $kwtsms_sha)
            ) {
                fn_set_notification(
                    'E',
                    __('error'),
                    fn_html_escape((string) __('kwtsms.templates.import_reason_file_changed'))
                );
            } else {
                // Per-row consent (the keys of the
                // ticked rows) and the preview's fingerprints; the pending slot was already removed above.
                $kwtsms_keep = [];
                $kwtsms_ticked = isset($kwtsms_in['keep']) && is_array($kwtsms_in['keep']) ? $kwtsms_in['keep'] : [];
                foreach ($kwtsms_ticked as $kwtsms_k) {
                    if (is_string($kwtsms_k) && strlen($kwtsms_k) <= 200) {
                        $kwtsms_keep[] = $kwtsms_k;
                    }
                }
                $kwtsms_applied = $kwtsms_transfer->apply(
                    $kwtsms_pending['json'],
                    $kwtsms_sha,
                    $kwtsms_keep,
                    $kwtsms_admin_id,
                    is_array($kwtsms_pending['fingerprints'] ?? null) ? $kwtsms_pending['fingerprints'] : []
                );
                fn_set_notification(
                    $kwtsms_applied['refused'] === [] ? 'N' : 'W',
                    __('notice'),
                    fn_html_escape((string) __('kwtsms.templates.import_done', [
                        '[saved]' => (string) (int) $kwtsms_applied['saved'],
                        '[refused]' => (string) count($kwtsms_applied['refused']),
                    ]))
                );
            }

            return [CONTROLLER_STATUS_REDIRECT, 'kwtsms.templates'];
        }

        // the Logs page actions: Clear (the confirmed preview: its hidden
        // fields carry the frozen period, so exactly the counted rows go) and Resend (one attempt, through the full
        // send pipeline). Only POST body keys count; LogFilters checks every value against its own rule.
        if ($mode === 'clear_logs' || $mode === 'resend') {
            $kwtsms_posted = array_intersect_key($_REQUEST, $_POST);
            $kwtsms_logs_page = LogsPage::fromContainer(Tygh::$app);
            if ($mode === 'clear_logs') {
                $kwtsms_result = LogClearer::fromContainer(Tygh::$app)->clear(
                    $kwtsms_posted,
                    isset($auth['user_id']) ? (int) $auth['user_id'] : 0,
                    Tygh::$app['kwtsms.config']->defaultCountryCode()
                );
                foreach ($kwtsms_logs_page->clearNotices($kwtsms_result) as $kwtsms_notice) {
                    $kwtsms_title = __($kwtsms_notice[0] === 'E' ? 'error' : 'notice');
                    fn_set_notification($kwtsms_notice[0], $kwtsms_title, $kwtsms_notice[1]);
                }

                return [CONTROLLER_STATUS_REDIRECT, 'kwtsms.logs?tab=' . rawurlencode((string) $kwtsms_result['tab'])];
            }
            $kwtsms_attempt_id = isset($kwtsms_posted['attempt_id']) && is_string($kwtsms_posted['attempt_id'])
                && ctype_digit($kwtsms_posted['attempt_id']) ? (int) $kwtsms_posted['attempt_id'] : 0;
            $kwtsms_ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
            $kwtsms_result = LogResender::fromContainer(Tygh::$app)->resend(
                $kwtsms_attempt_id,
                isset($auth['user_id']) ? (int) $auth['user_id'] : 0,
                filter_var($kwtsms_ip, FILTER_VALIDATE_IP) !== false ? $kwtsms_ip : ''
            );
            $kwtsms_notice = $kwtsms_logs_page->resendNotice($kwtsms_result);
            $kwtsms_title = __($kwtsms_notice[0] === 'E' ? 'error' : 'notice');
            fn_set_notification($kwtsms_notice[0], $kwtsms_title, $kwtsms_notice[1]);
            $kwtsms_to = $kwtsms_result['attempt_id'] > 0 ? $kwtsms_result['attempt_id'] : $kwtsms_attempt_id;

            return [
                CONTROLLER_STATUS_REDIRECT,
                $kwtsms_to > 0 ? 'kwtsms.log_details?tab=attempts&id=' . $kwtsms_to : 'kwtsms.logs?tab=attempts',
            ];
        }

        // Bulk resend in two POST steps. Step 1 (no
        // 'confirmed'): the selected attempt ids (at most LogResender::BULK_MAX) are kept in the SESSION with a random
        // token and the browser is sent to the Logs page, which shows the count and the credits. Step 2 ('confirmed'
        // plus the token): the session entry is removed first (a double submit finds nothing), then the ids of the
        // session, never of this request, go through LogResender::resendMany().
        if ($mode === 'bulk_resend') {
            $kwtsms_posted = array_intersect_key($_REQUEST, $_POST);
            $kwtsms_logs_page = LogsPage::fromContainer(Tygh::$app);
            $kwtsms_notes = [];
            $kwtsms_back = 'kwtsms.logs?tab=attempts';
            if (!isset($kwtsms_posted['confirmed'])) {
                $kwtsms_ids = LogResender::cleanIds(
                    isset($kwtsms_posted['bulk_ids']) && is_array($kwtsms_posted['bulk_ids'])
                        ? array_values($kwtsms_posted['bulk_ids'])
                        : []
                );
                if ($kwtsms_ids === []) {
                    $kwtsms_notes[] = ['W', (string) __('kwtsms.logs.bulk.none')];
                } elseif (count($kwtsms_ids) > LogResender::BULK_MAX) {
                    $kwtsms_notes[] = [
                        'E',
                        (string) __('kwtsms.logs.bulk.too_many', ['[max]' => LogResender::BULK_MAX]),
                    ];
                } else {
                    $kwtsms_session['kwtsms_bulk_resend'] = [
                        'ids' => $kwtsms_ids,
                        'token' => bin2hex(random_bytes(16)),
                        'at' => time(),
                    ];
                    $kwtsms_back .= '&bulk_resend=1';
                }
            } else {
                $kwtsms_pending = isset($kwtsms_session['kwtsms_bulk_resend'])
                    && is_array($kwtsms_session['kwtsms_bulk_resend'])
                    ? $kwtsms_session['kwtsms_bulk_resend']
                    : null;
                unset($kwtsms_session['kwtsms_bulk_resend']);
                $kwtsms_pending_ids = LogResender::pendingIds(
                    $kwtsms_pending,
                    $kwtsms_posted['bulk_token'] ?? null,
                    time()
                );
                if ($kwtsms_pending_ids === null) {
                    $kwtsms_notes[] = ['E', (string) __('kwtsms.logs.bulk.expired')];
                } else {
                    $kwtsms_ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
                    $kwtsms_notes = $kwtsms_logs_page->bulkNotices(
                        LogResender::fromContainer(Tygh::$app)->resendMany(
                            $kwtsms_pending_ids,
                            isset($auth['user_id']) ? (int) $auth['user_id'] : 0,
                            filter_var($kwtsms_ip, FILTER_VALIDATE_IP) !== false ? $kwtsms_ip : ''
                        )
                    );
                }
            }
            foreach ($kwtsms_notes as $kwtsms_note) {
                fn_set_notification($kwtsms_note[0], __($kwtsms_note[0] === 'E' ? 'error' : 'notice'), $kwtsms_note[1]);
            }

            return [CONTROLLER_STATUS_REDIRECT, $kwtsms_back];
        }

        // POST modes of later tasks (templates, alerts, integrations, logs) do nothing until they are built.
        return [CONTROLLER_STATUS_NO_PAGE];
    }

    if ($mode === 'settings') {
        $kwtsms_page = SettingsPage::fromContainer(Tygh::$app);
        $kwtsms_change = isset($_REQUEST['change_account']) && $_REQUEST['change_account'] === '1';
        $kwtsms_data = $kwtsms_page->viewData($kwtsms_change);

        // The test SMS result is shown once, after the redirect of its POST.
        $kwtsms_data['test_result'] = null;
        if (isset($kwtsms_session['kwtsms_test_sms_result']) && is_array($kwtsms_session['kwtsms_test_sms_result'])) {
            $kwtsms_data['test_result'] = $kwtsms_session['kwtsms_test_sms_result'];
            unset($kwtsms_session['kwtsms_test_sms_result']);
        }
        // Paid statuses always count as placed (PRD 4.2), so only the others are offered as extras.
        $kwtsms_data['order_statuses'] = array_diff_key(
            (array) fn_get_simple_statuses(STATUSES_ORDER, false, true),
            array_flip(array_merge(array_map('strval', (array) fn_get_order_paid_statuses()), ['N', 'T']))
        );
        // built by Admin\CronLine, the helper the Help page uses, so a path with a space is
        // quoted the same way on both pages.
        $kwtsms_data['cron_command'] = CronLine::command(
            (string) Registry::get('config.dir.root'),
            (string) Registry::get('config.admin_index')
        );
        $kwtsms_data['cron_url'] = fn_url('kwtsms_cron.run', 'A', 'current');

        $kwtsms_nav = Navigation::sections('settings', static function (string $privilege): bool {
            return fn_check_current_user_access($privilege) === true;
        });
        Registry::set('navigation.dynamic.sections', $kwtsms_nav);
        Registry::set('navigation.dynamic.active_section', 'settings');

        Tygh::$app['view']->assign('kwtsms', $kwtsms_data);
        Tygh::$app['view']->assign('kwtsms_nav', $kwtsms_nav);

        return [CONTROLLER_STATUS_OK];
    }

    // the Templates page. A GET handler never writes; a refused save
    // leaves its typed text in the session for this one redirect.
    if ($mode === 'templates') {
        $kwtsms_draft = null;
        if (isset($kwtsms_session['kwtsms_template_draft']) && is_array($kwtsms_session['kwtsms_template_draft'])) {
            $kwtsms_draft = $kwtsms_session['kwtsms_template_draft'];
            unset($kwtsms_session['kwtsms_template_draft']);
        }
        // the result of "Send a test of this template" shows once, in its row's editor
        $kwtsms_test_result = null;
        if (
            isset($kwtsms_session['kwtsms_template_test_result'])
            && is_array($kwtsms_session['kwtsms_template_test_result'])
        ) {
            $kwtsms_test_result = $kwtsms_session['kwtsms_template_test_result'];
            unset($kwtsms_session['kwtsms_template_test_result']);
        }
        $kwtsms_data = TemplatesPage::fromContainer(Tygh::$app)->viewData(
            isset($_REQUEST['lang']) && is_string($_REQUEST['lang']) ? $_REQUEST['lang'] : '',
            isset($_REQUEST['edit']) && is_string($_REQUEST['edit']) ? $_REQUEST['edit'] : '',
            $kwtsms_draft,
            fn_check_current_user_access('manage_notification_settings') === true,
            fn_check_current_user_access('manage_kwtsms_gateway') === true,
            $kwtsms_test_result,
            // the storefront picked on the page; the page ignores an id it
            // does not know.
            isset($_REQUEST['storefront_id']) && is_string($_REQUEST['storefront_id'])
                && ctype_digit($_REQUEST['storefront_id']) && strlen($_REQUEST['storefront_id']) <= 10
                ? (int) $_REQUEST['storefront_id'] : 0
        );
        $kwtsms_data['can_open_settings'] = fn_check_current_user_access('manage_kwtsms_gateway') === true;

        $kwtsms_nav = Navigation::sections('templates', static function (string $privilege): bool {
            return fn_check_current_user_access($privilege) === true;
        });
        Registry::set('navigation.dynamic.sections', $kwtsms_nav);
        Registry::set('navigation.dynamic.active_section', 'templates');

        Tygh::$app['view']->assign('kwtsms_templates', $kwtsms_data);
        // The import preview waits in the session (no JSON).
        $kwtsms_import_view = null;
        // A preview older than 30 minutes is dropped
        // (with its JSON) when the page is opened, not only when it is confirmed.
        // M3.10b item 3. Line wrapped under 120 characters (phpcs); same expression.
        $kwtsms_import_at = isset($kwtsms_session['kwtsms_import'])
            ? (int) ($kwtsms_session['kwtsms_import']['at'] ?? 0)
            : 0;
        if (isset($kwtsms_session['kwtsms_import']) && $kwtsms_import_at < time() - 1800) {
            unset($kwtsms_session['kwtsms_import']);
        }
        if (isset($kwtsms_session['kwtsms_import']) && is_array($kwtsms_session['kwtsms_import'])) {
            $kwtsms_import_view = $kwtsms_session['kwtsms_import'];
            unset($kwtsms_import_view['json'], $kwtsms_import_view['fingerprints']);
        }
        Tygh::$app['view']->assign('kwtsms_import', $kwtsms_import_view);
        // M3.10b item 2. The effective upload limit
        // (bytes) for the import form's client-side check.
        Tygh::$app['view']->assign(
            'kwtsms_import_limit',
            TemplateTransfer::uploadLimit((string) ini_get('post_max_size'), (string) ini_get('upload_max_filesize'))
        );
        Tygh::$app['view']->assign('kwtsms_nav', $kwtsms_nav);

        return [CONTROLLER_STATUS_OK];
    }

    if ($mode === 'dashboard') {
        // the Dashboard replaces the temporary redirect to Settings.
        // A GET handler never writes, with ONE documented exception: PRD 6.11 says opening the Dashboard drains up to
        // 20 due outbox rows and syncs when the last sync is stale (what the cron does every minute and every day), and
        // PRD 6.13's "cron missing" and "outbox backlog" bell notices can only be raised by a page view.
        // the GET also writes the cron watch time (the storage key kwtsms_dashboard), once, the
        // first time the page is opened with SMS on and no cron run known; the "cron has never run" warning counts
        // its 2 hours from there. Nothing else a page view writes is new: the drain, the sync and the two notices
        // above.
        $kwtsms_has = static function (string $privilege): bool {
            return fn_check_current_user_access($privilege) === true;
        };
        $kwtsms_dashboard = DashboardPage::fromContainer(Tygh::$app);
        $kwtsms_dashboard->refresh();

        $kwtsms_nav = Navigation::sections('dashboard', $kwtsms_has);
        Registry::set('navigation.dynamic.sections', $kwtsms_nav);
        Registry::set('navigation.dynamic.active_section', 'dashboard');

        Tygh::$app['view']->assign('kwtsms', $kwtsms_dashboard->viewData($kwtsms_has));
        Tygh::$app['view']->assign('kwtsms_nav', $kwtsms_nav);

        return [CONTROLLER_STATUS_OK];
    }

    // Admin SMS Alerts and Integrations. GET handlers never write; the
    // result of the last update is shown once.
    if ($mode === 'admin_alerts') {
        $kwtsms_flash = null;
        if (isset($kwtsms_session['kwtsms_alerts_result']) && is_array($kwtsms_session['kwtsms_alerts_result'])) {
            $kwtsms_flash = $kwtsms_session['kwtsms_alerts_result'];
            unset($kwtsms_session['kwtsms_alerts_result']);
        }
        $kwtsms_nav = Navigation::sections('admin_alerts', static function (string $privilege): bool {
            return fn_check_current_user_access($privilege) === true;
        });
        Registry::set('navigation.dynamic.sections', $kwtsms_nav);
        Registry::set('navigation.dynamic.active_section', 'admin_alerts');

        Tygh::$app['view']->assign('kwtsms_alerts', AlertsPage::fromContainer(Tygh::$app)->viewData($kwtsms_flash));
        Tygh::$app['view']->assign('kwtsms_nav', $kwtsms_nav);

        return [CONTROLLER_STATUS_OK];
    }

    // the Vendor SMS page. Multi-Vendor only: elsewhere a notice and the
    // 404 page. A GET
    // handler never writes.
    if ($mode === 'vendors') {
        if (!fn_allowed_for('MULTIVENDOR')) {
            fn_set_notification('E', __('error'), fn_html_escape((string) __('kwtsms.vendors.mve_only')));

            return [CONTROLLER_STATUS_NO_PAGE];
        }
        $kwtsms_has = static function (string $privilege): bool {
            return fn_check_current_user_access($privilege) === true;
        };
        $kwtsms_nav = Navigation::sections('vendors', $kwtsms_has);
        Registry::set('navigation.dynamic.sections', $kwtsms_nav);
        Registry::set('navigation.dynamic.active_section', 'vendors');

        Tygh::$app['view']->assign('kwtsms_vendors', VendorsPage::fromContainer(Tygh::$app)->viewData(
            $kwtsms_has,
            isset($_REQUEST['page']) && is_string($_REQUEST['page']) && ctype_digit($_REQUEST['page'])
                && strlen($_REQUEST['page']) <= 6 ? (int) $_REQUEST['page'] : 1
        ));
        Tygh::$app['view']->assign('kwtsms_nav', $kwtsms_nav);

        return [CONTROLLER_STATUS_OK];
    }

    if ($mode === 'integrations') {
        $kwtsms_has = static function (string $privilege): bool {
            return fn_check_current_user_access($privilege) === true;
        };
        $kwtsms_data = IntegrationsPage::fromContainer(Tygh::$app)->viewData($kwtsms_has);
        $kwtsms_data['can_open_settings'] = $kwtsms_has('manage_kwtsms_gateway');
        $kwtsms_data['can_open_templates'] = $kwtsms_has('manage_kwtsms');

        $kwtsms_nav = Navigation::sections('integrations', $kwtsms_has);
        Registry::set('navigation.dynamic.sections', $kwtsms_nav);
        Registry::set('navigation.dynamic.active_section', 'integrations');

        Tygh::$app['view']->assign('kwtsms_integrations', $kwtsms_data);
        Tygh::$app['view']->assign('kwtsms_nav', $kwtsms_nav);

        return [CONTROLLER_STATUS_OK];
    }

    // the Help page. Read only: the text is language variables, and what
    // depends on this install (the crontab line, the lock backend, the SMS lengths, which pages the administrator may
    // open) is computed by Admin\HelpPage.
    if ($mode === 'help') {
        $kwtsms_has = static function (string $privilege): bool {
            return fn_check_current_user_access($privilege) === true;
        };
        $kwtsms_nav = Navigation::sections('help', $kwtsms_has);
        Registry::set('navigation.dynamic.sections', $kwtsms_nav);
        Registry::set('navigation.dynamic.active_section', 'help');

        Tygh::$app['view']->assign('kwtsms_help', HelpPage::fromContainer(Tygh::$app)->viewData($kwtsms_has));
        Tygh::$app['view']->assign('kwtsms_nav', $kwtsms_nav);

        return [CONTROLLER_STATUS_OK];
    }

    // the Logs page, its detail view and the CSV export. GET handlers never
    // write data; each writes one log row (view at debug, export at info, PRD 11).
    if ($mode === 'logs' || $mode === 'log_details') {
        $kwtsms_has = static function (string $privilege): bool {
            return fn_check_current_user_access($privilege) === true;
        };
        $kwtsms_logs_page = LogsPage::fromContainer(Tygh::$app);
        if ($mode === 'logs') {
            $kwtsms_data = $kwtsms_logs_page->viewData($_REQUEST, $kwtsms_has('manage_kwtsms_gateway'));
            // The bulk resend confirm step: count and credits of the
            // ids kept in the session by step 1 (the ids never come from this GET).
            $kwtsms_data['bulk'] = null;
            if (
                isset($_REQUEST['bulk_resend']) && $kwtsms_has('manage_kwtsms_gateway')
                && isset($kwtsms_session['kwtsms_bulk_resend'])
                && LogResender::pendingFresh($kwtsms_session['kwtsms_bulk_resend'], time())
            ) {
                $kwtsms_data['bulk'] = $kwtsms_logs_page->bulkPreview(
                    (array) $kwtsms_session['kwtsms_bulk_resend']['ids'],
                    (string) $kwtsms_session['kwtsms_bulk_resend']['token']
                );
            }
        } else {
            $kwtsms_data = $kwtsms_logs_page->details(
                isset($_REQUEST['tab']) && is_string($_REQUEST['tab']) ? $_REQUEST['tab'] : '',
                isset($_REQUEST['id']) && is_string($_REQUEST['id']) && ctype_digit($_REQUEST['id'])
                    ? (int) $_REQUEST['id']
                    : 0,
                $kwtsms_has('manage_kwtsms_gateway')
            );
            if ($kwtsms_data === null) {
                return [CONTROLLER_STATUS_NO_PAGE];
            }
        }
        $kwtsms_nav = Navigation::sections('logs', $kwtsms_has);
        Registry::set('navigation.dynamic.sections', $kwtsms_nav);
        Registry::set('navigation.dynamic.active_section', 'logs');

        Tygh::$app['view']->assign('kwtsms_logs', $kwtsms_data);
        Tygh::$app['view']->assign('kwtsms_nav', $kwtsms_nav);

        return [CONTROLLER_STATUS_OK];
    }

    // Templates export: a JSON download, never a page. The
    // file holds event ids, receivers, storefront ids, language codes and texts only.
    if ($mode === 'export_templates') {
        $kwtsms_json = TemplateTransfer::fromContainer(Tygh::$app)->export();
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="kwtsms-templates-' . gmdate('Ymd-His') . '.json"');
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
        }
        Tygh::$app['kwtsms.logs.debug']->log('info', 'templates.export', 'Templates exported', [
            'admin_id' => isset($auth['user_id']) ? (int) $auth['user_id'] : 0,
            'bytes' => strlen($kwtsms_json),
        ]);
        echo $kwtsms_json;
        exit;
    }

    if ($mode === 'export_logs') {
        $kwtsms_export = LogExport::fromContainer(Tygh::$app);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . LogExport::filename(time()) . '"');
            header('Cache-Control: no-store');
            header('X-Content-Type-Options: nosniff');
        }
        $kwtsms_export_result = $kwtsms_export->stream($_REQUEST, static function (string $line): void {
            echo $line;
        });
        Tygh::$app['kwtsms.logs.debug']->log('info', 'logs.export', 'Messages exported', $kwtsms_export_result);
        exit;
    }

    // GET pages of later tasks.
    return [CONTROLLER_STATUS_NO_PAGE];
} catch (\Throwable $e) {
    error_log('kwtsms: admin ' . (string) $mode . ' failed: ' . get_class($e) . ': ' . $e->getMessage()
        . ' in ' . basename($e->getFile()) . ':' . $e->getLine());
    try {
        Tygh::$app['kwtsms.logs.debug']->log('error', 'admin.failed', get_class($e) . ': ' . $e->getMessage()
            . ' in ' . basename($e->getFile()) . ':' . $e->getLine(), ['mode' => (string) $mode]);
    } catch (\Throwable $ignored) {
        // The log is best effort here; error_log above already has the line.
    }
    fn_set_notification('E', __('error'), fn_html_escape((string) __('kwtsms.settings.failed')));

    // a failed Templates action goes back to the Templates page.
    // test_template and update_brand_names too.
    $kwtsms_templates_modes = [
        'update_template', 'reset_template', 'load_template_defaults', 'toggle_event', 'preview_template',
        'test_template', 'update_brand_names', 'update_storefront_switch',
        // A failed Conditions save returns to Templates.
        'update_event_conditions',
        'import_templates', 'import_templates_confirm',
    ];
    $kwtsms_failed_url = $kwtsms_settings_url;
    if (in_array((string) $mode, $kwtsms_templates_modes, true)) {
        $kwtsms_failed_url = 'kwtsms.templates';
    }
    // a failed Admin SMS Alerts or Integrations action goes back to its page (
    if ((string) $mode === 'update_admin_alerts') {
        $kwtsms_failed_url = 'kwtsms.admin_alerts';
    } elseif ((string) $mode === 'update_integrations') {
        $kwtsms_failed_url = 'kwtsms.integrations';
    } elseif (
        in_array((string) $mode, ['update_vendor_phone', 'update_vendor_quotas', 'update_vendor_senders'], true)
    ) {
        // update_vendor_senders added
        $kwtsms_failed_url = 'kwtsms.vendors';
    }
    // a failed Clear or Resend goes back to the Logs page.
    // bulk_resend too.
    if (in_array((string) $mode, ['clear_logs', 'resend', 'bulk_resend'], true)) {
        $kwtsms_failed_url = 'kwtsms.logs';
    }
    // A failed Unlock goes back to the Dashboard.
    if ((string) $mode === 'unlock_number') {
        $kwtsms_failed_url = 'kwtsms.dashboard';
    }

    return $kwtsms_method === RequestGate::POST
        ? [CONTROLLER_STATUS_REDIRECT, $kwtsms_failed_url]
        : [CONTROLLER_STATUS_NO_PAGE];
}
