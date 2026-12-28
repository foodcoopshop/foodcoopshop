<?php
declare(strict_types=1);

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 4.3.1
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */

use App\Test\TestCase\AppCakeTestCase;
use App\Test\TestCase\Traits\AppIntegrationTestTrait;
use App\Test\TestCase\Traits\LoginTrait;
use Cake\Core\Configure;

class ToolsControllerTest extends AppCakeTestCase
{

    use AppIntegrationTestTrait;
    use LoginTrait;

    public function testRotateImageInTmpUploadDir(): void
    {
        $filename = Configure::read('app.tmpUploadImagesDir') . DS . 'rotatetest1.jpg';
        $file = WWW_ROOT . $filename;
        copy(WWW_ROOT . 'img/tests/test-image.jpg', $file);
        $hashBefore = md5_file($file);

        $this->loginAsCustomer();
        $this->ajaxPost('/admin/tools/ajaxRotateImage', [
            'filename' => $filename,
            'direction' => 'CW',
        ]);
        $response = $this->getJsonDecodedResponse();
        $this->assertEquals(1, $response->status);
        clearstatcache();
        $this->assertNotEquals($hashBefore, md5_file($file));

        unlink($file);
    }

    public function testRotateImageOutsideTmpUploadDirIsNotAllowed(): void
    {
        $filename = '/img/tests/rotatetest2.jpg';
        $file = WWW_ROOT . $filename;
        copy(WWW_ROOT . 'img/tests/test-image.jpg', $file);
        $hashBefore = md5_file($file);

        $this->loginAsCustomer();
        foreach ([
            $filename,
            Configure::read('app.tmpUploadImagesDir') . DS . '..' . DS . '..' . $filename,
        ] as $manipulatedFilename) {
            $this->ajaxPost('/admin/tools/ajaxRotateImage', [
                'filename' => $manipulatedFilename,
                'direction' => 'CW',
            ]);
            $response = $this->getJsonDecodedResponse();
            $this->assertEquals(0, $response->status);
        }
        clearstatcache();
        $this->assertEquals($hashBefore, md5_file($file));

        unlink($file);
    }

}
