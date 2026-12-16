<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * fcs_cart_product_units only held one column for each cart product: it is now a column of fcs_cart_products
 */
class MoveOrderedQuantityInUnitsToCartProducts extends BaseMigration
{
    public function up(): void
    {
        $this->execute("ALTER TABLE `fcs_cart_products` ADD `ordered_quantity_in_units` DECIMAL(10,3) UNSIGNED NULL DEFAULT NULL AFTER `amount`;");
        $this->execute("UPDATE `fcs_cart_products` cp
            JOIN `fcs_cart_product_units` cpu ON cp.`id_cart_product` = cpu.`id_cart_product`
            SET cp.`ordered_quantity_in_units` = cpu.`ordered_quantity_in_units`;");
        $this->table('fcs_cart_product_units')->drop()->save();
    }

}
