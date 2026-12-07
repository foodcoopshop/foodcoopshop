<?php
declare(strict_types=1);

use Cake\Core\Configure;
use Cake\Validation\Validation;
use App\Model\Entity\Page;
use Cake\ORM\TableRegistry;
use Migrations\BaseMigration;
use App\Model\Table\HeaderPromosTable;
use App\Model\Table\ConfigurationsTable;

class AddHomeHeaderPromo extends BaseMigration
{
    public function up(): void
    {

        /** @var ConfigurationsTable $configurationsTable */
        $configurationsTable = TableRegistry::getTableLocator()->get('Configurations');
        $configurationsTable->loadConfigurations();
        
        if ((bool) Configure::read('appDb.FCS_PURCHASE_PRICE_ENABLED')) {
            return;
        }

        if (!(bool) Configure::read('app.showManufacturerListAndDetailPage')) {
            return;
        }

        $title = trim((string) Configure::read('appDb.FCS_APP_NAME'));
        if ($title === '') {
            return;
        }

        // The call-to-action button needs an absolute login URL, which the
        // HeaderPromos validation enforces via urlWithProtocol (protocol +
        // routable host). On the CLI (`migrations migrate`) App.fullBaseUrl may
        // be empty or non-routable (e.g. http://localhost), so the built URL
        // can fail that rule and abort the whole migration through saveOrFail.
        // Only attach the button when the URL is actually valid; otherwise add
        // the promo without it (an admin can add the link later).
        $loginHref = Configure::read('App.fullBaseUrl') . Configure::read('app.slugHelper')->getLogin();
        $hasLoginLink = Validation::url($loginHref, true);

        /** @var HeaderPromosTable $headerPromosTable */
        $headerPromosTable = TableRegistry::getTableLocator()->get('HeaderPromos');
        $headerPromo = $headerPromosTable->newEntity([
            'page_id' => Page::PAGE_ID_HOME,
            'title' => mb_substr($title, 0, 55),
            'lead_text' => __('Come by and join us!'),
            'text' => __('Become part of our food coop and help shape a fair, regional food supply. Here you will find fresh, sustainable products directly from producers.'),
            'primary_label' => $hasLoginLink ? __('Become a member') : null,
            'primary_href' => $hasLoginLink ? $loginHref : null,
        ]);

        $headerPromosTable->saveOrFail($headerPromo);

        $seedFilenames = [
            '9999-home-default.webp',
            '9999-single-default.webp',
            '9999-mobile-default.webp',
        ];
        foreach ($seedFilenames as $seedFilename) {
            $this->copySeedImageToPageFolder($seedFilename);
        }

    }

    private function copySeedImageToPageFolder(string $seedFilename): void
    {
        $sourcePath = ROOT . DS . 'tmp' . DS . 'seeds' . DS . 'images' . DS . $seedFilename;
        if (!file_exists($sourcePath)) {
            throw new RuntimeException('Missing seed image: ' . $sourcePath);
        }

        $targetDir = WWW_ROOT . 'files' . DS . 'images' . DS . 'pages';
        if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true) && !is_dir($targetDir)) {
            throw new RuntimeException('Could not create page image directory: ' . $targetDir);
        }

        $targetPath = $targetDir . DS . $seedFilename;

        if (!copy($sourcePath, $targetPath)) {
            throw new RuntimeException('Could not copy seed image to: ' . $targetPath);
        }
    }

}
