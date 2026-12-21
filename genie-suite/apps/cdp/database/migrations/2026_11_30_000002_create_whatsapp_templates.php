<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp templates (CDP prototype v1.1, K2b). A WhatsApp marketing message is sent only from a template Meta has
 * approved, so staff write it once as a template, in versions: each version is a draft until submitted, then waits
 * for Meta's review and is approved or rejected. A Campaign sends the template's latest approved version, so one keeps
 * sending while a change to it is in review. A version Meta has seen never changes (`whatsapp_template_versions_guard`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->string('name', 100);
            // Meta's name for it: lowercase, words joined by `_`. Fixed once it is first submitted, as the language is.
            $table->string('meta_name', 100);
            $table->string('language', 10);
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'archived_at']);
        });

        DB::statement('create unique index whatsapp_templates_tenant_meta_name_unique on whatsapp_templates (tenant_id, meta_name) where archived_at is null');

        Schema::create('whatsapp_template_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained();
            $table->foreignId('whatsapp_template_id')->constrained();
            $table->unsignedSmallInteger('number');
            $table->string('category', 10);
            $table->string('header_type', 5);
            $table->string('header_text', 60)->nullable();
            $table->string('header_image', 500)->nullable();
            // Staff's text, with blanks such as {{first_name}}; WhatsApp's *bold*, _italic_ and ~strike~ kept.
            $table->text('body');
            $table->string('footer', 60)->nullable();
            // [{kind, text, url?, phone?}], at most three.
            $table->jsonb('buttons');
            // What Meta is shown for each blank: {first_name: "Aisyah", ...}.
            $table->jsonb('examples');
            $table->string('status', 10);
            $table->string('rejection', 500)->nullable();
            // The gateway's ID for the version once it is submitted, which Meta's review names.
            $table->string('gateway', 20)->nullable();
            $table->string('provider_id', 100)->nullable();
            $table->foreignId('saved_by')->nullable()->constrained('users');
            $table->foreignId('submitted_by')->nullable()->constrained('users');
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampsTz();

            $table->unique(['whatsapp_template_id', 'number']);
            $table->unique(['gateway', 'provider_id']);
            $table->index(['tenant_id', 'status']);
        });

        DB::unprepared(<<<'SQL'
            create or replace function whatsapp_template_versions_guard() returns trigger language plpgsql as $$
            begin
                if tg_op = 'DELETE' then
                    raise exception 'whatsapp_template_versions rows are never deleted';
                end if;

                if new.whatsapp_template_id <> old.whatsapp_template_id or new.number <> old.number then
                    raise exception 'a WhatsApp template version belongs to one template, by one number';
                end if;

                if old.status <> 'draft' and (
                    new.category, new.header_type, new.header_text, new.header_image, new.body, new.footer, new.buttons, new.examples
                ) is distinct from (
                    old.category, old.header_type, old.header_text, old.header_image, old.body, old.footer, old.buttons, old.examples
                ) then
                    raise exception 'a WhatsApp template version never changes once it is submitted';
                end if;

                if old.status in ('approved', 'rejected') and new.status <> old.status then
                    raise exception 'Meta''s review of a WhatsApp template version is final';
                end if;

                return new;
            end
            $$;

            create trigger whatsapp_template_versions_guard before update or delete on whatsapp_template_versions
                for each row execute function whatsapp_template_versions_guard();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_template_versions');
        DB::unprepared('drop function if exists whatsapp_template_versions_guard()');
        Schema::dropIfExists('whatsapp_templates');
    }
};
