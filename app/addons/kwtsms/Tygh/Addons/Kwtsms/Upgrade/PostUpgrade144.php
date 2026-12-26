<?php

/*
 * FILE:      app/addons/kwtsms/Tygh/Addons/Kwtsms/Upgrade/PostUpgrade144.php
 * AUTHOR:    kwtSMS
 * WHAT:      The content step of 1.4.4: a language variable whose stored value still equals the 1.4.3 text gets the new
 *            wording. It writes no setting, switch, template or version.
 * WHY:       An upgraded store keeps its stored texts. A new class, because the Upgrade Center request has the old
 *            kwtsms classes loaded.
 * USAGE:     PostUpgrade144::runReported() in upgrades/1.4.4/scripts/post.php; run() throws. Safe to repeat.
 * DEPENDS:   SchemesManager, PostRefresh, Shipped143Terms.php and the add-on files of the new build on disk.
 */

namespace Tygh\Addons\Kwtsms\Upgrade;

use Tygh\Addons\SchemesManager;

class PostUpgrade144
{
    private const ADDON = 'kwtsms';
    private const VERSION = '1.4.4';

    /**
     * @return array<string,array<string,string>> name => lang => 1.4.3 text
     */
    public static function shipped143(): array
    {
        return (array) require __DIR__ . '/Shipped143Terms.php';
    }

    /**
     * @return int Number of texts replaced
     *
     * @throws \RuntimeException When the files on disk are older than this step
     */
    public static function run(): int
    {
        SchemesManager::clearInternalCache(self::ADDON);
        $scheme = SchemesManager::getScheme(self::ADDON);
        if ($scheme === null || version_compare((string) $scheme->getVersion(), self::VERSION, '<')) {
            throw new \RuntimeException('the add-on files on disk are older than ' . self::VERSION);
        }

        return PostRefresh::refreshUneditedValues((array) $scheme->getLanguageValues(false), self::shipped143());
    }

    /**
     * Never throws into the Upgrade Center: a failure is one red notice and one line in the PHP error log.
     *
     * @return bool True when the step finished
     */
    public static function runReported(): bool
    {
        try {
            self::run();

            return true;
        } catch (\Throwable $e) {
            error_log('kwtsms: upgrade.content_failed: ' . get_class($e) . ': ' . $e->getMessage());
            fn_set_notification('E', __('error'), fn_html_escape(
                'kwtsms ' . self::VERSION . ': the post-upgrade step failed (' . get_class($e) . '). Upload the '
                . 'upgrade package again; the step is safe to repeat. Details are in the PHP error log.'
            ));

            return false;
        }
    }
}
