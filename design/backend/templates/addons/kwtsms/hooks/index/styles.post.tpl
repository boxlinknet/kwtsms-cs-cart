{*
FILE:      design/backend/templates/addons/kwtsms/hooks/index/styles.post.tpl
AUTHOR:    kwtSMS
WHAT:      Loads the kwtSMS admin stylesheet through the admin "index:styles" hook.
WHY:       PRD 7: add-on CSS is loaded by this hook; every selector in styles.less lives under a
           ".kwtsms-" root class, so nothing leaks into other admin pages.
USAGE:     Rendered by CS-Cart on every admin page while the add-on is active.
DEPENDS:   design/backend/css/addons/kwtsms/styles.less
*}
{style src="addons/kwtsms/styles.less"}
{* the Templates page styles *}
{style src="addons/kwtsms/templates.less"}
{* the Dashboard styles *}
{style src="addons/kwtsms/dashboard.less"}
{* the Admin SMS alerts and Integrations page styles *}
{style src="addons/kwtsms/alerts.less"}
{* the Help page styles *}
{style src="addons/kwtsms/help.less"}
{* the Logs page, log detail and order SMS tab styles *}
{style src="addons/kwtsms/logs.less"}
{* the Vendor SMS page styles *}
{style src="addons/kwtsms/vendors.less"}
{* the manual SMS dialog of the admin order page *}
{style src="addons/kwtsms/ordersms.less"}
