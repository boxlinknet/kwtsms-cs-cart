<?php

/*
 * FILE:      app/addons/kwtsms/schemas/menu/menu_vendor.post.php
 * AUTHOR:    kwtSMS
 * WHAT:      Adds Settings > "Confirm SMS number" to the vendor panel menu (the menu_vendor schema of the Vendor panel
 *            configurator add-on), pointing to kwtsms_vendor.phone.
 * WHY: A vendor administrator confirms the company's SMS number with a code. The
 *            entry exists only while vendor_phone_self_verify is ON and only for a signed-in vendor administrator
 *            (fn_kwtsms_vendor_menu_allowed()); menu.post.php carries the same entry for panels that use the core menu.
 * USAGE:     Loaded by CS-Cart when it builds the vendor panel menu (fn_get_schema('menu', 'menu_vendor')).
 * DEPENDS:   fn_kwtsms_vendor_menu_allowed() (func.php), language variable kwtsms.vendorphone.menu.
 */

defined('BOOTSTRAP') or die('Access denied');

/** @var array $schema */
// function_exists first, as in menu.post.php
// (the old func.php is loaded during the Upgrade Center request).
if (function_exists('fn_kwtsms_vendor_menu_allowed') && fn_kwtsms_vendor_menu_allowed()) {
    $schema['central']['settings']['items']['kwtsms.vendorphone.menu'] = [
        'href'     => 'kwtsms_vendor.phone',
        'position' => 900,
    ];
}

return $schema;
