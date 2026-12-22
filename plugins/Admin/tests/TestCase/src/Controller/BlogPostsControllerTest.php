<?php
declare(strict_types=1);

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
use App\Test\TestCase\AppCakeTestCase;
use App\Test\TestCase\Traits\AppIntegrationTestTrait;
use App\Test\TestCase\Traits\LoginTrait;
use Cake\Core\Configure;

class BlogPostsControllerTest extends AppCakeTestCase
{

    use AppIntegrationTestTrait;
    use LoginTrait;

    public function testEdit(): void
    {
        $this->loginAsSuperadmin();
        $this->post(
            $this->Slug->getBlogPostEdit(2),
            [
                'BlogPosts' => [
                    'id_blog_post' => 2,
                    'title' => 'xadsf',
                    'short_description' => 'yyy',
                    'content' => '<p>zzz</p>',
                    'id_manufacturer' => 5,
                    'is_private' => 1,
                    'active' => 0,
                    'show_on_start_page_until' => '30.03.2040',
                ],
            ]
        );

        $blogPostsTable = $this->getTableLocator()->get('BlogPosts');
        $blogPost = $blogPostsTable->find('all',
            conditions: [
                'BlogPosts.id_blog_post' => 2,
            ],
        )->first();

        $this->assertEquals('xadsf', $blogPost->title);
        $this->assertEquals('yyy', $blogPost->short_description);
        $this->assertEquals('<p>zzz</p>', $blogPost->content);
        $this->assertEquals(5, $blogPost->id_manufacturer);
        $this->assertEquals(1, $blogPost->is_private);
        $this->assertEquals(0, $blogPost->active);
        $this->assertEquals('2040-03-30', $blogPost->show_on_start_page_until->i18nFormat('yyyy-MM-dd'));

    }

    public function testDeleteBlogPost(): void
    {
        $this->loginAsSuperadmin();

        $this->post(
            $this->Slug->getBlogPostEdit(2),
            [
                'BlogPosts' => [
                    'id_blog_post' => 2,
                    'title' => 'Demo Blog Artikel',
                    'short_description' => 'Lorem ipsum dolor sit amet, consetetur sadipscing',
                    'content' => '<p>Lorem ipsum dolor sit amet.</p>',
                    'id_manufacturer' => 0,
                    'is_private' => 0,
                    'active' => 1,
                    'show_on_start_page_until' => '30.03.2040',
                    'delete_blog_post' => 1,
                ],
            ]
        );

        $blogPostsTable = $this->getTableLocator()->get('BlogPosts');
        $blogPost = $blogPostsTable->find('all',
            conditions: [
                'BlogPosts.id_blog_post' => 2,
            ],
        )->first();

        $this->assertEquals(APP_DEL, $blogPost->active);

    }

    public function testEditAsManufacturerIgnoresKeysAndAssociations(): void
    {
        $manufacturerId = 5;
        $foreignManufacturerId = 4;
        $blogPostsTable = $this->getTableLocator()->get('BlogPosts');
        $customersTable = $this->getTableLocator()->get('Customers');
        $manufacturersTable = $this->getTableLocator()->get('Manufacturers');
        $foreignBlogPost = $blogPostsTable->get(2);
        $customersCount = $customersTable->find()->count();
        $manufacturersCount = $manufacturersTable->find()->count();

        $this->loginAsVegetableManufacturer();
        $data = [
            'title' => 'My blog post',
            'short_description' => 'yyy',
            'content' => '<p>zzz</p>',
            'is_private' => 0,
            'active' => 1,
            'show_on_start_page_until' => '30.03.2040',
            'id_blog_post' => $foreignBlogPost->id_blog_post,
            'customer' => ['firstname' => 'New', 'email' => 'new@mailinator.com'],
            'manufacturer' => ['name' => 'New manufacturer'],
        ];
        $this->postWithoutFormProtection($this->Slug->getBlogPostAdd(), [
            'id_manufacturer' => $foreignManufacturerId,
            'id_customer' => 92,
            'BlogPosts' => $data,
            'referer' => '/',
        ]);

        $blogPost = $blogPostsTable->find()->where(['title' => 'My blog post'])->firstOrFail();
        $this->assertNotEquals($foreignBlogPost->id_blog_post, $blogPost->id_blog_post);
        $this->assertEquals($manufacturerId, $blogPost->id_manufacturer);
        $this->assertEquals(Configure::read('test.vegetableManufacturerId'), $blogPost->id_customer);

        $this->postWithoutFormProtection($this->Slug->getBlogPostEdit($blogPost->id_blog_post), [
            'id_manufacturer' => $foreignManufacturerId,
            'BlogPosts' => ['title' => 'My changed blog post'] + $data,
            'referer' => '/',
        ]);

        $changedBlogPost = $blogPostsTable->get($blogPost->id_blog_post);
        $this->assertEquals('My changed blog post', $changedBlogPost->title);
        $this->assertEquals($manufacturerId, $changedBlogPost->id_manufacturer);
        $this->assertEquals($foreignBlogPost->toArray(), $blogPostsTable->get(2)->toArray());
        $this->assertEquals($customersCount, $customersTable->find()->count());
        $this->assertEquals($manufacturersCount, $manufacturersTable->find()->count());
    }

}