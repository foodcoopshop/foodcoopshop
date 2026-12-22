<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddIndexForCartProducts extends BaseMigration
{
    public function change(): void
    {
        $this->table('fcs_cart_products')
            ->addIndex(['id_cart'])
            ->update();
    }
}
