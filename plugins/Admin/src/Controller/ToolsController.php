<?php
declare(strict_types=1);

namespace Admin\Controller;

use App\Controller\Component\StringComponent;
use Cake\Core\Configure;

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 1.0.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */

use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Imagick\Driver;
use App\Model\Entity\Page;
use Cake\View\JsonView;

class ToolsController extends AdminAppController
{

    public bool $formProtectionEnabled = false;

    public function initialize(): void
    {
        parent::initialize();
        $this->addViewClasses([JsonView::class]);
    }

    public function doTmpFileUpload(): void
    {
        $this->request = $this->request->withParam('_ext', 'json');

        // check if uploaded file is pdf
        $upload = $this->getRequest()->getData('upload');

        // non-pdf files will return false
        if (mime_content_type($upload->getStream()->getMetadata('uri')) != 'application/pdf') {
            $message = __('The_uploaded_file_needs_to_have_the_format:_{0}', ['PDF']);
            $this->set([
                'status' => 0,
                'msg' => $message,
            ]);
            $this->viewBuilder()->setOption('serialize', ['status', 'msg']);
            return;
        }

        $filename = StringComponent::createRandomString(10) . '.pdf';
        $filenameWithPath = Configure::read('app.tmpUploadFilesDir') . DS . $filename;

        $upload->moveTo(WWW_ROOT . $filenameWithPath);

        $this->set([
            'status' => 1,
            'text' => __('Filename_General-terms-and-conditions_admin') . '.pdf',
            'filename' => $filenameWithPath,
        ]);
        $this->viewBuilder()->setOption('serialize', ['status', 'text', 'filename']);
    }

    public function doTmpImageUpload(): void
    {
        $this->processTmpImageUpload();
    }

    public function doTmpPageImageUpload(): void
    {
        $this->processTmpImageUpload(
            minWidth: Page::IMAGE_UPLOAD_MIN_WIDTH,
            maxAspectRatio: Page::IMAGE_UPLOAD_MAX_ASPECT_RATIO,
        );
    }

    private function processTmpImageUpload(?int $minWidth = null, ?int $maxWidth = null, ?float $maxAspectRatio = null): void
    {
        $this->request = $this->request->withParam('_ext', 'json');

        // check if uploaded file is image file
        $upload = $this->getRequest()->getData('upload');
        $uploadedFile = (string) $upload->getStream()->getMetadata('uri');
        $mimeType = mime_content_type($uploadedFile);
        $extension = array_search($mimeType, Configure::read('app.allowedImageMimeTypes'), true);

        // non-image files will return false
        if ($extension === false) {
            $message = __('The_uploaded_file_needs_to_have_the_format:_{0}', [join(', ', array_keys(Configure::read('app.allowedImageMimeTypes')))]);
            $this->set([
                'status' => 0,
                'msg' => $message,
            ]);
            $this->viewBuilder()->setOption('serialize', ['status', 'msg']);
            return;
        }

        $imageInfo = getimagesize($uploadedFile);
        if ($imageInfo === false) {
            $message = __('The_uploaded_file_needs_to_have_the_format:_{0}', [join(', ', array_keys(Configure::read('app.allowedImageMimeTypes')))]);
            $this->set([
                'status' => 0,
                'msg' => $message,
            ]);
            $this->viewBuilder()->setOption('serialize', ['status', 'msg']);
            return;
        }

        if ($minWidth !== null && $imageInfo[0] < $minWidth) {
            $message = __('The image width needs to be at least {0} pixels.', [(int) $minWidth]);
            $this->set([
                'status' => 0,
                'msg' => $message,
            ]);
            $this->viewBuilder()->setOption('serialize', ['status', 'msg']);
            return;
        }

        if ($maxWidth !== null && $imageInfo[0] > $maxWidth) {
            $message = __('The image width needs to be at most {0} pixels.', [(int) $maxWidth]);
            $this->set([
                'status' => 0,
                'msg' => $message,
            ]);
            $this->viewBuilder()->setOption('serialize', ['status', 'msg']);
            return;
        }

        if ($maxAspectRatio !== null && $imageInfo[1] > 0 && ($imageInfo[0] / $imageInfo[1]) > $maxAspectRatio) {
            $message = __('The image format is not ok, the aspect ratio (width / height) needs to be at most {0}. Current aspect ratio is {1}.', [$maxAspectRatio, Configure::read('app.numberHelper')->formatAsDecimal($imageInfo[0] / $imageInfo[1], 2)]);
            $this->set([
                'status' => 0,
                'msg' => $message,
            ]);
            $this->viewBuilder()->setOption('serialize', ['status', 'msg']);
            return;
        }

        $filename = StringComponent::createRandomString(10) . '.' . strtolower((string) $extension);
        $filenameWithPath = Configure::read('app.tmpUploadImagesDir') . DS . $filename;
        $upload->moveTo(WWW_ROOT . $filenameWithPath);

        $manager = new ImageManager(new Driver());
        $manager->decodePath(WWW_ROOT . $filenameWithPath)
            ->scaleDown($maxWidth ?? $this->getMaxTmpUploadFileSize())
            ->save(WWW_ROOT . $filenameWithPath, quality: 100);

        $this->set([
            'status' => 1,
            'filename' => $filenameWithPath,
        ]);
        $this->viewBuilder()->setOption('serialize', ['status', 'filename']);
    }

    public function rotateImage(): void
    {
        $this->request = $this->request->withParam('_ext', 'json');

        $filename = (string) $this->getRequest()->getData('filename');
        $tmpUploadImagesDir = Configure::read('app.tmpUploadImagesDir');
        if (!preg_match('/^' . preg_quote($tmpUploadImagesDir . DS, '/') . '[a-zA-Z0-9]+\.[a-z]+$/', $filename)
            || !is_file(WWW_ROOT . $filename)) {
            $this->set([
                'status' => 0,
                'msg' => 'filename wrong',
            ]);
            $this->viewBuilder()->setOption('serialize', ['status', 'msg']);
            return;
        }

        // check if uploaded file is image file
        $uploadedFile = WWW_ROOT . $filename;

        $direction = $this->getRequest()->getData('direction');

        $directionInDegrees = null;
        if ($direction == 'CW') {
            $directionInDegrees = 90;
        }
        if ($direction == 'ACW') {
            $directionInDegrees = -90;
        }
        if (is_null($directionInDegrees)) {
            $message = 'direction wrong';
            $this->set([
                'status' => 0,
                'msg' => $message,
            ]);
            $this->viewBuilder()->setOption('serialize', ['status', 'msg']);
            return;
        }

        $formatInfo = getimagesize($uploadedFile);

        // non-image files will return false
        if ($formatInfo === false || !in_array($formatInfo['mime'], Configure::read('app.allowedImageMimeTypes'))) {
            $message = __('The_uploaded_file_needs_to_have_the_format:_{0}', [join(', ', array_keys(Configure::read('app.allowedImageMimeTypes')))]);
            $this->set([
                'status' => 0,
                'msg' => $message,
            ]);
            $this->viewBuilder()->setOption('serialize', ['status', 'msg']);
            return;
        }

        $manager = new ImageManager(new Driver());
        $manager->decodePath($uploadedFile)
            ->rotate($directionInDegrees)
            ->save($uploadedFile, quality: 100);

        $rotatedImageSrc = $filename . '?' . StringComponent::createRandomString(3);

        $this->set([
            'status' => 1,
            'rotatedImageSrc' => $rotatedImageSrc
        ]);
        $this->viewBuilder()->setOption('serialize', ['status', 'rotatedImageSrc']);
    }

    /*
     * On uploading images are resized to fit to the maximum possibly required ...ImageSizes from app.config.php
     * return int
     */
    protected function getMaxTmpUploadFileSize(): int
    {

        $actTmpUploadFileSize = 0;
        $confKey = 'ImageSizes';

        // get all config keys "*ImageSizes"
        $imageSizes = Configure::read('app');
        foreach (array_keys($imageSizes) as $appKey) {
            if (strlen($appKey) < strlen($confKey) // prevent warnings of strrpos()
                || strrpos($appKey, $confKey, strlen($confKey) * (-1)) === false
                || !is_array($imageSizes[$appKey])
            ) {
                continue;
            }

            foreach ($imageSizes[$appKey] as $key => $value) {
                if ($key <= $actTmpUploadFileSize) {
                    continue;
                }
                $actTmpUploadFileSize = $key;
            }
        }

        return $actTmpUploadFileSize;
    }
}
