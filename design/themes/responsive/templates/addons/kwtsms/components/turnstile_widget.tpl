{*
 * FILE:      design/themes/responsive/templates/addons/kwtsms/components/turnstile_widget.tpl
 * AUTHOR:    kwtSMS
 * WHAT:      The Cloudflare Turnstile widget container of one storefront form: class cf-turnstile with data-sitekey,
 *            data-action and data-language (ar or en). js/addons/kwtsms/turnstile.js renders it explicitly, so a form
 *            loaded by AJAX works too; Cloudflare adds the hidden field cf-turnstile-response inside the form.
 * WHY:: data-action comes from the server-side mapping of the scenario (the same
 *            vocabulary TurnstileDriver checks). Only the site key reaches the page, never the secret key.
 * USAGE:     {include file="addons/kwtsms/components/turnstile_widget.tpl" kwtsms_ts=$kwtsms_ts}
 *            where $kwtsms_ts = $option|fn_kwtsms_turnstile_widget (site_key, action, language).
 * DEPENDS:   func.php fn_kwtsms_turnstile_widget, hooks/index/scripts.post.tpl (api.js and turnstile.js).
 *}
<div class="ty-control-group kwtsms-turnstile-group">
    {* The widget of the SMS code
       request gets its own response field name, so a form that also carries its own scenario widget posts the right token
       to each; every value is escaped. *}
    <div class="cf-turnstile kwtsms-turnstile" data-sitekey="{$kwtsms_ts.site_key|default:""|fn_html_escape}" data-action="{$kwtsms_ts.action|default:""|fn_html_escape}" data-language="{$kwtsms_ts.language|default:""|fn_html_escape}" data-theme="auto"{if $kwtsms_ts.action == "kwtsms_sms_code"} data-response-field-name="kwtsms-code-turnstile-response"{/if}></div>
</div>
