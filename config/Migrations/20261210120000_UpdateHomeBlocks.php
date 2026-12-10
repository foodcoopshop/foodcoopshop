<?php
declare(strict_types=1);

use App\Model\Table\BlocksTable;
use Cake\I18n\I18n;
use Cake\ORM\TableRegistry;
use Migrations\BaseMigration;

class UpdateHomeBlocks extends BaseMigration
{
    public function up(): void
    {
        if (I18n::getLocale() !== 'de_DE') {
            return;
        }

        $contents = [
            [
                'old' => '<p>Eine FoodCoop ist eine Gemeinschaft von Menschen, die gemeinsam Lebensmittel direkt von regionalen Produzent:innen bezieht. Statt anonym im Supermarkt einzukaufen, organisieren wir uns selbst hochwertige Lebensmittel aus unserer Region - fair, transparent und nachhaltig.</p><p><strong>Das bedeutet:</strong></p><ul><li>frische Lebensmittel von lokalen Erzeuger:innen</li><li>direkter Kontakt zu den Bäuer:innen</li><li>sorfältig ausgewählte Betriebe mit Fokus auf biologische Landwirtschaft</li><li>weniger Verpackung und Transport</li><li>faire Preise für alle Beteiligten</li><li>Gemeinschaft statt Konsum allein</li></ul>',
                'new' => '<p>Eine FoodCoop ist eine Gemeinschaft von Menschen, die gemeinsam Lebensmittel direkt von regionalen Produzent:innen bezieht. Statt anonym im Supermarkt einzukaufen, organisieren wir uns selbst hochwertige Lebensmittel aus unserer Region - fair, transparent und gemeinschaftlich.</p><p><strong>Das bedeutet:</strong></p><ul><li>frische Lebensmittel von lokalen Erzeuger:innen - je näher desto besser¹</li><li>sorgfältig ausgewählte Betriebe mit Fokus auf biologische Landwirtschaft</li><li>direkter Kontakt zu den Bäuer:innen</li><li>gebündelte Abholung der Bestellungen</li><li>transparente Preisgestaltung</li><li>gemeinsam organisieren statt anonym einkaufen</li></ul><p><small><em>¹ Wir beziehen unsere Lebensmittel so bio und so nah wie möglich im Umkreis um die Abholstelle.</em></small></p>',
            ],
            [
                'old' => '<p>Wir sind eine Gruppe von Menschen aus der Region, die gutes Essen, faire Landwirtschaft und gemeinschaftliches Handeln schätzen. Als Foodcoop bestellen wir unsere Lebensmittel direkt bei Produzent:innen, die wir kennen und denen wir vertrauen. So entstehen kurze Wege, transparente Beziehungen und hochwertige Produkte. 💖</p><p>Uns verbindet die Freude an gutem Essen und die Überzeugung, dass ein bewusster Umgang mit Lebensmitteln einen Unterschied macht. Gemeinsam organisieren wir Einkauf, Verteilung und das Miteinander - unkompliziert, fair und mit viel Herz.</p><p>Neue Gesichter sind bei uns jederzeit willkommen! - Wir freuen uns auf dich!</p>',
                'new' => '<p>Wir sind eine Gruppe von Menschen aus der Region, die gutes Essen, gemeinschaftliches Handeln und faire Preise² schätzen. Als FoodCoop bestellen wir unsere Lebensmittel gemeinsam direkt bei den Produzent:innen. So entstehen persönliche Beziehungen zu den Bäuer:innen und ein besserer Einblick in die Herkunft unserer Lebensmittel. 💖</p><p>Uns verbindet die Freude an gutem Essen und die Überzeugung, dass ein bewusster Umgang mit Lebensmitteln einen Unterschied macht. Gemeinsam organisieren wir den Einkauf bei lokalen Höfen, deren Verteilung und das Miteinander - unkompliziert, wertschätzend und mit viel Herz.</p><p>Neue Gesichter sind bei uns jederzeit willkommen! - Wir freuen uns auf dich!</p><p><small><em>² Fair bedeutet für uns Direktbezug ohne Zwischenhandel. 100% des Kaufpreises gehen an die Bio-Höfe, die Erzeuger:innen bestimmen ihre Preise selbst.</em></small></p>',
            ],
            [
                'old' => '<p>Eine FoodCoop verbindet Menschen, die bewusster leben und ihr Ernährungssystem aktiv mitgestalten wollen. Es entsteht ein Ort für Gemeinschaft und Wissen:</p><p><em>Workshops und Filmabende</em><em><br>Rezeptaustausch mit saisonalen Lebensmitteln</em><em><br>gemeinsames Lernen über Ernährung und Landwirtschaft</em><em><br>Begegnungen mit unseren Bäuer:innen und Exkursionen</em><em><br>Austausch über nachhaltiges Leben und Konsum</em><em><br>Saisonalität wird wieder erlebbar - nicht als Verzicht, sondern als neue Wertschätzung für Lebensmittel, Natur und regionale Kreisläufe.</em></p><p>Wenn du Lebensmittel nicht nur konsumieren, sondern verstehen und mitgestalten möchtest, bist du bei uns genau richtig.</p><p><br>Komm vorbei, lerne uns kennen und werde Teil der FoodCoop!</p>',
                'new' => '<p>Eine FoodCoop verbindet Menschen, die bewusst leben und ihr Ernährungssystem aktiv mitgestalten wollen. Es entsteht ein Ort für Gemeinschaft und Wissen:</p><p><em>Workshops und Filmabende</em><em><br>Rezeptaustausch mit saisonalen Lebensmitteln</em><em><br>gemeinsames Lernen über Ernährung und Landwirtschaft</em><em><br>Begegnungen mit unseren Bäuer:innen und Exkursionen</em><em><br>Austausch über Ernährung, Landwirtschaft und bewussten Konsum</em><em><br>Saisonalität wird wieder erlebbar - nicht als Verzicht, sondern als neue Wertschätzung für Lebensmittel, ihre Herkunft und die Menschen, die sie erzeugen.</em></p><p>Wenn du Lebensmittel nicht nur konsumieren, sondern verstehen und mitgestalten möchtest, bist du bei uns genau richtig.</p><p><br>Komm vorbei, lerne uns kennen und werde Teil der FoodCoop!</p>',
            ],
        ];

        /** @var BlocksTable $blocksTable */
        $blocksTable = TableRegistry::getTableLocator()->get('Blocks');
        foreach ($contents as $content) {
            $blocksTable->updateAll(
                ['content' => $content['new']],
                ['content' => $content['old']],
            );
        }
    }

}
