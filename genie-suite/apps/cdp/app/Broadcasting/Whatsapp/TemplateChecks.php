<?php

namespace App\Broadcasting\Whatsapp;

use App\Messaging\Whatsapp\ButtonKind;
use App\Messaging\Whatsapp\HeaderType;
use App\Messaging\Whatsapp\TemplateBlank;
use App\Messaging\Whatsapp\TemplateCategory;
use App\Messaging\Whatsapp\TemplateContent;

/**
 * Meta's rules for a template, as messages staff can act on, each naming the field it is about (the prototype's
 * `WA.problems`). A template is submitted only once it has none; a draft needs only its name.
 */
final class TemplateChecks
{
    public const int BODY_MAX = 1024;

    public const int HEADER_MAX = 60;

    public const int FOOTER_MAX = 60;

    public const int BUTTONS_MAX = 3;

    public const int BUTTON_TEXT_MAX = 25;

    public const int NAME_MAX = 100;

    /** Wording that reads as a promotion, which Meta refuses in a Utility template. */
    private const string PROMOTION = '/(\d+%\s*off|free|deal|sale|offer|treat|voucher)/i';

    /**
     * Meta's name for a template: lowercase, each run of other characters one `_`.
     */
    public static function metaName(string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower(trim($name))), '_');
    }

    /**
     * What stops the name being saved: empty, too long, or another of the Tenant's templates already has it.
     *
     * @return list<array{field: string, message: string}>
     */
    public static function name(string $name, ?int $except = null): array
    {
        $name = trim($name);

        return match (true) {
            $name === '' => [self::problem('name', __('Add a template name.'))],
            mb_strlen($name) > self::NAME_MAX => [self::problem('name', __('Keep the name to :max characters.', ['max' => self::NAME_MAX]))],
            self::metaName($name) === '' => [self::problem('name', __('Use letters or numbers in the name.'))],
            WhatsappTemplate::nameTaken($name, $except) => [self::problem('name', __('Another template already has this name.'))],
            default => [],
        };
    }

    /**
     * What stops it being submitted to Meta.
     *
     * @return list<array{field: string, message: string}>
     */
    public static function problems(string $name, TemplateContent $content, ?int $except = null): array
    {
        return [...self::name($name, $except), ...self::content($content)];
    }

    /**
     * @return list<array{field: string, message: string}>
     */
    public static function content(TemplateContent $content): array
    {
        $problems = [];
        $add = function (string $field, string $message) use (&$problems): void {
            $problems[] = self::problem($field, $message);
        };
        $body = $content->body;
        $trimmed = trim($body);

        if ($trimmed === '') {
            $add('body', __('Add the message.'));
        } else {
            if (mb_strlen($body) > self::BODY_MAX) {
                $add('body', __('Keep the message to :max characters.', ['max' => number_format(self::BODY_MAX)]));
            }

            foreach (TemplateBlank::in($body) as $blank) {
                if (TemplateBlank::tryFrom($blank) === null) {
                    $add('body', __('{{:blank}} is not a supported field. Use the field buttons above the message.', ['blank' => $blank]));
                }
            }

            if (preg_match('/^\{\{[^}]+\}\}/', $trimmed) === 1) {
                $add('body', __('Meta rejects messages that start with a field. Add text before it.'));
            } elseif (preg_match('/\{\{[^}]+\}\}$/', $trimmed) === 1) {
                $add('body', __('Meta rejects messages that end with a field. Add text or punctuation after it.'));
            }

            if (preg_match('/\}\}\s*\{\{/', $body) === 1) {
                $add('body', __('Add text between two fields.'));
            }
        }

        if ($content->headerType === HeaderType::Text) {
            $blanks = TemplateBlank::in($content->headerText);

            match (true) {
                $content->headerText === null => $add('header', __('Add the header text, or choose None.')),
                mb_strlen($content->headerText) > self::HEADER_MAX => $add('header', __('Keep the header to :max characters.', ['max' => self::HEADER_MAX])),
                count($blanks) > 1 => $add('header', __('A header can hold one field at most.')),
                $blanks !== [] && TemplateBlank::tryFrom($blanks[0]) === null => $add('header', __('{{:blank}} is not a supported field.', ['blank' => $blanks[0]])),
                default => null,
            };
        }

        if ($content->headerType === HeaderType::Image && $content->headerImage === null) {
            $add('header', __('Add the header image, or choose None.'));
        }

        if ($content->footer !== null && mb_strlen($content->footer) > self::FOOTER_MAX) {
            $add('footer', __('Keep the footer to :max characters.', ['max' => self::FOOTER_MAX]));
        }

        if ($content->footer !== null && TemplateBlank::in($content->footer) !== []) {
            $add('footer', __('A footer cannot contain personalisation fields.'));
        }

        if (count($content->buttons) > self::BUTTONS_MAX) {
            $add('buttons', __('A template can have :max buttons at most.', ['max' => self::BUTTONS_MAX]));
        }

        foreach ($content->buttons as $i => $button) {
            if ($button->text === '') {
                $add("buttons.{$i}", __('Add the button text.'));
            } elseif (mb_strlen($button->text) > self::BUTTON_TEXT_MAX) {
                $add("buttons.{$i}", __('Keep button text to :max characters.', ['max' => self::BUTTON_TEXT_MAX]));
            }

            if ($button->kind === ButtonKind::Url && preg_match('/^https:\/\/\S+\.\S+/', (string) $button->url) !== 1) {
                $add("buttons.{$i}", __('Add a web address starting with https://'));
            }

            if ($button->kind === ButtonKind::Call && strlen((string) preg_replace('/\D/', '', (string) $button->phone)) < 9) {
                $add("buttons.{$i}", __('Add a phone number, e.g. +60 3 2345 6789.'));
            }
        }

        if ($content->category === TemplateCategory::Utility && preg_match(self::PROMOTION, $body.' '.$content->headerText) === 1) {
            $add('category', __('This reads as a promotion. Meta rejects promotions filed as Utility; choose Marketing.'));
        }

        return $problems;
    }

    /**
     * @return array{field: string, message: string}
     */
    private static function problem(string $field, string $message): array
    {
        return ['field' => $field, 'message' => $message];
    }
}
