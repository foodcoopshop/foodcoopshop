<?php
declare(strict_types=1);

use Cake\Core\Configure;
use Cake\Utility\Filesystem;
use Migrations\BaseMigration;

class RemoveSliders extends BaseMigration
{
    public function up(): void
    {
        $this->execute("DELETE FROM `fcs_action_logs` WHERE `type` IN ('slider_added', 'slider_changed', 'slider_deleted');");

        $this->table('fcs_sliders')->drop()->save();

        $sliderImagesDir = WWW_ROOT . ltrim(Configure::read('app.uploadedImagesDir'), DS) . DS . 'sliders';
        if (is_dir($sliderImagesDir)) {
            (new Filesystem())->deleteDir($sliderImagesDir);
        }
    }

}
