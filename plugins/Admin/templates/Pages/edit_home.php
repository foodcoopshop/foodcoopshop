<?php
declare(strict_types=1);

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

use Cake\Core\Configure;
use App\Controller\Component\StringComponent;
use App\Model\Entity\Block;
use App\Model\Entity\Page;

$this->element('addScript', [
    'script' =>
        Configure::read('app.jsNamespace') . ".Admin.init();" .
        Configure::read('app.jsNamespace') . ".Editor.initBig('pages-content');" .
        Configure::read('app.jsNamespace') . ".Upload.initImageUpload('body.pages .page-image-wrapper .add-image-button', foodcoopshop.Upload.savePageTmpImageInForm);" .
        Configure::read('app.jsNamespace') . ".Admin.initHomeBlocksEditor();" .
        Configure::read('app.jsNamespace') . ".Admin.initHeaderPromoVisibility('body.pages .page-image-wrapper a.add-image-button', 'body.pages input[name=\\\"Pages[delete_image]\\\"]', '.header-promo-section');" .
        Configure::read('app.jsNamespace') . ".Admin.initForm();
    "
]);

$idForImageUpload = StringComponent::createRandomString(6);
$imageSrc = $this->Html->getHomeImageSrc('single');
if (!empty($this->request->getData('Pages.tmp_image'))) {
    $imageSrc = str_replace('\\', '/', (string) $this->request->getData('Pages.tmp_image'));
}
$imageExists = $imageSrc != '';

$preparedBlocks = [];
foreach ($blocks as $index => $block) {
    $rowKey = !empty($block['id']) ? 'block-' . (string) $block['id'] : 'block-temp-' . $index;
    $preparedBlocks[] = [
        'rowKey' => $rowKey,
        'block' => $block,
    ];
}
?>

<div class="filter-container">
    <h1><?php echo $title_for_layout; ?></h1>
    <div class="right">
        <a href="javascript:void(0);" class="btn btn-success submit"><i
            class="fa-fw fas fa-check"></i> <?php echo __('Save'); ?></a> <a href="javascript:void(0);"
            class="btn btn-outline-light cancel"><i class="fa-fw fas fa-times"></i> <?php echo __('Cancel'); ?></a>
            
        <?php echo $this->element('helpIcon', ['link' => $this->Html->getDocsUrl(__('docs_route_redesign'))]); ?>
    </div>
</div>

<div class="sc"></div>

<?php

echo $this->Form->create($page, [
    'class' => 'fcs-form',
    'novalidate' => 'novalidate',
    'url' => $this->Slug->getPageEditHome(),
    'id' => 'pageEditForm'
]);

$this->Form->unlockField('Blocks');

echo $this->Form->hidden('referer', ['value' => $referer]);

echo '<div class="page-header-layout">';
echo '<div class="page-header-image-column">';

echo '<section class="home-edit-section home-edit-section-header-image">';
    echo '<h2>' . __('Header image') . '</h2>';
    echo '<div class="input">';
        echo '<div class="page-image-wrapper">';
            echo $this->Html->link(
                $imageExists ? $this->Html->image($imageSrc) : '<i class="fas fa-plus-square"></i> ' . __('Header image upload'),
                'javascript:void(0);',
                [
                    'class' => 'btn btn-outline-light add-image-button ' . ($imageExists ? 'uploaded' : ''),
                    'title' => __('Upload_new_image_or_change_it'),
                    'data-object-id' => $idForImageUpload,
                    'escape' => false,
                ]
            );
            $imageLabel = __('min {0}px width', [number_format(Page::IMAGE_UPLOAD_MIN_WIDTH, 0, ',', '.')]);
            $imageLabel .= '<br />' . __('max {0}:1 ratio', [Page::IMAGE_UPLOAD_MAX_ASPECT_RATIO]);
            if ($imageExists) {
                $imageLabel .= '<br />' . __('Click_on_image_to_change_it.');
            }
            echo '<span class="small">' . $imageLabel . '</span>';
        echo '</div>';
        echo $this->Form->hidden('Pages.tmp_image');
        $this->Form->unlockField('Pages.tmp_image');
    echo '</div>';
echo '</section>';

if ($imageExists) {
    echo '<div class="warning">';
        echo $this->Form->control('Pages.delete_image', [
            'label' => __('Delete_image?') . ' <span class="after small">'.__('Check_and_do_not_forget_to_click_save_button._admin').'</span>',
            'type' => 'checkbox',
            'escape' => false,
        ]);
    echo '</div>';
}

echo '</div>';

echo '<section class="home-edit-section home-edit-section-header-promo page-header-info-column header-promo-section' . ($imageExists ? '' : ' hide') . '">';
    echo '<h2>' . __('Header infos') . ' ' . '(' . __('only for logged out users') . ')</h2>';
echo '<div class="header-promo-actions-editor">';
echo $this->element('headerPromoFields');
echo '</div>';
echo '</section>';

echo '</div>';

echo '<section class="home-edit-section home-edit-section-info-text">';
echo '<h2>' . __('Info text') . ' ' . '(' . __('visible to all users') . ')</h2>';
echo '<div class="home-edit-info-text-row">';
    echo '<div class="home-edit-info-text-label">';
        echo '<p class="small"><a href="'.$this->Html->getDocsUrl(__('docs_route_wysiwyg_editor')).'" target="_blank">'.__('How_do_I_use_the_WYSIWYG_editor?').'</a></p>';
    echo '</div>';
    echo '<div class="home-edit-info-text-editor">';
        echo $this->Form->control('Pages.content', [
            'type' => 'textarea',
            'value' => $homeText,
            'label' => false,
        ]);
    echo '</div>';
echo '</div>';
echo '</section>';

echo '<section class="home-edit-section home-edit-section-blocks">';
echo '<div class="home-blocks-editor">';
    echo '<div class="home-blocks-editor-header">';
        echo '<h2>' . __('Blocks') . ' ' . '(' . __('only for logged out users') . ')</h2>';
        echo '<a href="javascript:void(0);" class="btn btn-success add-home-block-button"><i class="fa-fw fas fa-plus"></i> ' . ($isMobile ? __('Block') : __('Add block')) . '</a>';
    echo '</div>';

    echo '<div class="home-blocks-empty-state' . (count($preparedBlocks) > 0 ? ' hide' : '') . '">';
        echo '<div class="home-blocks-empty-text">' . __('No home block has been created yet.') . '</div>';
        echo '<div class="home-blocks-empty-separator"></div>';
    echo '</div>';

    echo '<div class="home-blocks-list">';
        foreach ($preparedBlocks as $preparedBlock) {
            echo $this->element('homeBlockRow', [
                'rowKey' => $preparedBlock['rowKey'],
                'block' => $preparedBlock['block'],
                'isTemplate' => false,
                'templateKey' => '',
            ]);
        }
        echo $this->element('homeBlockRow', [
            'block' => [],
            'isTemplate' => true,
            'templateKey' => '__INDEX__',
        ]);
    echo '</div>';
echo '</div>';
echo '</section>';

echo '<section class="home-edit-section home-edit-section-map">';
echo '<h2>' . __('Map') . ' ' . '(' . __('visible to all users') . ')</h2>';
echo $this->Form->control('Configurations.FCS_FOODCOOPS_MAP_ENABLED', [
    'type' => 'checkbox',
    'label' => __('Configuration_text_FCS_FOODCOOPS_MAP_ENABLED'),
    'checked' => $foodcoopsMapEnabled,
    'escape' => false,
]);
echo '</section>';

echo '<section class="home-edit-section home-edit-section-metadata">';
    echo '<h2>' . __('Search engine metadata') . '</h2>';
    echo $this->Form->control('Configurations.FCS_HOME_META_TITLE', [
        'type' => 'text',
        'label' => __('Title'),
        'placeholder' => $this->Html->getDefaultHomeTitle(),
        'value' => $this->request->getData('Configurations.FCS_HOME_META_TITLE', $homeMetadata['FCS_HOME_META_TITLE'] ?? ''),
    ]);
    echo $this->Form->control('Configurations.FCS_HOME_META_DESCRIPTION', [
        'type' => 'textarea',
        'label' => __('Meta description'),
        'rows' => 3,
        'value' => $this->request->getData('Configurations.FCS_HOME_META_DESCRIPTION', $homeMetadata['FCS_HOME_META_DESCRIPTION'] ?? ''),
    ]);
echo '</section>';

echo $this->Form->end();

?>

<?php
echo $this->element('imageUploadForm', [
    'id' => $idForImageUpload,
    'action' => '/admin/tools/ajaxDoTmpPageImageUpload/',
    'imageExists' => $imageExists,
    'existingImageSrc' => $imageSrc,
]);

echo '<div id="home-block-upload-forms" class="hide">';
    foreach ($preparedBlocks as $preparedBlock) {
        $blockRow = $preparedBlock['block'];
        $blockImageSrc = '';
        if (!empty($blockRow['tmp_image'])) {
            $blockImageSrc = str_replace('\\', '/', (string) $blockRow['tmp_image']);
        } elseif (!empty($blockRow['image']) && !empty($blockRow['id'])) {
            $blockEntity = $blockRow instanceof Block ? $blockRow : new Block((array) $blockRow);
            $blockImageSrc = $this->Html->getBlockImageSrc($blockEntity);
        }

        echo $this->element('imageUploadForm', [
            'id' => $preparedBlock['rowKey'],
            'action' => '/admin/tools/ajaxDoTmpImageUpload/',
            'imageExists' => $blockImageSrc != '',
            'existingImageSrc' => $blockImageSrc,
        ]);
    }

    echo $this->element('imageUploadForm', [
        'id' => '__INDEX__',
        'action' => '/admin/tools/ajaxDoTmpImageUpload/',
        'imageExists' => false,
        'existingImageSrc' => '',
    ]);
echo '</div>';
?>
