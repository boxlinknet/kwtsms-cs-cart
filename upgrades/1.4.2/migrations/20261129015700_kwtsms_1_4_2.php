<?php

/*
 * FILE:      upgrades/1.4.2/migrations/20261129015700_kwtsms_1_4_2.php
 * CREATED:   2026-11-29 01:57 +03
 * TASK:      596
 * AUTHOR:    kwtSMS
 * WHAT:      Phinx migration of the kwtSMS 1.4.2 upgrade packages. It changes nothing: 1.4.2 has no schema change.
 * WHY:       1.4.2 only fixes the admin layout at phone width (Templates page and Dashboard counters, CSS and one
 *            template class). The package gates require every upgrades/<version> to carry one migration and a
 *            post.php, and the Upgrade Center expects a migration list in package.json, so this empty one keeps
 *            the chain uniform. The class is Kwtsms142 because Phinx derives it from the file name
 *            (Util::mapFileNameToClassName).
 * USAGE:     Upgrade Center > Upload upgrade package (tools/build-upgrade-package.sh --from 1.4.0 --to 1.4.2, or an
 *            earlier --from, which also carries the migrations in between).
 * DEPENDS:   Phinx (AbstractMigration).
 */

defined('BOOTSTRAP') or die('Access denied');

use Phinx\Migration\AbstractMigration;

class Kwtsms142 extends AbstractMigration
{
    /**
     * Nothing to do (no schema change in 1.4.2).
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
