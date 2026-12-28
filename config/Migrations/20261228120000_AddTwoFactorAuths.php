<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddTwoFactorAuths extends BaseMigration
{
    public function up(): void
    {
        $this->table('fcs_two_factor_auths')
            ->addColumn('id_customer', 'integer', [
                'default' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('secret', 'string', [
                'comment' => 'encrypted',
                'default' => null,
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('last_used_timeslice', 'biginteger', [
                'default' => '0',
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('failed_attempts', 'integer', [
                'default' => '0',
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('locked_until', 'datetime', [
                'default' => null,
                'null' => true,
            ])
            ->addColumn('reset_code', 'string', [
                'comment' => 'hashed',
                'default' => null,
                'limit' => 64,
                'null' => true,
            ])
            ->addColumn('reset_code_created', 'datetime', [
                'default' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'null' => true,
            ])
            ->addIndex(['id_customer'], ['unique' => true])
            ->addIndex(['reset_code'], ['unique' => true])
            ->create();
    }

    public function down(): void
    {
        $this->table('fcs_two_factor_auths')->drop()->save();
    }

}
