<?php

/*
 * FILE:      upgrades/1.4.1/migrations/20261127054800_kwtsms_1_4_1.php
 * CREATED:   2026-11-27 05:48 +03
 * TASK:      596
 * AUTHOR:    kwtSMS
 * WHAT:      Phinx migration of the kwtSMS 1.4.1 upgrade packages. It changes nothing: 1.4.1 has no schema change.
 * WHY:       1.4.1 only adds CS-Cart and Multi-Vendor 4.22.1 support (addon.xml core_version max). The package gates
 *            require every upgrades/<version> to carry one migration and a post.php, and the Upgrade Center expects
 *            a migration list in package.json, so this empty one keeps the chain uniform. The class is Kwtsms141
 *            because Phinx derives it from the file name (Util::mapFileNameToClassName).
 * USAGE:     Upgrade Center > Upload upgrade package (tools/build-upgrade-package.sh --from 1.4.0 --to 1.4.1, or an
 *            earlier --from, which also carries the migrations in between).
 * DEPENDS:   Phinx (AbstractMigration).
 */

defined('BOOTSTRAP') or die('Access denied');

use Phinx\Migration\AbstractMigration;

class Kwtsms141 extends AbstractMigration
{
    /**
     * Nothing to do (no schema change in 1.4.1).
     *
     * @return void
     */
    public function up()
    {
    }

    /**
     * Nothing to undo.
     *
     * @return void
     */
    public function down()
    {
    }
}
