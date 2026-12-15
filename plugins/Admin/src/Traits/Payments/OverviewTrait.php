<?php
declare(strict_types=1);

namespace Admin\Traits\Payments;

use App\Model\Entity\Payment;
use App\Services\EpcQrCodeService;
use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 4.2.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */

trait OverviewTrait
{

    public function overview(): Response
    {
        $this->customerId = $this->identity->getId();
        $this->paymentType = Payment::TYPE_PRODUCT;

        if (!Configure::read('app.configurationHelper')->isCashlessPaymentTypeManual()) {
            $customersTable = $this->getTableLocator()->get('Customers');
            $personalTransactionCode = $customersTable->getPersonalTransactionCode($this->customerId);
            $this->set('personalTransactionCode', $personalTransactionCode);
        }

        $this->set('showEpcQrCode', $this->getEpcQrCodePayload() !== null);

        $this->product();
        return $this->render('product');
    }

    public function epcQrCode(): Response
    {
        $payload = $this->getEpcQrCodePayload((float) $this->getRequest()->getQuery('amount', 0));
        if ($payload === null) {
            throw new NotFoundException();
        }
        return $this->response->withType('png')->withStringBody((new EpcQrCodeService())->getPng($payload));
    }

    private function getEpcQrCodePayload(float $amount = 0): ?string
    {
        // TODO: EPC QR code temporarily disabled - not yet ready
        return null;

        // @phpstan-ignore-next-line
        $remittance = (string) $this->identity->decoded_name;
        if (!Configure::read('app.configurationHelper')->isCashlessPaymentTypeManual()) {
            $customersTable = $this->getTableLocator()->get('Customers');
            $remittance = (string) $customersTable->getPersonalTransactionCode($this->identity->getId());
        }
        return (new EpcQrCodeService())->getPayload(
            (string) Configure::read('appDb.FCS_BANK_ACCOUNT_DATA'),
            (string) Configure::read('appDb.FCS_APP_NAME'),
            $remittance,
            $amount,
        );
    }

}