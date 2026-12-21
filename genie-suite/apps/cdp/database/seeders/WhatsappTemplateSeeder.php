<?php

namespace Database\Seeders;

use App\Broadcasting\Whatsapp\StarterTemplate;
use App\Broadcasting\Whatsapp\TemplateChecks;
use App\Broadcasting\Whatsapp\TemplateImages;
use App\Broadcasting\Whatsapp\TemplateStatus;
use App\Broadcasting\Whatsapp\WhatsappTemplate;
use App\Messaging\Whatsapp\ButtonKind;
use App\Messaging\Whatsapp\HeaderType;
use App\Messaging\Whatsapp\TemplateButton;
use App\Messaging\Whatsapp\TemplateCategory;
use App\Messaging\Whatsapp\TemplateContent;
use App\Messaging\Whatsapp\TemplateLanguage;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Dev data for Tenant 3, Hungry House (K4): Beely's 12 starter templates (StarterTemplate), approved on CDP prototype
 * v1.1's days (`wa-model.js` DATES) with v1.1's header image and links, a Weekend deal in Meta's review and a Flash
 * sale Meta rejected. Run on demand (the UI tests' database runs it too):
 *
 *     php artisan db:seed --class=WhatsappTemplateSeeder
 *
 * It writes the rows as Meta's reviews would have left them, without the gateway (a real Tenant's starters go through
 * it: StarterTemplates), and leaves a template already there by its Meta name alone, so running it again adds nothing.
 */
class WhatsappTemplateSeeder extends Seeder
{
    private const int TENANT_ID = 3;

    /** How long before today Meta approved each starter: v1.1's day for it, counted back from 30 Nov. */
    private const array DAYS = [
        'tea' => 79, 'miss' => 92, 'second' => 210, 'newitem' => 41, 'reminder' => 152, 'welcome' => 229,
        'birthday' => 149, 'pointsexp' => 173, 'tiernear' => 173, 'tierup' => 173, 'festive' => 60, 'plain' => 60,
    ];

    /** The brand's site, which the starters' links and the Weekend deal open (v1.1's Order now). */
    private const string WEBSITE = 'https://order.hungryhouse.com.my';

    /** The sample header image: the brand's orange, as the prototype's logo tile. */
    private const string IMAGE = 'whatsapp/3/seeded-brand.png';

    public function run(CurrentTenant $tenant): void
    {
        $hungryHouse = Tenant::query()->findOrFail(self::TENANT_ID);
        $staff = User::query()->where('tenant_id', $hungryHouse->id)->orderBy('id')->firstOrFail();
        $now = CarbonImmutable::now();

        $tenant->run($hungryHouse->id, function () use ($staff, $now): void {
            $image = $this->image();
            $order = new TemplateButton(ButtonKind::Url, 'Order now', self::WEBSITE);
            $optOut = new TemplateButton(ButtonKind::OptOut, 'Stop promotions');

            foreach (StarterTemplate::cases() as $starter) {
                $this->starter($starter->title(), $now->subDays(self::DAYS[$starter->value]), $starter->content('Hungry House', 'Hungry House Malaysia', $image, self::WEBSITE));
            }

            $this->staffs($staff, 'Weekend deal', $now->subHours(3), TemplateStatus::Waiting, null, new TemplateContent(
                TemplateCategory::Marketing,
                'This weekend only, {{first_name}}: *{{voucher_name}}* at every Hungry House. Show this message at the counter or order in the app.',
                buttons: [$order, $optOut],
            ));
            $this->staffs($staff, 'Flash sale', $now->subDays(34), TemplateStatus::Rejected, 'Too promotional for a Utility template. Choose Marketing and submit again.', new TemplateContent(
                TemplateCategory::Utility,
                "Hi {{first_name}}, 50% off all buckets from 3pm to 5pm today. Don't miss out!",
                HeaderType::Text, 'Flash sale today', buttons: [$order],
            ));
        });
    }

    /** A Beely starter: no one at the Tenant wrote it, and it came approved. */
    private function starter(string $name, CarbonImmutable $on, TemplateContent $content): void
    {
        $template = $this->template($name, null, $on);
        $template?->versions()->create([
            'number' => 1, ...$content->columns(), 'status' => TemplateStatus::Approved,
            'reviewed_at' => $on, 'created_at' => $on, 'updated_at' => $on,
        ]);
    }

    /** One staff wrote and submitted, which Meta is reviewing or has reviewed. */
    private function staffs(User $staff, string $name, CarbonImmutable $on, TemplateStatus $status, ?string $rejection, TemplateContent $content): void
    {
        $template = $this->template($name, $staff->id, $on);
        $template?->versions()->create([
            'number' => 1, ...$content->columns(), 'status' => $status, 'rejection' => $rejection,
            'saved_by' => $staff->id, 'submitted_by' => $staff->id, 'submitted_at' => $on,
            'reviewed_at' => $status === TemplateStatus::Waiting ? null : $on->addHours(20),
            'created_at' => $on, 'updated_at' => $on,
        ]);
    }

    private function template(string $name, ?int $createdBy, CarbonImmutable $on): ?WhatsappTemplate
    {
        $metaName = TemplateChecks::metaName($name);

        if (WhatsappTemplate::query()->active()->where('meta_name', $metaName)->exists()) {
            return null;
        }

        return WhatsappTemplate::query()->create([
            'name' => $name, 'meta_name' => $metaName, 'language' => TemplateLanguage::English,
            'created_by' => $createdBy, 'created_at' => $on, 'updated_at' => $on,
        ]);
    }

    /** The header image's path, drawn once: an 800 x 418 tile in the brand's orange, Meta's 1.91:1. */
    private function image(): string
    {
        $disk = TemplateImages::disk();

        if (! $disk->exists(self::IMAGE)) {
            $tile = imagecreatetruecolor(800, 418) ?: throw new RuntimeException('GD could not draw the header image.');
            imagefill($tile, 0, 0, (int) imagecolorallocate($tile, 0xF2, 0x6B, 0x1D));
            imagefilledellipse($tile, 400, 209, 180, 180, (int) imagecolorallocate($tile, 0xFF, 0xFF, 0xFF));
            ob_start();
            imagepng($tile);
            $disk->put(self::IMAGE, (string) ob_get_clean());
        }

        return self::IMAGE;
    }
}
