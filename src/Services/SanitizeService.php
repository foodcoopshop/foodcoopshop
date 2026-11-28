<?php
declare(strict_types=1);

namespace App\Services;

/**
 * FoodCoopShop - The open source software for your foodcoop
 *
 * Licensed under the GNU Affero General Public License version 3
 * For full copyright and license information, please see LICENSE
 * Redistributions of files must retain the above copyright notice.
 *
 * @since         FoodCoopShop 2.0.0
 * @license       https://opensource.org/licenses/AGPL-3.0
 * @author        Mario Rothauer <office@foodcoopshop.com>
 * @copyright     Copyright (c) Mario Rothauer, https://www.rothauer-it.com
 * @link          https://www.foodcoopshop.com
 */
class SanitizeService
{

    /**
     * @param array<string, mixed> $data
     * @param list<string> $excludedFields
     * @return array<string, mixed>
     */
    public function trimRecursive(array $data, array $excludedFields = []): array
    {
        array_walk_recursive($data, function (&$item, $key) use ($excludedFields) {
            if (is_string($item) && !in_array($key, $excludedFields)) {
                $item = trim($item);
            }
        });
        return $data;
    }

    public function stripBase64DataFromImageTag(string $item): string
    {
        $item = preg_replace('/src="(data:image\/[^;]+;base64[^"]+)"/i', 'src="invalid-image"', $item);
        return $item;
    }

    public function purifyBasicFormatting(string $string): string
    {
        return $this->purifyAllowedHtml($string, 'b,strong,i,em,br');
    }

    public function purifyAllowedHtml(string $string, string $allowedHtml): string
    {
        $config = \HTMLPurifier_Config::createDefault();
        $config->set('Cache.SerializerPath', TMP . 'cache' . DS . 'html_purifier');
        $config->set('HTML.Allowed', $allowedHtml);
        $purifier = new \HTMLPurifier($config);
        return trim($purifier->purify($string));
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string> $excludedFields
     * @return array<string, mixed>
     */
    public function stripTagsAndPurifyRecursive(array $data, array $excludedFields = []): array
    {
        $config = \HTMLPurifier_Config::createDefault();
        $config->set('Cache.SerializerPath', TMP . 'cache' . DS . 'html_purifier');
        $config->set('HTML.SafeIframe', true);
        $config->set('URI.SafeIframeRegexp', '%(.*)%');
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('Attr.EnableID', true); // enables anchors: <a name="xxx">Text</a>
        $purifier = new \HTMLPurifier($config);

        array_walk_recursive($data, function (&$item, $key) use ($excludedFields, $purifier) {
            if (is_string($item)) {
                if (!in_array($key, $excludedFields)) {
                    $item = strip_tags($item);
                }
                // avoid xss attacks
                $item = $this->stripBase64DataFromImageTag($item);
                $item = $purifier->purify($item);
            }
        });
        return $data;
    }
}
