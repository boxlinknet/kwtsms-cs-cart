<?php

/*
 * FILE:      upgrades/1.4.3/migrations/20261214013000_kwtsms_1_4_3.php
 * AUTHOR:    kwtSMS
 * WHAT:      Phinx migration of the kwtSMS 1.4.3 upgrade packages. It changes nothing: 1.4.3 has no schema change.
 * WHY:       1.4.3 only changes the FAQ link of the Help page. The package gates require every upgrades/<version> to carry one migration and a
 *            post.php, and the Upgrade Center expects a migration list in package.json, so this empty one keeps
 *            the chain uniform. The class is Kwtsms143 because Phinx derives it from the file name
 *            (Util::mapFileNameToClassName).
 * USAGE:     Upgrade Center > Upload upgrade package (tools/build-upgrade-package.sh --from 1.4.2 --to 1.4.3, or an
 *            earlier --from, which also carries the migrations in between).
 * DEPENDS:   Phinx (AbstractMigration).
 */

defined('BOOTSTRAP') or die('Access denied');

use Phinx\Migration\AbstractMigration;

class Kwtsms143 extends AbstractMigration
{
    /**
     * Nothing to do (no schema change in 1.4.3).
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
