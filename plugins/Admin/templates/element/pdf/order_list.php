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

$pdf->setTextHelper($this->Text);
$pdf->setLeftMargin(16);

$title = $results[0]['ManufacturerName'] . ': '.__('Order_list_grouped_by').' ' . $groupTypeLabel;
$deliveryDateString = __('Delivery_day').': ' . $this->MyTime->getWeekdayName((int) date('N', strtotime($results[0]['OrderDetailPickupDay'])));
$deliveryDateString .= ', ' . date(Configure::read('app.timeHelper')->getI18Format('DateShortAlt'), strtotime($results[0]['OrderDetailPickupDay']));

$pdf->infoTextForFooter = $results[0]['ManufacturerName'] . ', ' . $deliveryDateString;
$pdf->setTitle($title);
$pdf->addPage();

$html = '<h2>' . $title . '</h2>';
$html .= '<p><b>' . $deliveryDateString . '</b>';
$deliveryDetails = ltrim((string) Configure::read('appDb.FCS_DELIVERY_DETAILS_FOR_MANUFACTURERS'));
if ($deliveryDetails != '') {
    // no space before punctuation, e.g. ", 15:00 to 17:00"
    if (!preg_match('/^[,;:)]/', $deliveryDetails)) {
        $html .= ' ';
    }
    $html .= $deliveryDetails;
}
$html .= '</p>';
$pdf->writeHTML($html);
$pdf->ln(5);

$widths = [
    33,
    232,
    45,
    50,
    144
];
$headers = [
    __('Amount'),
    __('Product'),
    __('Price'),
    __('Order_day'),
    __('Member')
];

if (Configure::read('appDb.FCS_PURCHASE_PRICE_ENABLED')) {
    $widths[1] += $widths[2];
    array_splice($widths, 2, 1);
    array_splice($headers, 2, 1);
}
$pdf->renderDetailedOrderList($results, $widths, $headers, $groupType, false);

$pdf->addLastSumRow(
    $headers,
    $this->MyNumber->formatAsDecimal($sumAmount, 0),
    null,
    null,
    (Configure::read('appDb.FCS_PURCHASE_PRICE_ENABLED') ? null : $this->MyNumber->formatAsDecimal($sumPriceIncl)),
);

$pdf->renderTable();

$pdf->ln(5);
$html = '<p>'.__('Thank_you_very_much_for_delivering_your_products_to_us!').'</p>';
$pdf->writeHTML($html);

