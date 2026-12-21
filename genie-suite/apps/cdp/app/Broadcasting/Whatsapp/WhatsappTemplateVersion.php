<?php

namespace App\Broadcasting\Whatsapp;

use App\Messaging\Whatsapp\HeaderType;
use App\Messaging\Whatsapp\TemplateButton;
use App\Messaging\Whatsapp\TemplateCategory;
use App\Messaging\Whatsapp\TemplateContent;
use App\Models\InCdpDatabase;
use App\Models\User;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One version of a WhatsApp template: a draft staff can change, or what was submitted to Meta and how Meta judged it.
 * Once submitted it never changes (`whatsapp_template_versions_guard`), and its rows are the template's review log.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $whatsapp_template_id
 * @property int $number from 1
 * @property TemplateCategory $category
 * @property HeaderType $header_type
 * @property string|null $header_text
 * @property string|null $header_image
 * @property string $body
 * @property string|null $footer
 * @property list<array{kind: string, text: string, url?: string|null, phone?: string|null}> $buttons
 * @property array<string, string> $examples
 * @property TemplateStatus $status
 * @property string|null $rejection Meta's reason
 * @property string|null $gateway
 * @property string|null $provider_id
 * @property int|null $saved_by
 * @property int|null $submitted_by
 * @property Carbon|null $submitted_at
 * @property Carbon|null $reviewed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read WhatsappTemplate $template
 */
class WhatsappTemplateVersion extends Model
{
    use BelongsToTenant;
    use InCdpDatabase;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'category' => TemplateCategory::class,
            'header_type' => HeaderType::class,
            'buttons' => 'array',
            'examples' => 'array',
            'status' => TemplateStatus::class,
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function content(): TemplateContent
    {
        return new TemplateContent(
            $this->category,
            $this->body,
            $this->header_type,
            $this->header_text,
            $this->header_image,
            $this->footer,
            array_map(TemplateButton::fromArray(...), $this->buttons),
            $this->examples,
        );
    }

    /**
     * @return BelongsTo<WhatsappTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(WhatsappTemplate::class, 'whatsapp_template_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }
}
