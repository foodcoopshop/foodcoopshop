<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class AddActivateNewPasswordCodeCreated extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $sql = "ALTER TABLE `fcs_customer` ADD `activate_new_password_code_created` DATETIME NULL DEFAULT NULL AFTER `activate_new_password_code`;";
        $this->execute($sql);
        $sql = "UPDATE `fcs_customer` SET `activate_new_password_code` = NULL;";
        $this->execute($sql);
    }
}
