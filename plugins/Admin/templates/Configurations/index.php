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
use App\Model\Entity\Configuration;

$this->element('addScript', [
    'script' => Configure::read('app.jsNamespace') . ".Admin.init(); $('table.list').show();"
]);

$groupIcons = [
    Configuration::GROUP_FOODCOOP => 'home',
    Configuration::GROUP_PICKUP_DAY => 'calendar-alt',
    Configuration::GROUP_ORDERS => 'shopping-cart',
    Configuration::GROUP_PRODUCTS => 'carrot',
    Configuration::GROUP_PAYMENTS => 'euro-sign',
    Configuration::GROUP_INVOICES => 'file-invoice',
    Configuration::GROUP_MEMBERS => 'users',
    Configuration::GROUP_SELF_SERVICE => 'shopping-bag',
    Configuration::GROUP_WEBSITE => 'paint-brush',
    Configuration::GROUP_NETWORK => 'network-wired',
    Configuration::GROUP_SYSTEM => 'server',
];

$showNetworkSyncDomains = Configure::read('appDb.FCS_NETWORK_PLUGIN_ENABLED');
$visibleGroups = array_filter($configurationGroups, function ($group, $groupId) use ($showNetworkSyncDomains) {
    return !empty($group['editable']) || !empty($group['readonly']) || ($groupId == Configuration::GROUP_NETWORK && $showNetworkSyncDomains);
}, ARRAY_FILTER_USE_BOTH);
?>
<div id="configurations">

    <div class="filter-container">
        <h1><?php echo $title_for_layout; ?></h1>
        <div class="right">
            <?php echo $this->element('headerIcons', ['helperLink' => $this->Html->getDocsUrl(__('docs_route_settings'))]); ?>
        </div>
    </div>

    <?php
        echo $this->element('navTabs/configurationNavTabs', [
            'key' => 'configurations',
        ]);
    ?>

    <div class="configuration-group-nav">
        <?php foreach ($visibleGroups as $groupId => $group) { ?>
            <a class="btn btn-outline-light" href="#configuration-group-<?php echo $groupId; ?>">
                <i class="fas fa-fw ok fa-<?php echo $groupIcons[$groupId] ?? 'cog'; ?>"></i> <?php echo $group['label']; ?>
            </a>
        <?php } ?>
    </div>

    <?php foreach ($visibleGroups as $groupId => $group) { ?>

        <div class="configuration-group" id="configuration-group-<?php echo $groupId; ?>">

        <h2>
            <i class="fas fa-fw fa-<?php echo $groupIcons[$groupId] ?? 'cog'; ?>"></i>
            <?php echo $group['label']; ?>
        </h2>

        <table class="list no-hover no-clone-last-row no-stretch">

            <colgroup>
                <col class="setting" />
                <col class="icon" />
                <col />
            </colgroup>

            <?php foreach ($group['editable'] as $configuration) { ?>
                <tr>
                    <td class="first"><?php echo $configuration->fulltext; ?></td>
                    <td class="center">
                        <?php
                        echo $this->Html->link(
                            '<i class="fas fa-pencil-alt ok"></i>',
                            $this->Slug->getConfigurationEdit($configuration->name),
                            [
                                'class' => 'btn btn-outline-light',
                                'title' => __('Edit'),
                                'escape' => false
                            ]
                        );
                        ?>
                    </td>
                    <td><?php echo $this->Configuration->getDisplayValue($configuration); ?></td>
                </tr>
            <?php } ?>

            <?php foreach ($group['readonly'] as $row) { ?>
                <tr class="readonly">
                    <td class="first">
                        <?php echo $row['label']; ?>
                        <?php if ($row['key'] != '') { ?>
                            <br /><span class="small configuration-key"><?php echo $row['key']; ?></span>
                        <?php } ?>
                    </td>
                    <td class="center">
                        <i class="fas fa-lock not-ok" title="<?php echo __('This setting can not be changed in the admin area.'); ?>"></i>
                    </td>
                    <td><?php echo $row['value']; ?></td>
                </tr>
            <?php } ?>

            <?php if ($groupId == Configuration::GROUP_NETWORK && $showNetworkSyncDomains) { ?>
            <tr>
                <td class="first">
                    <b><?php echo __('Remote_foodcoops'); ?></b>
                    <br /><div class="small"><?php echo __('Foodcoops_with_which_manufacturers_can_synchronize_their_product_data.'); ?><br /><a target="_blank" href="<?php echo $this->Network->getNetworkPluginDocs(); ?>"><?php echo __('Info_page_for_network_module'); ?></a></div>
                </td>
                <?php if (!Configure::read('appDb.FCS_USE_VARIABLE_MEMBER_FEE')) { ?>
                <td colspan="2" class="sync-domain-list">
                <?php
                    echo $this->Html->link('<i class="fas fa-plus-circle ok"></i>', $this->Network->getSyncDomainAdd(), [
                        'class' => 'btn btn-outline-light',
                        'title' => __('Add_remote_foodcoop'),
                        'escape' => false
                    ]);
                if (!empty($syncDomains)) {
                    echo '<table class="list">';
                    echo '<tr class="sort">';
                    echo '<th class="stretch">'.__('Domain').'</th>';
                    echo '<th>'.__('Active').'</th>';
                    echo '<th></th>';
                    echo '</th>';
                }

                foreach ($syncDomains as $syncDomain) {
                    echo '<tr>';
                    echo '<td>'.$syncDomain->domain.'</td>';
                    echo '<td align="center">';
                    if ($syncDomain->active == 1) {
                        echo '<i class="fas fa-check-circle ok"></i>';
                    } else {
                        echo '<i class="fas fa-minus-circle not-ok"></i>';
                    }
                    echo '</td>';
                    echo '<td>';
                    echo $this->Html->link(
                        '<i class="fas fa-pencil-alt ok"></i>',
                        $this->Network->getSyncDomainEdit($syncDomain->id),
                        [
                            'class' => 'btn btn-outline-light',
                            'title' => __('Edit'),
                            'escape' => false
                        ]
                    );
                    echo '</td>';
                    echo '<tr>';
                }
                if (!empty($syncDomains)) {
                    echo '</table>';
                }
                    ?>
                </td>
                <?php } else { ?>
                <td colspan="2"><p><?php echo __('As_long_as_the_variable_member_fee_is_active_no_remote_foodcoops_can_be_added_for_this_foodcoop.'); ?></p></td>
                <?php } ?>
        </tr>
        <?php } ?>

        </table>

        </div>

    <?php } ?>

</div>
