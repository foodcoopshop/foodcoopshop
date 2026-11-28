<?php
declare(strict_types=1);

use App\Test\TestCase\AppCakeTestCase;
use Cake\Core\Configure;
use App\Test\TestCase\Traits\AppIntegrationTestTrait;
use App\Test\TestCase\Traits\LoginTrait;
use App\Test\Fixture\ProductsFixture;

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
 * 
 * @phpstan-type ProductArray array<int, array<int|string, mixed>>
 */
class ProductsTableTest extends AppCakeTestCase
{

    use AppIntegrationTestTrait;
    use LoginTrait;

    public function testChangeImageValidImageAndDeleteImage(): void
    {
        // add image
        $products = [
            [ProductsFixture::ID_ARTICHOKE => WWW_ROOT . 'img/tests/test-image.jpg']
        ];
        $productsTable = $this->getTableLocator()->get('Products');
        $productsTable->changeImage($products);

        $product = $productsTable->find('all',
            conditions: [
                'Products.id_product' => ProductsFixture::ID_ARTICHOKE,
            ],
            contain: [
                'Images'
            ]
        )->first();
        $imageId = $product->image->id_image;

        $imageIdAsPath = Configure::read('app.htmlHelper')->getProductImageIdAsPath($imageId);
        $thumbsPath = Configure::read('app.htmlHelper')->getProductThumbsPath($imageIdAsPath);

        foreach (Configure::read('app.productImageSizes') as $thumbSize => $options) {
            $thumbsFileName = $thumbsPath . DS . $imageId . $options['suffix'] . '.' . 'jpg';
            $this->assertTrue(file_exists($thumbsFileName), 'physical file not added');
        }

        // delete image
        $products = [
            [ProductsFixture::ID_ARTICHOKE => 'no-image']
        ];
        $productsTable->changeImage($products);

        $product = $productsTable->find('all',
            conditions: [
                'Products.id_product' => ProductsFixture::ID_ARTICHOKE,
            ],
            contain: [
                'Images'
            ]
        )->first();

        $this->assertTrue(empty($product->image));

        foreach (Configure::read('app.productImageSizes') as $thumbSize => $options) {
            $thumbsFileName = $thumbsPath . DS . $imageId . $options['suffix'] . '.' . 'jpg';
            $this->assertFalse(file_exists($thumbsFileName), 'physical file not deleted');
        }

    }

    public function testChangeImageExtensionIsTakenFromContentType(): void
    {
        // valid gif header followed by php code, file name ends with .php
        $polyglotFile = TMP . 'polyglot-test.php';
        file_put_contents($polyglotFile, 'GIF89a<?php echo "polyglot"; ?>');

        $productsTable = $this->getTableLocator()->get('Products');
        try {
            $productsTable->changeImage([
                [ProductsFixture::ID_ARTICHOKE => $polyglotFile]
            ]);
        } finally {
            unlink($polyglotFile);
        }

        $product = $productsTable->find('all',
            conditions: [
                'Products.id_product' => ProductsFixture::ID_ARTICHOKE,
            ],
            contain: [
                'Images'
            ]
        )->first();
        $imageId = $product->image->id_image;
        $imageIdAsPath = Configure::read('app.htmlHelper')->getProductImageIdAsPath($imageId);
        $thumbsPath = Configure::read('app.htmlHelper')->getProductThumbsPath($imageIdAsPath);

        foreach (Configure::read('app.productImageSizes') as $thumbSize => $options) {
            $thumbsFileName = $thumbsPath . DS . $imageId . $options['suffix'];
            $this->assertFileExists($thumbsFileName . '.gif');
            $this->assertFileDoesNotExist($thumbsFileName . '.php');
        }

        // cleanup
        $productsTable->changeImage([
            [ProductsFixture::ID_ARTICHOKE => 'no-image']
        ]);
    }

    public function testChangeImageInvalidImage(): void
    {
        $file = WWW_ROOT . '/css/global.css';
        $products = [
            [ProductsFixture::ID_ARTICHOKE => $file]
        ];

        try {
            $productsTable = $this->getTableLocator()->get('Products');
            $productsTable->changeImage($products);
        } catch (Exception $e) {
            $this->assertEquals('file is not an image: ' . $file, $e->getMessage());
        }
    }

    public function testChangeImageInvalidDomain(): void
    {
        $products = [
            [ProductsFixture::ID_ARTICHOKE => 'https://localhost:8080/img/tests/test-image.jpg']
        ];

        try {
            $productsTable = $this->getTableLocator()->get('Products');
            $productsTable->changeImage($products);
        } catch (Exception $e) {
            $this->assertEquals('invalid host', $e->getMessage());
        }
    }

    public function testChangeImageNonExistingFile(): void
    {
        $products = [
            [ProductsFixture::ID_ARTICHOKE => Configure::read('App.fullBaseUrl') . '/img/tests/non-existing-file.jpg']
        ];
        $exceptionThrown = false;

        try {
            $productsTable = $this->getTableLocator()->get('Products');
            $productsTable->changeImage($products);
        } catch (Exception $e) {
            $exceptionThrown = true;
        }

        $this->assertSame(true, $exceptionThrown);
    }

    public function testGetCompositeProductIdAndAttributeId(): void
    {
        $tests = [
            [
                'ids' => [
                    'productId' => 5,
                    'attributeId' => 0
                ],
                'result' => '5',
            ],
            [
                'ids' => [
                    'productId' => 8,
                    'attributeId' => 0
                ],
                'result' => 8,
            ],
            [
                'ids' => [
                    'productId' => 80,
                    'attributeId' => 9
                ],
                'result' => '80-9',
            ]
        ];

        $productsTable = $this->getTableLocator()->get('Products');
        foreach ($tests as $test) {
            $result = $productsTable->getCompositeProductIdAndAttributeId($test['ids']['productId'], $test['ids']['attributeId']);
            $this->assertEquals($test['result'], $result);
        }
    }

    public function testGetProductIdAndAttributeId(): void
    {
        $tests = [
            [
                'id' => '5',
                'result' => [
                    'productId' => 5,
                    'attributeId' => 0
                ]
            ],
            [
                'id' => 8,
                'result' => [
                    'productId' => 8,
                    'attributeId' => 0
                ]
            ],
            [
                'id' => '80-9',
                'result' => [
                    'productId' => 80,
                    'attributeId' => 9
                ]
            ]
        ];

        $productsTable = $this->getTableLocator()->get('Products');
        foreach ($tests as $test) {
            $result = $productsTable->getProductIdAndAttributeId($test['id']);
            $this->assertEquals($test['result'], $result);
        }
    }

    public function testAddProduct(): void
    {
        $customersTable = $this->getTableLocator()->get('Customers');
        $manufacturersTable = $this->getTableLocator()->get('Manufacturers');
        $productsTable = $this->getTableLocator()->get('Products');

        $manufacturerId = $customersTable->getManufacturerIdByCustomerId(Configure::read('test.vegetableManufacturerId'));
        $manufacturer = $manufacturersTable->find('all',
            conditions: [
                'Manufacturers.id_manufacturer' => $manufacturerId,
            ]
        )->first();

        $name = 'New product <b>test</b>';
        $descriptionShort = 'description short<img src="test.jpg" />';
        $description = 'description <img src="test.jpg" />';
        $unity = '<b>piece</b>';
        $isDeclarationOk = 0;
        $idStorageLocation = 1;
        $barcode = '1234567890123';
        $newProduct = $productsTable->add($manufacturer, $name, $descriptionShort, $description, $unity, $isDeclarationOk, $idStorageLocation, $barcode);

        $product = $productsTable->find('all',
            conditions: [
                'Products.id_product' => $newProduct->id_product
            ],
            contain: [
                'CategoryProducts',
                'StockAvailables',
                'BarcodeProducts',
            ]
        )->first();

        $this->assertEquals($product->id_product, $newProduct->id_product);
        $this->assertEquals($product->id_manufacturer, $manufacturerId);
        $this->assertEquals($product->active, APP_OFF);
        $this->assertEquals($product->category_products[0]->id_category, Configure::read('app.categoryAllProducts'));
        $this->assertEquals($product->name, 'New product test');
        $this->assertEquals($product->description_short, 'description short');
        $this->assertEquals('description <img src="test.jpg" alt="test.jpg" />', $product->description);
        $this->assertEquals($product->unity, 'piece');
        $this->assertEquals($product->is_declaration_ok, $isDeclarationOk);
        $this->assertEquals($product->id_tax, $manufacturersTable->getOptionDefaultTaxId($manufacturer->default_tax_id));
        $this->assertEquals($product->stock_available->quantity, 0);
        $this->assertEquals($product->id_storage_location, $idStorageLocation);
        $this->assertEquals($product->barcode_product->barcode, $barcode);
    }

    public function testAddProductWithWrongBarcode(): void
    {
        $customersTable = $this->getTableLocator()->get('Customers');
        $manufacturersTable = $this->getTableLocator()->get('Manufacturers');
        $productsTable = $this->getTableLocator()->get('Products');

        $manufacturerId = $customersTable->getManufacturerIdByCustomerId(Configure::read('test.vegetableManufacturerId'));
        $manufacturer = $manufacturersTable->find('all',
            conditions: [
                'Manufacturers.id_manufacturer' => $manufacturerId,
            ]
        )->first();

        $productEntity = $productsTable->add(
            $manufacturer,
            'New product invalid barcode',
            'description short',
            'description',
            'piece',
            0,
            1,
            '12345',
        );

        $this->assertInstanceOf(\App\Model\Entity\Product::class, $productEntity);
        $this->assertTrue($productEntity->hasErrors());
        $this->assertEquals(
            'Die Länge des Barcodes muss 12 oder 13 Zeichen betragen.',
            $productsTable->getAllValidationErrors($productEntity)[0],
        );
        $this->assertEmpty($productEntity->id_product);
    }

    /**
     * START tests change quantity
     */
    public function testChangeQuantityWithOneProductAndInvalidStringQuantity(): void
    {
        $products = [
            [ProductsFixture::ID_ARTICHOKE => [
                'quantity' => 'invalid-quantity'
            ]]
        ];

        $exceptionThrown = false;

        try {
            $productsTable = $this->getTableLocator()->get('Products');
            $productsTable->changeQuantity($products);
        } catch (\Exception $e) {
            $exceptionThrown = true;
        }

        $this->assertProductQuantity($products, 97.000);
        $this->assertSame(true, $exceptionThrown);
    }

    public function testChangeQuantityWithOneProductAndNegativeQuantity(): void
    {
        $products = [
            [ProductsFixture::ID_ARTICHOKE => [
                'quantity' => -50
            ]]
        ];
        $productsTable = $this->getTableLocator()->get('Products');
        $productsTable->changeQuantity($products);
        $this->assertProductQuantity($products, -50);
    }

    public function testChangeQuantityWithOneProduct(): void
    {
        $products = [
            [ProductsFixture::ID_FRANKFURTERS => [
                'quantity' => '5'
            ]]
        ];
        $productsTable = $this->getTableLocator()->get('Products');
        $productsTable->changeQuantity($products);
        $this->assertProductQuantity($products);
    }

    public function testChangeQuantityWithOneProductAttribute(): void
    {
        $products = [
            [ProductsFixture::ID_MILK_0_5L => [
                'quantity' => '5'
            ]]
        ];
        $productsTable = $this->getTableLocator()->get('Products');
        $productsTable->changeQuantity($products);
        $this->assertProductQuantity($products);
    }

    public function testChangeQuantityWithMultipleProductsAndAttributes(): void
    {
        $products = [
            [ProductsFixture::ID_FRANKFURTERS => [
                'quantity' => '5'
            ]],
            [ProductsFixture::ID_ARTICHOKE => [
                'quantity' => '1'
            ]],
            [ProductsFixture::ID_MILK_0_5L => [
                'quantity' => '90'
            ]]
        ];
        $productsTable = $this->getTableLocator()->get('Products');
        $productsTable->changeQuantity($products);
        $this->assertProductQuantity($products);
    }

    /**
     * START tests change price
     */
    public function testChangePriceWithOneProductAndInvalidNegativePrice(): void
    {

        $products = [
            [ProductsFixture::ID_ARTICHOKE => ['gross_price' => '-1']]
        ];

        $exceptionThrown = false;

        try {
            $productsTable = $this->getTableLocator()->get('Products');
            $productsTable->changePrice($products);
        } catch (\Exception $e) {
            $exceptionThrown = true;
        }

        $this->assertProductPrice($products, '1,82');
        $this->assertSame(true, $exceptionThrown);
    }

    public function testChangePriceOneProductAndInvalidStringPrice(): void
    {
        $products = [
            [ProductsFixture::ID_ARTICHOKE => ['gross_price' => 'invalid-price']]
        ];

        $exceptionThrown = false;

        try {
            $productsTable = $this->getTableLocator()->get('Products');
            $productsTable->changePrice($products);
        } catch (\Exception $e) {
            $exceptionThrown = true;
        }

        $this->assertProductPrice($products, '1,82');
        $this->assertSame(true, $exceptionThrown);
    }

    public function testChangePriceWithOneProduct(): void
    {
        $products = [
            [ProductsFixture::ID_FRANKFURTERS => ['gross_price' => '5,22']]
        ];
        $productsTable = $this->getTableLocator()->get('Products');
        $success = $productsTable->changePrice($products);
        $this->assertTrue($success);
        $this->assertProductPrice($products);
    }

    public function testChangePriceWithOneProductAttribute(): void
    {
        $products = [
            [ProductsFixture::ID_MILK_0_5L => ['gross_price' => '3,22']]
        ];
        $productsTable = $this->getTableLocator()->get('Products');
        $success = $productsTable->changePrice($products);
        $this->assertTrue($success);
        $this->assertProductPrice($products);
    }

    public function testChangePriceWithMultipleProductsAndAttributes(): void
    {
        $products = [
            [ProductsFixture::ID_FRANKFURTERS => ['gross_price' => '5,22']],
            [ProductsFixture::ID_ARTICHOKE => ['gross_price' => '1,00']],
            [ProductsFixture::ID_MILK_0_5L => ['gross_price' => '2,98']]
        ];
        $productsTable = $this->getTableLocator()->get('Products');
        $success = $productsTable->changePrice($products);
        $this->assertTrue($success);
        $this->assertProductPrice($products);
    }

    public function testChangePriceWithMultipleProductsAndOneWithInvalidNegativePrice(): void
    {

        // 1) change prices to same price to be able to test if the price has not changed
        $samePrice = '2,55';
        $products = [
            [ProductsFixture::ID_ARTICHOKE => ['gross_price' => $samePrice]],
            [ProductsFixture::ID_FRANKFURTERS => ['gross_price' => $samePrice]],
            [ProductsFixture::ID_BRATWURST => ['gross_price' => $samePrice]]
        ];
        $productsTable = $this->getTableLocator()->get('Products');
        $success = $productsTable->changePrice($products);
        $this->assertTrue($success);
        $this->assertProductPrice($products);

        // try to change prices, but include one invalid price
        $products = [
            [ProductsFixture::ID_ARTICHOKE => ['gross_price' => '-1']], // invalid price
            [ProductsFixture::ID_FRANKFURTERS => ['gross_price' => '2,58']],
            [ProductsFixture::ID_BRATWURST => ['gross_price' => '1,01']]
        ];

        $exceptionThrown = false;

        try {
            $productsTable->changePrice($products);
        } catch (\Exception $e) {
            $exceptionThrown = true;
        }

        $this->assertProductPrice($products, $samePrice);
        $this->assertSame(true, $exceptionThrown);
    }

    /**
     * START tests change deposit
     */

    public function testChangeDepositWithOneProduct(): void
    {
        $products = [
            [ProductsFixture::ID_FRANKFURTERS => '1,00']
        ];
        $productsTable = $this->getTableLocator()->get('Products');
        $productsTable->changeDeposit($products);
        $this->assertProductDeposit($products);
    }

    public function testChangeDepositNegativeWithOneProduct(): void
    {
        $products = [
            [ProductsFixture::ID_FRANKFURTERS => '-1,00']
        ];
        $productsTable = $this->getTableLocator()->get('Products');
        $productsTable->changeDeposit($products);
        $this->assertProductDeposit($products);
    }

    public function testChangeDepositWithOneProductAttribute(): void
    {
        $products = [
            [ProductsFixture::ID_MILK_0_5L => '1,00']
        ];
        $productsTable = $this->getTableLocator()->get('Products');
        $productsTable->changeDeposit($products);
        $this->assertProductDeposit($products);
    }

    public function testChangeDepositWithMultipleProductsAndOneWithInvalidNegativeDeposit(): void
    {

        // 1) change deposits to same deposit to be able to test if the price has not changed
        $sameDeposit = '1,00';
        $products = [
            [ProductsFixture::ID_ARTICHOKE => $sameDeposit],
            [ProductsFixture::ID_FRANKFURTERS => $sameDeposit],
            [ProductsFixture::ID_BRATWURST => $sameDeposit]
        ];
        $productsTable = $this->getTableLocator()->get('Products');
        $productsTable->changeDeposit($products);
        $this->assertProductDeposit($products);

        // try to change deposits, but include one invalid deposit
        $products = [
            [ProductsFixture::ID_ARTICHOKE => 'adsf'], // invalid deposit
            [ProductsFixture::ID_FRANKFURTERS => '2,30'],
            [ProductsFixture::ID_BRATWURST => '1,00']
        ];

        $exceptionThrown = false;

        try {
            $productsTable->changeDeposit($products);
        } catch (\Exception $e) {
            $exceptionThrown = true;
        }

        $this->assertProductDeposit($products, $sameDeposit);
        $this->assertSame(true, $exceptionThrown);
    }

    /**
     * START tests change status
     */

    public function testChangeStatusWithStringStatus(): void
    {
        $products = [
            [ProductsFixture::ID_FRANKFURTERS => 'invalid parameter']
        ];
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Products.active for product 102 needs to be 0 or 1');
        $productsTable = $this->getTableLocator()->get('Products');
        $productsTable->changeStatus($products);
    }

    public function testChangeStatusWithInvalidIntegerStatus(): void
    {
        $products = [
            [ProductsFixture::ID_FRANKFURTERS => 5] // invalid status
        ];
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Products.active for product 102 needs to be 0 or 1');
        $productsTable = $this->getTableLocator()->get('Products');
        $productsTable->changeStatus($products);
    }

    public function testChangeStatusForProductAttribute(): void
    {
        $products = [
            [ProductsFixture::ID_MILK_0_5L => 0]
        ];
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('change status is not allowed for product attributes');
        $productsTable = $this->getTableLocator()->get('Products');
        $productsTable->changeStatus($products);
    }

    public function testChangeStatusDisableWithOneProduct(): void
    {
        $products = [
            [ProductsFixture::ID_FRANKFURTERS => 0]
        ];
        $productsTable = $this->getTableLocator()->get('Products');
        $response = $productsTable->changeStatus($products);
        $this->assertEquals(true, $response);
        $this->assertProductStatus($products);
    }

    public function testChangeStatusEnableWithOneProduct(): void
    {
        $products = [
            [ProductsFixture::ID_FRANKFURTERS => 1]
        ];
        $productsTable = $this->getTableLocator()->get('Products');
        $response = $productsTable->changeStatus($products);
        $this->assertEquals(true, $response);
        $this->assertProductStatus($products);
    }

    public function testChangeStatusWithMultipleProductsAndDifferentStati(): void
    {
        $products = [
            [ProductsFixture::ID_FRANKFURTERS => 1],
            [ProductsFixture::ID_LUNG_STEW => 1],
            [ProductsFixture::ID_ARTICHOKE => 0]
        ];
        $productsTable = $this->getTableLocator()->get('Products');
        $response = $productsTable->changeStatus($products);
        $this->assertEquals(true, $response);
        $this->assertProductStatus($products);
    }

    public function testChangeStatusWithOneProductAndInvalidStatus(): void
    {
        $products = [
            [ProductsFixture::ID_FRANKFURTERS => 5] // invalid status
        ];

        $exceptionThrown = false;

        try {
            $productsTable = $this->getTableLocator()->get('Products');
            $productsTable->changeStatus($products);
        } catch (\Exception $e) {
            $exceptionThrown = true;
        }

        $this->assertProductStatus($products, APP_ON);
        $this->assertSame(true, $exceptionThrown);
    }

    public function testChangeStatusWithMultipleProductsAndOneWithInvalidStatus(): void
    {
        $products = [
            [ProductsFixture::ID_ARTICHOKE => 0],  // pass correct but different to current status
            [ProductsFixture::ID_FRANKFURTERS => -1], // invalid status
            [ProductsFixture::ID_BRATWURST => 0]   // pass correct but different to current status
        ];

        $exceptionThrown = false;

        try {
            $productsTable = $this->getTableLocator()->get('Products');
            $productsTable->changeStatus($products);
        } catch (\Exception $e) {
            $exceptionThrown = true;
        }

        $this->assertProductStatus($products, APP_ON);
        $this->assertSame(true, $exceptionThrown);
    }

    public function testChangeNameWithOneProductAndInvalidStringName(): void
    {
        $products = [
            [ProductsFixture::ID_ARTICHOKE => [
                'name' => 'a', // at least 2 chars needed
                'unity' => '',
                'description' => 'Beschreibung',
                'description_short' => 'Kurze Beschreibung'
            ]]
        ];

        $exceptionThrown = false;

        try {
            $productsTable = $this->getTableLocator()->get('Products');
            $productsTable->changeName($products);
        } catch (\Exception $e) {
            $exceptionThrown = true;
        }

        $expectedResult = ['name' => 'Artischocke', 'unity' => 'Stück', 'description' => '', 'description_short' => ''];
        $this->assertProductName($products, $expectedResult);
        $this->assertSame(true, $exceptionThrown);
    }

    public function testChangeNameForProductAttribute(): void
    {
        $products = [
            [ProductsFixture::ID_MILK_0_5L => 0]
        ];
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('change name is not allowed for product attributes');
        $productsTable = $this->getTableLocator()->get('Products');
        $productsTable->changeName($products);
    }

    public function testChangeNameWithMultipleProducts(): void
    {
        $parameters = [
            'name' => 'test <b>name</b>', // no tags allowed
            'unity' => ' test unity ',    // trim and no tags allowed
            'description' => '    <p>test <br /><strong><em>description</em></strong><img src="/test.jpg" /><img src="data:image/png;base64,iVBORw0KGgoAAAANSUCYII=" /></p>',
            'description_short' => '<p>test description<br /> <em>short</em></p>    ',
            'id_storage_location' => 2,
            'barcode' => '1234567890123',
        ];

        $products = [
            [ProductsFixture::ID_FRANKFURTERS => $parameters],
            [ProductsFixture::ID_ARTICHOKE => $parameters]
        ];
        $productsTable = $this->getTableLocator()->get('Products');
        $productsTable->changeName($products);

        $expectedResults = [
            'name' => 'test name',
            'unity' => 'test unity',
            'description' => '<p>test <br /><strong><em>description</em></strong><img src="/test.jpg" alt="test.jpg" /><img src="invalid-image" alt="invalid-image" /></p>',
            'description_short' => '<p>test description<br /> <em>short</em></p>',
            'id_storage_location' => 2,
            'barcode' => '1234567890123',
        ];
        $this->assertProductName($products, $expectedResults);
    }

    /**
     * @param ProductArray $products
     * @param array<string, int|string> $expectedResults
     */
    private function assertProductName(array $products, array $expectedResults): void
    {
        $productsTable = $this->getTableLocator()->get('Products');
        foreach ($products as $product) {

            $productId = key($product);
            $changedProduct = $productsTable->find('all',
                conditions: [
                    'Products.id_product' => $productId,
                ],
                contain: [
                    'BarcodeProducts',
                ]
            )->first();
            $this->assertEquals($expectedResults['name'], $changedProduct->name);
            $this->assertEquals($expectedResults['unity'], $changedProduct->unity);
            $this->assertEquals($expectedResults['description'], $changedProduct->description);
            $this->assertEquals($expectedResults['description_short'], $changedProduct->description_short);

            if (isset($expectedResults['id_storage_location'])) {
                $this->assertEquals($expectedResults['id_storage_location'], $changedProduct->id_storage_location);
            }

            if (isset($expectedResults['barcode'])) {
                $this->assertEquals($expectedResults['barcode'], $changedProduct->barcode_product->barcode);
            }

        }
    }

    /**
     * @param ProductArray $products
     */
    private function assertProductQuantity(array $products, ?float $forceUseThisQuantity = null): void
    {
        $productsTable = $this->getTableLocator()->get('Products');
        foreach ($products as $product) {
            $originalProductId = key($product);
            $productAndAttributeId = $productsTable->getProductIdAndAttributeId($originalProductId);
            $productId = $productAndAttributeId['productId'];
            $expectedQuantity = (float) $product[$originalProductId]['quantity'];
            if ($forceUseThisQuantity) {
                $expectedQuantity = $forceUseThisQuantity;
            }
            if ($productAndAttributeId['attributeId'] == 0) {
                $contain = ['StockAvailables'];
            } else {
                $productsTable->getAssociation('ProductAttributes')->setConditions(
                    ['ProductAttributes.id_product_attribute' => $productAndAttributeId['attributeId']]
                );
                $contain = ['ProductAttributes.StockAvailables'];
            }
            $changedProduct = $productsTable->find('all',
                conditions: [
                    'Products.id_product' => $productId,
                ],
                contain: $contain
            )->first();
            if ($productAndAttributeId['attributeId'] == 0) {
                $result = $changedProduct->stock_available->quantity;
            } else {
                $result = $changedProduct->product_attributes[0]->stock_available->quantity;
            }
            $this->assertEquals($expectedQuantity, $result);
        }
    }

    /**
     * @param ProductArray $products
     */
    private function assertProductDeposit(array $products, ?string $forceUseThisDeposit = null): void
    {
        $productsTable = $this->getTableLocator()->get('Products');
        foreach ($products as $product) {
            $originalProductId = key($product);
            $productAndAttributeId = $productsTable->getProductIdAndAttributeId($originalProductId);
            $productId = $productAndAttributeId['productId'];
            $expectedDeposit = $product[$originalProductId];
            if ($forceUseThisDeposit) {
                $expectedDeposit = $forceUseThisDeposit;
            }
            $expectedDeposit = Configure::read('app.numberHelper')->parseFloatRespectingLocale($expectedDeposit);
            if ($productAndAttributeId['attributeId'] == 0) {
                $contain = ['DepositProducts'];
            } else {
                $contain = ['ProductAttributes', 'ProductAttributes.DepositProductAttributes'];
                $productsTable->getAssociation('ProductAttributes')->setConditions(
                    ['ProductAttributes.id_product_attribute' => $productAndAttributeId['attributeId']]
                );
            }

            $changedProduct = $productsTable->find('all',
                conditions: [
                    'Products.id_product' => $productId
                ],
                contain: $contain,
            )->first();

            if ($productAndAttributeId['attributeId'] == 0) {
                $resultEntity = $changedProduct->deposit_product;
                ;
            } else {
                $resultEntity = $changedProduct->product_attributes[0]->deposit_product_attribute;
            }
            $this->assertEquals($expectedDeposit, $resultEntity->deposit);
        }
    }

    /**
     * @param ProductArray $products
     */
    private function assertProductPrice(array $products, ?string $forceUseThisPrice = null): void
    {
        $productsTable = $this->getTableLocator()->get('Products');
        foreach ($products as $product) {
            $originalProductId = key($product);
            $productAndAttributeId = $productsTable->getProductIdAndAttributeId($originalProductId);
            $productId = $productAndAttributeId['productId'];
            $expectedPrice = $product[$originalProductId]['gross_price'];
            if ($forceUseThisPrice) {
                $expectedPrice = $forceUseThisPrice;
            }
            $contain = ['Taxes'];
            $expectedPrice = Configure::read('app.numberHelper')->parseFloatRespectingLocale($expectedPrice);
            if ($productAndAttributeId['attributeId'] > 0) {
                $productsTable->getAssociation('ProductAttributes')->setConditions(
                    ['ProductAttributes.id_product_attribute' => $productAndAttributeId['attributeId']]
                );
                $contain[] = 'ProductAttributes';
            }
            $changedProduct = $productsTable->find('all',
                conditions: [
                    'Products.id_product' => $productId
                ],
                contain: $contain,
            )->first();
            if ($productAndAttributeId['attributeId'] == 0) {
                $resultEntity = $changedProduct;
            } else {
                $resultEntity = $changedProduct->product_attributes[0];
            }
            $this->assertEquals($expectedPrice, $productsTable->getGrossPrice($resultEntity->price, $changedProduct->tax_rate));
        }
    }

    /**
     * @param array<mixed> $products
     */
    private function assertProductStatus(array $products, ?float $forceUseThisStatus = null): void
    {
        $productsTable = $this->getTableLocator()->get('Products');
        foreach ($products as $product) {
            $productId = key($product);
            $expectedStatus = $product[$productId];
            if ($forceUseThisStatus) {
                $expectedStatus = $forceUseThisStatus;
            }
            $changedProduct = $productsTable->find('all',
                conditions: [
                    'Products.id_product' => $productId,
                ]
            )->first();
            $this->assertEquals($expectedStatus, $changedProduct->active);
        }
    }
}
