<?php

/*
 * FILE:      app/addons/kwtsms/Tygh/Addons/Kwtsms/Templates/Defaults.php
 * AUTHOR:    kwtSMS
 * WHAT:      The list of Phase 1 SMS template rows (one per event id and receiver) with their language variable
 *            name, family, order status, allowed placeholders and secret placeholders; the language variable
 *            naming for templates, order status names and currency names.
 * WHY:       PRD 6.4. The seeder (TemplateRepository::seedDefaults), the Templates page and the transport all
 *            need the same answer to "which templates exist, and what may a text say". The default TEXTS are
 *            not here: they ship in var/langs/{en,ar}/addons/kwtsms.po (PRD 4.4), where a translator can edit
 *            them, and are read from there.
 * USAGE:     All methods are static and pure.
 *              Defaults::events()                 -> list of rows:
 *                  ['event_id' => 'order.status_changed.p', 'receiver' => 'C',
 *                   'langvar' => 'kwtsms.tpl.order.status_changed.p.C',
 *                   'parent' => 'order.status_changed'   (family event used when this row has no text; '' = none),
 *                   'status' => 'P'                      (order status code of a status row; '' = none),
 *                   'placeholders' => Defaults::PLACEHOLDERS, 'secret' => [], 'mve_only' => false]
 *              Defaults::langvar($event_id, $receiver)  -> 'kwtsms.tpl.<event id>.<receiver>'
 *              Defaults::parseLangvar($name)            -> ['event_id' => ..., 'receiver' => ...] or null
 *              Defaults::allowedPlaceholders($event_id, $receiver)
 *              Defaults::secretPlaceholders()           -> [] in Phase 1; OTP codes, reset links later
 *              Defaults::statusLangvar('P')             -> 'kwtsms.status.P'
 *              Defaults::currencyLangvar('KWD')         -> 'kwtsms.currency.KWD'
 *            Language variable naming: the event id is used as is, dots included, as
 *            CS-Cart core names its own (event.order.status_changed.name); the receiver is the last segment, so
 *            the name is reversible. Statuses are upper case like core status codes (kwtsms.status.P); events
 *            are lower case like event ids; receivers are upper case (C, A).
 * DEPENDS:   Nothing (pure PHP 7.4).
 */

namespace Tygh\Addons\Kwtsms\Templates;

class Defaults
{
    public const RECEIVER_CUSTOMER = 'C';
    public const RECEIVER_ADMIN = 'A';
    /** The vendor receiver (Multi-Vendor, declared events only). */
    public const RECEIVER_VENDOR = 'V';

    /** Our own new-order event (PRD 4.1) and its Multi-Vendor "one SMS for the whole checkout" variant. */
    public const EVENT_PLACED = 'kwtsms.order_placed';
    public const EVENT_PLACED_MULTI = 'kwtsms.order_placed.multi';

    /**
     * Core's order.updated and order.shipment_updated, shipped
     * with default texts (declared in schemas/kwtsms/events.php).
     */
    public const EVENT_UPDATED = 'order.updated';
    public const EVENT_SHIPMENT = 'order.shipment_updated';

    /**
     * The welcome SMS (core's profile.created.c), the
     * masked password
     * recovery SMS (core's profile.password_recover.c) and the add-on's own admin registration alert.
     */
    public const EVENT_WELCOME = 'profile.created.c';
    public const EVENT_RECOVER = 'profile.password_recover.c';
    public const EVENT_REGISTERED = 'kwtsms.customer_registered';

    /** The add-on's own low-stock event (A and V). */
    public const EVENT_LOW_STOCK = 'kwtsms.low_stock';

    /** The add-on's own low-balance event (A only). */
    public const EVENT_LOW_BALANCE = 'kwtsms.low_balance';

    /** The add-on's own send-failure spike event (A only). */
    public const EVENT_SEND_FAIL_SPIKE = 'kwtsms.send_fail_spike';

    /**
     * The two code and security
     * texts. They are not notification events (not in schemas/kwtsms/events.php, no core switch row); only
     * Codes\CodeSender sends them. Customer receiver only. Their language variables are kwtsms.tpl.otp.code.C and
     * kwtsms.tpl.security.phone_changed.C (the id never starts with "kwtsms.", so core reads no language key of it).
     */
    public const EVENT_OTP_CODE = 'otp.code';
    public const EVENT_PHONE_CHANGED = 'security.phone_changed';
    public const CODE_EVENTS = ['otp.code', 'security.phone_changed'];

    /** The heading of the code rows on the Templates page. */
    public const GROUP_CODES = 'kwtsms.templates.group_codes';

    /**
     * The only placeholders a code text may use (a code text is
     * a security text: no order, customer or link value). {code} is secret (masked in every log copy, D7).
     */
    public const CODE_PLACEHOLDERS = [
        self::EVENT_OTP_CODE => ['store_name', 'code', 'minutes'],
        self::EVENT_PHONE_CHANGED => ['store_name', 'date'],
    ];

    /**
     * The family event of the rma return status SMS: its C, A and V
     * texts serve every rma.status_changed.<status> (custom statuses too) that has no text of its own.
     */
    public const EVENT_RMA = 'rma.status_changed';

    /**
     * The two call request events (core's call_requests add-on): the
     * call request and the "buy with one click" request about a product. A and V texts each.
     */
    public const EVENT_CALL = 'call_requests.request_created';
    public const EVENT_CALL_PRODUCT = 'call_requests.request_about_product_created';

    /**
     * Core's product.back_in_stock: one SMS per registered subscriber
     * (Orders\BackInStockNotifier). C only.
     */
    public const EVENT_BIS = 'product.back_in_stock';

    /**
     * Core's gift certificate events (gift_certificates add-on): the
     * family event of the status events (its C text serves every
     * gift_certificates.gift_certificate.status_changed.<status>
     * that has no text of its own, custom statuses too) and the "updated" event. C only: the purchaser.
     */
    public const EVENT_GIFT = 'gift_certificates.gift_certificate.status_changed';
    public const EVENT_GIFT_UPDATED = 'gift_certificates.gift_certificate.updated';

    /**
     * Review, discussion and vendor communication events (core's
     * product_reviews, discussion and vendor_communication add-ons) with the receivers their text exists for. Their
     * placeholders are in EVENT_PLACEHOLDERS. Nothing a visitor typed is a placeholder.
     */
    public const COMMUNITY = [
        'discussion.products.new_post' => ['A', 'V'],
        // M3.5 review M4. Core has no V receiver on testimonials and categories:
        // no V row.
        'discussion.testimonials.new_post' => ['A'],
        'discussion.orders.new_post' => ['A', 'V'],
        'discussion.categories.new_post' => ['A'],
        'discussion.pages.new_post' => ['A', 'V'],
        'discussion.vendors.new_post' => ['A', 'V'],
        'product_reviews.new_post' => ['A', 'V'],
        'vendor_communication.message_received' => ['C', 'A', 'V'],
        'vendor_communication.order_message_received' => ['C', 'V'],
        'vendor_communication.vendor_to_admin_message_received' => ['A'],
    ];

    /**
     * Core's vendor_plans.plan_changed (Multi-Vendor): an A text and a
     * V text. {plan_name} is the vendor's new plan and {company_id} its numeric id (Events\VendorPlanSmsData).
     */
    public const EVENT_PLAN = 'vendor_plans.plan_changed';

    /** Core's generic status event; order.status_changed.<status> events are its children. */
    public const EVENT_STATUS = 'order.status_changed';

    /** Prefix of every template language variable. */
    public const LANGVAR_PREFIX = 'kwtsms.tpl.';

    /** Phase 1 placeholders (PRD 6.4), without braces. */
    public const PLACEHOLDERS = [
        'store_name', 'order_id', 'order_ids', 'vendor_name', 'order_total', 'currency', 'order_status',
        'customer_first_name', 'customer_last_name', 'order_date', 'payment_method', 'shipping_method',
    ];

    /**
     * Placeholders a shipped event has on top of PLACEHOLDERS (their values
     * come from the event's declaration and data class).
     */
    // shipment_info, the sentence part of the default
    // shipment text.
    public const EVENT_PLACEHOLDERS = [
        self::EVENT_SHIPMENT => ['tracking_number', 'carrier', 'tracking_url', 'shipment_info'],
        // The profile events (values from Profiles\ProfileSmsData).
        self::EVENT_WELCOME => ['user_id', 'customer_phone'],
        self::EVENT_REGISTERED => ['user_id', 'customer_phone'],
        // valid_minutes
        self::EVENT_RECOVER => ['user_id', 'customer_phone', 'reset_url', 'valid_minutes'],
        // The low-stock values (Orders\LowStockSmsData).
        self::EVENT_LOW_STOCK => ['product_name', 'product_code', 'stock_amount', 'more_count'],
        // Credits left and the alert level (Alerts\LowBalanceSms).
        self::EVENT_LOW_BALANCE => ['balance', 'threshold'],
        // The failed-send count and the window (Alerts\FailSpike).
        // {window_minutes} replaces {minutes}: its own
        // label ("Minutes of the failure window") and preview sample (15), apart from the code lifetime.
        self::EVENT_SEND_FAIL_SPIKE => ['count', 'window_minutes'],
        // The return id and the status name (Events\RmaSmsData).
        self::EVENT_RMA => ['return_id', 'return_status'],
        // The request id, the requester's normalized number (digits)
        // and the product name (Events\CallRequestSmsData). Never the requester's name.
        self::EVENT_CALL => ['request_id', 'customer_phone'],
        self::EVENT_CALL_PRODUCT => ['request_id', 'customer_phone', 'product_name'],
        // The product name (in the recipient's language) and its
        // storefront URL; no name or e-mail of the subscriber.
        self::EVENT_BIS => ['product_name', 'product_url'],
        // The certificate number, its amount, the currency (global name
        // above) and its status name (Events\GiftCertificateSmsData). Never the code, sender, recipient or message.
        self::EVENT_GIFT => ['gift_cert_id', 'amount', 'gc_status'],
        self::EVENT_GIFT_UPDATED => ['gift_cert_id', 'amount', 'gc_status'],
        // The vendor's new plan name (Events\VendorPlanSmsData).
        // M3.6. {company_id}: the vendor's numeric id, never its name.
        self::EVENT_PLAN => ['plan_name', 'company_id'],
        // The discussed object's name and the thread number
        // (discussion), the product name (review), the thread number (messages). {order_id} is global. Never a text,
        // rating or name.
        'discussion.products.new_post' => ['object_name', 'thread_id'],
        'discussion.testimonials.new_post' => ['object_name', 'thread_id'],
        'discussion.orders.new_post' => ['object_name', 'thread_id'],
        'discussion.categories.new_post' => ['object_name', 'thread_id'],
        'discussion.pages.new_post' => ['object_name', 'thread_id'],
        'discussion.vendors.new_post' => ['object_name', 'thread_id'],
        'product_reviews.new_post' => ['product_name'],
        'vendor_communication.message_received' => ['thread_id'],
        'vendor_communication.order_message_received' => ['thread_id'],
        'vendor_communication.vendor_to_admin_message_received' => ['thread_id'],
    ];

    /**
     * Placeholders whose value is a secret even before the declarations are
     * registered
     * (seeding, unit tests): the password-reset link, masked in every log copy (D7).
     */
    public const EVENT_SECRETS = [
        self::EVENT_RECOVER => ['reset_url'],
        // The one-time code.
        self::EVENT_OTP_CODE => ['code'],
    ];

    /**
     * Order statuses with a shipped name (kwtsms.status.<code>). A and Y both mean "Awaiting call" (core and
     * the call_requests add-on have used both codes); the caller falls back to the core name for any other.
     */
    public const STATUS_CODES = ['A', 'B', 'C', 'D', 'F', 'I', 'O', 'P', 'Y'];

    /** @var array<string,array{placeholders:array<int,string>,secret:array<int,string>}> Declared events */
    private static $declared = [];

    /** Currencies with a shipped name (kwtsms.currency.<ISO>). */
    public const CURRENCIES = ['KWD', 'SAR', 'AED', 'QAR', 'BHD', 'OMR', 'USD', 'EUR', 'EGP'];

    /** Statuses that have their own customer text; every other status uses the generic one. */
    private const OWN_STATUS_TEXTS = ['P', 'C', 'I', 'F', 'D', 'B', 'O'];

    /**
     * The Phase 1 template rows, in the order they are seeded and listed.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function events(): array
    {
        $rows = [
            self::row(self::EVENT_PLACED, self::RECEIVER_CUSTOMER),
            self::row(self::EVENT_PLACED, self::RECEIVER_ADMIN),
            self::row(self::EVENT_PLACED_MULTI, self::RECEIVER_CUSTOMER, self::EVENT_PLACED, '', true),
            // the admin's one SMS per Multi-Vendor checkout ({order_ids}) carry,
            self::row(self::EVENT_PLACED_MULTI, self::RECEIVER_ADMIN, self::EVENT_PLACED, '', true),
            self::row(self::EVENT_STATUS, self::RECEIVER_CUSTOMER),
            self::row(self::EVENT_STATUS, self::RECEIVER_ADMIN),
        ];
        foreach (self::OWN_STATUS_TEXTS as $status) {
            $rows[] = self::row(
                self::EVENT_STATUS . '.' . strtolower($status),
                self::RECEIVER_CUSTOMER,
                self::EVENT_STATUS,
                $status
            );
        }
        // Core's order.updated and order.shipment_updated,
        // shipped with default
        // texts (after the status rows, the order of the .po files).
        $rows[] = self::row(self::EVENT_UPDATED, self::RECEIVER_CUSTOMER);
        $rows[] = self::row(self::EVENT_UPDATED, self::RECEIVER_ADMIN);
        $rows[] = self::row(self::EVENT_SHIPMENT, self::RECEIVER_CUSTOMER);
        // Welcome SMS, admin registration alert,
        // recovery SMS.
        $rows[] = self::row(self::EVENT_WELCOME, self::RECEIVER_CUSTOMER);
        $rows[] = self::row(self::EVENT_REGISTERED, self::RECEIVER_ADMIN);
        $rows[] = self::row(self::EVENT_RECOVER, self::RECEIVER_CUSTOMER);
        // Low-stock SMS: admin, vendor.
        $rows[] = self::row(self::EVENT_LOW_STOCK, self::RECEIVER_ADMIN);
        $rows[] = self::row(self::EVENT_LOW_STOCK, self::RECEIVER_VENDOR, '', '', true);
        // The vendor's new-order SMS (one per child order
        // of a Multi-Vendor
        // checkout; child id, child total, marketplace brand, no {vendor_name}).
        $rows[] = self::row(self::EVENT_PLACED, self::RECEIVER_VENDOR, '', '', true);
        // Low kwtSMS balance: admin.
        $rows[] = self::row(self::EVENT_LOW_BALANCE, self::RECEIVER_ADMIN);
        // Send failure spike: admin.
        $rows[] = self::row(self::EVENT_SEND_FAIL_SPIKE, self::RECEIVER_ADMIN);
        // The code SMS and the phone-changed notice
        // (customer only).
        $rows[] = self::row(self::EVENT_OTP_CODE, self::RECEIVER_CUSTOMER);
        $rows[] = self::row(self::EVENT_PHONE_CHANGED, self::RECEIVER_CUSTOMER);
        // The return status family text (rma.status_changed), C, A, V.
        $rows[] = self::row(self::EVENT_RMA, self::RECEIVER_CUSTOMER);
        $rows[] = self::row(self::EVENT_RMA, self::RECEIVER_ADMIN);
        $rows[] = self::row(self::EVENT_RMA, self::RECEIVER_VENDOR, '', '', true);
        // The call request alerts: A and V (V only in Multi-Vendor).
        $rows[] = self::row(self::EVENT_CALL, self::RECEIVER_ADMIN);
        $rows[] = self::row(self::EVENT_CALL, self::RECEIVER_VENDOR, '', '', true);
        $rows[] = self::row(self::EVENT_CALL_PRODUCT, self::RECEIVER_ADMIN);
        $rows[] = self::row(self::EVENT_CALL_PRODUCT, self::RECEIVER_VENDOR, '', '', true);
        // The back-in-stock text: C.
        $rows[] = self::row(self::EVENT_BIS, self::RECEIVER_CUSTOMER);
        // The gift certificate texts: the status family and
        // "updated", C.
        $rows[] = self::row(self::EVENT_GIFT, self::RECEIVER_CUSTOMER);
        $rows[] = self::row(self::EVENT_GIFT_UPDATED, self::RECEIVER_CUSTOMER);
        // The vendor's texts for an order status change (the family
        // text, used by every status) and for an order update, and the vendor plan change texts for A and V. All
        // Multi-Vendor only.
        $rows[] = self::row(self::EVENT_STATUS, self::RECEIVER_VENDOR, '', '', true);
        $rows[] = self::row(self::EVENT_UPDATED, self::RECEIVER_VENDOR, '', '', true);
        $rows[] = self::row(self::EVENT_PLAN, self::RECEIVER_ADMIN, '', '', true);
        $rows[] = self::row(self::EVENT_PLAN, self::RECEIVER_VENDOR, '', '', true);
        // The review, discussion and message texts (V rows only in
        // Multi-Vendor).
        foreach (self::COMMUNITY as $community_event => $community_receivers) {
            foreach ($community_receivers as $community_receiver) {
                // M3.5 review M4. Core declares vendor_to_admin only in Multi-Vendor.
                $is_vendor = $community_receiver === self::RECEIVER_VENDOR
                    || $community_event === 'vendor_communication.vendor_to_admin_message_received';
                $rows[] = self::row($community_event, $community_receiver, '', '', $is_vendor);
            }
        }

        return $rows;
    }

    /**
     * True for the code and security texts (CODE_EVENTS).
     */
    public static function isCodeEvent(string $event_id): bool
    {
        return in_array($event_id, self::CODE_EVENTS, true);
    }

    /**
     * Language variable name of a template (without the "Languages::" context).
     */
    public static function langvar(string $event_id, string $receiver): string
    {
        return self::LANGVAR_PREFIX . $event_id . '.' . $receiver;
    }

    /**
     * Inverse of langvar(): null when the name is not a template language variable.
     *
     * @return array{event_id:string,receiver:string}|null
     */
    public static function parseLangvar(string $name): ?array
    {
        if (strpos($name, self::LANGVAR_PREFIX) !== 0) {
            return null;
        }
        $rest = substr($name, strlen(self::LANGVAR_PREFIX));
        $dot = strrpos($rest, '.');
        if ($dot === false || $dot === 0 || $dot === strlen($rest) - 1) {
            return null;
        }

        return ['event_id' => substr($rest, 0, $dot), 'receiver' => substr($rest, $dot + 1)];
    }

    /**
     * Placeholders a text of this event and receiver may use without "Save anyway".
     *
     * @return array<int,string>
     */
    public static function allowedPlaceholders(string $event_id, string $receiver): array
    {
        // A code text knows its own few names only.
        if (isset(self::CODE_PLACEHOLDERS[$event_id])) {
            return self::CODE_PLACEHOLDERS[$event_id];
        }

        // A declared event adds the placeholder names of its declaration.
        // A shipped event (order.shipment_updated) knows its own names even
        // before the declarations are registered (seeding, unit tests).
        $declared = array_merge(
            self::EVENT_PLACEHOLDERS[$event_id] ?? [],
            self::$declared[$event_id]['placeholders'] ?? []
        );

        if ($declared === []) {
            return self::PLACEHOLDERS;
        }

        return array_values(array_unique(array_merge(self::PLACEHOLDERS, $declared)));
    }

    /**
     * The placeholder names (and the secret ones) of the declared events, so
     * the Templates
     * page and the unknown-placeholder check know {tracking} of a declaration. Set once per request by the container.
     *
     * @param array<string,array{placeholders:array<int,string>,secret:array<int,string>}> $declared event id => names
     */
    public static function registerDeclared(array $declared): void
    {
        self::$declared = $declared;
    }

    /**
     * Placeholders whose value is a secret (OTP code, password-reset link): masked in every log copy (D7).
     * Empty in Phase 1; the OTP events of Phase 3 add theirs here.
     *
     * @return array<int,string>
     */
    public static function secretPlaceholders(string $event_id = ''): array
    {
        // The secret names of a declared event (`secret` of format v2).
        // Plus the secret names every build knows (the recovery SMS reset
        // link).
        return $event_id === '' ? [] : array_values(array_unique(array_merge(
            self::EVENT_SECRETS[$event_id] ?? [],
            self::$declared[$event_id]['secret'] ?? []
        )));
    }

    public static function statusLangvar(string $code): string
    {
        return 'kwtsms.status.' . strtoupper($code);
    }

    public static function currencyLangvar(string $iso): string
    {
        return 'kwtsms.currency.' . strtoupper($iso);
    }

    /**
     * @return array<string,mixed>
     */
    private static function row(
        string $event_id,
        string $receiver,
        string $parent = '',
        string $status = '',
        bool $mve_only = false
    ): array {
        return [
            'event_id' => $event_id,
            'receiver' => $receiver,
            'langvar' => self::langvar($event_id, $receiver),
            'parent' => $parent,
            'status' => $status,
            'placeholders' => self::allowedPlaceholders($event_id, $receiver),
            'secret' => self::secretPlaceholders($event_id),
            'mve_only' => $mve_only,
        ];
    }
}
