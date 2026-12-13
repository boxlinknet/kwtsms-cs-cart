{*
 * FILE:      design/themes/responsive/templates/addons/kwtsms/hooks/index/head_scripts.post.tpl
 * AUTHOR:    kwtSMS
 * WHAT:      While register_code is ON, hides the "create account" block of the order confirmation page.
 * WHY:. That form (checkout.create_profile) has no hook inside
 *            it and no code field, so with B1 ON the server refuses every submit; the customer can register on
 *            the registration page. The hook index:scripts cannot carry this (its content is collected by {scripts}
 *            and only script tags survive), so it uses index:head_scripts.
 * USAGE:     Loaded by core as a hook template (index:head_scripts) while the add-on is active.
 * DEPENDS:   func.php fn_kwtsms_register_code_on.
 *}
{* The block is shown again for the order whose phone a checkout code verified in this session (that account is then created with the verified phone); every other order keeps it hidden while register_code is ON. *}
{* The JSON data block of the phone country selector (allowed countries, default calling code, core phone mode), printed only while the selector and the country check are ON; js/addons/kwtsms/phone_country.js (loaded by scripts.post.tpl) reads it. *}
{$kwtsms_cc_json = ""|fn_kwtsms_phone_country_data}
{if $kwtsms_cc_json}
{* A meta element with the JSON in its content attribute: the package gate forbids nofilter in templates, and a script element would need it. The template engine escapes the output once, so no escape modifier is added (fn_html_escape on top printed the quotes double-escaped and the script could not parse the JSON; found by the e2e). *}
{* data-label no longer goes through fn_html_escape: the engine escapes once, the extra modifier printed a quote in the label as a double-escaped entity. *}
<meta name="kwtsms-cc" id="kwtsms-cc-data" content="{$kwtsms_cc_json}" data-label="{__("kwtsms.phone.country_select_label")}" />
{/if}
{if $smarty.request.order_id|default:0|fn_kwtsms_hide_create_account}
<style>.ty-checkout-complete__create-account { display: none; }</style>
{/if}
