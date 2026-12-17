<?php
declare(strict_types=1);

use App\Model\Entity\Configuration;
use Migrations\BaseMigration;

class AddConfigurationBlogPostsOnProductPages extends BaseMigration
{
    public function up(): void
    {
        $this->execute("INSERT INTO fcs_configuration (name, active, value, type, group_id, position) VALUES ('FCS_BLOG_POSTS_ON_PRODUCT_PAGES', 1, '" . Configuration::BLOG_POSTS_ON_PRODUCT_PAGES_BELOW . "', 'dropdown', " . Configuration::GROUP_PRODUCTS . ", 90);");
    }

    public function down(): void
    {
        $this->execute("DELETE FROM fcs_configuration WHERE name = 'FCS_BLOG_POSTS_ON_PRODUCT_PAGES';");
    }
}
