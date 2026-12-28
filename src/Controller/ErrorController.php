<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Event\EventInterface;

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
class ErrorController extends AppController
{

    public function beforeFilter(EventInterface $event): void
    {
        // errors of ajax requests need to be rendered as json, no data is processed here
        if ($this->getRequest()->is('json')) {
            $this->formProtectionEnabled = false;
        }
        parent::beforeFilter($event);
    }

    public function beforeRender(EventInterface $event): void
    {
        $this->viewBuilder()->setTemplatePath('Error');
        parent::beforeRender($event);
    }
}
