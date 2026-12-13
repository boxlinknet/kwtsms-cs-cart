<?php

/*
 * FILE:      app/addons/kwtsms/init.php
 * AUTHOR:    kwtSMS
 * WHAT:      Add-on bootstrap, run by CS-Cart on every request while the add-on is active.
 * WHY:       Hook registration and the service provider belong here. ships the skeleton only,
 *            so nothing is registered yet (no hooks, no services, no side effects).
 *            the service provider is registered; it only
 *            defines lazy services, so a request that sends no SMS builds nothing. Hooks arrive in
 *            the six order hooks and the notification service extensions.
 * USAGE:     Loaded automatically by CS-Cart.
 * DEPENDS:   Tygh\Addons\Kwtsms\ServiceProvider; func.php (fn_kwtsms_<hook> handlers, loaded right after this file).
 */

use Tygh\Addons\Kwtsms\ServiceProvider;
use Tygh\Tygh;

defined('BOOTSTRAP') or die('Access denied');

// kwtsms.* services.
Tygh::$app->register(new ServiceProvider());

// SMS as a native notification transport (PRD 4.1, 4.3). The order
// hooks (handlers fn_kwtsms_<hook> in func.php, which delegate to Orders\OrderHooks) and the guarded extensions of
// event.events_schema (SMS column on every order status event and on kwtsms.order_placed) and
// event.notification_settings (a missing switch row means OFF, except kwtsms.order_placed for C and A).
fn_register_hooks(
    'change_order_status',
    'change_order_status_post',
    'edit_place_order',
    'place_order_manually_post',
    'place_order_post',
    'change_order_status_child_order',
    // The shipment created in the admin: diagnostics when the Notify
    // box is off.
    'update_shipment_before_send_notification',
    // A customer registered on the storefront or
    // at checkout: the
    // admin registration alert.
    'update_profile',
    // A product's stock fell across the
    // low-stock threshold: collected, one SMS per receiver after the order status change.
    'update_product_amount',
    // The approved number of a vendor follows its
    // phone, its status and
    // its existence (Multi-Vendor only; the handlers return at once elsewhere).
    'update_company',
    'delete_company',
    'change_company_status_pre',
    // M1.1b. The retry of a failed 1.2.0 post-upgrade step (admin area
    // only, handler fn_kwtsms_before_dispatch).
    'before_dispatch',
    // A deleted account takes its phone index row and code rows
    // with it, while a code feature is ON. M1.6: post_delete_user, after core's
    // DELETE (was delete_user).
    'post_delete_user',
    // M1.6. The checkout profile editor saves a profile
    // without update_profile; the phone index follows (same writer function, same switches).
    'update_user_profile_post',
    // The phone checks before an account is saved
    // (update_user_pre) and before an order is placed (pre_place_order); both inactive while their switches are OFF.
    'update_user_pre',
    'pre_place_order',
    // After the order row exists: the checkout code is
    // used up for the parent order only (inactive while checkout_code is off).
    'place_order',
    // A customer-token API order is asked for the
    // checkout code (core Api\Entities\Orders::create(), after the products are added; inactive while checkout_code is
    // off; the hook never fires when storefront_rest_api is not installed).
    'api_orders_create_after_add_product_to_cart',
    // Core's social login
    // (hybrid_auth) hook before it
    // creates an account; inactive while register_code is OFF, and never fires when that add-on is not installed.
    'hybrid_auth_create_user',
    // The scenario "SMS code request" in Settings > Image
    // verification; and, while Turnstile is the active driver, core's template override map points
    // common/image_verification.tpl at our template instead of the reCAPTCHA add-on's native image.
    'settings_variants_image_verification_use_for',
    'init_templater_post',
    // The second step of the sign-in: every
    // fn_login_user() caller
    // that is not the password form passes this hook; it changes nothing while the 2FA switches are off.
    'login_user_pre',
    // Core's add-on settings form and the REST settings
    // entity cannot move the three 2FA switches (only the guarded save of the Settings page can).
    'settings_update_value_by_id_pre'
);
ServiceProvider::extendNotifications(Tygh::$app);

// (PRD 6.15). Cloudflare Turnstile as the core antibot provider: when the
// Turnstile switch is ON, both keys are saved and the recaptcha add-on is not active, the driver replaces the null
// driver; otherwise nothing changes. Feature-detected (an older core without the interface keeps the null driver).
if (interface_exists('Tygh\\Web\\Antibot\\IAntibotDriver') && isset(Tygh::$app['antibot'])) {
    try {
        Tygh::$app->extend('antibot', function ($antibot, $app) {
            // A failure here never breaks a storefront page: the null driver stays.
            try {
                $driver = $app['kwtsms.turnstile_driver'];
                // Turnstile never replaces a working third-party
                // driver: another CAPTCHA add-on that registered and is set up keeps the form (Settings says
                // Turnstile idles).
                $third_party = \Tygh\Addons\Kwtsms\Antibot\CaptchaDetector::isActiveThirdParty(
                    $antibot->getDriver()
                );
                if ($driver->isSetUp() && !$third_party) {
                    // M1.7b. Kept for the swap fallback.
                    \Tygh\Addons\Kwtsms\Antibot\TurnstileDriver::rememberReplaced($antibot->getDriver());
                    $antibot->setDriver($driver);
                }
            } catch (\Throwable $e) {
                fn_kwtsms_log_hook_error('antibot.driver', $e);
            }

            return $antibot;
        });
    } catch (\Throwable $e) {
        fn_kwtsms_log_hook_error('antibot.extend', $e);
    }
}
